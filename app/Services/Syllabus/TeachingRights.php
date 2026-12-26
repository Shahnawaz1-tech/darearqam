<?php

namespace App\Services\Syllabus;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\TeacherAssignments;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Who teaches a track, from the timetable, the subject, the section and the
 * class. The same answer decides who may record it and whose name is shown.
 */
class TeachingRights
{
    public function __construct(private readonly TeacherAssignments $people, private readonly TenantContext $context) {}

    /**
     * The teachers who may record each track, the likeliest first. Where nobody
     * is named for the subject it is the section or class teacher, else anyone
     * who may open the class.
     *
     * @param  Collection<string, Track>  $tracks
     * @return array<string, list<int>>
     */
    public function teachers(Collection $tracks): array
    {
        if ($tracks->isEmpty()) {
            return [];
        }
        $int = fn ($id): int => (int) $id;
        $tenantId = $this->context->current()?->getKey();
        $classIds = $tracks->map(fn (Track $track): int => $track->assignment->class_id)->unique()->values();
        $subjectIds = $tracks->map(fn (Track $track): int => $track->assignment->subject_id)->unique()->values();

        $members = $this->people->members()->get(['users.id', 'tenant_user.branch_id'])
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => $row->branch_id === null ? null : (int) $row->branch_id])->all();
        $slots = DB::table('timetable_slots')->where('tenant_id', $tenantId)->whereIn('class_id', $classIds)->whereNotNull('teacher_id')
            ->get(['class_id', 'section_id', 'subject_id', 'teacher_id'])->groupBy('class_id');
        $rights = DB::table('teacher_class')->where('tenant_id', $tenantId)->whereIn('class_id', $classIds)->get(['class_id', 'user_id'])->groupBy('class_id');
        $shared = DB::table('teacher_subject')->where('tenant_id', $tenantId)->whereIn('subject_id', $subjectIds)->get(['subject_id', 'teacher_id'])->groupBy('subject_id');

        return $tracks->map(function (Track $track) use ($int, $members, $slots, $rights, $shared): array {
            $assignment = $track->assignment;
            $classSlots = $slots->get($assignment->class_id, collect());
            $mayOpen = $rights->get($assignment->class_id, collect())->pluck('user_id')->merge($classSlots->pluck('teacher_id'))
                ->push($assignment->class->class_teacher_id, $assignment->subject->teacher_id)->filter()->map($int);

            $named = $classSlots
                ->filter(fn (stdClass $slot): bool => (int) $slot->subject_id === $assignment->subject_id
                    && ($track->section === null || $slot->section_id === null || (int) $slot->section_id === $track->section->id))
                ->pluck('teacher_id')->map($int)
                ->push((int) $assignment->subject->teacher_id)
                ->merge($shared->get($assignment->subject_id, collect())->pluck('teacher_id')->map($int)->intersect($mayOpen))
                ->filter();
            $clean = fn (Collection $ids): array => array_values($ids->unique()
                ->filter(fn (int $id): bool => array_key_exists($id, $members) && ($members[$id] === null || $track->branchId() === null || $members[$id] === $track->branchId()))->all());

            $named = $clean($named);
            $leads = $named === [] ? $clean(collect($this->leads($track))) : [];

            return $named !== [] ? $named : ($leads !== [] ? $leads : $clean($mayOpen));
        })->all();
    }

    /**
     * The section and class teacher read every subject of their class.
     *
     * @return list<int>
     */
    public function leads(Track $track): array
    {
        $sections = $track->section === null
            ? $track->assignment->class->sections->flatMap(fn ($section): array => [$section->teacher_id, $section->assistant_teacher_id])
            : collect([$track->section->teacher_id, $track->section->assistant_teacher_id]);

        return array_values($sections->push($track->assignment->class->class_teacher_id)->filter()->map(fn ($id): int => (int) $id)->unique()->all());
    }

    /** The role in the open madrasa. */
    public function role(User $user): ?string
    {
        $tenantId = $this->context->current()?->getKey();

        return $tenantId === null ? null : PlatformDatabase::table('tenant_user')
            ->where('tenant_id', $tenantId)->where('user_id', $user->id)->whereNull('suspended_at')->value('role');
    }

    public function isTeacher(User $user): bool
    {
        return in_array($this->role($user), [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true);
    }
}
