<?php

namespace App\Services;

use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentSection;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class StudentPlacementCapacity
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * A place in the class. When no section is chosen the first one with room is
     * taken, in the order of the sections: A, and B once A is full. The class and
     * its sections stay locked until the caller's transaction ends, so two people
     * who save at the same moment never get the same last seat.
     *
     * @return int|null The section, or null for a class without sections.
     */
    public function takePlace(int $classId, ?int $sectionId, ?int $branchId, ?int $excludeStudentId = null, bool $override = false): ?int
    {
        if ($sectionId !== null) {
            $this->ensureAvailable($classId, $sectionId, $excludeStudentId, $override);

            return $sectionId;
        }

        $this->ensureAvailable($classId, null, $excludeStudentId, $override);
        $sections = StudentSection::query()->where('class_id', $classId)->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->orderBy('sort_order')->orderBy('name')->orderBy('id')->lockForUpdate()->get();
        if ($sections->isEmpty()) {
            return null;
        }

        $taken = $this->seated($classId, $excludeStudentId)->countBy();
        $free = $sections->first(fn (StudentSection $section): bool => $section->capacity === null || (int) $taken->get($section->id, 0) < $section->capacity);
        if ($free === null && ! $override) {
            throw ValidationException::withMessages([
                'section_id' => __('Every section of this class is full. Add a section, or raise the capacity of one.'),
            ]);
        }

        // Over the limit on purpose: where the fewest are.
        return ($free ?? $sections->sortBy(fn (StudentSection $section): int => (int) $taken->get($section->id, 0) - (int) $section->capacity)->first())->id;
    }

    public function ensureAvailable(
        int $classId,
        ?int $sectionId = null,
        ?int $excludeStudentId = null,
        bool $override = false,
    ): void {
        $this->queue();
        $class = MadrasaClass::query()->whereKey($classId)->lockForUpdate()->firstOrFail();

        if ($override) {
            return;
        }

        if ($class->capacity !== null && $this->seated($classId, $excludeStudentId)->count() >= $class->capacity) {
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
        $this->queue();
        $section = StudentSection::query()
            ->where('class_id', $classId)
            ->whereKey($sectionId)
            ->lockForUpdate()
            ->firstOrFail();

        if ($override) {
            return;
        }

        if ($section->capacity !== null && $this->seated($classId, $excludeStudentId)->filter(fn (int $id): bool => $id === $sectionId)->count() >= $section->capacity) {
            throw ValidationException::withMessages([
                'section_id' => __('The selected section has reached its student capacity.'),
            ]);
        }
    }

    /**
     * One at a time in a madrasa, before a class or a student is locked. The
     * number of the admission waits here too; two people who each hold a class
     * and then wait for this would stop each other.
     */
    public function queue(): void
    {
        Tenant::query()->whereKey($this->context->current()?->getKey())->lockForUpdate()->first();
    }

    /**
     * The section of every student who has a place in the class, 0 without one.
     * Read with a lock: MySQL otherwise shows the class as it was when the
     * transaction began, without whoever was saved while this one waited.
     *
     * @return Collection<int, int>
     */
    private function seated(int $classId, ?int $excludeStudentId): Collection
    {
        return Student::query()->where('class_id', $classId)->where('status', 'active')
            ->when($excludeStudentId !== null, fn (Builder $query) => $query->whereKeyNot($excludeStudentId))
            ->lockForUpdate()->pluck('section_id')->map(fn (?int $id): int => (int) $id);
    }
}
