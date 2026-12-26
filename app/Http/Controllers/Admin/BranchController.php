<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BranchService;
use App\Support\AccountProtection;
use App\Support\BranchMembership;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    /** Roles a branch limits. Owners and admins always see the whole madrasa. */
    private const BRANCH_ROLES = [Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER, Tenant::ROLE_ACCOUNTANT];

    public function __construct(
        private readonly TenantContext $context,
        private readonly BranchService $branches,
        private readonly BranchMembership $memberships,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('create', Branch::class);
        $tenant = $this->tenant();

        $classCounts = MadrasaClass::query()->whereNotNull('branch_id')
            ->selectRaw('branch_id, count(*) as total')->groupBy('branch_id')->pluck('total', 'branch_id');
        $studentCounts = Student::query()->whereNotNull('branch_id')
            ->selectRaw('branch_id, count(*) as total')->groupBy('branch_id')->pluck('total', 'branch_id');
        $staffCounts = PlatformDatabase::table('tenant_user')->where('tenant_id', $tenant->id)->whereNotNull('branch_id')
            ->selectRaw('branch_id, count(*) as total')->groupBy('branch_id')->pluck('total', 'branch_id');

        return Inertia::render('admin/branches', [
            'branches' => Branch::query()->orderBy('name')->get()->map(fn (Branch $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'active' => (bool) $branch->is_active,
                'classes' => (int) ($classCounts[$branch->id] ?? 0),
                'students' => (int) ($studentCounts[$branch->id] ?? 0),
                'staff' => (int) ($staffCounts[$branch->id] ?? 0),
                'canDelete' => ! $this->branches->isUsed($branch),
            ]),
            'classes' => MadrasaClass::query()->withCount('students')->orderBy('name')->get()
                ->map(fn (MadrasaClass $class): array => [
                    'id' => $class->id,
                    'name' => $class->name,
                    'session' => $class->session,
                    'branchId' => $class->branch_id,
                    'students' => (int) $class->getAttribute('students_count'),
                ]),
            'people' => $tenant->users()->wherePivotIn('role', self::BRANCH_ROLES)->get(['users.id', 'users.name', 'users.email'])
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->pivot->role,
                    'branchId' => $user->pivot->branch_id === null ? null : (int) $user->pivot->branch_id,
                ]),
            'canAppoint' => $this->isOwner($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Branch::class);

        $data = $this->validated($request);
        // In one step with the count of the plan's branches.
        DB::transaction(fn (): Branch => Branch::create([...$data, 'tenant_id' => $this->tenant()->id]));

        return back()->with('success', __('Branch created.'));
    }

    public function update(Request $request, Branch $branch): RedirectResponse
    {
        Gate::authorize('update', $branch);

        $data = $this->validated($request, $branch);
        DB::transaction(fn (): bool => $branch->update($data));

        return back()->with('success', __('Branch updated.'));
    }

    public function destroy(Branch $branch): RedirectResponse
    {
        Gate::authorize('delete', $branch);

        DB::transaction(function () use ($branch): void {
            if ($this->branches->isUsed($branch)) {
                throw ValidationException::withMessages([
                    'branch' => __('This branch has classes, students or staff. Move them first, or make the branch inactive.'),
                ]);
            }
            $branch->delete();
        });

        return back()->with('success', __('Branch deleted.'));
    }

    public function moveClass(Request $request, MadrasaClass $class): RedirectResponse
    {
        Gate::authorize('create', Branch::class);

        $moved = $this->branches->moveClass($class, $this->chosenBranch($request, $class->branch_id), $request->user());

        return back()->with('success', __('Class branch saved. Students moved: :count', ['count' => $moved]));
    }

    public function assignPerson(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('create', Branch::class);
        $tenant = $this->tenant();
        $member = $tenant->users()->whereKey($user->id)->wherePivotIn('role', self::BRANCH_ROLES)->first();
        abort_if($member === null, 404);

        $request->validate(['branch_admin' => ['sometimes', 'boolean']]);
        $role = (string) $member->pivot->role;
        $branch = $this->chosenBranch($request, $member->pivot->branch_id);
        $appoint = $request->has('branch_admin')
            ? $request->boolean('branch_admin')
            : $role === Tenant::ROLE_BRANCH_ADMIN;

        // Branch admins are appointed, moved and removed by the owner only.
        if ($appoint || $role === Tenant::ROLE_BRANCH_ADMIN) {
            abort_unless($this->isOwner($request->user()), 403);
        }
        if ($appoint && $branch === null) {
            throw ValidationException::withMessages(['branch_id' => __('A branch admin needs a branch.')]);
        }

        $newRole = match (true) {
            $appoint => Tenant::ROLE_BRANCH_ADMIN,
            $role === Tenant::ROLE_BRANCH_ADMIN => Tenant::ROLE_STAFF,
            default => $role,
        };

        DB::transaction(function () use ($tenant, $user, $branch, $role, $newRole): void {
            if ($newRole !== $role) {
                abort_if(AccountProtection::isProtected($user, $role), 403);
                $tenant->users()->updateExistingPivot($user->id, ['role' => $newRole]);
            }
            $this->memberships->assign($tenant, $user, $branch);
        });

        return back()->with('success', __('Saved.'));
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->current();
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }

    private function isOwner(User $user): bool
    {
        return $user->tenants()->whereKey($this->tenant()->id)->wherePivot('role', Tenant::ROLE_OWNER)->exists();
    }

    /** @return array{name: string, is_active: bool} */
    private function validated(Request $request, ?Branch $branch = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('branches', 'name')
                ->where('tenant_id', $this->tenant()->id)->ignore($branch?->id)],
            'is_active' => ['required', 'boolean'],
        ]);

        return ['name' => $data['name'], 'is_active' => (bool) $data['is_active']];
    }

    /** The branch in the request: one of this madrasa's, and active unless it is the current one. */
    private function chosenBranch(Request $request, mixed $currentId): ?Branch
    {
        $data = $request->validate([
            'branch_id' => ['present', 'nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $this->tenant()->id)],
        ]);
        if ($data['branch_id'] === null) {
            return null;
        }

        $branch = Branch::query()->findOrFail((int) $data['branch_id']);
        if (! $branch->is_active && (int) $currentId !== $branch->id) {
            throw ValidationException::withMessages(['branch_id' => __('This branch is inactive.')]);
        }

        return $branch;
    }
}
