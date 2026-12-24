<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Academics\SaveDepartmentRequest;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDepartment;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Services\Academics\AcademicLog;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Departments (Hifz, Nazra, Dars-e-Nizami and so on). They are the same records
 * the admission form offers. A department is open to every branch; the page
 * shows in which branches it has classes.
 */
class DepartmentController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly AcademicLog $log, private readonly StudentAccess $access) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AdmissionDepartment::class);
        $branchId = $this->access->branchLimit($this->user($request));
        $search = $this->text($request, 'search');
        $status = in_array($value = $this->text($request, 'status', 10), ['active', 'inactive'], true) ? $value : '';

        $classes = MadrasaClass::query()->whereNull('archived_at')->whereNotNull('department_id')->with('branch:id,name')
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->withCount(['students as active_students' => fn (Builder $query) => $query->where('status', 'active')])
            ->get()->groupBy('department_id');
        $subjects = Subject::idsByClass($classes->flatten()->pluck('id')->all());

        return Inertia::render('admin/departments', [
            'departments' => AdmissionDepartment::query()
                ->when($status !== '', fn (Builder $query) => $query->where('is_active', $status === 'active'))
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                    ->where('name', 'like', $this->like($search))->orWhere('name_ur', 'like', $this->like($search))
                    ->orWhere('name_ar', 'like', $this->like($search))->orWhere('code', 'like', $this->like($search))))
                ->orderBy('sort_order')->orderBy('name')->get()
                ->map(function (AdmissionDepartment $department) use ($classes, $subjects): array {
                    $own = $classes->get($department->id, collect());

                    return [
                        'id' => $department->id,
                        'label' => $department->localName(),
                        'name' => $department->name,
                        'name_ur' => $department->name_ur,
                        'name_ar' => $department->name_ar,
                        'code' => $department->code,
                        'description' => $department->getAttribute('description'),
                        'sort_order' => (int) $department->getAttribute('sort_order'),
                        'is_active' => (bool) $department->getAttribute('is_active'),
                        'classes' => $own->count(),
                        'subjects' => $subjects->only($own->pluck('id')->all())->flatten()->unique()->count(),
                        'students' => (int) $own->sum('active_students'),
                        'branches' => $own->pluck('branch.name')->filter()->unique()->sort()->values(),
                    ];
                }),
            'filters' => ['search' => $search, 'status' => $status],
            'canManage' => Gate::allows('create', AdmissionDepartment::class),
        ]);
    }

    public function store(SaveDepartmentRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $department = AdmissionDepartment::create($this->fields($request->validated()));
            $this->log->record('created', $department, $this->user($request));
        });

        return back()->with('success', __('Department created.'));
    }

    public function update(SaveDepartmentRequest $request, AdmissionDepartment $department): RedirectResponse
    {
        DB::transaction(function () use ($request, $department): void {
            $department->update($this->fields($request->validated()));
            $changed = array_values(array_diff(array_keys($department->getChanges()), ['updated_at']));
            if ($changed !== []) {
                $this->log->record('updated', $department, $this->user($request), ['changed' => $changed]);
            }
        });

        return back()->with('success', __('Department updated.'));
    }

    public function destroy(Request $request, AdmissionDepartment $department): RedirectResponse
    {
        Gate::authorize('delete', $department);
        $this->refuseIf(
            $department->classes()->exists() || AdmissionApplication::query()->where('department_id', $department->id)->exists(),
            __('This department has classes or admission applications, so it cannot be deleted. Switch it off instead.'),
        );
        DB::transaction(function () use ($request, $department): void {
            $this->log->record('deleted', $department, $this->user($request));
            $department->delete();
        });

        return back()->with('success', __('Department deleted.'));
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function fields(array $validated): array
    {
        return [...$validated, 'sort_order' => $validated['sort_order'] ?? 0];
    }
}
