<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveSyllabusTargetRequest;
use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\SyllabusTarget;
use App\Models\Tenant;
use App\Services\SyllabusCoverageService;
use App\Tenancy\TenantContext;
use App\Support\SafeCsv;
use App\Tenancy\PlatformDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SyllabusController extends Controller
{
    public function index(Request $request, SyllabusCoverageService $service): Response
    {
        Gate::authorize('manageTargets', SyllabusTarget::class);
        $filters = $request->validate([
            'academic_year_id' => ['nullable', 'integer'],
            'term' => ['nullable', Rule::in(['quarterly', 'half_yearly', 'annual'])],
            'class_id' => ['nullable', 'integer'],
            'teacher_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['submitted', 'pending', 'completed', 'partial', 'not_started'])],
        ]);

        $query = SyllabusTarget::query()
            ->with(['academicYear:id,name', 'madrasaClass:id,name', 'subject:id,name,unit_type,total_units,teacher_id', 'coverages'])
            ->when(isset($filters['academic_year_id']), fn ($q) => $q->where('academic_year_id', $filters['academic_year_id']))
            ->when(isset($filters['term']), fn ($q) => $q->where('term', $filters['term']))
            ->when(isset($filters['class_id']), fn ($q) => $q->where('class_id', $filters['class_id']))
            ->when(isset($filters['subject_id']), fn ($q) => $q->where('subject_id', $filters['subject_id']))
            ->when(app(TenantContext::class)->current()?->pivot?->role === Tenant::ROLE_BRANCH_ADMIN, function ($q) use ($request): void {
                $branchId = app(\App\Support\StudentAccess::class)->authorizedBranchId($request->user());
                abort_unless($branchId !== null, 403);
                $q->whereHas('madrasaClass', fn ($classQuery) => $classQuery->where('branch_id', $branchId));
            })
            ->orderByDesc('academic_year_id')->orderBy('class_id');
        // The terms in the order of the year, not of the alphabet.
        $terms = array_flip(['quarterly', 'half_yearly', 'annual']);
        $targets = $query->get()->sortBy(fn (SyllabusTarget $target): array => [-$target->academic_year_id, $terms[$target->term] ?? 9])->values();
        $teachersByTarget = $service->assignedTeachersForTargets($targets);
        $records = [];
        foreach ($targets as $target) {
            $teachers = $teachersByTarget->get($target->id, collect());
            // Nobody teaches this book yet. The target is there all the same, so it is shown.
            if ($teachers->isEmpty() && ! isset($filters['teacher_id']) && ! isset($filters['status'])) {
                $records[] = [...$this->targetRow($target), 'teacher_id' => null, 'teacher' => null, 'coverage' => null, 'progress' => ['percent' => null, 'remaining' => null]];
            }
            if (isset($filters['teacher_id'])) {
                $teachers = $teachers->where('id', (int) $filters['teacher_id'])->values();
            }
            foreach ($teachers as $teacher) {
                $coverage = $target->coverages->firstWhere('teacher_id', $teacher->id);
                $isSubmitted = $coverage !== null;
                $status = $coverage?->status;
                if (($filters['status'] ?? null) === 'submitted' && ! $isSubmitted) {
                    continue;
                }
                if (($filters['status'] ?? null) === 'pending' && $isSubmitted) {
                    continue;
                }
                if (in_array($filters['status'] ?? '', ['completed', 'partial', 'not_started'], true) && $status !== $filters['status']) {
                    continue;
                }
                $progress = $service->progress($target, $coverage);
                $records[] = [
                    ...$this->targetRow($target),
                    'teacher_id' => $teacher->id,
                    'teacher' => $teacher->name,
                    'coverage' => $coverage === null ? null : [
                        'completed_from' => $coverage->completed_from,
                        'completed_to' => $coverage->completed_to,
                        'status' => $coverage->status,
                        'remarks' => $coverage->remarks,
                        'submitted_at' => $coverage->submitted_at?->toIso8601String(),
                        'source' => $coverage->source,
                    ],
                    'progress' => $progress,
                ];
            }
        }
        $page = (int) $request->integer('page', 1);
        $perPage = 20;
        $paginated = new \Illuminate\Pagination\LengthAwarePaginator(
            array_slice($records, ($page - 1) * $perPage, $perPage), count($records), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
        $counts = [
            'teachers' => collect($records)->pluck('teacher_id')->filter()->unique()->count(),
            'submitted' => collect($records)->whereNotNull('coverage')->count(),
            // Only a teacher can be waited for.
            'pending' => collect($records)->whereNotNull('teacher_id')->whereNull('coverage')->count(),
            'completed' => collect($records)->where('coverage.status', 'completed')->count(),
            'partial' => collect($records)->where('coverage.status', 'partial')->count(),
        ];

        return Inertia::render('admin/syllabus', [
            'targets' => $paginated,
            'summary' => $counts,
            'filters' => $filters + ['academic_year_id' => $filters['academic_year_id'] ?? '', 'term' => $filters['term'] ?? '', 'class_id' => $filters['class_id'] ?? '', 'teacher_id' => $filters['teacher_id'] ?? '', 'subject_id' => $filters['subject_id'] ?? '', 'status' => $filters['status'] ?? ''],
            'years' => AcademicSession::query()->orderByDesc('is_current')->orderByDesc('starts_at')->get(['id', 'name']),
            'classes' => MadrasaClass::query()->where('is_active', true)
                ->when(app(TenantContext::class)->current()?->pivot?->role === Tenant::ROLE_BRANCH_ADMIN, function ($q) use ($request): void {
                    $branchId = app(\App\Support\StudentAccess::class)->authorizedBranchId($request->user());
                    abort_unless($branchId !== null, 403);
                    $q->where('branch_id', $branchId);
                })->orderBy('name')->get(['id', 'name']),
            'subjects' => Subject::query()->where('is_active', true)->whereHas('class', fn ($q) => $q
                ->when(app(TenantContext::class)->current()?->pivot?->role === Tenant::ROLE_BRANCH_ADMIN, function ($classes) use ($request): void {
                    $branchId = app(\App\Support\StudentAccess::class)->authorizedBranchId($request->user());
                    $classes->where('branch_id', $branchId ?? 0);
                }))->orderBy('name')->get(['id', 'name', 'class_id', 'unit_type', 'total_units']),
            'teachers' => PlatformDatabase::table('tenant_user')->join('users', 'users.id', '=', 'tenant_user.user_id')
                ->where('tenant_user.tenant_id', app(TenantContext::class)->current()?->id)
                ->where('tenant_user.role', Tenant::ROLE_STAFF)
                // As in the timetable: a branch sees its own teachers and those of no branch.
                ->when(app(TenantContext::class)->current()?->pivot?->role === Tenant::ROLE_BRANCH_ADMIN, function ($q) use ($request): void {
                    $branchId = app(\App\Support\StudentAccess::class)->authorizedBranchId($request->user());
                    $q->where(fn ($branch) => $branch->whereNull('tenant_user.branch_id')->orWhere('tenant_user.branch_id', $branchId));
                })
                ->orderBy('users.name')->get(['users.id', 'users.name']),
        ]);
    }

    /** @return array<string, mixed> */
    private function targetRow(SyllabusTarget $target): array
    {
        return [
            'id' => $target->id,
            'academic_year' => $target->academicYear?->name,
            'academic_year_id' => $target->academic_year_id,
            'term' => $target->term,
            'class' => $target->madrasaClass?->name,
            'class_id' => $target->class_id,
            'subject' => $target->subject?->name,
            'subject_id' => $target->subject_id,
            'unit_type' => $target->subject?->unit_type,
            'total_units' => $target->subject?->total_units,
            'from_unit' => $target->from_unit,
            'to_unit' => $target->to_unit,
            'description' => $target->description,
            'locked' => $target->locked_at !== null,
        ];
    }

    public function store(SaveSyllabusTargetRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $class = MadrasaClass::query()->findOrFail($data['class_id']);
        Gate::authorize('view', $class);
        abort_unless((int) Subject::query()->whereKey($data['subject_id'])->value('class_id') === (int) $data['class_id'], 422, __('syllabus.validation.subject_class'));
        $keys = [
            'academic_year_id' => $data['academic_year_id'],
            'term' => $data['term'],
            'class_id' => $data['class_id'],
            'subject_id' => $data['subject_id'],
        ];
        $target = SyllabusTarget::withTrashed()->firstOrNew($keys);
        if ($target->exists && $target->trashed()) {
            $target->restore();
        }
        $target->fill($data + ['created_by' => $request->user()->id]);
        $target->save();

        return back()->with('success', __('syllabus.target_saved'));
    }

    public function update(SaveSyllabusTargetRequest $request, SyllabusTarget $target): RedirectResponse
    {
        abort_unless($request->user()->can('manageTargets', $target), 403);
        abort_if($target->locked_at !== null, 422, __('syllabus.validation.locked'));
        $data = $request->validated();
        $class = MadrasaClass::query()->findOrFail($data['class_id']);
        Gate::authorize('view', $class);
        abort_unless((int) Subject::query()->whereKey($data['subject_id'])->value('class_id') === (int) $data['class_id'], 422, __('syllabus.validation.subject_class'));
        $target->update($data);

        return back()->with('success', __('syllabus.target_saved'));
    }

    public function destroy(Request $request, SyllabusTarget $target): RedirectResponse
    {
        Gate::authorize('manageTargets', $target);
        abort_if($target->locked_at !== null, 422, __('syllabus.validation.locked'));
        $target->delete();

        return back()->with('success', __('syllabus.target_deleted'));
    }

    public function lock(Request $request, SyllabusTarget $target): RedirectResponse
    {
        Gate::authorize('manageTargets', $target);
        $target->update(['locked_at' => now(), 'locked_by' => $request->user()->id]);

        return back()->with('success', __('syllabus.locked'));
    }

    public function unlock(Request $request, SyllabusTarget $target): RedirectResponse
    {
        Gate::authorize('manageTargets', $target);
        $target->update(['locked_at' => null, 'locked_by' => null]);

        return back()->with('success', __('syllabus.unlocked'));
    }

    public function lockTerm(Request $request, int $year, string $term): RedirectResponse
    {
        Gate::authorize('manageTargets', SyllabusTarget::class);
        abort_unless(AcademicSession::query()->whereKey($year)->exists(), 404);
        abort_unless(in_array($term, ['quarterly', 'half_yearly', 'annual'], true), 404);
        $query = SyllabusTarget::query()->where('academic_year_id', $year)->where('term', $term);
        $this->scopeToBranchAdmin($query, $request);
        $query->update(['locked_at' => now(), 'locked_by' => $request->user()->id]);

        return back()->with('success', __('syllabus.locked'));
    }

    public function unlockTerm(Request $request, int $year, string $term): RedirectResponse
    {
        Gate::authorize('manageTargets', SyllabusTarget::class);
        abort_unless(AcademicSession::query()->whereKey($year)->exists(), 404);
        abort_unless(in_array($term, ['quarterly', 'half_yearly', 'annual'], true), 404);
        $query = SyllabusTarget::query()->where('academic_year_id', $year)->where('term', $term);
        $this->scopeToBranchAdmin($query, $request);
        $query->update(['locked_at' => null, 'locked_by' => null]);

        return back()->with('success', __('syllabus.unlocked'));
    }

    public function copy(Request $request): RedirectResponse
    {
        Gate::authorize('manageTargets', SyllabusTarget::class);
        $data = $request->validate([
            'source_year_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', app(TenantContext::class)->current()?->id)],
            'source_term' => ['required', Rule::in(['quarterly', 'half_yearly', 'annual'])],
            'target_year_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('tenant_id', app(TenantContext::class)->current()?->id), 'different:source_year_id'],
            'target_term' => ['required', Rule::in(['quarterly', 'half_yearly', 'annual'])],
        ]);
        $count = 0;
        $sourceTargets = SyllabusTarget::query()->where('academic_year_id', $data['source_year_id'])->where('term', $data['source_term']);
        $this->scopeToBranchAdmin($sourceTargets, $request);
        foreach ($sourceTargets->get() as $target) {
            $keys = [
                'academic_year_id' => $data['target_year_id'], 'term' => $data['target_term'],
                'class_id' => $target->class_id, 'subject_id' => $target->subject_id,
            ];
            $copyTarget = SyllabusTarget::withTrashed()->firstOrNew($keys);
            if ($copyTarget->exists && $copyTarget->trashed()) {
                $copyTarget->restore();
            }
            $copyTarget->fill([
                'from_unit' => $target->from_unit, 'to_unit' => $target->to_unit,
                'description' => $target->description, 'created_by' => $request->user()->id,
                'locked_at' => null, 'locked_by' => null,
            ]);
            $copyTarget->save();
            $count++;
        }

        return back()->with('success', __('syllabus.copied', ['count' => $count]));
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('manageTargets', SyllabusTarget::class);
        $rows = SyllabusTarget::query()->with(['academicYear:id,name', 'madrasaClass:id,name', 'subject:id,name,teacher_id', 'coverages.teacher:id,name'])
            ->when($request->filled('academic_year_id'), fn ($query) => $query->where('academic_year_id', $request->integer('academic_year_id')))
            ->when($request->filled('term'), fn ($query) => $query->where('term', $request->string('term')->value()))
            ->when($request->filled('class_id'), fn ($query) => $query->where('class_id', $request->integer('class_id')))
            ->when($request->filled('subject_id'), fn ($query) => $query->where('subject_id', $request->integer('subject_id')))
            ;
        $this->scopeToBranchAdmin($rows, $request);
        $rows = $rows->get();
        $service = app(SyllabusCoverageService::class);
        $teachers = $service->assignedTeachersForTargets($rows);

        $teacherFilter = $request->integer('teacher_id') ?: null;
        $statusFilter = $request->string('status')->value();

        return response()->streamDownload(function () use ($rows, $teachers, $service, $teacherFilter, $statusFilter): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['Academic year', 'Term', 'Class', 'Book / subject', 'Teacher', 'Target from', 'Target to', 'Teacher actual', 'Status', 'Paper should be set up to', 'Remarks']);
            foreach ($rows as $target) {
                $assigned = $teachers->get($target->id, collect());
                if ($assigned->isEmpty() && $teacherFilter === null && $statusFilter === '') {
                    fputcsv($stream, SafeCsv::row([
                        $target->academicYear?->name, $target->term, $target->madrasaClass?->name,
                        $target->subject?->name, '', $target->from_unit, $target->to_unit, '', 'no teacher', '', '',
                    ]));
                }
                if ($teacherFilter !== null) {
                    $assigned = $assigned->where('id', $teacherFilter)->values();
                }
                foreach ($assigned as $teacher) {
                    $coverage = $target->coverages->firstWhere('teacher_id', $teacher->id);
                    if ($statusFilter === 'pending' && $coverage !== null) {
                        continue;
                    }
                    if ($statusFilter === 'submitted' && $coverage === null) {
                        continue;
                    }
                    if (in_array($statusFilter, ['completed', 'partial', 'not_started'], true)
                        && $coverage?->status !== $statusFilter) {
                        continue;
                    }
                    $paper = $coverage === null
                        ? 'Pending teacher submission'
                        : ($coverage->status === 'completed'
                            ? $target->to_unit
                            : ($coverage->status === 'not_started' ? 'No units taught yet' : ($coverage->completed_to ?? 'Not entered')));
                    fputcsv($stream, SafeCsv::row([
                        $target->academicYear?->name, $target->term, $target->madrasaClass?->name,
                        $target->subject?->name, $teacher->name, $target->from_unit, $target->to_unit,
                        $coverage ? trim("{$coverage->completed_from} - {$coverage->completed_to}") : '',
                        $coverage?->status ?? 'pending', $paper, $coverage?->remarks,
                    ]));
                }
            }
            fclose($stream);
        }, 'syllabus-coverage.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function scopeToBranchAdmin($query, Request $request): void
    {
        if (app(TenantContext::class)->current()?->pivot?->role !== Tenant::ROLE_BRANCH_ADMIN) {
            return;
        }
        $branchId = app(\App\Support\StudentAccess::class)->authorizedBranchId($request->user());
        abort_unless($branchId !== null, 403);
        $query->whereHas('madrasaClass', fn ($classQuery) => $classQuery->where('branch_id', $branchId));
    }
}
