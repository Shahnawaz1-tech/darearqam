<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\User;
use App\Services\Attendance\AttendanceReports;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\MarkingRules;
use App\Services\Syllabus\TeachingCalendar;
use App\Support\MoneyList;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The reports as a page, a spreadsheet and a printed sheet, all from the same rows. */
class ReportController extends Controller
{
    use AttendancePages;

    private const PAGE = 50;

    public function __construct(private readonly AttendanceReports $reports, private readonly AttendanceSettings $settings, private readonly MarkingRules $rules) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        [$report, $filters, $data, $offered] = $this->data($request, $user);
        $page = max(1, (int) $this->number($request, 'page'));

        return Inertia::render('attendance/reports', [
            'report' => $report,
            'reports' => $offered,
            'columns' => $data['columns'],
            'rows' => new LengthAwarePaginator(array_slice($data['rows'], ($page - 1) * self::PAGE, self::PAGE), count($data['rows']), self::PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'left' => $data['left'],
            'filters' => $filters,
            'sessions' => $this->settings->options(),
            'choices' => $this->choices($user),
            'base' => $this->base($request),
        ]);
    }

    public function export(Request $request): HttpResponse
    {
        [$report, $filters, $data] = $this->data($request, $this->user($request));
        // A file that lacks rows without saying so would be worse than none.
        abort_if($data['left'] > 0, 422, __('This list is too long for one file. Choose a shorter period or one class.'));

        return MoneyList::csv("attendance-{$report}-{$filters['from']}-to-{$filters['to']}.csv", array_column($data['columns'], 'label'), $data['rows']);
    }

    public function print(Request $request): HttpResponse
    {
        [$report, $filters, $data] = $this->data($request, $this->user($request));

        return $this->reports->print($report, $data, $this->subtitle($report, $filters));
    }

    /** @return array{0: string, 1: array<string, string>, 2: array{columns: list<array{label: string, type: string}>, rows: list<list<string|int|float|null>>, left: int}, 3: array<string, list<string>>} */
    private function data(Request $request, User $user): array
    {
        $offered = $this->reports->offered($user, $this->rules->isOffice($user));
        $report = $this->text($request, 'report', 20);
        $report = in_array($report, array_merge(...array_values($offered)), true) ? $report : 'monthly';
        $filters = $this->filters($request, 30);

        return [$report, $filters, $this->reports->make($report, $user, $filters), $offered];
    }

    /** @param array<string, string> $filters */
    private function subtitle(string $report, array $filters): string
    {
        $day = fn (string $date): string => TeachingCalendar::day($date)->format('d-m-Y');
        $from = match ($report) {
            'daily' => $filters['to'],
            'weekly' => TeachingCalendar::day($filters['to'])->subDays(6)->toDateString(),
            default => $filters['from'],
        };

        return implode(' · ', array_filter([
            $filters['year'] === '' ? null : AcademicSession::query()->whereKey((int) $filters['year'])->value('name'),
            $filters['class'] === '' ? null : MadrasaClass::query()->whereKey((int) $filters['class'])->value('name'),
            $filters['section'] === '' ? null : StudentSection::query()->whereKey((int) $filters['section'])->value('name'),
            $filters['session'] === 'all' ? null : $this->settings->name($filters['session']),
            $from === $filters['to'] ? $day($from) : $day($from).' – '.$day($filters['to']),
        ]));
    }
}
