<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\Thread;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A student reads the discussions of their class. */
class DiscussionController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('student/discussions', [
            'discussions' => Thread::query()->where('class_id', $this->classId($request))
                ->listed()->paginate(20)->withQueryString()
                ->through(fn (Thread $thread): array => $thread->summary()),
        ]);
    }

    public function show(Request $request, Thread $thread): Response
    {
        abort_unless($thread->class_id === $this->classId($request), 404);

        return Inertia::render('student/discussion', [
            'discussion' => $thread->summary(),
            'messages' => $thread->conversation($request->user()),
        ]);
    }

    /** 0 matches no class. */
    private function classId(Request $request): int
    {
        $student = Student::query()->where('user_id', $request->user()->id)->first();
        abort_if($student === null, 403);

        return (int) $student->class_id;
    }
}
