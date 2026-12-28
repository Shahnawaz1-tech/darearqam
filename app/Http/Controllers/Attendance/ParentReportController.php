<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceAlertLog;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\AlertSettings;
use App\Services\Attendance\MarkingRules;
use App\Services\Attendance\ParentReports;
use App\Services\Attendance\Rate;
use App\Services\Attendance\Register;
use App\Services\Attendance\SessionClock;
use App\Services\WhatsAppAccount;
use App\Support\PdfWriter;
use App\Support\StudentAccess;
use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The weekly and monthly report of each student. Teachers read and print those
 * of their classes; only the office sees the numbers of parents and sends.
 */
class ParentReportController extends Controller
{
    use AsksForPeriod, AttendancePages;

    private const PAGE = 50;

    private const PRINT = 100;

    public function __construct(
        private readonly ParentReports $reports,
        private readonly AlertSettings $alerts,
        private readonly StudentAccess $access,
        private readonly SessionClock $clock,
        private readonly MarkingRules $rules,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $isOffice = $this->rules->isOffice($user);
        [$period, $filters] = $this->asked($request);
        $students = $this->students($user, $filters);
        $all = $this->reports->counts($ids = $this->ids($students), $period);
        $key = $this->reports->logKey($period);

        $page = $students->with([
            'class:id,name,tenant_id', 'section:id,name,tenant_id',
            'guardians' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('id'),
        ])->paginate(self::PAGE)->withQueryString();
        $logs = AttendanceAlertLog::query()->where('event_key', $key)->whereIn('student_id', $page->getCollection()->modelKeys())->get()->keyBy('student_id');
        $total = [];
        foreach ($all as $counts) {
            foreach ($counts as $status => $count) {
                $total[$status] = ($total[$status] ?? 0) + $count;
            }
        }
        $settings = $this->alerts->all();

        return Inertia::render('attendance/parent-reports', [
            'period' => [
                ...$period, 'until' => $this->reports->until($period),
                'before' => $this->reports->beside($period, -1)['from'],
                'after' => $period['to'] < $this->clock->today() ? $this->reports->beside($period, 1)['from'] : null,
            ],
            'steps' => [
                'before' => $this->reports->beside($period, -1),
                'after' => $period['to'] < $this->clock->today() ? $this->reports->beside($period, 1) : null,
            ],
            'today' => $this->clock->today(),
            'students' => $page->through(function (Student $student) use ($all, $logs, $period, $isOffice): array {
                $counts = $all[$student->id] ?? [];
                $number = $isOffice && $counts !== [] ? WhatsApp::forParent($student) : null;
                $log = $isOffice ? $logs->get($student->id) : null;

                return [
                    'id' => $student->id, 'name' => $student->name, 'father_name' => $student->father_name,
                    'number' => $student->admission_number ?? $student->roll_number,
                    'class' => $student->class?->name, 'section' => $student->section?->name,
                    'photo' => $student->photo ? route('student-files.students.photo', $student) : null,
                    'counts' => (object) $counts, 'marked' => array_sum($counts), 'percentage' => Rate::here($counts),
                    'whatsapp' => $number, 'link' => $number === null ? null : $this->reports->link($student, $period['kind'], $period['from'], $period['to']),
                    // For the person who sends it from their own phone.
                    'share' => $number === null ? null : $this->reports->shareText($student, $period, $counts, (string) ($this->tenant()->default_locale ?: app()->getLocale())),
                    'status' => $log?->status, 'why' => $log === null ? null : $this->why($log),
                ];
            }),
            'summary' => [
                'students' => count($ids), 'withMarks' => count($all), 'percentage' => Rate::here($total),
                'sent' => AttendanceAlertLog::query()->where('event_key', $key)->whereIn('student_id', $this->students($user, $filters)->select('students.id')->reorder())
                    ->whereIn('status', ['sent', 'partial'])->count(),
            ],
            'filters' => $filters,
            'choices' => $this->choices($user),
            'canSend' => $isOffice,
            'canChoose' => Gate::allows('update', Tenant::class),
            'channels' => array_map(fn (string $channel): array => [
                'key' => $channel,
                'ready' => AlertSettings::ready($channel) && ($channel !== 'whatsapp' || app(WhatsAppAccount::class)->ready('report')),
            ], $this->alerts->channels()),
            'automatic' => ['week' => $settings['report_weekly'], 'month' => $settings['report_monthly']],
            'base' => $this->base($request),
        ]);
    }

    /** The first thing that kept a report from the parents, as the log calls it. */
    private function why(AttendanceAlertLog $log): ?string
    {
        $results = $log->delivery_results ?? [];
        $failed = array_filter($results, fn (mixed $result): bool => is_array($result) && ! ($result['ok'] ?? false));
        $why = $results['reason'] ?? array_values($failed)[0]['detail'] ?? null;

        return is_string($why) ? $why : null;
    }

    public function print(Request $request): HttpResponse
    {
        [$period, $filters] = $this->asked($request);
        $students = $this->students($this->user($request), $filters)
            ->when($this->number($request, 'student') !== '', fn (Builder $query) => $query->whereKey((int) $this->number($request, 'student')));
        // Empty sheets help nobody, but one that was asked for by name is shown as it is.
        $ids = $this->ids($students);
        $ids = $this->number($request, 'student') !== '' ? $ids : array_values(array_intersect($ids, array_keys($this->reports->counts($ids, $period))));
        abort_if($ids === [], 404, __('There is no attendance to report for this time.'));
        $chosen = Student::query()->whereKey(array_slice($ids, 0, self::PRINT))->with(['class:id,name,tenant_id', 'section:id,name,tenant_id'])->get()
            ->sortBy(fn (Student $student): int|false => array_search($student->id, $ids, true))->values()->toBase();

        if ($request->input('format') === 'pdf' && $this->number($request, 'student') !== '' && $chosen->isNotEmpty()) {
            return PdfWriter::answer($this->reports->file($chosen->first(), $period), ParentReports::fileName($chosen->first(), $period));
        }

        return $this->reports->print($chosen, $period, max(0, count($ids) - self::PRINT));
    }

    /** Everybody in the list who did not get it yet, or one student once more. */
    public function send(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($this->rules->isOffice($user), 403);
        $request->validate(['student' => ['nullable', 'integer']]);
        $this->refuseIf($this->alerts->channels() === [], __('Select at least one parent messaging channel.'));
        [$period, $filters] = $this->asked($request);
        $student = $request->integer('student');
        $ids = $this->ids($this->students($user, $filters)->when($student > 0, fn (Builder $query) => $query->whereKey($student)));
        abort_if($student > 0 && $ids === [], 404);

        $answer = $this->reports->send($this->tenant(), $ids, $period, $student > 0 ? ParentReports::AGAIN : ParentReports::MISSING);
        $this->refuseIf($answer['sent'] === 0, $answer['before'] > 0
            ? __('These reports were already sent.')
            : __('There is no attendance to report for this time.'));

        return back()->with('success', trans_choice(':count report is on its way.|:count reports are on their way.', $answer['sent'], ['count' => $answer['sent']]));
    }

    /** @return array{0: array{kind: 'week'|'month'|'year'|'custom', from: string, to: string}, 1: array{kind: string, from: string, to: string, class: string, section: string, search: string}} */
    private function asked(Request $request): array
    {
        $period = $this->period($request, $this->reports);

        return [$period, [
            'kind' => $period['kind'], 'from' => $period['from'], 'to' => $period['to'], 'class' => $this->number($request, 'class'),
            'section' => $this->number($request, 'section'), 'search' => $this->text($request, 'search'),
        ]];
    }

    /**
     * @param  array{class: string, section: string, search: string}  $filters
     * @return Builder<Student>
     */
    private function students(User $user, array $filters): Builder
    {
        return $this->access->scope(Student::active(), $user)->whereNotNull('students.class_id')
            ->when($filters['class'] !== '', fn (Builder $query) => $query->where('students.class_id', (int) $filters['class']))
            ->when($filters['section'] !== '', fn (Builder $query) => $query->where('students.section_id', (int) $filters['section']))
            ->when($filters['search'] !== '', fn (Builder $query) => Register::matching($query, $filters['search']))
            ->orderBy('students.class_id')->orderBy('students.name')->orderBy('students.id');
    }

    /**
     * @param  Builder<Student>  $students
     * @return list<int>
     */
    private function ids(Builder $students): array
    {
        return array_values(array_map(intval(...), (clone $students)->pluck('students.id')->all()));
    }
}
