<?php

namespace App\Http\Controllers\Admin;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\RegistrationStatusNotification;
use App\Services\PlanLimits;
use App\Services\StudentAccountProvisioner;
use App\Support\AccountProtection;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserApprovalController
{
    public function index(Request $request, TenantContext $context): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        Gate::authorize('review-registrations');

        $query = User::query()->where('registration_tenant_id', $tenant->id)
            ->whereIn('registration_status', ['pending', 'approved', 'rejected', 'suspended']);
        if ($this->isTeacher($request, $tenant)) {
            $query->whereIn('registration_role', [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT])
                ->whereDoesntHave('tenants', fn ($members) => $members->where('tenants.id', $tenant->id)
                    ->whereIn('tenant_user.role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER]));
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
        }
        if ($role = $request->query('role')) {
            $query->where('registration_role', $role);
        }
        if ($status = $request->query('status')) {
            $query->where('registration_status', $status);
        }

        $countsQuery = User::query()->where('registration_tenant_id', $tenant->id)
            ->whereIn('registration_status', ['pending', 'approved', 'rejected', 'suspended']);
        if ($this->isTeacher($request, $tenant)) {
            $countsQuery->whereIn('registration_role', [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT])
                ->whereDoesntHave('tenants', fn ($members) => $members->where('tenants.id', $tenant->id)
                    ->whereIn('tenant_user.role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER]));
        }
        $counts = $countsQuery
            ->selectRaw("COUNT(*) as total, SUM(registration_status = 'pending') as pending, SUM(registration_status = 'approved') as approved, SUM(registration_status = 'rejected') as rejected, SUM(registration_status = 'suspended') as suspended")
            ->first();

        return Inertia::render('admin/user-approvals', [
            'users' => $query->orderByDesc('created_at')->paginate(15)->withQueryString()->through(fn (User $user): array => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'phone' => $user->phone, 'role' => $user->registration_role,
                'status' => $user->registration_status, 'created_at' => $user->created_at?->toISOString(),
            ]),
            'counts' => $counts,
            'filters' => $request->only('search', 'role', 'status'),
        ]);
    }

    public function show(Request $request, User $user, TenantContext $context): Response
    {
        $this->authorizeTenant($request, $user, $context);

        return Inertia::render('admin/user-approval-detail', [
            'user' => $user->only(['id', 'name', 'email', 'phone', 'registration_role', 'registration_status', 'created_at', 'approved_at', 'rejected_at', 'rejection_reason', 'suspension_reason']),
            // Entries without a madrasa are older than the column. Another madrasa's are not shown.
            'history' => PlatformDatabase::table('user_approval_logs')->where('user_id', $user->id)
                ->where(fn ($log) => $log->whereNull('tenant_id')->orWhere('tenant_id', $context->current()?->getKey()))
                ->latest()->get(['action', 'previous_status', 'new_status', 'reason', 'created_at']),
            'canSuspend' => ! $this->isTeacher($request, $context->current()),
        ]);
    }

    public function update(Request $request, User $user, TenantContext $context, StudentAccountProvisioner $studentAccounts): RedirectResponse
    {
        $this->authorizeTenant($request, $user, $context);
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject,suspend,reactivate'],
            'reason' => ['required_if:action,reject,suspend', 'nullable', 'string', 'max:2000'],
        ]);
        $actor = $request->user();
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        // Teachers review new registrations only; an existing account is changed by an admin.
        abort_if(in_array($data['action'], ['suspend', 'reactivate'], true) && $this->isTeacher($request, $tenant), 403);
        $roleInTenant = $tenant->users()->whereKey($user->id)->first()?->pivot?->role;
        abort_if($user->is($actor) || AccountProtection::isProtected($user, $roleInTenant), 403);
        // Suspension is stored on the global account, so it would reach other madrasas.
        if (in_array($data['action'], ['suspend', 'reactivate'], true) && AccountProtection::isShared($user, $tenant)) {
            throw ValidationException::withMessages(['action' => __('This account is also used in another madrasa. Stop its access to this madrasa on the Users page.')]);
        }
        $from = $user->registration_status;
        $action = $data['action'];
        $to = match ($action) {
            'approve', 'reactivate' => 'approved', 'reject' => 'rejected', 'suspend' => 'suspended'
        };

        if ($action === 'approve' && $from !== 'pending') {
            throw ValidationException::withMessages(['action' => __('Only pending registrations can be approved.')]);
        }
        if ($action === 'reject' && $from !== 'pending') {
            throw ValidationException::withMessages(['action' => __('Only pending registrations can be rejected.')]);
        }
        if ($action === 'suspend' && $from !== 'approved') {
            throw ValidationException::withMessages(['action' => __('Only approved accounts can be suspended.')]);
        }
        if ($action === 'reactivate' && $from !== 'suspended') {
            throw ValidationException::withMessages(['action' => __('Only suspended accounts can be reactivated.')]);
        }

        DB::transaction(function () use ($user, $actor, $action, $to, $from, $data, $studentAccounts): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($user->registration_status !== $from) {
                throw ValidationException::withMessages(['action' => __('This registration was already reviewed. Refresh and try again.')]);
            }
            $user->registration_status = $to;
            if ($action === 'approve') {
                $user->approved_by = $actor->id;
                $user->approved_at = now();
                $tenant = Tenant::query()->findOrFail($user->registration_tenant_id);
                if (! $tenant->users()->whereKey($user->id)->exists()) {
                    $tenant->users()->attach($user->id, ['role' => $user->registration_role]);
                }
            }
            if ($action === 'reject') {
                $user->rejected_by = $actor->id;
                $user->rejected_at = now();
                $user->rejection_reason = $data['reason'];
            }
            if ($action === 'suspend') {
                $user->is_active = false;
                $user->suspension_reason = $data['reason'];
                if (config('session.driver') === 'database') {
                    PlatformDatabase::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                }
            }
            if ($action === 'reactivate') {
                app(PlanLimits::class)->ensureRoomToReturn((int) $user->registration_tenant_id, $user);
                $user->is_active = true;
                $user->suspension_reason = null;
            }
            $user->save();
            if ($action === 'approve' && $user->registration_role === Tenant::ROLE_STUDENT) {
                $studentAccounts->ensureStudentRecord($user, $tenant, app(TenantContext::class));
            }
            PlatformDatabase::table('user_approval_logs')->insert([
                'user_id' => $user->id, 'performed_by' => $actor->id, 'action' => $action,
                'tenant_id' => $user->registration_tenant_id,
                'previous_status' => $from, 'new_status' => $to, 'reason' => $data['reason'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        try {
            $user->notify(new RegistrationStatusNotification($action, $data['reason'] ?? null));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return to_route('admin.users.index')->with('success', __('Registration status updated.'));
    }

    private function authorizeTenant(Request $request, User $user, TenantContext $context): void
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        Gate::authorize('review-registrations');
        abort_unless((int) $user->registration_tenant_id === (int) $tenant->id, 404);
        if ($this->isTeacher($request, $tenant)) {
            $membership = $tenant->users()->whereKey($user->id)->first();
            $role = $membership?->pivot?->role ?? $user->registration_role;
            abort_unless(in_array($role, [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT], true), 403);
        }
    }

    private function isTeacher(Request $request, Tenant $tenant): bool
    {
        return $request->user()->tenants()->whereKey($tenant->id)
            ->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])->exists();
    }
}
