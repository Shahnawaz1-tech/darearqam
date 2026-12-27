<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamRecheck;
use App\Models\ExamSubject;
use App\Models\Student;
use App\Services\Exams\Rechecks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Requests to correct a locked mark: a teacher asks, the office answers, the teacher corrects it once. */
class ExamRecheckController extends Controller
{
    use ActsInMadrasa;

    /** The tabs of the page. "done" is a correction that is in. */
    private const VIEWS = ['pending', 'approved', 'corrected', 'rejected', 'all'];

    public function __construct(private readonly Rechecks $rechecks) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Exam::class);
        $user = $this->user($request);
        $status = $this->text($request, 'status', 10);
        $isOffice = $request->routeIs('admin.*');
        $visible = $this->rechecks->visible($user);
        $counts = (clone $visible)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $filters = [
            // First what waits for this person.
            'status' => in_array($status, self::VIEWS, true) ? $status : ($isOffice || ($counts['approved'] ?? 0) === 0 ? 'pending' : 'approved'),
            'exam_id' => $this->number($request, 'exam_id'),
            'search' => $this->text($request, 'search'),
        ];

        $rows = (clone $visible)
            ->with(['exam:id,title,class_id,tenant_id,is_published,cancelled_at', 'exam.class:id,name,branch_id,tenant_id', 'subject:id,name,tenant_id',
                'student:id,name,admission_number,roll_number,section_id,branch_id,class_id,tenant_id', 'student.section:id,name,tenant_id',
                'requester:id,name', 'decider:id,name', 'corrector:id,name'])
            ->when($filters['status'] !== 'all', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['exam_id'] !== '', fn (Builder $query) => $query->where('exam_id', $filters['exam_id']))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->whereIn('student_id', Student::withTrashed()
                ->where(fn (Builder $student) => $student->where('name', 'like', $this->like($filters['search']))
                    ->orWhere('admission_number', 'like', $this->like($filters['search'])))->select('id')))
            ->orderByDesc('id')->paginate(20)->withQueryString();
        $totals = ExamSubject::query()->whereIn('exam_id', $rows->getCollection()->pluck('exam_id')->unique())->get(['exam_id', 'subject_id', 'total_marks'])
            ->keyBy(fn (ExamSubject $paper): string => "{$paper->exam_id}|{$paper->subject_id}");
        $rows->through(fn (ExamRecheck $recheck): array => [
            ...$recheck->toRow(),
            'student' => $recheck->student?->name,
            'number' => $recheck->student->admission_number ?? $recheck->student?->roll_number,
            'place' => implode(' · ', array_filter([$recheck->exam?->class?->name, $recheck->student?->section?->name])),
            'exam' => ['id' => $recheck->exam_id, 'title' => $recheck->exam?->title, 'published' => (bool) $recheck->exam?->is_published],
            'subject' => $recheck->subject?->name,
            'total' => $totals->get("{$recheck->exam_id}|{$recheck->subject_id}")?->total_marks,
            'canDecide' => in_array($recheck->status, ['pending', 'approved'], true) && Gate::allows('decide', $recheck),
            'canCorrect' => $recheck->status === 'approved' && Gate::allows('correct', $recheck),
            'canWithdraw' => $recheck->status === 'pending' && Gate::allows('withdraw', $recheck),
        ]);
        $exams = Exam::query()->whereIn('id', (clone $visible)->select('exam_id'))->with('class:id,name,tenant_id')->orderByDesc('id')->limit(100)->get(['id', 'title', 'class_id', 'tenant_id']);

        return Inertia::render('exams/rechecks', [
            'rechecks' => $rows,
            'counts' => array_combine(self::VIEWS, array_map(fn (string $view): int => (int) ($view === 'all' ? $counts->sum() : $counts[$view] ?? 0), self::VIEWS)),
            'filters' => $filters,
            'exams' => $exams->map(fn (Exam $exam): array => ['id' => $exam->id, 'name' => implode(' – ', array_filter([$exam->title, $exam->class?->name]))])->values(),
            'isOffice' => $isOffice,
            'base' => $isOffice ? '/admin' : '/teacher',
        ]);
    }

    public function store(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('enterResults', $exam);
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'subject_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $this->rechecks->ask($exam, (int) $data['subject_id'], (int) $data['student_id'], $this->user($request), $data['reason']);

        return back()->with('success', __('Your recheck request was sent to the office.'));
    }

    public function update(Request $request, ExamRecheck $recheck): RedirectResponse
    {
        Gate::authorize('decide', $recheck);
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:1000']]);
        $approve = $request->boolean('approve');
        $this->rechecks->answer($recheck, $this->user($request), $approve, $data['note'] ?? null);

        return back()->with('success', $approve
            ? __('Approved. The teacher can correct this one mark once.')
            : __('The request is refused. The mark stays as it is.'));
    }

    public function correct(Request $request, ExamRecheck $recheck): RedirectResponse
    {
        Gate::authorize('correct', $recheck);
        $data = $request->validate(['marks' => ['nullable', 'integer', 'min:0'], 'absent' => ['required', 'boolean']]);
        $this->rechecks->correct($recheck, $this->user($request), isset($data['marks']) ? (int) $data['marks'] : null, $request->boolean('absent'));

        return back()->with('success', __('The correction is saved and the mark is locked again.'));
    }

    public function destroy(ExamRecheck $recheck): RedirectResponse
    {
        Gate::authorize('withdraw', $recheck);
        $this->rechecks->withdraw($recheck);

        return back()->with('success', __('The request is taken back.'));
    }
}
