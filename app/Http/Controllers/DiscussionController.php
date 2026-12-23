<?php

namespace App\Http\Controllers;

use App\Models\Thread;
use App\Models\ThreadMessage;
use App\Support\ClassAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Staff start a discussion with a class; the students of the class answer. */
class DiscussionController extends Controller
{
    public function __construct(private readonly ClassAccess $classes) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer'],
        ]);
        $user = $request->user();

        return Inertia::render('messages/discussions', [
            'discussions' => Thread::query()
                ->whereIn('class_id', $this->classes->query($user)->select('classes.id'))
                ->when($filters['class_id'] ?? null, fn (Builder $query, $classId) => $query->where('class_id', $classId))
                ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where('title', 'like', '%'.$search.'%'))
                ->listed()->paginate(20)->withQueryString()
                ->through(fn (Thread $thread): array => $thread->summary()),
            'classes' => $this->classes->query($user)->active()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
            ],
            'base' => $this->base($request),
        ]);
    }

    public function show(Request $request, Thread $thread): Response
    {
        $this->authorizeThread($request, $thread);

        return Inertia::render('messages/discussion', [
            'discussion' => $thread->summary(),
            'messages' => $thread->conversation($request->user()),
            'base' => $this->base($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:2000'],
        ]);
        abort_unless($this->classes->allows($request->user(), (int) $data['class_id']), 403);

        $thread = DB::transaction(function () use ($data, $request): Thread {
            $thread = Thread::query()->create(['class_id' => $data['class_id'], 'title' => $data['title'], 'author_id' => $request->user()->id]);
            $thread->messages()->create(['author_id' => $request->user()->id, 'body' => $data['body'], 'tag' => ThreadMessage::STAFF]);

            return $thread;
        });

        return redirect($this->base($request).'/'.$thread->id)->with('success', __('Message sent.'));
    }

    public function reply(Request $request, Thread $thread): RedirectResponse
    {
        $this->authorizeThread($request, $thread);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $thread->messages()->create(['author_id' => $request->user()->id, 'body' => $data['body'], 'tag' => ThreadMessage::STAFF]);
        $thread->touch();

        return back()->with('success', __('Message sent.'));
    }

    public function destroy(Request $request, Thread $thread): RedirectResponse
    {
        $this->authorizeThread($request, $thread);
        $thread->delete();

        return redirect($this->base($request))->with('success', __('Discussion deleted.'));
    }

    public function destroyMessage(Request $request, Thread $thread, ThreadMessage $message): RedirectResponse
    {
        $this->authorizeThread($request, $thread);
        abort_unless($message->thread_id === $thread->id, 404);
        $message->delete();

        return back()->with('success', __('Message removed.'));
    }

    private function authorizeThread(Request $request, Thread $thread): void
    {
        abort_unless($this->classes->allows($request->user(), $thread->class_id), 403);
    }

    private function base(Request $request): string
    {
        return $request->routeIs('teacher.*') ? '/teacher/discussions' : '/admin/discussions';
    }
}
