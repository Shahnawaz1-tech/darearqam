<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\Teacher\UpdateSubjectRequest;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
        $userId = (int) $request->user()->id;
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $classIds = DB::table('teacher_class')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->pluck('class_id')
            ->all();

        $subjects = Subject::query()
            ->with(['class:id,name,type'])
            ->where(function (Builder $query) use ($userId, $classIds): void {
                $query->where('teacher_id', $userId);
                if ($classIds !== []) {
                    $query->orWhereIn('class_id', $classIds);
                }
            })
            ->when(($filters['search'] ?? '') !== '', function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where(fn (Builder $subjectQuery) => $subjectQuery
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%"));
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $pageClassIds = $subjects->getCollection()->map(fn (Subject $subject): int => (int) $subject->class_id)->unique()->all();
        $studentCounts = $pageClassIds === [] ? collect() : $this->learning($request, $pageClassIds)
            ->toBase()->selectRaw('class_id, COUNT(*) as aggregate')->groupBy('class_id')->pluck('aggregate', 'class_id');

        $subjects->through(fn (Subject $subject): array => [
            'id' => $subject->id,
            'name' => $subject->name,
            'code' => $subject->code,
            'description' => $subject->description,
            'class_id' => $subject->class_id,
            'class_name' => $subject->class->name,
            'class_type' => $subject->class->type,
            'is_active' => $subject->is_active,
            'total_marks' => $subject->total_marks,
            'is_mine' => (int) $subject->teacher_id === $userId,
            'student_count' => (int) $studentCounts->get($subject->class_id, 0),
        ]);

        return Inertia::render('teacher/subjects', [
            'subjects' => $subjects,
            'filters' => ['search' => $filters['search'] ?? ''],
        ]);
    }

    public function update(UpdateSubjectRequest $request, Subject $subject): RedirectResponse
    {
        $subject->update($request->validated());

        return back()->with('success', __('Subject updated.'));
    }

    public function students(Request $request, Subject $subject): Response
    {
        Gate::authorize('view', $subject);

        $class = $subject->class;

        $students = $this->learning($request, [$class->id])
            ->orderBy('name')->orderBy('id')
            ->paginate(25, ['id', 'name', 'roll_number'])
            ->withQueryString()
            ->through(fn (Student $student): array => [
                'id' => $student->id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
            ]);

        return Inertia::render('teacher/subject-students', [
            'subject' => [
                'id' => $subject->id,
                'name' => $subject->name,
                'code' => $subject->code,
            ],
            'class' => [
                'id' => $class->id,
                'name' => $class->name,
                'session' => $class->session,
            ],
            'students' => $students,
        ]);
    }

    /**
     * The students in these classes now: the same ones as in the register of the teacher.
     *
     * @param  array<int, int>  $classIds
     * @return Builder<Student>
     */
    private function learning(Request $request, array $classIds): Builder
    {
        $branchId = $request->user()->branch_id;

        return Student::query()->active()->whereIn('class_id', $classIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId));
    }
}
