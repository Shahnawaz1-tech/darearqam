<?php

namespace App\Http\Controllers;

use App\Models\StudentRemark;
use App\Models\User;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Staff write remarks about the students they may see. */
class RemarkController extends Controller
{
    public function __construct(
        private readonly ClassAccess $classes,
        private readonly StudentAccess $students,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'class_id' => ['nullable', 'integer'],
            'category' => ['nullable', Rule::in(StudentRemark::CATEGORIES)],
            'for_class' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        $students = $this->students->scopeStudents($user)
            ->when($filters['class_id'] ?? null, fn (Builder $query, $classId) => $query->where('students.class_id', $classId))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where('students.name', 'like', '%'.$search.'%'));

        return Inertia::render('remarks/index', [
            'remarks' => StudentRemark::query()
                ->with(['student:id,name,class_id,tenant_id', 'student.class:id,name,tenant_id', 'teacher:id,name'])
                ->whereIn('student_id', $students->select('students.id'))
                ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('category', $category))
                ->orderByDesc('date')->orderByDesc('id')
                ->paginate(20)->withQueryString()
                ->through(fn (StudentRemark $remark): array => [
                    'id' => $remark->id,
                    'student' => $remark->student?->name,
                    'className' => $remark->student?->class?->name,
                    'category' => $remark->category,
                    'body' => $remark->body,
                    'date' => $remark->date->toDateString(),
                    'teacher' => $remark->teacher?->name,
                    'canChange' => $this->mayChange($user, $remark),
                ]),
            'classes' => $this->classes->query($user)->active()->orderBy('name')->get(['id', 'name']),
            'students' => Inertia::optional(fn (): array => $this->classes->students($user, (int) ($filters['for_class'] ?? 0))),
            'categories' => StudentRemark::CATEGORIES,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'class_id' => isset($filters['class_id']) ? (string) $filters['class_id'] : '',
                'category' => $filters['category'] ?? '',
            ],
            'today' => $this->context->today()->toDateString(),
            'base' => $request->routeIs('teacher.*') ? '/teacher/remarks' : '/admin/remarks',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['student_id' => ['required', 'integer'], ...$this->rules()]);
        $student = $this->students->scopeStudents($request->user())->whereKey($data['student_id'])->first();
        abort_if($student === null, 403);
        StudentRemark::query()->create([...$data, 'teacher_id' => $request->user()->id]);

        return back()->with('success', __('Remark saved.'));
    }

    public function update(Request $request, StudentRemark $remark): RedirectResponse
    {
        $this->authorizeRemark($request, $remark);
        $remark->update($request->validate($this->rules()));

        return back()->with('success', __('Remark saved.'));
    }

    public function destroy(Request $request, StudentRemark $remark): RedirectResponse
    {
        $this->authorizeRemark($request, $remark);
        $remark->delete();

        return back()->with('success', __('Remark deleted.'));
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'category' => ['required', Rule::in(StudentRemark::CATEGORIES)],
            'body' => ['required', 'string', 'max:2000'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->context->today()->toDateString()],
        ];
    }

    private function authorizeRemark(Request $request, StudentRemark $remark): void
    {
        $user = $request->user();
        abort_unless($this->mayChange($user, $remark), 403);
        abort_unless($this->students->scopeStudents($user)->whereKey($remark->student_id)->exists(), 403);
    }

    /** A teacher changes only their own remarks; admins may correct any. */
    private function mayChange(User $user, StudentRemark $remark): bool
    {
        return $remark->teacher_id === $user->id || $user->isMadrasaAdmin() || $user->isBranchAdmin();
    }
}
