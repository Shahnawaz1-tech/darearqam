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

        if ($sectionId === null) {
            return;
        }

        $section = StudentSection::query()
            ->where('class_id', $class->id)
            ->whereKey($sectionId)
            ->lockForUpdate()
            ->firstOrFail();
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
