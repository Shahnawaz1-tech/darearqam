<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\HifzLog;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class HifzController extends Controller
{
    private const LOG = ['id', 'student_id', 'type', 'para', 'page_from', 'page_to', 'line_from', 'line_to', 'total_lines', 'mistakes', 'prompts', 'grade', 'grade_overridden', 'status', 'not_done_reason', 'remarks', 'para_completed'];

    public function index(Request $request, TenantContext $context, StudentAccess $access): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $today = $context->today()->toDateString();
        // A lesson cannot be heard before its day.
        $filters = $request->validate([
            'date' => ['nullable', 'date'], 'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer'], 'left' => ['nullable', 'boolean'],
        ]);
        $asked = $filters['date'] ?? null;
        $date = $asked === null ? $today : min(CarbonImmutable::parse($asked)->toDateString(), $today);
        $settings = $tenant->hifz_settings ?? [];
        $teacherId = (int) $request->user()->id;
        $roster = Student::query()->where('status', 'active')
            // The students of their classes, and those they were given for Hifz.
            ->where(fn (Builder $mine) => $mine->whereIn('id', $access->scopeStudents($request->user())->select('students.id'))
                ->orWhereHas('hifzEnrollment', fn ($query) => $query->where('assigned_hifz_teacher_id', $teacherId)))
            ->when($request->user()->branch_id !== null, fn ($query) => $query->where('branch_id', $request->user()->branch_id))
            ->whereHas('hifzEnrollment', fn ($query) => $query->where(fn ($program) => $program->where('hifz_program', true)->orWhere('nazra_program', true)))
            ;
        $total = (clone $roster)->count();
        $written = (clone $roster)->whereExists(fn ($logs) => $logs->selectRaw('1')->from('hifz_logs as h')
            ->whereColumn('h.student_id', 'students.id')->whereColumn('h.tenant_id', 'students.tenant_id')->whereDate('h.date', $date))->count();
        $classes = MadrasaClass::query()->whereIn('id', (clone $roster)->whereNotNull('class_id')->select('class_id'))
            ->orderBy('name')->get(['id', 'name']);
        $search = trim($filters['search'] ?? '');
        $page = $roster->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $names) => $names
            ->where('name', 'like', "%{$search}%")->orWhere('roll_number', 'like', "%{$search}%")))
            ->when(! empty($filters['class_id']), fn (Builder $query) => $query->where('class_id', $filters['class_id']))
            ->when($request->boolean('left'), fn (Builder $query) => $query->whereNotExists(fn ($logs) => $logs
                ->selectRaw('1')->from('hifz_logs as h')->whereColumn('h.student_id', 'students.id')
                ->whereColumn('h.tenant_id', 'students.tenant_id')->whereDate('h.date', $date)))
            ->with(['hifzEnrollment:id,student_id,hifz_program,nazra_program', 'class:id,name'])
            ->orderBy('name')->orderBy('id')->paginate(24, ['id', 'name', 'roll_number', 'class_id', 'branch_id'], 'student_page')
            ->withQueryString();
        $students = $page->getCollection();
        $logs = HifzLog::query()->whereIn('student_id', $students->modelKeys())->whereDate('date', $date)
            ->orderBy('id')->get(self::LOG)->groupBy('student_id');
        $sabqi = $this->sabqi($students->modelKeys(), $date, (int) ($settings['sabqi_window_days'] ?? 7));

        return Inertia::render('teacher/hifz', [
            'date' => $date,
            'today' => $today,
            'totalStudents' => $total,
            'writtenCount' => $written,
            'classes' => $classes,
            'filters' => ['search' => $search, 'class' => (string) ($filters['class_id'] ?? ''), 'left' => $request->boolean('left')],
            'pages' => $page->linkCollection()->values()->all(),
            'linesPerPage' => (int) ($settings['lines_per_page'] ?? 15),
            'gradeThresholds' => $settings['grade_thresholds'] ?? ['excellent' => 90, 'good' => 70],
            'students' => $students->map(fn (Student $student): array => [
                'id' => (int) $student->id,
                'name' => $student->name,
                'roll' => $student->roll_number,
                'class' => $student->class === null ? null : ['id' => (int) $student->class->id, 'name' => $student->class->name],
                'hifz' => (bool) $student->hifzEnrollment?->hifz_program,
                'sabqiSuggestions' => $sabqi->get($student->id, collect())->take(5)
                    ->map(fn (HifzLog $log): array => $log->only(['para', 'page_from', 'page_to']))->values()->all(),
                'logs' => $logs->get($student->id, collect())->map(fn (HifzLog $log): array => $log->only(self::LOG))->values()->all(),
            ])->values()->all(),
        ]);
    }

    /**
     * What each student learnt lately and has to repeat, the newest first.
     *
     * @param  array<int, int|string>  $studentIds
     * @return Collection<int|string, covariant Collection<int, HifzLog>>
     */
    private function sabqi(array $studentIds, string $date, int $windowDays): Collection
    {
        return HifzLog::query()->whereIn('student_id', $studentIds)->where('status', 'completed')->where('type', 'sabaq')
            ->whereDate('date', '<=', $date)
            ->when(
                $windowDays === 0,
                // Only the para the student is in now.
                fn (Builder $logs) => $logs->where('para', fn ($para) => $para->select('last.para')->from('hifz_logs as last')
                    ->whereColumn('last.student_id', 'hifz_logs.student_id')->where('last.status', 'completed')->where('last.type', 'sabaq')
                    ->whereDate('last.date', '<=', $date)->orderByDesc('last.date')->orderByDesc('last.id')->limit(1)),
                fn (Builder $logs) => $logs->whereDate('date', '>=', CarbonImmutable::parse($date)->subDays($windowDays)->toDateString()),
            )
            ->orderByDesc('date')->orderByDesc('id')->get(['id', 'student_id', 'para', 'page_from', 'page_to'])->groupBy('student_id');
    }
}
