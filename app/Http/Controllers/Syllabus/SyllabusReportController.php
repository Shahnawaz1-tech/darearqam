<?php

namespace App\Http\Controllers\Syllabus;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Finance\FeePrinter;
use App\Services\Syllabus\Board;
use App\Services\Syllabus\Coverage;
use App\Services\Syllabus\SyllabusReports;
use App\Services\Syllabus\TeachingCalendar;
use App\Services\Syllabus\TeachingRights;
use App\Services\Syllabus\Track;
use App\Services\Syllabus\Tracks;
use App\Support\MoneyList;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The reports as a page, a spreadsheet and a printed sheet, all from the same rows. */
class SyllabusReportController extends Controller
{
    use MiqdarPages;

    private const PAGE = 50;

    private const PRINT_ROWS = 1000;

    public function __construct(private readonly SyllabusReports $reports, private readonly Coverage $coverage) {}

    public function index(Request $request): Response
    {
        $user = $this->mayRead($request);
        [$report, $filters, $data, $all] = $this->data($request, $user);
        $page = max(1, (int) $this->number($request, 'page'));

        return Inertia::render('miqdar/reports', [
            'report' => $report,
            'reports' => SyllabusReports::REPORTS,
            'hasPeriod' => in_array($report, SyllabusReports::PERIOD, true),
            'columns' => $data['columns'],
            'rows' => new LengthAwarePaginator(array_slice($data['rows'], ($page - 1) * self::PAGE, self::PAGE), count($data['rows']), self::PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'filters' => $filters,
            'choices' => $this->choices($user, $all),
            'base' => $this->base($request),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$report, , $data] = $this->data($request, $this->mayRead($request));

        return MoneyList::csv("miqdar-{$report}-{$this->today()->toDateString()}.csv", array_column($data['columns'], 'label'), $data['rows']);
    }

    public function print(Request $request, FeePrinter $printer): HttpResponse
    {
        [$report, $filters, $data, $all] = $this->data($request, $this->mayRead($request));
        $types = array_column($data['columns'], 'type');

        return $printer->page('documents.money-table', [
            'title' => SyllabusReports::title($report),
            'subtitle' => $this->subtitle($report, $filters, $all),
            'left' => max(0, count($data['rows']) - self::PRINT_ROWS),
            'tables' => [[
                'headings' => array_column($data['columns'], 'label'),
                'rows' => array_map(fn (array $row): array => array_map($this->printed(...), $row, $types), array_slice($data['rows'], 0, self::PRINT_ROWS)),
                'amounts' => [],
            ]],
        ]);
    }

    /** A cell on paper. Days and "42–44" keep their order in Urdu and stay on one line. */
    private function printed(string|int|float|null $cell, string $type): string|int|float|null
    {
        $whole = fn (string $text): string => "\u{2066}{$text}\u{2069}";

        return match (true) {
            $cell === null || $cell === '' => $cell,
            $type === 'percent' => $whole("{$cell}%"),
            $type === 'date' => $whole(str_replace('-', "\u{2011}", TeachingCalendar::day((string) $cell)->format('d-m-Y'))),
            $type === 'text' => preg_replace_callback('/\d+–\d+/u', fn (array $range): string => $whole($range[0]), (string) $cell),
            default => $cell,
        };
    }

    /** @return array{0: string, 1: array<string, string>, 2: array{columns: list<array{label: string, type: string}>, rows: list<list<string|int|float|null>>}, 3: Collection<string, Track>} */
    private function data(Request $request, User $user): array
    {
        $report = $this->text($request, 'report', 20);
        $report = in_array($report, SyllabusReports::REPORTS, true) ? $report : 'completion';
        $filters = $this->filters($request, $report === 'monthly' ? 90 : 30);
        $tracks = app(Tracks::class);
        // The records of a period also cover classes that have since ended a syllabus.
        $all = $tracks->for($user, ['session' => $filters['session'], 'ended' => in_array($report, ['daily', 'weekly'], true)]);
        $board = Board::make($tracks->narrow($all, $filters), $this->coverage, app(TeachingRights::class), TeachingCalendar::day($filters['to']), $filters['status']);

        return [$report, $filters, $this->reports->make($report, $board, TeachingCalendar::day($filters['from']), TeachingCalendar::day($filters['to'])), $all];
    }

    /**
     * @param  array<string, string>  $filters
     * @param  Collection<string, Track>  $all
     */
    private function subtitle(string $report, array $filters, Collection $all): string
    {
        $first = fn (string $key, \Closure $id, \Closure $name): ?string => $filters[$key] === '' ? null
            : (($track = $all->first(fn (Track $track): bool => (string) $id($track) === $filters[$key])) === null ? null : $name($track));

        return implode(' · ', array_filter([
            $first('session', fn (Track $track): int => $track->assignment->academic_session_id, fn (Track $track): string => $track->assignment->session->name),
            $first('class', fn (Track $track): int => $track->assignment->class_id, fn (Track $track): string => $track->className()),
            $first('section', fn (Track $track): ?int => $track->section?->id, fn (Track $track): ?string => $track->section?->name),
            $first('subject', fn (Track $track): int => $track->assignment->subject_id, fn (Track $track): string => $track->assignment->subject->name),
            in_array($report, SyllabusReports::PERIOD, true)
                ? TeachingCalendar::day($filters['from'])->format('d-m-Y').' – '.TeachingCalendar::day($filters['to'])->format('d-m-Y')
                : TeachingCalendar::day($filters['to'])->format('d-m-Y'),
        ]));
    }
}
