<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\AttendanceSubmission;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AttendanceService;
use App\Support\StudentAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Handing in a register, and which registers of a day are still missing.
 *
 * @phpstan-type Place array{class_id: int, class: string, section_id: int|null, section: string|null, students: int, marked: int, state: string, by: string|null, at: string|null, is_late: bool}
 */
class Submissions
{
    public function __construct(
        private readonly AttendanceSettings $settings,
        private readonly SessionClock $clock,
        private readonly AttendanceService $attendance,
        private readonly StudentAccess $access,
    ) {}

    /** Students nobody marked become absent only if the madrasa chose that and the person agreed just now. */
    public function submit(Tenant $tenant, User $user, MadrasaClass $class, ?int $sectionId, string $date, string $session, bool $confirmed): AttendanceSubmission
    {
        return DB::transaction(function () use ($tenant, $user, $class, $sectionId, $date, $session, $confirmed): AttendanceSubmission {
            $students = $this->access->scopeStudents($user)->where('students.status', 'active')->where('students.class_id', $class->id)
                ->when($sectionId !== null, fn ($query) => $query->where('students.section_id', $sectionId))
                ->get(['students.id', 'students.class_id', 'students.section_id']);
            if ($students->isEmpty()) {
                throw ValidationException::withMessages(['class_id' => __('There are no active students here.')]);
            }
            $marked = Days::between(Attendance::query(), 'date', $date, $date)->where('session', $session)
                ->whereIn('student_id', $students->modelKeys())->distinct()->pluck('student_id');
            $open = $students->reject(fn (Student $student): bool => $marked->contains($student->id));
            $rule = $this->settings->all()['unmarked'];

            if ($open->isNotEmpty() && $rule === 'block') {
                throw ValidationException::withMessages(['submit' => __(':count students are not marked yet. Mark everyone before handing in the register.', ['count' => $open->count()])]);
            }
            if ($open->isNotEmpty() && $rule === 'absent') {
                if (! $confirmed) {
                    throw ValidationException::withMessages(['submit' => __(':count students are not marked. Confirm that they are absent.', ['count' => $open->count()])]);
                }
                $this->attendance->saveStudentAttendance($tenant, $date, $session, array_values($open->map(fn (Student $student): array => [
                    'student_id' => $student->id, 'class_id' => $class->id, 'section_id' => $student->section_id, 'status' => 'absent',
                ])->all()), $user->id, ['source' => 'submission', 'reason' => (string) __('Not marked when the register was handed in')]);
                $marked = $students->toBase()->pluck('id');
            }

            $submission = Days::between(AttendanceSubmission::query(), 'date', $date, $date)->where('class_id', $class->id)
                ->where('section_key', $sectionId ?? 0)->where('session', $session)->lockForUpdate()->first();
            $counts = ['students' => $students->count(), 'marked' => $marked->count()];
            if ($submission !== null) {
                // Who handed it in, and when, stays. Later changes are in the history.
                $submission->update($counts);

                return $submission;
            }

            return AttendanceSubmission::query()->create([
                ...$counts, 'class_id' => $class->id, 'section_key' => $sectionId ?? 0, 'date' => $date, 'session' => $session,
                'is_late' => $this->clock->isOverdue($date, $session), 'submitted_by' => $user->id, 'submitted_at' => now(),
            ]);
        });
    }

    /**
     * Every class, or each of its sections, with the state of its register.
     *
     * @param  Collection<int, MadrasaClass>  $classes
     * @param  int|null  $branchId  Only students of this branch.
     * @return list<Place>
     */
    public function board(Collection $classes, string $date, string $session, ?int $sectionId = null, ?int $branchId = null): array
    {
        $classes = $classes->filter(fn (MadrasaClass $class): bool => $this->takesPart($class->id, $session))->keyBy('id');
        $rows = Student::query()->where('students.status', 'active')->whereIn('students.class_id', $classes->keys())
            ->when($sectionId !== null, fn ($query) => $query->where('students.section_id', $sectionId))
            ->when($branchId !== null, fn ($query) => $query->where('students.branch_id', $branchId))
            ->leftJoin('student_sections', 'student_sections.id', '=', 'students.section_id')
            ->leftJoin('attendances', function ($join) use ($date, $session): void {
                $join->on('attendances.student_id', '=', 'students.id')->where('attendances.session', $session);
                Days::between($join, 'attendances.date', $date, $date);
            })
            ->toBase()->selectRaw('students.class_id, students.section_id, student_sections.name as section, COUNT(DISTINCT students.id) as students, COUNT(DISTINCT attendances.student_id) as marked')
            ->groupBy('students.class_id', 'students.section_id', 'student_sections.name')->orderBy('student_sections.name')->get();
        $submitted = Days::between(AttendanceSubmission::query(), 'date', $date, $date)->where('session', $session)
            ->whereIn('class_id', $classes->keys())->with('submitter:id,name')->get()
            ->keyBy(fn (AttendanceSubmission $submission): string => $submission->class_id.':'.$submission->section_key);

        $places = [];
        foreach ($classes as $class) {
            foreach ($rows->where('class_id', $class->id) as $row) {
                $submission = $submitted->get($class->id.':0') ?? $submitted->get($class->id.':'.(int) $row->section_id);
                $places[] = [
                    'class_id' => $class->id, 'class' => $class->name,
                    'section_id' => $row->section_id === null ? null : (int) $row->section_id, 'section' => $row->section,
                    'students' => (int) $row->students, 'marked' => (int) $row->marked,
                    'state' => match (true) {
                        $submission !== null => 'submitted',
                        (int) $row->marked === 0 => 'none',
                        (int) $row->marked < (int) $row->students => 'partial',
                        default => 'marked',
                    },
                    'by' => $submission?->submitter?->name, 'at' => $submission?->submitted_at->toIso8601String(), 'is_late' => (bool) $submission?->is_late,
                ];
            }
        }

        return $places;
    }

    private function takesPart(int $classId, string $session): bool
    {
        $own = $this->settings->session($session)['class_ids'] ?? [];

        return $own === [] || in_array($classId, $own, true);
    }
}
