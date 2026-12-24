<?php
namespace App\Http\Controllers\Student;
use App\Http\Controllers\Controller;
use App\Http\Requests\Student\SubmitHomeworkRequest;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use App\Support\SafeOriginalFilename;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Throwable;
class HomeworkSubmissionController extends Controller
{
    public function __invoke(SubmitHomeworkRequest $request, Homework $homework): RedirectResponse
    {
        $student=Student::where('user_id',$request->user()->id)->firstOrFail();
        abort_unless((int)$homework->class_id === (int)$student->class_id,403);
        $existing = HomeworkSubmission::query()->where('homework_id', $homework->id)->where('student_id', $student->id)->first();
        abort_if($existing?->status === 'graded', 403);
        $oldPath = $existing?->file_path;
        $originalFilename = $existing?->original_filename;
        $path = $request->file('file')?->store("tenants/{$student->tenant_id}/students/{$student->id}/submissions", 'private') ?? $oldPath;
        if ($request->hasFile('file')) {
            $originalFilename = SafeOriginalFilename::fromUpload($request->file('file'));
        }

        try {
            HomeworkSubmission::updateOrCreate(
                ['homework_id' => $homework->id, 'student_id' => $student->id],
                ['tenant_id' => app(\App\Tenancy\TenantContext::class)->current()->id, 'status' => now()->lt($homework->due_at) ? 'submitted' : 'late', 'submitted_at' => now(), 'file_path' => $path, 'original_filename' => $originalFilename, 'text' => $request->validated('text')],
            );
        } catch (Throwable $exception) {
            if ($path !== null && $path !== $oldPath) {
                Storage::disk('private')->delete($path);
            }

            throw $exception;
        }

        if ($path !== $oldPath && $oldPath !== null) {
            Storage::disk('private')->delete($oldPath);
            Storage::disk('public')->delete($oldPath);
        }
        return back()->with('success',__('Homework submitted.'));
    }
}
