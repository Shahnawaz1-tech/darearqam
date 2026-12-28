<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Services\Attendance\ClassReport;
use App\Services\Attendance\ParentReports;
use App\Services\Attendance\SessionClock;
use App\Support\ClassAccess;
use App\Support\PdfWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** One class over a week, a month, a year or any other time. */
class ClassReportController extends Controller
{
    use AsksForPeriod, AttendancePages;

    public function __construct(private readonly ClassReport $report, private readonly ParentReports $reports, private readonly ClassAccess $classes, private readonly SessionClock $clock) {}

    public function index(Request $request): Response
    {
        [$class, $section, $period] = $this->asked($request);
        $report = $class === null ? null : $this->make($request, $class, $section, $period);

        return Inertia::render('attendance/class-report', [
            'period' => [
                ...$period, 'before' => $this->reports->beside($period, -1),
                'after' => $period['to'] < $this->clock->today() ? $this->reports->beside($period, 1) : null,
            ],
            'today' => $this->clock->today(),
            'report' => $report,
            'share' => $report === null ? null : $this->report->shareText($report),
            'filters' => ['class' => (string) $class?->id, 'section' => (string) $section?->id],
            'choices' => $this->choices($this->user($request)),
            'base' => $this->base($request),
        ]);
    }

    public function pdf(Request $request): HttpResponse
    {
        [$class, $section, $period] = $this->asked($request);
        abort_if($class === null, 404);
        $report = $this->make($request, $class, $section, $period);
        abort_if($report['total']['marked'] === 0, 404, __('There is no attendance to report for this time.'));

        return PdfWriter::answer($this->report->file($report), "attendance {$class->name} ".($section->name ?? '')." {$period['from']} {$period['to']}");
    }

    /**
     * @param  array{kind: 'week'|'month'|'year'|'custom', from: string, to: string}  $period
     * @return array<string, mixed>
     */
    private function make(Request $request, MadrasaClass $class, ?StudentSection $section, array $period): array
    {
        return $this->report->make($class, $section, $this->classes->sectionLimits($this->user($request))[$class->id] ?? null, $period);
    }

    /** @return array{0: MadrasaClass|null, 1: StudentSection|null, 2: array{kind: 'week'|'month'|'year'|'custom', from: string, to: string}} */
    private function asked(Request $request): array
    {
        $user = $this->user($request);
        $classId = $this->number($request, 'class');
        $sectionId = $this->number($request, 'section');
        // Somebody else's class is not there for this person.
        $class = $classId === '' ? null : $this->classes->query($user)->whereKey((int) $classId)->firstOrFail();
        $section = $class === null || $sectionId === '' ? null : $this->classes->sections($class->id, $user)->whereKey((int) $sectionId)->firstOrFail();

        return [$class, $section, $this->period($request, $this->reports, 'month')];
    }
}
