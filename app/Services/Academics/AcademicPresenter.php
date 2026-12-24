<?php

namespace App\Services\Academics;

use App\Models\AcademicActivity;
use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\StudentPlacement;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Academic records as the pages show them. */
class AcademicPresenter
{
    /** @return 'active'|'inactive'|'archived' */
    public static function status(MadrasaClass|StudentSection|Subject $record): string
    {
        return match (true) {
            $record->archived_at !== null => 'archived',
            $record->is_active => 'active',
            default => 'inactive',
        };
    }

    /**
     * Records that are not in the archive, or only those of one status.
     *
     * @template TModel of MadrasaClass|StudentSection|Subject
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function withStatus(Builder $query, string $status): Builder
    {
        $table = $query->getModel()->getTable();

        return match ($status) {
            'active' => $query->where("{$table}.is_active", true),
            'inactive' => $query->where("{$table}.is_active", false)->whereNull("{$table}.archived_at"),
            'archived' => $query->whereNotNull("{$table}.archived_at"),
            default => $query->whereNull("{$table}.archived_at"),
        };
    }

    /** @return Collection<int, array<string, mixed>> The latest changes to one record. */
    public static function activitiesOf(string $type, int $id, int $limit = 15): Collection
    {
        return AcademicActivity::query()->where('subject_type', $type)->where('subject_id', $id)
            ->with('user:id,name')->latest('id')->limit($limit)->get()
            ->map(self::activity(...));
    }

    /** @return array<string, mixed> */
    public static function activity(AcademicActivity $activity): array
    {
        return [
            'id' => $activity->id,
            'action' => $activity->action,
            'type' => $activity->subject_type,
            'title' => $activity->title,
            'by' => $activity->user?->name,
            'at' => $activity->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function placement(StudentPlacement $placement): array
    {
        $place = fn (?AcademicSession $session, ?MadrasaClass $class, ?StudentSection $section): ?array => $session === null && $class === null ? null : [
            'session' => $session?->name, 'class' => $class?->name, 'section' => $section?->name,
        ];

        return [
            'id' => $placement->id,
            'kind' => $placement->kind,
            'student_id' => $placement->student_id,
            'student' => $placement->student?->name,
            'number' => $placement->student?->roll_number,
            'from' => $place($placement->fromSession, $placement->fromClass, $placement->fromSection),
            'to' => $place($placement->toSession, $placement->toClass, $placement->toSection),
            'on' => $placement->effective_on->toDateString(),
            'reason' => $placement->reason,
            'by' => $placement->creator?->name,
        ];
    }

    /** What a list of placements needs to be shown without more queries. */
    public const PLACEMENT_WITH = [
        'student:id,name,roll_number,deleted_at', 'fromSession:id,name', 'toSession:id,name',
        'fromClass:id,name', 'toClass:id,name', 'fromSection:id,name', 'toSection:id,name', 'creator:id,name',
    ];

    /** @return array<string, mixed> */
    public static function assignment(TeacherAssignment $assignment): array
    {
        return [
            'id' => $assignment->id,
            'teacher' => $assignment->teacher?->name,
            'role' => $assignment->role,
            'class_id' => $assignment->class_id,
            'class' => $assignment->class?->name,
            'section' => $assignment->section?->name,
            'subject' => $assignment->subject?->name,
            'from' => $assignment->started_on?->toDateString(),
            'until' => $assignment->ended_on?->toDateString(),
        ];
    }
}
