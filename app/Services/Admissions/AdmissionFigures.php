<?php

namespace App\Services\Admissions;

use App\Enums\AdmissionStatus;
use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionAssessment;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionDocument;
use App\Models\AdmissionInterview;
use App\Models\Branch;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Counted from the applications themselves, limited to what the person may
 * see. Drafts are left out everywhere: nobody has sent them yet.
 *
 * @phpstan-type Filters array{academic_session_id: string, department_id: string, branch_id: string, from: string, to: string}
 * @phpstan-type Tally array{label: string|null, received: int, waiting: int, approved: int, rejected: int, enrolled: int, rate: float|null}
 */
class AdmissionFigures
{
    public const GROUPS = ['daily', 'monthly', 'session', 'branch', 'program', 'source', 'channel'];

    /** Groups of applications that the overview counts and the list of applications can show. */
    public const SETS = ['received', 'open', 'papers', 'late_results', 'today', 'to_confirm'];

    public function __construct(private readonly StudentAccess $access, private readonly TenantContext $context) {}

    /**
     * @param  Filters  $filters
     * @return Builder<AdmissionApplication>
     */
    public function query(User $user, array $filters): Builder
    {
        $branch = $this->access->branchLimit($user);
        $query = AdmissionApplication::query()->where('admission_applications.status', '!=', AdmissionStatus::Draft->value)
            ->when($branch !== null, fn (Builder $query) => $query->where('admission_applications.branch_id', $branch));
        foreach (['academic_session_id', 'department_id', 'branch_id'] as $key) {
            $query->when($filters[$key] !== '', fn (Builder $query) => $query->where("admission_applications.{$key}", (int) $filters[$key]));
        }
        // The madrasa's days, not the server's.
        $zone = $this->context->today()->getTimezone();
        $query->when($filters['from'] !== '', fn (Builder $query) => $query->where('admission_applications.submitted_at', '>=', CarbonImmutable::parse($filters['from'], $zone)->startOfDay()->setTimezone(config('app.timezone'))));
        $query->when($filters['to'] !== '', fn (Builder $query) => $query->where('admission_applications.submitted_at', '<', CarbonImmutable::parse($filters['to'], $zone)->addDay()->startOfDay()->setTimezone(config('app.timezone'))));

        return $query;
    }

    /**
     * @param  Filters  $filters
     * @return array<string, mixed>
     */
    public function dashboard(User $user, array $filters): array
    {
        $query = $this->query($user, $filters);
        $counts = array_map(intval(...), (clone $query)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all());
        $of = fn (AdmissionStatus ...$statuses): int => array_sum(array_map(fn (AdmissionStatus $status): int => $counts[$status->value] ?? 0, $statuses));
        $total = array_sum($counts);
        $enrolled = $of(AdmissionStatus::Enrolled);

        return [
            'counted_at' => now()->toIso8601String(),
            'today' => $this->context->today()->toDateString(),
            'cards' => [
                'total' => $total,
                'open' => array_sum(array_intersect_key($counts, array_flip(AdmissionStatus::open()))),
                'new' => $of(AdmissionStatus::Pending),
                'review' => $of(AdmissionStatus::UnderReview, AdmissionStatus::AssessmentCompleted, AdmissionStatus::InterviewCompleted),
                'documents' => $of(AdmissionStatus::DocumentsIncomplete, AdmissionStatus::CorrectionRequested),
                'assessment' => $of(AdmissionStatus::AssessmentScheduled),
                'interview' => $of(AdmissionStatus::InterviewScheduled),
                'approved' => $of(AdmissionStatus::Approved),
                'rejected' => $of(AdmissionStatus::Rejected),
                'enrolled' => $enrolled,
                'rate' => $total === 0 ? null : round($enrolled / $total * 100, 1),
            ],
            'waiting' => $this->waiting($query),
            'upcoming' => $this->upcoming($query),
            'recent' => array_values((clone $query)->with(['department', 'branch'])->orderByDesc('submitted_at')->orderByDesc('id')->limit(6)->get()
                ->map(fn (AdmissionApplication $application): array => AdmissionPresenter::row($application))->all()),
            'by' => [
                'branch' => $this->tally('branch', clone $query),
                'program' => $this->tally('program', clone $query),
                'session' => $this->tally('session', clone $query),
            ],
            'daily' => $this->trend(clone $query, 'daily', $filters),
            'monthly' => $this->trend(clone $query, 'monthly', $filters),
        ];
    }

    /**
     * One line per day, month, session, branch, program or source.
     *
     * @param  Builder<AdmissionApplication>  $query
     * @return list<Tally>
     */
    public function tally(string $group, Builder $query): array
    {
        $rows = [];
        if (in_array($group, ['daily', 'monthly'], true)) {
            // Grouped here and not in SQL: a day begins at midnight in the madrasa, on every database.
            $zone = $this->context->today()->getTimezone();
            $format = $group === 'daily' ? 'Y-m-d' : 'Y-m';
            foreach ($query->toBase()->whereNotNull('submitted_at')->orderByDesc('submitted_at')->select(['submitted_at', 'status'])->cursor() as $row) {
                $key = CarbonImmutable::parse((string) $row->submitted_at, config('app.timezone'))->setTimezone($zone)->format($format);
                $rows[$key][$row->status] = ($rows[$key][$row->status] ?? 0) + 1;
            }

            return array_map(fn (string|int $key, array $counts): array => $this->line((string) $key, $counts), array_keys($rows), $rows);
        }

        $column = ['session' => 'academic_session_id', 'branch' => 'branch_id', 'program' => 'department_id', 'source' => 'source', 'channel' => 'channel'][$group];
        foreach ($query->toBase()->selectRaw("{$column} as item, status, count(*) as total")->groupBy($column, 'status')->get() as $row) {
            $rows[(string) $row->item][$row->status] = (int) $row->total;
        }
        $names = match ($group) {
            'session' => AcademicSession::query()->pluck('name', 'id')->all(),
            'branch' => Branch::query()->pluck('name', 'id')->all(),
            'program' => AdmissionDepartment::query()->get()->mapWithKeys(fn (AdmissionDepartment $item): array => [$item->id => $item->localName()])->all(),
            default => array_combine(array_keys($rows), array_keys($rows)),
        };
        $lines = array_map(fn (string|int $key, array $counts): array => $this->line($names[$key] ?? null, $counts), array_keys($rows), $rows);
        usort($lines, fn (array $one, array $two): int => $two['received'] <=> $one['received']);

        return $lines;
    }

    /**
     * How far applications came: each step counts everyone who reached it.
     *
     * @param  Builder<AdmissionApplication>  $query
     * @return list<array{step: string, total: int, rate: float|null}>
     */
    public function funnel(Builder $query): array
    {
        $received = (clone $query)->count();
        $steps = [
            'received' => $received,
            'reviewed' => (clone $query)->whereNotNull('reviewed_at')->count(),
            'accepted' => (clone $query)->whereIn('status', [AdmissionStatus::Approved->value, AdmissionStatus::Enrolled->value])->count(),
            'enrolled' => (clone $query)->where('status', AdmissionStatus::Enrolled->value)->count(),
            'confirmed' => (clone $query)->whereNotNull('confirmed_at')->count(),
        ];

        return array_map(fn (string $step, int $total): array => [
            'step' => $step, 'total' => $total, 'rate' => $received === 0 ? null : round($total / $received * 100, 1),
        ], array_keys($steps), $steps);
    }

    /**
     * Only the applications of one of the SETS. The overview counts with it and
     * the list shows with it, so a number and the list behind it cannot differ.
     *
     * @param  Builder<AdmissionApplication>  $query
     * @return Builder<AdmissionApplication>
     */
    public function only(string $set, Builder $query): Builder
    {
        $today = $this->context->today()->toDateString();
        // A test or an interview that is planned and has no result yet.
        $planned = fn (string $when) => fn (Builder $any) => $any
            ->whereHas('assessments', fn (Builder $test) => $test->where('status', 'scheduled')->whereDate('scheduled_on', $when, $today))
            ->orWhereHas('interviews', fn (Builder $interview) => $interview->where('status', 'scheduled')->whereDate('scheduled_on', $when, $today));
        $query->where('admission_applications.status', '!=', AdmissionStatus::Draft->value);

        return match ($set) {
            'open' => $query->whereIn('admission_applications.status', AdmissionStatus::open()),
            'papers' => $query->whereIn('admission_applications.status', AdmissionStatus::open())
                ->whereHas('documents', fn (Builder $file) => $file->whereNull('superseded_at')->whereIn('status', ['submitted', 'under_verification'])),
            'late_results' => $query->where($planned('<')),
            'today' => $query->where($planned('=')),
            'to_confirm' => $query->where('admission_applications.status', AdmissionStatus::Enrolled->value)->whereNull('confirmed_at'),
            default => $query,
        };
    }

    /**
     * Work the office can do now, with the number behind each.
     *
     * @param  Builder<AdmissionApplication>  $query
     * @return list<array{key: string, total: int}>
     */
    private function waiting(Builder $query): array
    {
        $items = [
            'new' => (clone $query)->where('status', AdmissionStatus::Pending->value)->count(),
            'papers' => $this->only('papers', clone $query)->count(),
            'late_results' => $this->only('late_results', clone $query)->count(),
            'today' => $this->only('today', clone $query)->count(),
            'to_enroll' => (clone $query)->where('status', AdmissionStatus::Approved->value)->count(),
            'to_confirm' => $this->only('to_confirm', clone $query)->count(),
        ];

        return array_map(fn (string $key, int $total): array => ['key' => $key, 'total' => $total], array_keys($items), $items);
    }

    /**
     * The next tests and interviews, today's first.
     *
     * @param  Builder<AdmissionApplication>  $query
     * @return list<array<string, mixed>>
     */
    private function upcoming(Builder $query): array
    {
        $all = array_map($this->meeting(...), [...$this->nextOf(AdmissionAssessment::query(), $query), ...$this->nextOf(AdmissionInterview::query(), $query)]);
        // One without a time comes after the others of its day.
        usort($all, fn (array $one, array $two): int => [$one['date'], $one['time'] ?? '99'] <=> [$two['date'], $two['time'] ?? '99']);

        return array_slice($all, 0, 5);
    }

    /**
     * @param  Builder<AdmissionAssessment>|Builder<AdmissionInterview>  $meetings
     * @param  Builder<AdmissionApplication>  $query
     * @return array<int, AdmissionAssessment|AdmissionInterview>
     */
    private function nextOf(Builder $meetings, Builder $query): array
    {
        return $meetings->with('application')->where('status', 'scheduled')
            ->whereDate('scheduled_on', '>=', $this->context->today()->toDateString())
            ->whereIn('admission_application_id', (clone $query)->select('admission_applications.id'))
            ->orderBy('scheduled_on')->orderBy('scheduled_time')->orderBy('id')->limit(5)->get()->all();
    }

    /** @return array<string, mixed> */
    private function meeting(AdmissionAssessment|AdmissionInterview $meeting): array
    {
        $test = $meeting instanceof AdmissionAssessment;

        return [
            'id' => $meeting->id,
            'kind' => $test ? 'test' : 'interview',
            'name' => $test ? $meeting->name : null,
            'application_id' => $meeting->admission_application_id,
            'student' => $meeting->application?->student_name,
            'date' => $meeting->scheduled_on->toDateString(),
            'time' => $meeting->scheduled_time,
            'place' => $meeting->place,
            'examiner' => $test ? $meeting->evaluator_name : $meeting->interviewer_name,
        ];
    }

    /**
     * Every day or month of the stretch, those without an application included:
     * the last thirty days or twelve months, inside the chosen dates.
     *
     * @param  Builder<AdmissionApplication>  $query
     * @param  Filters  $filters
     * @return list<array{key: string, total: int}>
     */
    private function trend(Builder $query, string $by, array $filters): array
    {
        $today = $this->context->today();
        $zone = $today->getTimezone();
        $last = $filters['to'] === '' ? $today : $today->min(CarbonImmutable::parse($filters['to'], $zone));
        $first = $by === 'daily' ? $last->subDays(29) : $last->startOfMonth()->subMonthsNoOverflow(11);
        if ($filters['from'] !== '') {
            $chosen = CarbonImmutable::parse($filters['from'], $zone);
            $first = $first->max($by === 'daily' ? $chosen : $chosen->startOfMonth());
        }
        $counted = array_column($this->tally($by, $query->where('submitted_at', '>=', $first->startOfDay()->setTimezone(config('app.timezone')))), 'received', 'label');
        $points = [];
        for ($day = $first; $day->lte($last); $day = $by === 'daily' ? $day->addDay() : $day->addMonthNoOverflow()) {
            $key = $day->format($by === 'daily' ? 'Y-m-d' : 'Y-m');
            $points[] = ['key' => $key, 'total' => $counted[$key] ?? 0];
        }

        return $points;
    }

    /**
     * @param  array<string, int>  $counts  By status.
     * @return Tally
     */
    private function line(?string $label, array $counts): array
    {
        $received = array_sum($counts);
        $enrolled = $counts[AdmissionStatus::Enrolled->value] ?? 0;

        return [
            'label' => $label,
            'received' => $received,
            'waiting' => array_sum(array_intersect_key($counts, array_flip(AdmissionStatus::open()))),
            'approved' => $counts[AdmissionStatus::Approved->value] ?? 0,
            'rejected' => $counts[AdmissionStatus::Rejected->value] ?? 0,
            'enrolled' => $enrolled,
            'rate' => $received === 0 ? null : round($enrolled / $received * 100, 1),
        ];
    }

    /**
     * Required papers of undecided applications: how many are verified, wait for
     * a check, were refused or never came.
     *
     * @param  Builder<AdmissionApplication>  $query
     * @return Builder<AdmissionApplication>
     */
    public function withPapers(Builder $query): Builder
    {
        $count = fn (array $statuses) => fn (Builder $file) => $file->whereNull('superseded_at')->whereIn('status', $statuses);

        return $query->withCount([
            'documents as papers_verified' => $count(['verified']),
            'documents as papers_waiting' => $count(['submitted', 'under_verification']),
            'documents as papers_refused' => $count(AdmissionDocument::REFUSED),
        ]);
    }

    /**
     * @param  Filters  $filters
     * @return Builder<AdmissionAssessment>
     */
    public function assessments(User $user, array $filters, string $search): Builder
    {
        return AdmissionAssessment::query()->with(['application.department', 'template'])->where('status', '!=', 'cancelled')
            ->whereIn('admission_application_id', $this->search($this->query($user, $filters), $search)->select('admission_applications.id'))
            ->orderByDesc('scheduled_on')->orderByDesc('id');
    }

    /**
     * @param  Builder<AdmissionApplication>  $query
     * @return Builder<AdmissionApplication>
     */
    public function search(Builder $query, string $search): Builder
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        return $query->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any
            ->where('student_name', 'like', $like)->orWhere('student_name_ur', 'like', $like)
            ->orWhere('father_name', 'like', $like)->orWhere('admission_number', 'like', $like)));
    }
}
