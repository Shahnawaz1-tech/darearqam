<?php

namespace App\Services\Academics;

use App\Models\AcademicSession;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\TimetableSlot;
use Illuminate\Database\Eloquent\Builder;

/**
 * How far a session is prepared: what it already has, and in how many classes
 * something is still missing. Counted from the records at the moment of the
 * request.
 */
class SessionSetup
{
    public function __construct(private readonly SessionLifecycle $lifecycle, private readonly SessionCopier $copier) {}

    /**
     * @return array{classes: int, sections: int, subjects: int, students: int, without_teacher: int, without_subjects: int, without_timetable: int}
     */
    public function of(AcademicSession $session): array
    {
        $classes = $this->copier->classesOf($session)->active()->get(['id', 'class_teacher_id']);
        $ids = $classes->modelKeys();
        $taught = Subject::idsByClass($ids);
        $planned = TimetableSlot::query()->whereIn('class_id', $ids)->distinct()->count('class_id');

        return [
            'classes' => $classes->count(),
            'sections' => StudentSection::query()->where('is_active', true)->whereIn('class_id', $ids)->count(),
            'subjects' => $taught->flatten()->unique()->count(),
            'students' => $this->lifecycle->openPlaces($session)
                ->whereHas('student', fn (Builder $student) => $student->where('status', 'active'))->count(),
            'without_teacher' => $classes->whereNull('class_teacher_id')->count(),
            'without_subjects' => $classes->reject(fn ($class): bool => $taught->has($class->id))->count(),
            'without_timetable' => $classes->count() - $planned,
        ];
    }
}
