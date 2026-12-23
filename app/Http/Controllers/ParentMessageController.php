<?php

namespace App\Http\Controllers;

use App\Models\ParentMessage;
use App\Models\Student;
use App\Models\User;
use App\Services\ParentMessageService;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Staff write to parents, for the students they may see. */
class ParentMessageController extends Controller
{
    public function __construct(
        private readonly ParentMessageService $messages,
        private readonly ClassAccess $classes,
        private readonly StudentAccess $students,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer'],
            'state' => ['nullable', 'in:waiting'],
            'for_class' => ['nullable', 'integer'],
        ]);
        $user = $request->user();

        $conversations = $this->visible($user)->conversations()
            ->with(['student:id,name,class_id,tenant_id', 'student.class:id,name,tenant_id', 'latestReply', 'sender:id,name'])
            ->withCount(['replies as unread_replies' => fn (Builder $query) => $query->where('direction', ParentMessageService::FROM_PARENT)->whereNull('read_at')])
            ->when($filters['class_id'] ?? null, fn (Builder $query, $classId) => $query->whereIn('student_id', Student::query()->where('class_id', $classId)->select('id')))
            ->when(($filters['state'] ?? null) === 'waiting', fn (Builder $query) => $query->waiting())
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(fn (Builder $found) => $found
                ->where('subject', 'like', '%'.$search.'%')
                ->orWhere('guardian_name', 'like', '%'.$search.'%')
                ->orWhereIn('student_id', Student::query()->where('name', 'like', '%'.$search.'%')->select('id'))))
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(20)->withQueryString()
            ->through(function (ParentMessage $item): array {
                $last = $item->latestReply ?? $item;

                return [
                    'id' => $item->id,
                    'subject' => $item->subject,
                    'student' => $item->student?->name,
                    'className' => $item->student?->class?->name,
                    'guardian' => $item->guardian_name,
                    'startedBy' => $item->direction === ParentMessageService::FROM_PARENT ? null : $item->sender?->name,
                    'last' => str($last->body)->limit(140)->toString(),
                    'at' => $last->created_at?->toIso8601String(),
                    'waiting' => $last->direction === ParentMessageService::FROM_PARENT,
                    'isNew' => (int) $item->getAttribute('unread_replies') > 0
                        || ($item->direction === ParentMessageService::FROM_PARENT && $item->read_at === null),
                ];
            });

        return Inertia::render('messages/index', [
            'conversations' => $conversations,
            'classes' => $this->classes->query($user)->active()->orderBy('name')->get(['id', 'name']),
            'students' => Inertia::optional(fn (): array => $this->classes->students($user, (int) ($filters['for_class'] ?? 0))),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
                'state' => $filters['state'] ?? '',
            ],
            'base' => $this->base($request),
        ]);
    }

    public function show(Request $request, ParentMessage $message): Response
    {
        abort_unless($message->replied_to_id === null, 404);
        abort_unless($this->visible($request->user())->whereKey($message->id)->exists(), 403);
        $message->load(['student:id,name,class_id,tenant_id', 'student.class:id,name,tenant_id']);

        return Inertia::render('messages/show', [
            'conversation' => [
                'id' => $message->id,
                'subject' => $message->subject,
                'student' => $message->student?->name,
                'className' => $message->student?->class?->name,
                'guardian' => $message->guardian_name,
                'canReply' => $this->messages->canReachParent($message),
            ],
            'messages' => $this->messages->open($message, $request->user(), ParentMessageService::FROM_MADRASA),
            'base' => $this->base($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:2000'],
        ]);
        $student = $this->students->scopeStudents($request->user())->whereKey($data['student_id'])->first();
        abort_if($student === null, 403);
        $message = $this->messages->start($student, $request->user(), ParentMessageService::FROM_MADRASA, $data);

        return redirect($this->base($request).'/'.$message->id)->with('success', __('Message sent.'));
    }

    /**
     * Not model bound on purpose: a message of another madrasa and one of
     * another class get the same answer.
     */
    public function reply(Request $request, int $message): RedirectResponse
    {
        $found = $this->visible($request->user())->whereKey($message)->first();
        abort_if($found === null, 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        // Older answers may point to an answer; the conversation is its first message.
        $conversation = $found->replied_to_id === null ? $found : ParentMessage::query()->findOrFail($found->replied_to_id);
        $this->messages->reply($conversation, $request->user(), ParentMessageService::FROM_MADRASA, $data['body']);

        return back()->with('success', __('Message sent.'));
    }

    /** @return Builder<ParentMessage> */
    private function visible(User $user): Builder
    {
        return ParentMessage::query()->whereIn('parent_messages.student_id', $this->students->scopeStudents($user)->select('students.id'));
    }

    private function base(Request $request): string
    {
        return $request->routeIs('teacher.*') ? '/teacher/messages' : '/admin/messages';
    }
}
