<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSubjectRequest;
use App\Http\Requests\Admin\UpdateSubjectRequest;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    public function index(Request $request, TenantContext $context): Response
    {
        Gate::authorize('viewAny', Subject::class);

        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $tenantId = (int) $tenant->getKey();

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive'])],
        ]);

        $branchId = app(StudentAccess::class)->branchLimit($request->user());
        $classes = MadrasaClass::query()
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->with('academicSession:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'is_active', 'academic_session_id', 'session'])
            ->map(fn (MadrasaClass $class) => [
                'id' => $class->id,
                'name' => $class->name,
                'type' => $class->type,
                'session' => $class->academicSession?->name ?? $class->session,
                'is_active' => $class->is_active,
            ]);

        $staffUsers = DB::table('tenant_user')
            ->join('users', 'users.id', '=', 'tenant_user.user_id')
            ->where('tenant_user.tenant_id', $tenantId)
            ->whereIn('tenant_user.role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
            ->when($branchId !== null, fn ($query) => $query->where('tenant_user.branch_id', $branchId))
            ->orderBy('users.name')
            ->get(['users.id', 'users.name']);

        $subjects = Subject::query()
            ->with([
                'class:id,name,type,academic_session_id,session',
                'class.academicSession:id,name',
                'teacher' => fn ($query) => $query->whereHas(
                    'tenants',
                    fn ($tenantQuery) => $tenantQuery->where('tenants.id', $tenantId),
                ),
            ])
            ->when(($filters['search'] ?? '') !== '', function ($query) use ($filters): void {
                $search = $filters['search'];
                $query->where(fn ($subjectQuery) => $subjectQuery
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%"));
            })
            ->when(isset($filters['class_id']), fn ($query) => $query->where('class_id', $filters['class_id']))
            ->when(($filters['status'] ?? 'all') !== 'all', fn ($query) => $query->where('is_active', $filters['status'] === 'active'))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(function (Subject $subject): array {
                $teacher = $subject->getRelation('teacher');

                return [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'code' => $subject->code,
                    'description' => $subject->description,
                    'category' => $subject->category,
                    'weekly_periods' => $subject->weekly_periods,
                    'class_id' => $subject->class_id,
                    'class_name' => $subject->class->name,
                    'class_type' => $subject->class->type,
                    'class_session' => $subject->class->academicSession?->name ?? $subject->class->session,
                    'teacher_id' => $subject->teacher_id,
                    'teacher_name' => $teacher instanceof User ? $teacher->name : '—',
                    'is_active' => $subject->is_active,
                    'total_marks' => $subject->total_marks,
                    'passing_marks' => $subject->passing_marks,
                    'unit_type' => $subject->unit_type,
                    'total_units' => $subject->total_units,
                    'created_at' => $subject->created_at?->toDateString(),
                ];
            });

        return Inertia::render('admin/subjects', [
            'subjects' => $subjects,
            'classes' => $classes,
            'staffUsers' => $staffUsers,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
                'status' => $filters['status'] ?? 'all',
            ],
        ]);
    }

    public function store(StoreSubjectRequest $request): RedirectResponse
    {
        $subject = DB::transaction(function () use ($request): Subject {
            $validated = $request->validated();
            $subject = Subject::create($validated);
            $tenantId = app(TenantContext::class)->current()?->getKey();
            DB::table('class_subject')->insert([
                'tenant_id' => $tenantId,
                'class_id' => $validated['class_id'],
                'subject_id' => $subject->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if (! empty($validated['teacher_id'])) {
                DB::table('teacher_subject')->insert([
                    'tenant_id' => $tenantId,
                    'teacher_id' => $validated['teacher_id'],
                    'subject_id' => $subject->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $subject;
        });
        Log::info('academic_subject.created', [
            'tenant_id' => $subject->tenant_id,
            'actor_id' => $request->user()->id,
            'subject_id' => $subject->id,
        ]);

        return back()->with('success', __('Subject created.'));
    }

    public function update(UpdateSubjectRequest $request, Subject $subject): RedirectResponse
    {
        DB::transaction(function () use ($request, $subject): void {
            $validated = $request->validated();
            $subject->update($validated);
            $tenantId = app(TenantContext::class)->current()?->getKey();
            DB::table('class_subject')->where('tenant_id', $tenantId)->where('subject_id', $subject->id)->delete();
            DB::table('class_subject')->insert([
                'tenant_id' => $tenantId,
                'class_id' => $validated['class_id'],
                'subject_id' => $subject->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('teacher_subject')->where('tenant_id', $tenantId)->where('subject_id', $subject->id)->delete();
            if (! empty($validated['teacher_id'])) {
                DB::table('teacher_subject')->insert([
                    'tenant_id' => $tenantId,
                    'teacher_id' => $validated['teacher_id'],
                    'subject_id' => $subject->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
        Log::info('academic_subject.updated', [
            'tenant_id' => $subject->tenant_id,
            'actor_id' => $request->user()->id,
            'subject_id' => $subject->id,
            'changed_fields' => array_keys($subject->getChanges()),
        ]);

        return back()->with('success', __('Subject updated.'));
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        Gate::authorize('delete', $subject);
        abort_if(
            $subject->results()->exists()
                || $subject->students()->exists(),
            422,
            'This subject cannot be deleted while students, exams, or result history are assigned.',
        );

        Log::info('academic_subject.deleted', [
            'tenant_id' => $subject->tenant_id,
            'actor_id' => request()->user()?->id,
            'subject_id' => $subject->id,
        ]);
        $subject->delete();

        return back()->with('success', __('Subject deleted.'));
    }
}
