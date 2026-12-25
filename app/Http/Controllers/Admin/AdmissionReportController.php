<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdmissionStatus;
use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionAssessment;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionDocumentType;
use App\Models\Branch;
use App\Models\User;
use App\Services\Admissions\AdmissionFigures;
use App\Services\Admissions\AdmissionOptions;
use App\Services\Admissions\AdmissionPresenter;
use App\Support\MoneyList;
use App\Support\StudentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The admission dashboard, and the reports with their spreadsheet files. */
class AdmissionReportController extends Controller
{
    use ActsInMadrasa;

    /** Reports that list applications of these statuses. */
    private const LISTS = [
        'pending' => null,
        'approved' => [AdmissionStatus::Approved, AdmissionStatus::Enrolled],
        'rejected' => [AdmissionStatus::Rejected],
        'documents' => null,
    ];

    private const REPORTS = [...AdmissionFigures::GROUPS, 'conversion', 'pending', 'approved', 'rejected', 'documents', 'assessments'];

    /** @var array<int, int>|null */
    private ?array $required = null;

    public function __construct(private readonly AdmissionFigures $figures, private readonly StudentAccess $access, private readonly AdmissionOptions $options) {}

    public function dashboard(Request $request): Response
    {
        Gate::authorize('viewAny', AdmissionApplication::class);
        $user = $this->user($request);
        $filters = $this->filters($request);

        return Inertia::render('admin/admission-dashboard', [
            'figures' => fn (): array => $this->figures->dashboard($user, $filters),
            'filters' => $filters,
            'season' => fn (): ?array => $this->season(),
            'online' => fn (): ?array => $user->isMadrasaAdmin() ? $this->options->online($this->tenant()) : null,
            ...$this->choices($user),
        ]);
    }

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AdmissionApplication::class);
        $user = $this->user($request);
        $filters = $this->filters($request);
        $report = $this->report($request);
        $search = $this->text($request, 'search', 150);

        return Inertia::render('admin/admission-reports', [
            'report' => $report,
            'reports' => self::REPORTS,
            'filters' => [...$filters, 'search' => $search],
            'tally' => in_array($report, AdmissionFigures::GROUPS, true) ? $this->figures->tally($report, $this->figures->query($user, $filters)) : null,
            'funnel' => $report === 'conversion' ? $this->figures->funnel($this->figures->query($user, $filters)) : null,
            'applications' => array_key_exists($report, self::LISTS)
                ? $this->applications($user, $report, $filters, $search)->paginate(25)->withQueryString()
                    ->through(fn (AdmissionApplication $application): array => [...AdmissionPresenter::row($application), ...($report === 'documents' ? $this->papers($application) : [])])
                : null,
            'assessments' => $report === 'assessments'
                ? $this->figures->assessments($user, $filters, $search)->paginate(25)->withQueryString()->through(fn (AdmissionAssessment $test): array => $this->test($test))
                : null,
            ...$this->choices($user),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', AdmissionApplication::class);
        $user = $this->user($request);
        $filters = $this->filters($request);
        $report = $this->report($request);
        $search = $this->text($request, 'search', 150);
        $file = "admission-{$report}-{$this->today()->toDateString()}.csv";

        if (in_array($report, AdmissionFigures::GROUPS, true)) {
            $rows = array_map(fn (array $row): array => [
                $this->label($report, $row['label']), $row['received'], $row['waiting'], $row['approved'], $row['rejected'], $row['enrolled'], $row['rate'],
            ], $this->figures->tally($report, $this->figures->query($user, $filters)));

            return MoneyList::csv($file, [__('Group'), __('Received'), __('Undecided'), __('Accepted'), __('Refused'), __('Enrolled'), __('Enrolled %')], $rows);
        }
        if ($report === 'conversion') {
            $rows = array_map(fn (array $row): array => [$this->step($row['step']), $row['total'], $row['rate']], $this->figures->funnel($this->figures->query($user, $filters)));

            return MoneyList::csv($file, [__('Step'), __('Applications'), __('Share %')], $rows);
        }
        if ($report === 'assessments') {
            $query = $this->figures->assessments($user, $filters, $search);

            return MoneyList::csv($file, [__('Number'), __('Student'), __('Test'), __('Date'), __('Status'), __('Marks'), __('Out of'), __('Result')], (function () use ($query) {
                foreach ($query->lazy(500) as $test) {
                    $row = $this->test($test);
                    yield [
                        $row['number'], $row['student'], $row['name'], $row['date'], $this->meetingStatus($row['status']), $row['marks'], $row['total'],
                        $row['passed'] === null ? '' : ($row['passed'] ? __('Passed') : __('Not passed')),
                    ];
                }
            })());
        }

        $papers = $report === 'documents';
        $query = $this->applications($user, $report, $filters, $search);
        $headings = [__('Number'), __('Student'), __('Father’s name'), __('Phone'), __('Department'), __('Branch'), __('Status'), __('Received')];

        return MoneyList::csv($file, $papers ? [...$headings, __('Verified'), __('Waiting for a check'), __('Refused'), __('Missing')] : $headings, (function () use ($query, $papers) {
            foreach ($query->lazy(500) as $application) {
                $row = AdmissionPresenter::row($application);
                $line = [
                    $row['number'], $row['student'], $row['father'], $row['phone'], $row['department'], $row['branch'],
                    self::statusName($application->stage()), $application->submitted_at?->setTimezone($this->today()->getTimezone())->format('Y-m-d'),
                ];
                yield $papers ? [...$line, ...array_values($this->papers($application))] : $line;
            }
        })());
    }

    /** For files. The pages have their own words. */
    private static function statusName(AdmissionStatus $status): string
    {
        return match ($status) {
            AdmissionStatus::Draft => __('Draft'),
            AdmissionStatus::Pending => __('New'),
            AdmissionStatus::UnderReview => __('Under review'),
            AdmissionStatus::DocumentsIncomplete => __('Papers missing'),
            AdmissionStatus::CorrectionRequested => __('Waiting for the family'),
            AdmissionStatus::AssessmentScheduled => __('Test planned'),
            AdmissionStatus::AssessmentCompleted => __('Test done'),
            AdmissionStatus::InterviewScheduled => __('Interview planned'),
            AdmissionStatus::InterviewCompleted => __('Interview done'),
            AdmissionStatus::Approved => __('Accepted'),
            AdmissionStatus::Rejected => __('Refused'),
            AdmissionStatus::Enrolled => __('Enrolled'),
        };
    }

    private function meetingStatus(string $status): string
    {
        return match ($status) {
            'completed' => __('Done'), 'missed' => __('Did not come'), 'cancelled' => __('Cancelled'), default => __('Planned')
        };
    }

    private function step(string $step): string
    {
        return match ($step) {
            'received' => __('Received'), 'reviewed' => __('Read by the office'), 'accepted' => __('Accepted'), 'enrolled' => __('Enrolled'), default => __('Confirmed')
        };
    }

    private function label(string $report, ?string $label): string
    {
        return match (true) {
            $label === null || $label === '' => __('Not given'),
            $report === 'channel' => $label === 'online' ? __('Website') : __('Office'),
            $report === 'source' => match ($label) {
                'website' => __('Website'), 'visit' => __('Visit'), 'family_or_friend' => __('Family or friends'), 'student_or_teacher' => __('Student or teacher'),
                'social_media' => __('Social media'), 'advertisement' => __('Advertisement'), 'phone' => __('Phone'), default => __('Other'),
            },
            default => $label,
        };
    }

    /**
     * @param  array{academic_session_id: string, department_id: string, branch_id: string, from: string, to: string}  $filters
     * @return Builder<AdmissionApplication>
     */
    private function applications(User $user, string $report, array $filters, string $search): Builder
    {
        $statuses = self::LISTS[$report] === null ? AdmissionStatus::open() : array_map(fn (AdmissionStatus $status): string => $status->value, self::LISTS[$report]);
        $query = $this->figures->search($this->figures->query($user, $filters), $search)->whereIn('admission_applications.status', $statuses)
            ->with(['department', 'branch'])->orderByDesc('submitted_at')->orderByDesc('id');

        return $report === 'documents' ? $this->figures->withPapers($query)->with(['documents' => fn ($files) => $files->current()->select(['id', 'tenant_id', 'admission_application_id', 'document_type_id'])]) : $query;
    }

    /** @return array{verified: int, checking: int, refused: int, missing: int} In the order of the columns. */
    private function papers(AdmissionApplication $application): array
    {
        $required = $this->required ??= AdmissionDocumentType::query()->where('is_active', true)->where('is_required', true)->pluck('id')->map(intval(...))->all();

        return [
            'verified' => (int) $application->getAttribute('papers_verified'),
            'checking' => (int) $application->getAttribute('papers_waiting'),
            'refused' => (int) $application->getAttribute('papers_refused'),
            'missing' => count(array_diff($required, $application->documents->pluck('document_type_id')->all())),
        ];
    }

    /** @return array<string, mixed> */
    private function test(AdmissionAssessment $test): array
    {
        return [
            ...AdmissionPresenter::assessment($test),
            'application_id' => $test->admission_application_id,
            'number' => $test->application?->admission_number,
            'student' => $test->application?->student_name,
        ];
    }

    private function report(Request $request): string
    {
        $report = $this->text($request, 'report', 20);

        return in_array($report, self::REPORTS, true) ? $report : 'monthly';
    }

    /** @return array{academic_session_id: string, department_id: string, branch_id: string, from: string, to: string} */
    private function filters(Request $request): array
    {
        $day = function (string $key) use ($request): string {
            $value = $this->text($request, $key, 10);

            return preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $value) === 1 && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? $value : '';
        };

        return [
            'academic_session_id' => $this->number($request, 'academic_session_id'),
            'department_id' => $this->number($request, 'department_id'),
            'branch_id' => $this->number($request, 'branch_id'),
            'from' => $day('from'),
            'to' => $day('to'),
        ];
    }

    /** @return array{name: string, hijri: string|null, opens: string|null, closes: string|null, open: bool, days_left: int|null}|null The admission days of the current session. */
    private function season(): ?array
    {
        $session = AcademicSession::query()->active()->current()->first();
        if ($session === null) {
            return null;
        }
        $open = $session->admissionsAreOpen();

        return [
            'name' => $session->name,
            'hijri' => $session->hijri_label,
            'opens' => $session->admissions_open_at?->toDateString(),
            'closes' => $session->admissions_close_at?->toDateString(),
            'open' => $open,
            'days_left' => ! $open || $session->admissions_close_at === null ? null
                : (int) CarbonImmutable::parse($this->today()->toDateString())->diffInDays(CarbonImmutable::parse($session->admissions_close_at->toDateString())),
        ];
    }

    /** @return array<string, mixed> What the filters offer. */
    private function choices(User $user): array
    {
        return [
            'sessions' => AcademicSession::query()->orderByDesc('is_current')->orderByDesc('starts_at')->limit(20)->get(['id', 'name']),
            'departments' => AdmissionDepartment::query()->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (AdmissionDepartment $item): array => ['id' => $item->id, 'name' => $item->localName()])->values(),
            'branches' => $this->access->branchLimit($user) !== null ? [] : Branch::query()->orderBy('name')->get(['id', 'name']),
        ];
    }
}
