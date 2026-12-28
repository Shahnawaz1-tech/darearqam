<?php

namespace App\Services\Attendance;

use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TeacherScope;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who has to take the attendance of a class or a section: its section teacher,
 * or else the class teacher, or else the assistant, or else everybody who was
 * given this class. Someone who left or is suspended is passed over.
 */
class ResponsibleTeachers
{
    public function __construct(private readonly TeacherScope $scope) {}

    /**
     * @param  list<array{class_id: int, section_id: int|null}>  $places
     * @return array<string, Collection<int, User>> "class:section" => teachers. The section is 0 without one.
     */
    public function of(Tenant $tenant, array $places): array
    {
        $classIds = array_values(array_unique(array_column($places, 'class_id')));
        $classes = MadrasaClass::query()->whereKey($classIds)->pluck('class_teacher_id', 'id');
        $sections = StudentSection::query()->whereIn('class_id', $classIds)->get(['id', 'teacher_id', 'assistant_teacher_id'])->keyBy('id');
        $others = AttendanceQuery::assignments()->whereIn('class_id', $classIds)->groupBy('class_id');
        $ids = collect([...$classes->all(), ...$sections->pluck('teacher_id')->all(), ...$sections->pluck('assistant_teacher_id')->all(), ...$others->flatten(1)->pluck('teacher_id')->all()])
            ->filter()->unique();
        $people = $tenant->users()->whereKey($ids->all())->where('users.is_active', true)->wherePivotNull('suspended_at')->get()->keyBy('id');

        $teachers = [];
        foreach ($places as $place) {
            $section = $place['section_id'] === null ? null : $sections->get($place['section_id']);
            $first = null;
            foreach ([$section?->teacher_id, $classes->get($place['class_id']), $section?->assistant_teacher_id] as $id) {
                $person = $id === null ? null : $people->get((int) $id);
                // Asking somebody who cannot open the class would lead nowhere.
                $first ??= $person !== null && $this->mayMark($person, $place) ? $person : null;
            }
            $teachers[$place['class_id'].':'.(int) $place['section_id']] = $first !== null ? new Collection([$first]) : new Collection(
                $others->get($place['class_id'], collect())->pluck('teacher_id')->unique()->map(fn (int $id): ?User => $people->get($id))->filter()
                    // Somebody with one section of the class is not asked for another one.
                    ->filter(fn (User $person): bool => $this->mayMark($person, $place))->values()->all(),
            );
        }

        return $teachers;
    }

    /** @param array{class_id: int, section_id: int|null} $place */
    private function mayMark(User $person, array $place): bool
    {
        return in_array($person->pivot->role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN], true)
            || $this->scope->covers($person, $place['class_id'], $place['section_id'], null);
    }

    /** @return Collection<int, User> */
    public function one(Tenant $tenant, int $classId, ?int $sectionId): Collection
    {
        return $this->of($tenant, [['class_id' => $classId, 'section_id' => $sectionId]])[$classId.':'.(int) $sectionId];
    }
}
