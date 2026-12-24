<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\MadrasaClass;
use App\Models\User;
use App\Services\Academics\AcademicFigures;
use App\Services\Academics\AcademicOptions;
use App\Services\Academics\AcademicReports;
use App\Services\Academics\TeacherAssignments;
use App\Services\Finance\FeePrinter;
use App\Support\MoneyList;
use App\Support\StudentAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The academic dashboard, and the reports as a page, a spreadsheet and a printed sheet. */
class AcademicReportController extends Controller
{
    use ActsInMadrasa;

    private const PRINT_ROWS = 1000;

    public function __construct(
        private readonly AcademicReports $reports,
        private readonly AcademicOptions $options,
        private readonly StudentAccess $access,
    ) {}

    public function dashboard(Request $request, AcademicFigures $figures): Response
    {
        Gate::authorize('viewAny', MadrasaClass::class);
        $user = $this->user($request);
        $all = $this->filters($request, $user);
        $filters = ['academic_session_id' => $all['academic_session_id'], 'department_id' => $all['department_id'], 'branch_id' => $all['branch_id']];

        return Inertia::render('admin/academics', [
            'figures' => $figures->dashboard($user, $filters),
            'filters' => $filters,
            'academicSessions' => $this->options->sessions(),
            'departments' => $this->options->departments(),
            'branches' => $this->options->branches($user),
            'canManage' => Gate::allows('create', MadrasaClass::class),
        ]);
    }

    public function index(Request $request, TeacherAssignments $teachers): Response
    {
        Gate::authorize('viewAny', MadrasaClass::class);
        $user = $this->user($request);
        $filters = $this->filters($request, $user);
        $report = $this->report($request, $user);

        return Inertia::render('admin/academic-reports', [
            'report' => $report,
            'reports' => AcademicReports::for($user),
            'filters' => $filters,
            ...$this->reports->page($user, $report, $filters, $request),
            'classes' => $this->options->classes($user, archived: true),
            'academicSessions' => $this->options->sessions(),
            'departments' => $this->options->departments(),
            'branches' => $this->options->branches($user),
            'staffUsers' => $teachers->options($this->access->branchLimit($user)),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', MadrasaClass::class);
        $user = $this->user($request);
        $report = $this->report($request, $user);
        $data = $this->reports->all($user, $report, $this->filters($request, $user));

        return MoneyList::csv("academic-{$report}-{$this->today()->toDateString()}.csv", array_column($data['columns'], 'label'), $data['rows']);
    }

    public function print(Request $request, FeePrinter $printer): HttpResponse
    {
        Gate::authorize('viewAny', MadrasaClass::class);
        $user = $this->user($request);
        $report = $this->report($request, $user);
        $filters = $this->filters($request, $user);
        $data = $this->reports->first($user, $report, $filters, self::PRINT_ROWS);

        return $printer->page('documents.money-table', [
            'title' => AcademicReports::title($report),
            // The list of sessions is always the whole list.
            'subtitle' => $report === 'sessions' ? '' : $this->subtitle($filters, $user),
            'left' => $data['left'],
            'tables' => [['headings' => array_column($data['columns'], 'label'), 'rows' => $data['rows'], 'amounts' => []]],
        ]);
    }

    private function report(Request $request, User $user): string
    {
        $report = $this->text($request, 'report', 20);
        $allowed = AcademicReports::for($user);

        return in_array($report, $allowed, true) ? $report : 'classes';
    }

    /** @return array{academic_session_id: string, department_id: string, branch_id: string, class_id: string, section_id: string, teacher_id: string, search: string} */
    private function filters(Request $request, User $user): array
    {
        return [
            // The current session, unless all sessions were asked for.
            'academic_session_id' => $request->query->has('academic_session_id')
                ? $this->number($request, 'academic_session_id')
                : (string) $this->options->defaultSession()?->id,
            'department_id' => $this->number($request, 'department_id'),
            'branch_id' => $this->access->branchLimit($user) === null ? $this->number($request, 'branch_id') : '',
            'class_id' => $this->number($request, 'class_id'),
            'section_id' => $this->number($request, 'section_id'),
            'teacher_id' => $this->number($request, 'teacher_id'),
            'search' => $this->text($request, 'search'),
        ];
    }

    /** @param array<string, string> $filters */
    private function subtitle(array $filters, User $user): string
    {
        $named = fn (iterable $options, string $id): ?string => $id === '' ? null : (string) (collect($options)->firstWhere('id', (int) $id)['name'] ?? '');

        return implode(' · ', array_filter([
            $named($this->options->sessions(), $filters['academic_session_id']),
            $named($this->options->departments(), $filters['department_id']),
            $named($this->options->branches($user), $filters['branch_id']),
            $named($this->options->classes($user, archived: true), $filters['class_id']),
        ]));
    }
}
