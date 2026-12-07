<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StudentSectionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', MadrasaClass::class);
        $tenantId = app(TenantContext::class)->current()?->id;
        abort_unless($tenantId !== null, 403);
        $branchId = $request->user()->isBranchAdmin()
            ? app(StudentAccess::class)->authorizedBranchId($request->user())
            : null;

        return Inertia::render('admin/sections', [
            'sections' => StudentSection::query()
                ->with('class:id,name,academic_session_id,session', 'class.academicSession:id,name')
                ->withCount('students')
                ->when($branchId !== null, fn ($query) => $query->where(fn ($scope) => $scope->whereNull('branch_id')->orWhere('branch_id', $branchId)))
                ->orderBy('class_id')->orderBy('name')->get()
                ->map(fn (StudentSection $section) => [
                    'id' => $section->id,
                    'name' => $section->name,
                    'class_id' => $section->class_id,
                    'class_name' => $section->class?->name,
                    'class_session' => $section->class?->academicSession?->name ?? $section->class?->session,
                    'branch_id' => $section->branch_id,
                    'is_active' => $section->is_active,
                    'students_count' => $section->students_count,
                ]),
            'classes' => MadrasaClass::query()
                ->with('academicSession:id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'academic_session_id', 'session'])
                ->map(fn (MadrasaClass $class) => [
                    'id' => $class->id,
                    'name' => $class->name,
                    'session' => $class->academicSession?->name ?? $class->session,
                ]),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
            'canManage' => Gate::allows('create', MadrasaClass::class),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', MadrasaClass::class);
        $validated = $this->validateSection($request);
        StudentSection::create($validated);

        return back()->with('success', 'Section created.');
    }

    public function update(Request $request, StudentSection $section): RedirectResponse
    {
        Gate::authorize('update', $section->class);
        $section->update($this->validateSection($request, $section));

        return back()->with('success', 'Section updated.');
    }

    public function destroy(StudentSection $section): RedirectResponse
    {
        Gate::authorize('delete', $section->class);
        $section->delete();

        return back()->with('success', 'Section deleted.');
    }

    /** @return array{name: string, class_id: int, branch_id: int|null, is_active: bool} */
    private function validateSection(Request $request, ?StudentSection $section = null): array
    {
        $tenantId = app(TenantContext::class)->current()?->id;
        abort_unless($tenantId !== null, 403);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:60', Rule::unique('student_sections', 'name')
                ->where('tenant_id', $tenantId)
                ->where('class_id', $request->input('class_id'))
                ->ignore($section?->id)],
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'is_active' => ['boolean'],
        ]);
        if ($section !== null) {
            $validator->after(function ($validator) use ($request, $section): void {
                if ($validator->errors()->has('class_id')) {
                    return;
                }

                if ((int) $request->input('class_id') !== $section->class_id
                    && ($section->students()->exists() || $section->enrollments()->exists())) {
                    $validator->errors()->add(
                        'class_id',
                        'A section cannot be moved to another class after students or enrollment history are assigned.',
                    );
                }
            });
        }

        return $validator->validate();
    }
}
