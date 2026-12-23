<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Services\StudentLoginLinks;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Link existing parent and student logins to a student who is already admitted. */
class StudentLoginController extends Controller
{
    private const array TYPES = ['parent' => Tenant::ROLE_PARENT, 'student' => Tenant::ROLE_STUDENT];

    public function __construct(private readonly TenantContext $context, private readonly StudentLoginLinks $links) {}

    public function index(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('update', $student);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'q' => ['required', 'string', 'min:2', 'max:150'],
        ]);

        return response()->json(['results' => $this->links->search(
            $this->tenant(),
            $student,
            self::TYPES[$data['type']],
            trim($data['q']),
            ! app(StudentAccess::class)->seesWholeMadrasa($request->user()),
        )]);
    }

    public function store(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('update', $student);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'email' => ['required', 'string', 'max:255'],
            'guardian_id' => ['nullable', 'integer', Rule::exists('student_guardians', 'id')
                ->where('tenant_id', $this->tenant()->id)->where('student_id', $student->id)],
            'relationship' => [Rule::requiredIf(fn (): bool => $request->input('type') === 'parent' && ! $request->filled('guardian_id')), 'nullable', 'string', 'max:50'],
        ]);

        if ($data['type'] === 'parent') {
            $guardianId = isset($data['guardian_id']) ? (int) $data['guardian_id'] : null;
            $this->links->linkParent($this->tenant(), $student, $data['email'], $guardianId, $data['relationship'] ?? null, $request->user());
        } else {
            $this->links->linkStudent($this->tenant(), $student, $data['email'], $request->user());
        }

        return back()->with('success', __('Login linked.'));
    }

    public function destroyStudent(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('update', $student);
        $this->links->unlinkStudent($student, $request->user());

        return back()->with('success', __('Login removed from this student.'));
    }

    public function destroyParent(Request $request, Student $student, StudentGuardian $guardian): RedirectResponse
    {
        Gate::authorize('update', $student);
        abort_unless((int) $guardian->student_id === (int) $student->id, 404);
        $this->links->unlinkParent($student, $guardian, $request->user());

        return back()->with('success', __('Login removed from this student.'));
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->current();
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }
}
