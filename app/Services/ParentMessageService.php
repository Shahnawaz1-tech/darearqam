<?php

namespace App\Services;

use App\Models\ParentMessage;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Conversations between the madrasa and the parents of one student. */
class ParentMessageService
{
    public const FROM_PARENT = 'in';

    public const FROM_MADRASA = 'out';

    /** @param array{subject: string, body: string} $data */
    public function start(Student $student, User $sender, string $direction, array $data): ParentMessage
    {
        if ($student->class_id === null) {
            throw ValidationException::withMessages(['student_id' => __('This student is not in a class yet.')]);
        }

        $guardians = StudentGuardian::query()->where('student_id', $student->id);
        if ($direction === self::FROM_MADRASA && ! (clone $guardians)->withAccount()->exists()) {
            throw ValidationException::withMessages(['student_id' => __('No parent of this student has an account, so nobody could read the message.')]);
        }

        $name = $direction === self::FROM_PARENT
            ? $sender->name
            : (clone $guardians)->orderByDesc('is_primary')->value('name') ?? $student->father_name ?? '';

        return ParentMessage::query()->create([
            'student_id' => $student->id, 'class_id' => $student->class_id, 'sender_id' => $sender->id,
            'guardian_name' => $name, 'direction' => $direction, 'channel' => 'message',
            'subject' => $data['subject'], 'body' => $data['body'],
        ]);
    }

    public function reply(ParentMessage $conversation, User $sender, string $direction, string $body): ParentMessage
    {
        if ($direction === self::FROM_MADRASA && ! $this->canReachParent($conversation)) {
            throw ValidationException::withMessages(['body' => __('No parent of this student has an account, so nobody could read the message.')]);
        }

        return DB::transaction(function () use ($conversation, $sender, $direction, $body): ParentMessage {
            $reply = ParentMessage::query()->create([
                'student_id' => $conversation->student_id, 'class_id' => $conversation->class_id, 'sender_id' => $sender->id,
                'guardian_name' => $direction === self::FROM_PARENT ? $sender->name : $conversation->guardian_name,
                'direction' => $direction, 'channel' => 'message',
                'subject' => $conversation->subject, 'body' => $body, 'replied_to_id' => $conversation->id,
            ]);
            $conversation->touch();

            return $reply;
        });
    }

    /**
     * What a parent may read about their child: what the madrasa sent, and
     * their own questions. A question from the other parent stays private.
     *
     * @return Builder<ParentMessage>
     */
    public function forParent(Student $student, User $parent): Builder
    {
        return ParentMessage::query()->conversations()->where('student_id', $student->id)
            ->where(fn (Builder $query) => $query->where('direction', self::FROM_MADRASA)->orWhere('sender_id', $parent->id));
    }

    /** Messages the madrasa sent that this parent's side has not opened. */
    public function unreadForParent(Student $student, User $parent): int
    {
        $conversations = $this->forParent($student, $parent)->select('id');

        return ParentMessage::query()->where('direction', self::FROM_MADRASA)->whereNull('read_at')
            ->where(fn (Builder $query) => $query->whereIn('id', $conversations)->orWhereIn('replied_to_id', $conversations))
            ->count();
    }

    /** Is there still a parent who can open this conversation? */
    public function canReachParent(ParentMessage $conversation): bool
    {
        return StudentGuardian::query()->where('student_id', $conversation->student_id)->withAccount()
            ->when($conversation->direction === self::FROM_PARENT, fn (Builder $query) => $query->where('user_id', $conversation->sender_id ?? 0))
            ->exists();
    }

    /**
     * The messages of a conversation, oldest first. Opening it marks what the
     * other side sent as read.
     *
     * @return list<array<string, mixed>>
     */
    public function open(ParentMessage $conversation, User $reader, string $side): array
    {
        $messages = ParentMessage::query()->with('sender:id,name')
            ->where(fn (Builder $query) => $query->whereKey($conversation->id)->orWhere('replied_to_id', $conversation->id))
            ->orderBy('id')->get();

        // Without touching updated_at, which orders the conversations.
        ParentMessage::query()->whereIn('id', $messages->modelKeys())
            ->where('direction', $side === self::FROM_PARENT ? self::FROM_MADRASA : self::FROM_PARENT)
            ->whereNull('read_at')->toBase()->update(['read_at' => now()]);

        return array_values($messages->map(fn (ParentMessage $message): array => [
            'id' => $message->id,
            'author' => $message->direction === self::FROM_PARENT ? $message->guardian_name : $message->sender?->name,
            'body' => $message->body,
            'sentAt' => $message->created_at?->toIso8601String(),
            'mine' => $message->sender_id === $reader->id,
            'ours' => $message->direction === $side,
            'read' => $message->read_at !== null,
        ])->all());
    }
}
