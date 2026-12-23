<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentAttendanceHistory;
use App\Models\StudentDocument;
use App\Models\StudentExamSummary;
use App\Models\StudentFeeInvoice;
use App\Models\StudentGuardian;
use App\Models\StudentHifzMonthlySummary;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Services\StudentLoginLinks;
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
    public function show(Request $request, Student $student): Response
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

        $student->load([
            'class:id,name',
            'section:id,name',
            'guardians',
            'hifzEnrollment',
            'enrollments.class:id,name',
            'enrollments.section:id,name',
            'statusHistories.changedBy:id,name',
            'activityLogs.user:id,name',
            'documents.uploader:id,name',
        ]);

        $attendance = $student->attendances()
            ->latest('date')
            ->limit(100)
            ->get(['id', 'date', 'session', 'status', 'note', 'marked_at']);
        $attendanceHistory = StudentAttendanceHistory::query()
            ->with('changedBy:id,name')
            ->where('student_id', $student->id)
            ->latest('created_at')
            ->limit(100)
            ->get();

        $fees = $student->fees()
            ->latest('due_date')
            ->limit(100)
            ->get(['id', 'title', 'amount', 'paid_amount', 'status', 'due_date', 'paid_date', 'month', 'note']);
        $feeInvoices = StudentFeeInvoice::with(['payments.reversals'])
            ->where('student_id', $student->id)
            ->latest('due_date')
            ->limit(100)
            ->get();

        $results = $student->results()
            ->with(['exam:id,title,exam_date,is_published', 'subject:id,name,total_marks'])
            ->latest('id')
            ->limit(200)
            ->get();
        $examSummaries = StudentExamSummary::with('exam:id,title,exam_date,is_published')
            ->where('student_id', $student->id)
            ->latest('id')
            ->limit(100)
            ->get();

        $hifzLogs = DB::table('hifz_logs')
            ->leftJoin('users', 'users.id', '=', 'hifz_logs.teacher_id')
            ->where('hifz_logs.tenant_id', $student->tenant_id)
            ->where('hifz_logs.student_id', $student->id)
            ->orderByDesc('hifz_logs.date')
            ->limit(100)
            ->get([
                'hifz_logs.id',
                'hifz_logs.date',
                'hifz_logs.type',
                'hifz_logs.from_ref',
                'hifz_logs.to_ref',
                'hifz_logs.rating',
                'hifz_logs.surah',
                'hifz_logs.ayat_from',
                'hifz_logs.ayat_to',
                'hifz_logs.sabaq_para',
                'hifz_logs.sabaq_revision',
                'hifz_logs.memorization_quality',
                'hifz_logs.remarks',
                'users.name as teacher',
            ]);
        $hifzMonthly = StudentHifzMonthlySummary::where('student_id', $student->id)
            ->orderByDesc('month')
            ->limit(12)
            ->get();

        $submissions = DB::table('homework_submissions as hs')
            ->join('homework as h', 'h.id', '=', 'hs.homework_id')
            ->leftJoin('courses as c', 'c.id', '=', 'h.course_id')
            ->where('hs.tenant_id', $student->tenant_id)
            ->where('hs.student_id', $student->id)
            ->orderByDesc('hs.updated_at')
            ->limit(100)
            ->get([
                'hs.id',
                'h.title',
                'c.title as course',
                'hs.status',
                'hs.submitted_at',
                'hs.marks',
                'hs.feedback',
            ]);

        $remarks = DB::table('student_remarks as r')
            ->leftJoin('users as u', 'u.id', '=', 'r.teacher_id')
            ->where('r.tenant_id', $student->tenant_id)
            ->where('r.student_id', $student->id)
            ->orderByDesc('r.date')
            ->limit(100)
            ->get(['r.id', 'r.category', 'r.body', 'r.date', 'u.name as teacher']);

        $authorizedBranchId = $request->user()->isBranchAdmin()
            ? app(StudentAccess::class)->authorizedBranchId($request->user())
            : null;
        $academicSessions = AcademicSession::active()
            ->orderByDesc('is_current')
            ->orderByDesc('starts_at')
            ->get(['id', 'name', 'code', 'is_current']);
        $classes = MadrasaClass::query()
            ->when($request->user()->isBranchAdmin(), fn ($query) => $query->where('branch_id', $authorizedBranchId ?? 0))
            ->where('is_active', true)
            ->with(['academicSession:id,name', 'academicSessions:id'])
            ->withCount(['students as active_students_count' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('name')
            ->get(['id', 'name', 'academic_session_id', 'branch_id', 'capacity', 'session'])
            ->map(function (MadrasaClass $class) use ($academicSessions): array {
                $matchingSession = $class->academicSession ?? $academicSessions->first(
                    fn (AcademicSession $session): bool => $session->name === $class->session
                        || $session->code === $class->session,
                );

                return [
                    'id' => $class->id,
                    'name' => $class->name,
                    'academic_session_id' => $matchingSession?->id ?? $class->academic_session_id,
                    'academic_session_ids' => $class->academicSessions->pluck('id')
                        ->push($class->academic_session_id)
                        ->push($matchingSession?->id)
                        ->filter()
                        ->unique()
                        ->values(),
                    'session' => $matchingSession?->name ?? $class->session,
                    'branch_id' => $class->branch_id,
                    'capacity' => $class->capacity,
                    'active_students_count' => $class->active_students_count,
                ];
            });
        $sections = StudentSection::query()
            ->when($request->user()->isBranchAdmin(), fn ($query) => app(StudentAccess::class)->scopeSections($query, (int) ($authorizedBranchId ?? 0)))
            ->where('is_active', true)
            ->withCount(['students as active_students_count' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('name')
            ->get(['id', 'class_id', 'name', 'branch_id', 'capacity'])
            ->map(fn (StudentSection $section): array => [
                'id' => $section->id,
                'class_id' => $section->class_id,
                'name' => $section->name,
                'branch_id' => $section->branch_id,
                'capacity' => $section->capacity,
                'active_students_count' => $section->active_students_count,
            ]);
        $presentCount = $attendance->whereIn('status', ['present', 'late'])->count();
        $halfDayCount = $attendance->where('status', 'half_day')->count();
        $attendancePercent = $attendance->count() > 0
            ? round((($presentCount + $halfDayCount * 0.5) / $attendance->count()) * 100, 1)
            : 0;

        return Inertia::render('admin/student-profile', [
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'admission_number' => $student->admission_number,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'father_name' => $student->father_name,
                'mother_name' => $student->mother_name,
                'guardian_name' => $student->guardian_name,
                'guardian_relationship' => $student->guardian_relationship,
                'guardian_phone' => $student->guardian_phone,
                'guardian_email' => $student->guardian_email,
                'guardian_address' => $student->guardian_address,
                'emergency_contact' => $student->emergency_contact,
                'date_of_birth' => $student->date_of_birth?->toDateString(),
                'gender' => $student->gender,
                'phone' => $student->phone,
                'email' => $student->email,
                'address' => $student->address,
                'city' => $student->city,
                'province' => $student->province,
                'country' => $student->country,
                'blood_group' => $student->blood_group,
                'nationality' => $student->nationality,
                'religion' => $student->religion,
                'status' => $student->status,
                'academic_year' => $student->academic_year,
                'academic_session_id' => $student->academic_session_id,
                'session' => $student->session,
                'admission_date' => $student->admission_date?->toDateString(),
                'department' => $student->department,
                'study_program' => $student->study_program,
                'enrollment_type' => $student->enrollment_type,
                'previous_school' => $student->previous_school,
                'previous_class' => $student->previous_class,
                'photo' => $student->photo ? route('student-files.students.photo', $student) : null,
                'class' => $student->class ? ['id' => $student->class->id, 'name' => $student->class->name] : null,
                'section' => $student->section ? ['id' => $student->section->id, 'name' => $student->section->name] : null,
                'branch_id' => $student->branch_id,
            ],
            'guardians' => $student->guardians->map(fn (StudentGuardian $guardian): array => $guardian->withoutRelations()->toArray()),
            'logins' => $this->logins($request, $student),
            'documents' => Gate::allows('viewSensitiveDocuments', $student)
                ? $student->documents->map(fn (StudentDocument $document): array => [
                    'id' => $document->id,
                    'type' => $document->type,
                    'title' => $document->title,
                    'mime_type' => $document->mime_type,
                    'file_size' => $document->file_size,
                    'url' => route('admin.students.documents.download', [$student, $document]),
                    'uploaded_by' => $document->uploader?->name,
                    'created_at' => $document->created_at?->toIso8601String(),
                ])
                : collect(),
            'attendance' => [
                'records' => $attendance,
                'history' => $attendanceHistory,
                'present' => $presentCount,
                'absent' => $attendance->where('status', 'absent')->count(),
                'leave' => $attendance->whereIn('status', ['excused', 'leave'])->count(),
                'percentage' => $attendancePercent,
            ],
            'fees' => $fees,
            'feeInvoices' => $feeInvoices->map(fn (StudentFeeInvoice $invoice): array => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'title' => $invoice->title,
                'total' => $invoice->total,
                'paid' => $invoice->paid,
                'balance' => $invoice->balance,
                'status' => $invoice->status,
                'due_date' => $invoice->due_date?->toDateString(),
                'payments' => $invoice->payments->map(fn ($payment): array => [
                    'id' => $payment->id,
                    'receipt_number' => $payment->receipt_number,
                    'amount' => $payment->amount,
                    'paid_at' => $payment->paid_at?->toDateString(),
                    'method' => $payment->method,
                    'reversed' => (int) $payment->reversals->sum('amount'),
                ]),
            ]),
            'results' => $results,
            'examSummaries' => $examSummaries,
            'hifz' => [
                'enrollment' => $student->hifzEnrollment,
                'hifz_completion_date' => $student->hifz_completion_date?->toDateString(),
                'dastarbandi_date' => $student->dastarbandi_date?->toDateString(),
                'logs' => $hifzLogs,
                'monthly' => $hifzMonthly,
            ],
            'assignments' => $submissions,
            'remarks' => $remarks,
            'enrollments' => $student->enrollments,
            'statusHistory' => $student->statusHistories,
            'activityHistory' => $student->activityLogs,
            'canOverrideCapacity' => $request->user()->isMadrasaAdmin(),
            'academicOptions' => [
                'classes' => $classes,
                'sections' => $sections,
                'sessions' => $academicSessions,
            ],
        ]);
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

        return back()->with('success', 'Document removed.');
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
