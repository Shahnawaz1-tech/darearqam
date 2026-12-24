<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\HomeworkSubmissionRequest;
use App\Http\Requests\Student\LeaveRequestForm;
use App\Http\Requests\Student\ThreadReplyRequest;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\Thread;
use App\Models\ThreadMessage;
use App\Services\LeaveRequestService;
use App\Support\SafeOriginalFilename;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class StudentActionController extends Controller
{
    private function student(): Student
    {
        $student = Student::query()->where('user_id', auth()->id())->first();
        abort_unless($student !== null, 403);
        return $student;
    }

    private function clearDashboard(Student $student): void
    {
        Cache::forget("student-dashboard:v2:{$student->tenant_id}:{$student->id}");
    }

    private function safeDownloadName(?string $originalFilename, string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $baseName = $originalFilename !== null ? pathinfo($originalFilename, PATHINFO_FILENAME) : 'homework-submission';
        $safeBaseName = preg_replace('/[^A-Za-z0-9._ -]/', '_', $baseName) ?: 'homework-submission';

        return $safeBaseName.'.'.(in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'docx'], true) ? $extension : 'bin');
    }

    public function submitHomework(HomeworkSubmissionRequest $request, Homework $homework): RedirectResponse
    {
        $student = $this->student();
        abort_unless($homework->isFor($student), 404);

        $data = $request->validated();
        $existing = HomeworkSubmission::query()->where('homework_id', $homework->id)->where('student_id', $student->id)->first();
        abort_if($existing?->status === 'graded', 403, __('This submission has already been graded.'));
        $filePath = $existing?->file_path;
        $originalFilename = $existing?->original_filename;
        $previousFilePath = $existing?->file_path;
        if ($request->hasFile('file')) {
            $filePath = $request->file('file')->store('tenants/'.$student->tenant_id.'/students/'.$student->id.'/submissions', 'private');
            $originalFilename = SafeOriginalFilename::fromUpload($request->file('file'));
        }
        $dueAt = $homework->due_at;
        $status = $dueAt !== null && $dueAt->isPast() ? 'late' : 'submitted';
        try {
            HomeworkSubmission::query()->updateOrCreate(
                ['homework_id' => $homework->id, 'student_id' => $student->id],
                ['status' => $status, 'submitted_at' => now(), 'file_path' => $filePath, 'original_filename' => $originalFilename, 'text' => $data['text'] ?? null],
            );
        } catch (Throwable $exception) {
            if ($request->hasFile('file') && $filePath !== null && $filePath !== $previousFilePath) {
                Storage::disk('private')->delete($filePath);
            }

            throw $exception;
        }

        if ($request->hasFile('file') && $previousFilePath !== null && $previousFilePath !== $filePath) {
            Storage::disk('private')->delete($previousFilePath);
            Storage::disk('public')->delete($previousFilePath);
        }

        $this->clearDashboard($student);
        return back()->with('student_success', 'Your homework was submitted.');
    }

    public function downloadHomeworkSubmission(HomeworkSubmission $submission): StreamedResponse
    {
        $student = $this->student();
        abort_unless((int) $submission->student_id === (int) $student->id, 404);
        abort_unless($submission->file_path !== null, 404);
        abort_if(
            str_starts_with($submission->file_path, '/')
                || preg_match('#(^|[\\/])\.\.([\\/]|$)#', $submission->file_path) === 1,
            404,
        );
        $disk = Storage::disk('private')->exists($submission->file_path)
            ? Storage::disk('private')
            : Storage::disk('public');
        abort_unless($disk->exists($submission->file_path), 404);

        return $disk->download(
            $submission->file_path,
            $this->safeDownloadName($submission->original_filename, $submission->file_path),
            [
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => 'sandbox',
            ],
        );
    }

    public function createLeave(LeaveRequestForm $request, LeaveRequestService $leaves): RedirectResponse
    {
        $student = $this->student();
        $leaves->ask($student, $request->user(), $request->validated());
        $this->clearDashboard($student);

        return back()->with('success', __('Your leave request was sent.'));
    }

    public function withdrawLeave(LeaveRequest $leave, LeaveRequestService $leaves): RedirectResponse
    {
        abort_unless((int) $leave->student_id === (int) $this->student()->id, 404);
        $leaves->withdraw($leave);

        return back()->with('success', __('Leave request taken back.'));
    }

    public function reply(ThreadReplyRequest $request, Thread $thread, TenantContext $context): RedirectResponse
    {
        $student = $this->student();
        abort_unless($context->current()?->id === $student->tenant_id, 403);
        abort_unless($student->class_id !== null && (int) $thread->class_id === (int) $student->class_id, 404);
        $thread->messages()->create(['author_id' => auth()->id(), 'body' => $request->validated('body'), 'tag' => ThreadMessage::STUDENT]);
        $thread->touch();
        $this->clearDashboard($student);
        
        return back()->with('success', __('Message sent.'));
    }
}
