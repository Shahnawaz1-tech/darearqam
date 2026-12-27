<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentDocument;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Services\Admissions\AdmissionFormPrinter;
use App\Services\StudentLoginLinks;
use App\Services\StudentProfile;
use App\Support\SafeOriginalFilename;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class StudentProfileController extends Controller
{
    use ActsInMadrasa;

    public function show(Request $request, Student $student, StudentProfile $profile): Response
    {
        Gate::authorize('view', $student);

        if ($request->user()?->isTenantAccountant()) {
            $student->load(['class:id,name', 'guardians:id,student_id,name,relationship,phone']);

            return Inertia::render('admin/student-readonly-profile', [
                'student' => [
                    'id' => $student->id,
                    'name' => $student->name,
                    'admission_number' => $student->admission_number,
                    'roll_number' => $student->roll_number,
                    'father_name' => $student->father_name,
                    'status' => $student->status,
                    'academic_year' => $student->academic_year,
                    'class' => $student->class?->name,
                ],
                'guardians' => $student->guardians->map(fn ($guardian): array => [
                    'name' => $guardian->name,
                    'relationship' => $guardian->relationship,
                    'phone' => $guardian->phone,
                ])->values(),
            ]);
        }

        $user = $this->user($request);
        $tab = $request->query('tab');
        $tab = is_string($tab) && in_array($tab, StudentProfile::TABS, true) ? $tab : 'overview';
        $month = $request->query('month');
        $logins = $this->logins($request, $student);

        return Inertia::render('admin/student-profile', [
            'tab' => $tab,
            'tabs' => array_values(array_filter(StudentProfile::TABS, fn (string $name): bool => match ($name) {
                'documents' => Gate::allows('viewSensitiveDocuments', $student),
                'logins' => $logins !== null,
                default => true,
            })),
            'student' => $profile->identity($student),
            'guardians' => $profile->guardians($student),
            'logins' => $logins,
            'can' => [
                'update' => Gate::allows('update', $student),
                'archive' => Gate::allows('delete', $student),
                'move' => Gate::allows('manageAcademic', $student),
                'fees' => Gate::allows('manageFees', $student),
                'hifz' => Gate::allows('manageHifz', $student),
            ],
            // Only the open part is read. The logins are part of every one.
            ...match ($tab) {
                'overview' => ['overview' => $profile->overview($student)],
                'details' => ['details' => $profile->details($student)],
                'academic' => ['academic' => $profile->academic($student, $user)],
                'attendance' => ['attendance' => $profile->attendance($student, is_string($month) ? $month : null)],
                'fees' => ['fees' => $profile->fees($student)],
                'results' => ['results' => $profile->exams($student)],
                'hifz' => ['hifz' => $profile->hifz($student, $user)],
                'homework' => ['homework' => $profile->homework($student)],
                'documents' => ['documents' => Gate::allows('viewSensitiveDocuments', $student) ? $profile->documents($student) : null],
                'activity' => ['activity' => $profile->activity($student)],
                default => [],
            },
        ]);
    }

    /** The whole admission form on A4 paper, to print, sign or save as PDF. It shows identity numbers, as the documents do. */
    public function printAdmissionForm(Request $request, Student $student, AdmissionFormPrinter $printer): SymfonyResponse
    {
        Gate::authorize('viewSensitiveDocuments', $student);

        return $printer->page($student, $this->user($request));
    }

    public function storeDocument(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('update', $student);
        $fileRules = ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'mimetypes:image/jpeg,image/png,application/pdf', 'max:5120'];
        if ($request->input('type') === 'photograph') {
            $fileRules[] = 'image';
        }
        $validated = $request->validate([
            'type' => ['required', Rule::in(['birth_certificate', 'b_form', 'previous_certificate', 'photograph', 'other'])],
            'title' => ['required', 'string', 'max:150'],
            'file' => $fileRules,
        ]);

        $file = $request->file('file');
        $path = $file->store("tenants/{$student->tenant_id}/students/{$student->id}/documents", 'private');

        try {
            DB::transaction(function () use ($student, $validated, $file, $path, $request): void {
                StudentDocument::create([
                    'student_id' => $student->id,
                    'type' => $validated['type'],
                    'title' => $validated['title'],
                    'file_path' => $path,
                    'original_filename' => SafeOriginalFilename::fromUpload($file),
                    'mime_type' => $file->getMimeType(),
                    'file_size' => $file->getSize(),
                    'uploaded_by' => $request->user()->id,
                ]);

                StudentActivityLog::create([
                    'student_id' => $student->id,
                    'user_id' => $request->user()->id,
                    'action' => 'document_uploaded',
                    'description' => 'A student document was uploaded',
                    'metadata' => ['title' => $validated['title'], 'type' => $validated['type']],
                ]);
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($path);
            throw $exception;
        }

        return back()->with('success', __('Document uploaded successfully.'));
    }

    public function destroyDocument(Student $student, StudentDocument $document): RedirectResponse
    {
        Gate::authorize('update', $student);
        abort_unless((int) $document->student_id === (int) $student->id, 404);
        $filePath = $document->file_path;
        abort_unless($this->isStudentDocumentPath($filePath, $student), 404);
        DB::transaction(function () use ($student, $document): void {
            $document->delete();

            StudentActivityLog::create([
                'student_id' => $student->id,
                'user_id' => request()->user()->id,
                'action' => 'document_removed',
                'description' => 'A student document was removed',
                'metadata' => ['title' => $document->title, 'type' => $document->type],
            ]);
        });
        Storage::disk('private')->delete($filePath);
        Storage::disk('public')->delete($filePath);

        return back()->with('success', __('Document removed.'));
    }

    public function downloadDocument(Student $student, StudentDocument $document): SymfonyResponse
    {
        Gate::authorize('viewSensitiveDocuments', $student);
        abort_unless((int) $document->student_id === (int) $student->id, 404);
        abort_unless($this->isStudentDocumentPath($document->file_path, $student), 404);
        $disk = Storage::disk('private')->exists($document->file_path)
            ? Storage::disk('private')
            : Storage::disk('public');
        abort_unless($disk->exists($document->file_path), 404);
        $actualMimeType = strtolower((string) $disk->mimeType($document->file_path));

        return $disk->response(
            $document->file_path,
            $this->safeDownloadName($document->title, $document->file_path),
            [
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => 'sandbox',
            ],
            in_array($actualMimeType, ['application/pdf', 'image/jpeg', 'image/png'], true) ? 'inline' : 'attachment',
        );
    }

    /**
     * Which logins open this student's pages. Only for people who may change them.
     *
     * @return array<string, mixed>|null
     */
    private function logins(Request $request, Student $student): ?array
    {
        $tenant = app(TenantContext::class)->current();
        if (! $tenant instanceof Tenant || Gate::denies('update', $student)) {
            return null;
        }
        $links = app(StudentLoginLinks::class);
        $student->loadMissing(['user', 'guardians.user']);

        return [
            'student' => $links->describe($tenant, $student->user, Tenant::ROLE_STUDENT),
            'parents' => $student->guardians->map(fn (StudentGuardian $guardian): array => [
                'guardianId' => $guardian->id,
                'name' => $guardian->name,
                'relationship' => $guardian->relationship,
                'login' => $links->describe($tenant, $guardian->user, Tenant::ROLE_PARENT),
            ])->values(),
            // A branch admin may not browse the accounts of other branches.
            'exactEmailOnly' => ! app(StudentAccess::class)->seesWholeMadrasa($request->user()),
        ];
    }

    private function safeDownloadName(string $title, string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $safeTitle = preg_replace('/[^A-Za-z0-9._ -]/', '_', $title) ?: 'student-document';

        return $extension === '' ? $safeTitle : $safeTitle.'.'.$extension;
    }

    private function isStudentDocumentPath(string $path, Student $student): bool
    {
        $normalized = str_replace('\\', '/', $path);

        return $normalized !== ''
            && ! str_starts_with($normalized, '/')
            && ! preg_match('#^[A-Za-z]:#', $normalized)
            && ! str_contains($normalized, "\0")
            && preg_match('#(^|/)\.\.(/|$)#', $normalized) !== 1
            && str_starts_with($normalized, "tenants/{$student->tenant_id}/students/{$student->id}/documents/");
    }
}
