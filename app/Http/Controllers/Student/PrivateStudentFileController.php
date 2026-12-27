<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PrivateStudentFileController extends Controller
{
    public function photo(Student $student): Response
    {
        Gate::authorize('view', $student);

        abort_unless(is_string($student->photo) && $student->photo !== '', 404);
        abort_unless($this->isSafeTenantPath($student->photo, $student->tenant_id, ['students/photos/']), 404);

        return $this->servePrivateOrLegacyPublic($student->photo, 'student-photo');
    }

    public function homeworkAttachment(Request $request, Homework $homework): Response
    {
        $student = Student::query()->where('user_id', $request->user()->id)->firstOrFail();
        abort_unless(
            (int) $homework->tenant_id === (int) $student->tenant_id && $homework->isFor($student),
            404,
        );

        return $this->homeworkFile($homework);
    }

    /** A parent opens the file of homework that was given to their own child. */
    public function childHomeworkAttachment(Request $request, Student $student, Homework $homework): Response
    {
        abort_unless(StudentGuardian::query()->where('tenant_id', $student->tenant_id)->where('student_id', $student->id)
            ->where('user_id', $request->user()->id)->exists(), 404);
        Gate::authorize('view', $student);
        abort_unless((int) $homework->tenant_id === (int) $student->tenant_id && $homework->isFor($student), 404);

        return $this->homeworkFile($homework);
    }

    public function staffHomeworkAttachment(Homework $homework): Response
    {
        Gate::authorize('view', $homework);

        return $this->homeworkFile($homework);
    }

    private function homeworkFile(Homework $homework): Response
    {
        abort_unless(is_string($homework->attachment_path) && $homework->attachment_path !== '', 404);
        abort_unless($this->isSafeTenantPath($homework->attachment_path, $homework->tenant_id, ['homework/', 'homeworks/']), 404);

        return $this->servePrivateOrLegacyPublic($homework->attachment_path, 'homework-attachment');
    }

    public function teacherSubmission(Request $request, HomeworkSubmission $submission): Response
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();
        abort_unless($tenantId !== null && (int) $submission->tenant_id === (int) $tenantId, 404);

        $student = $submission->student;
        $homework = $submission->homework;
        abort_unless($student !== null && $homework !== null, 404);
        abort_unless((int) $homework->class_id === (int) $student->class_id, 404);
        Gate::authorize('view', $student);

        Gate::authorize('view', $homework);
        abort_unless(is_string($submission->file_path) && $submission->file_path !== '', 404);
        abort_unless(
            $this->isSafeTenantPath($submission->file_path, $tenantId, ["students/{$student->id}/submissions/"])
                || $this->isSafeRelativePath($submission->file_path) && str_starts_with($submission->file_path, 'student/homework/'),
            404,
        );

        return $this->servePrivateOrLegacyPublic($submission->file_path, 'homework-submission', $submission->original_filename);
    }

    private function servePrivateOrLegacyPublic(string $path, string $downloadName, ?string $originalFilename = null): Response
    {
        abort_unless($this->isSafeRelativePath($path), 404);

        $disk = Storage::disk('private')->exists($path)
            ? Storage::disk('private')
            : Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        $mimeType = strtolower((string) $disk->mimeType($path));
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $safeExtension = in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'docx'], true) ? $extension : 'bin';
        $inline = in_array($mimeType, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true);
        $originalBaseName = $originalFilename !== null ? pathinfo($originalFilename, PATHINFO_FILENAME) : $downloadName;
        $safeBaseName = preg_replace('/[^A-Za-z0-9._ -]/', '_', $originalBaseName) ?: $downloadName;

        return $disk->response(
            $path,
            $safeBaseName.'.'.$safeExtension,
            [
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => 'sandbox',
            ],
            $inline ? 'inline' : 'attachment',
        );
    }

    /** @param list<string> $prefixes */
    private function isSafeTenantPath(string $path, int|string $tenantId, array $prefixes): bool
    {
        if (! $this->isSafeRelativePath($path)) {
            return false;
        }

        $tenantPrefix = 'tenants/'.(int) $tenantId.'/';
        foreach ($prefixes as $prefix) {
            if (str_starts_with($path, $tenantPrefix.$prefix)) {
                return true;
            }
        }

        return false;
    }

    private function isSafeRelativePath(string $path): bool
    {
        $normalized = str_replace('\\', '/', $path);

        return $normalized !== ''
            && ! str_starts_with($normalized, '/')
            && ! preg_match('#^[A-Za-z]:#', $normalized)
            && ! str_contains($normalized, "\0")
            && preg_match('#(^|/)\.\.(/|$)#', $normalized) !== 1;
    }
}
