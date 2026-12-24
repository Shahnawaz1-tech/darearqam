<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Academics\AcademicLog;
use App\Services\Academics\AcademicOptions;
use App\Services\Academics\AcademicPresenter;
use App\Services\Academics\TeacherAssignments;
use App\Services\Academics\TeacherWorkload;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Who teaches what: the work of every teacher, the open roles and the history. */
class TeacherAssignmentController extends Controller
{
    use ActsInMadrasa;

    private const NAMED = ['class_teacher', 'section_teacher', 'assistant_teacher', 'subject_teacher'];

    public function __construct(private readonly TeacherAssignments $teachers, private readonly StudentAccess $access) {}

    public function index(Request $request, TeacherWorkload $workload, AcademicOptions $options, ClassAccess $classes): Response
    {
        Gate::authorize('viewAny', User::class);
        $user = $this->user($request);
        $branchId = $this->access->branchLimit($user);
        $view = $this->text($request, 'view', 10) === 'history' ? 'history' : 'workload';
        $filters = [
            'teacher_id' => $this->number($request, 'teacher_id'),
            'class_id' => $this->number($request, 'class_id'),
            'role' => in_array($role = $this->text($request, 'role', 20), TeacherAssignment::ROLES, true) ? $role : '',
        ];
        $visible = $classes->query($user);

        return Inertia::render('admin/teacher-assignments', [
            'view' => $view,
            'filters' => $filters,
            'workload' => $view === 'workload' ? $workload->rows($branchId) : null,
            'vacancies' => $view === 'workload' ? $workload->vacancies((clone $visible)->active()->pluck('classes.id')->all()) : null,
            'history' => $view === 'history' ? TeacherAssignment::query()
                ->whereIn('class_id', (clone $visible)->select('classes.id'))
                ->with(['teacher:id,name', 'class:id,name', 'section:id,name', 'subject:id,name'])
                ->when($filters['teacher_id'] !== '', fn (Builder $query) => $query->where('user_id', $filters['teacher_id']))
                ->when($filters['class_id'] !== '', fn (Builder $query) => $query->where('class_id', $filters['class_id']))
                ->when($filters['role'] !== '', fn (Builder $query) => $query->where('role', $filters['role']))
                ->orderByDesc('started_on')->orderByDesc('id')->paginate(25)->withQueryString()
                ->through(AcademicPresenter::assignment(...)) : null,
            'classes' => $options->classes($user, archived: $view === 'history'),
            'subjects' => Subject::query()->active()->with('classes:id')->orderBy('name')->get()->map(fn (Subject $subject): array => [
                'id' => $subject->id, 'name' => $subject->name, 'teacher_id' => $subject->teacher_id,
                'class_ids' => $subject->classes->modelKeys() === [] ? [$subject->class_id] : $subject->classes->modelKeys(),
            ])->filter(fn (array $subject): bool => $branchId === null || (clone $visible)->whereKey($subject['class_ids'])->exists())->values(),
            'staffUsers' => $this->teachers->options($branchId),
            'canManage' => Gate::allows('create', MadrasaClass::class),
        ]);
    }

    /** Gives a role to a teacher, or takes it away when no teacher is chosen. */
    public function store(Request $request, AcademicLog $log): RedirectResponse
    {
        Gate::authorize('create', MadrasaClass::class);
        $tenantId = $this->tenant()->id;
        $data = $request->validate([
            'role' => ['required', Rule::in(self::NAMED)],
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)->where('is_active', true)],
            'section_id' => ['required_if:role,section_teacher,assistant_teacher', 'nullable', 'integer', Rule::exists('student_sections', 'id')
                ->where('tenant_id', $tenantId)->where('class_id', $request->input('class_id'))->where('is_active', true)],
            'subject_id' => ['required_if:role,subject_teacher', 'nullable', 'integer', Rule::exists('subjects', 'id')->where('tenant_id', $tenantId)->where('is_active', true)],
            'user_id' => ['nullable', 'integer'],
        ]);
        $by = $this->user($request);
        $teacherId = isset($data['user_id']) ? (int) $data['user_id'] : null;

        DB::transaction(function () use ($data, $teacherId, $by, $log): void {
            $class = MadrasaClass::query()->whereKey($data['class_id'])->lockForUpdate()->firstOrFail();
            $refusal = $teacherId === null ? null : $this->teachers->refuse($teacherId, $class->branch_id);
            if ($refusal !== null) {
                throw ValidationException::withMessages(['user_id' => $refusal]);
            }

            $record = match ($data['role']) {
                'class_teacher' => $class,
                'subject_teacher' => Subject::query()->findOrFail((int) $data['subject_id']),
                default => StudentSection::query()->findOrFail((int) $data['section_id']),
            };
            $classIds = [$class->id];
            if ($record instanceof MadrasaClass) {
                $record->update(['class_teacher_id' => $teacherId]);
            } elseif ($record instanceof Subject) {
                $classIds = [...$classIds, ...$this->subjectTeacher($record, $class, $teacherId)];
            } else {
                $this->sectionTeacher($record, (string) $data['role'], $teacherId);
            }
            $this->teachers->syncMany($classIds, $by);
            $log->record($teacherId === null ? 'teacher_removed' : 'teacher_assigned', $record, $by, ['role' => $data['role'], 'teacher_id' => $teacherId]);
        });

        return back()->with('success', $teacherId === null ? __('The role is free now.') : __('Teacher assigned.'));
    }

    private function sectionTeacher(StudentSection $section, string $role, ?int $teacherId): void
    {
        [$column, $other] = $role === 'section_teacher' ? ['teacher_id', 'assistant_teacher_id'] : ['assistant_teacher_id', 'teacher_id'];
        if ($teacherId !== null && $section->getAttribute($other) === $teacherId) {
            throw ValidationException::withMessages(['user_id' => __('This teacher already has the other role in this section.')]);
        }
        $section->update([$column => $teacherId]);
    }

    /** @return list<int> The classes the subject is taught in. */
    private function subjectTeacher(Subject $subject, MadrasaClass $class, ?int $teacherId): array
    {
        $classIds = array_values(array_unique([$subject->class_id, ...$subject->classes()->pluck('classes.id')->map(intval(...))->all()]));
        if (! in_array($class->id, $classIds, true)) {
            throw ValidationException::withMessages(['subject_id' => __('This subject is not taught in the chosen class.')]);
        }
        $before = $subject->teacher_id;
        $subject->update(['teacher_id' => $teacherId]);
        if ($before !== null && $before !== $teacherId) {
            DB::table('teacher_subject')->where('tenant_id', $subject->tenant_id)->where('subject_id', $subject->id)->where('teacher_id', $before)->delete();
        }
        if ($teacherId !== null) {
            DB::table('teacher_subject')->insertOrIgnore([
                'tenant_id' => $subject->tenant_id, 'teacher_id' => $teacherId, 'subject_id' => $subject->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $classIds;
    }
}
