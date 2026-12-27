<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\MadrasaClass;
use App\Models\User;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Days;
use App\Services\Attendance\SessionClock;
use Illuminate\Support\Collection;

/** The open classes of a teacher and how far the registers of today are. */
class TeacherClasses
{
    public function __construct(
        private readonly ClassAccess $classes,
        private readonly StudentAccess $students,
        private readonly AttendanceSettings $settings,
        private readonly SessionClock $clock,
    ) {}

    /**
     * @param  int|null  $only  One class instead of all.
     * @return Collection<int, array{id: int, name: string, studentCount: int, today: list<array{key: string, name: string, marked: int}>}>
     */
    public function today(User $user, ?int $only = null): Collection
    {
        $classes = $this->classes->query($user)->active()
            ->when($only !== null, fn ($query) => $query->whereKey($only))
            ->orderBy('name')->get(['id', 'name']);
        $students = $this->students->scopeStudents($user)->where('students.status', 'active')->whereIn('students.class_id', $classes->modelKeys());
        $sizes = (clone $students)->toBase()->groupBy('students.class_id')->selectRaw('students.class_id, COUNT(*) as total')->pluck('total', 'class_id');
        $today = $this->clock->today();
        $marked = Days::between(Attendance::query(), 'attendances.date', $today, $today)
            ->join('students', 'students.id', '=', 'attendances.student_id')
            ->whereIn('attendances.student_id', (clone $students)->select('students.id'))
            ->toBase()->get(['students.class_id', 'attendances.student_id', 'attendances.session'])->groupBy('class_id');
        $sessions = $this->settings->options();

        return $classes->toBase()->map(fn (MadrasaClass $class): array => [
            'id' => $class->id,
            'name' => $class->name,
            'studentCount' => (int) $sizes->get($class->id, 0),
            // A record for the whole day counts in each register.
            'today' => array_values(array_map(fn (array $session): array => [
                'key' => $session['key'], 'name' => $session['name'],
                'marked' => $marked->get($class->id, collect())->whereIn('session', [$session['key'], AttendanceSettings::LEGACY])->unique('student_id')->count(),
            ], array_filter($sessions, fn (array $session): bool => $session['class_ids'] === [] || in_array($class->id, $session['class_ids'], true)))),
        ])->values();
    }
}
