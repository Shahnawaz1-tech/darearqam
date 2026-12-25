<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Services\Attendance\AttendanceFigures;
use App\Services\Attendance\AttendanceQuery;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\MarkingRules;
use App\Services\Attendance\SessionClock;
use App\Support\StudentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The attendance of the day at a glance, always counted from the records. */
class DashboardController extends Controller
{
    use AttendancePages;

    public function __construct(
        private readonly AttendanceFigures $figures,
        private readonly AttendanceQuery $query,
        private readonly AttendanceSettings $settings,
        private readonly SessionClock $clock,
        private readonly MarkingRules $rules,
        private readonly StudentAccess $access,
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $this->user($request);
        $filters = $this->filters($request, 30);
        $day = [...$filters, 'from' => $filters['to']];
        $month = [...$filters, 'from' => substr($filters['to'], 0, 7).'-01'];
        $isOffice = $this->rules->isOffice($user);

        return Inertia::render('attendance/dashboard', [
            'day' => fn (): array => $this->figures->day($user, $day),
            'staffDay' => fn (): ?array => $this->query->seesStaff($user) ? $this->figures->staffDay($user, $day) : null,
            'monthRate' => fn (): ?float => $this->figures->rate($user, $month),
            'periodRate' => fn (): ?float => $this->figures->rate($user, $filters),
            'registers' => fn (): array => $this->figures->registers($user, $day),
            'trend' => fn (): array => $this->figures->trend($user, $filters),
            'months' => fn (): array => $this->figures->trend($user, [...$filters, 'from' => CarbonImmutable::parse($month['from'])->subMonths(5)->toDateString()], 'month'),
            'attention' => fn (): array => $this->figures->attention($user, $filters),
            'recent' => fn (): array => $this->figures->recent($user, $day),
            'waiting' => fn (): array => $this->figures->waiting($user, $isOffice),
            'dayOff' => $this->clock->dayOff($filters['to'], $this->access->branchLimit($user)),
            'today' => $this->clock->today(),
            'now' => $this->clock->now()->toIso8601String(),
            'sessions' => $this->settings->options(),
            'filters' => $filters,
            'choices' => fn (): array => $this->choices($user),
            'isOffice' => $isOffice,
            'base' => $this->base($request),
        ]);
    }
}
