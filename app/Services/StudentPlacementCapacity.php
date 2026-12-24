<?php

namespace App\Services;

use App\Models\MadrasaClass;
use App\Models\StudentSection;
use Illuminate\Validation\ValidationException;

class StudentPlacementCapacity
{
    public function ensureAvailable(
        int $classId,
        ?int $sectionId = null,
        ?int $excludeStudentId = null,
        bool $override = false,
    ): void {
        $class = MadrasaClass::query()->whereKey($classId)->lockForUpdate()->firstOrFail();

        if ($override) {
            return;
        }

        $classCount = $class->students()
            ->where('status', 'active')
            ->when($excludeStudentId !== null, fn ($query) => $query->whereKeyNot($excludeStudentId))
            ->count();

        if ($class->capacity !== null && $classCount >= $class->capacity) {
            throw ValidationException::withMessages([
                'class_id' => __('The selected class has reached its student capacity.'),
            ]);
        }

        if ($sectionId !== null) {
            $this->ensureSectionAvailable($classId, $sectionId, $excludeStudentId);
        }
    }

    /** For a student who stays in the class, so a full class does not stop them. */
    public function ensureSectionAvailable(int $classId, int $sectionId, ?int $excludeStudentId = null, bool $override = false): void
    {
        $section = StudentSection::query()
            ->where('class_id', $classId)
            ->whereKey($sectionId)
            ->lockForUpdate()
            ->firstOrFail();

        if ($override) {
            return;
        }

        $sectionCount = $section->students()
            ->where('status', 'active')
            ->when($excludeStudentId !== null, fn ($query) => $query->whereKeyNot($excludeStudentId))
            ->count();

        if ($section->capacity !== null && $sectionCount >= $section->capacity) {
            throw ValidationException::withMessages([
                'section_id' => __('The selected section has reached its student capacity.'),
            ]);
        }
    }
}
