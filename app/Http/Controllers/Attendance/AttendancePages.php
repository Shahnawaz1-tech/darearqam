<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\User;
use App\Services\Academics\AcademicOptions;
use App\Services\Attendance\AttendanceQuery;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\SessionClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * What the attendance pages share. The office and the teachers open the same
 * pages under their own address; StudentAccess decides whom each one sees.
 */
trait AttendancePages
{
    use ActsInMadrasa;

    private function base(Request $request): string
    {
        return $request->routeIs('teacher.*') ? '/teacher/attendance' : '/admin/attendance';
    }

    private function day(Request $request, string $key): ?string
    {
        $value = $this->text($request, $key, 10);

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? $value : null;
    }

    /** The session asked for, or the one that runs now. With $all also "all" and sessions of old records. */
    private function attendanceSession(Request $request, bool $all = false): string
    {
        $asked = $this->text($request, 'session', 20);
        $settings = app(AttendanceSettings::class);
        $known = $all ? ['all', ...array_keys($settings->names())] : $settings->keys();

        return in_array($asked, $known, true) ? $asked : ($all ? 'all' : (app(SessionClock::class)->current()['key'] ?? AttendanceSettings::LEGACY));
    }

    /**
     * @return array{year: string, department: string, branch: string, class: string, section: string, session: string, status: string, teacher: string, staff: string, student: string, search: string, from: string, to: string}
     */
    private function filters(Request $request, int $days): array
    {
        $today = app(SessionClock::class)->today();
        $to = min($this->day($request, 'to') ?? $today, $today);
        $from = $this->day($request, 'from') ?? CarbonImmutable::parse($to)->subDays($days - 1)->toDateString();
        $isAdmin = $this->user($request)->isMadrasaAdmin();

        return [
            'year' => $this->number($request, 'year'),
            'department' => $this->number($request, 'department'),
            // Everybody else stays in the own branch anyway.
            'branch' => $isAdmin ? $this->number($request, 'branch') : '',
            'class' => $this->number($request, 'class'),
            'section' => $this->number($request, 'section'),
            'session' => $this->attendanceSession($request, all: true),
            // Only lists of single records follow it. A percentage of one status would say nothing.
            'status' => in_array($status = $this->text($request, 'status', 12), AttendanceSettings::STATUSES, true) ? $status : '',
            'teacher' => $this->number($request, 'teacher'),
            'staff' => $this->number($request, 'staff'),
            'student' => $this->number($request, 'student'),
            'search' => $this->text($request, 'search'),
            // A year at most, so that a list stays readable and quick.
            'from' => max(min($from, $to), CarbonImmutable::parse($to)->subDays(366)->toDateString()),
            'to' => $to,
        ];
    }

    /** @return array<string, mixed> What the filters offer. Only what the person may see. */
    private function choices(User $user): array
    {
        $options = app(AcademicOptions::class);

        return [
            'sessions' => $options->sessions(),
            'departments' => $options->departments(),
            'branches' => $user->isMadrasaAdmin() ? $options->branches($user) : [],
            'classes' => $classes = $options->classes($user),
            'teachers' => $this->named(AttendanceQuery::assignments()->whereIn('class_id', array_column($classes, 'id'))->pluck('teacher_id')->unique()->all()),
            'staff' => app(AttendanceQuery::class)->seesStaff($user) ? $this->named(app(AttendanceQuery::class)->staff($user, AttendanceQuery::NO_FILTERS)->pluck('users.id')->all()) : [],
        ];
    }

    /**
     * @param  array<int, int>  $ids
     * @return list<array{id: int, name: string}>
     */
    private function named(array $ids): array
    {
        return array_values(User::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $person): array => ['id' => $person->id, 'name' => $person->name])->all());
    }
}
