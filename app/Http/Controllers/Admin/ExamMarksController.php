<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Subject;
use App\Services\Exams\MarksEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** A teacher hands in the marks of a paper; the office opens a locked paper again. */
class ExamMarksController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly MarksEntry $entry) {}

    public function submit(Request $request, Exam $exam, Subject $subject): RedirectResponse
    {
        Gate::authorize('enterResults', $exam);
        $done = $this->entry->submit($exam, $subject->id, $this->user($request));

        return back()->with('success', $done['locked']
            ? __('Marks submitted. This paper is now locked.')
            : __('Marks submitted. You can correct them and submit once more.'));
    }

    public function reopen(Request $request, Exam $exam, Subject $subject): RedirectResponse
    {
        Gate::authorize('update', $exam);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']])['reason'];
        $count = $this->entry->reopen($exam, $subject->id, $this->user($request), $reason);

        return back()->with('success', __('The paper is open again for :count students. The teacher can submit it once more.', ['count' => $count]));
    }
}
