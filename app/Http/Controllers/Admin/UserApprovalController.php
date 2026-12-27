<?php

namespace App\Http\Controllers\Admin;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\RegistrationStatusNotification;
use App\Services\PlanLimits;
use App\Services\StudentAccountProvisioner;
use App\Support\AccountProtection;
use App\Support\WaitingRegistrations;
use App\Tenancy\MadrasaHost;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserApprovalController
{
    private const STATUSES = ['pending', 'approved', 'rejected', 'suspended'];

    /** What people can register as. */
    private const ROLES = [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_STAFF];

    public function index(Request $request, TenantContext $context): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        Gate::authorize('review-registrations');

        $registrations = app(WaitingRegistrations::class)->for($request->user(), $tenant)->whereIn('registration_status', self::STATUSES);
        $counts = (clone $registrations)->toBase()->groupBy('registration_status')
            ->selectRaw('registration_status, COUNT(*) as total')->pluck('total', 'registration_status')
            ->map(fn (mixed $total): int => (int) $total);

        $search = is_string($search = $request->query('search')) ? trim($search) : '';
        $role = in_array($role = $request->query('role'), self::ROLES, true) ? $role : '';
        // The page is for those who wait, until somebody asks for the others.
        $status = in_array($status = $request->query('status'), [...self::STATUSES, 'all'], true) ? $status : 'pending';
        $query = $registrations
            ->when($search !== '', fn ($found) => $found->where(fn ($words) => $words->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")))
            ->when($role !== '', fn ($found) => $found->where('registration_role', $role))
            ->when($status !== 'all', fn ($found) => $found->where('registration_status', $status));

        return Inertia::render('admin/user-approvals', [
            'users' => $query->orderByDesc('created_at')->orderByDesc('id')->paginate(15)->withQueryString()->through(fn (User $user): array => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'phone' => $user->phone, 'role' => $user->registration_role, 'avatar' => $user->avatar,
                'status' => $user->registration_status, 'created_at' => $user->created_at?->toISOString(),
                'email_confirmed' => $user->hasVerifiedEmail(),
                'reason' => $this->reason($user),
            ]),
            'counts' => ['all' => $counts->sum(), ...collect(self::STATUSES)->mapWithKeys(fn (string $one): array => [$one => $counts->get($one, 0)])],
            'filters' => ['search' => $search, 'role' => $role, 'status' => $status],
            'registrationLink' => MadrasaHost::registration($tenant),
        ]);
    }

    public function show(Request $request, User $user, TenantContext $context): Response
    {
        $this->authorizeTenant($request, $user, $context);

        return Inertia::render('admin/user-approval-detail', [
            'user' => [
                ...$user->only(['id', 'name', 'email', 'phone', 'avatar', 'registration_role', 'registration_status', 'created_at']),
                'email_confirmed' => $user->hasVerifiedEmail(),
                'reason' => $this->reason($user),
            ],
            // Entries without a madrasa are older than the column. Another madrasa's are not shown.
            'history' => PlatformDatabase::table('user_approval_logs')->where('user_id', $user->id)
                ->leftJoin('users as reviewer', 'reviewer.id', '=', 'user_approval_logs.performed_by')
                ->where(fn ($log) => $log->whereNull('user_approval_logs.tenant_id')->orWhere('user_approval_logs.tenant_id', $context->current()?->getKey()))
                ->latest('user_approval_logs.created_at')->latest('user_approval_logs.id')
                ->get(['user_approval_logs.action', 'user_approval_logs.new_status', 'user_approval_logs.reason', 'user_approval_logs.created_at', 'reviewer.name as by'])
                // Saved in UTC. Without saying so the browser would read it as its own time.
                ->map(fn (object $entry): array => [...(array) $entry, 'created_at' => Carbon::parse($entry->created_at, 'UTC')->toISOString()]),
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

        // Back to the list it was answered from, to go on with the next one.
        $answered = str_starts_with(url()->previousPath(), '/admin/user') ? back() : to_route('admin.users.index');

        return $answered->with('success', __('Registration status updated.'));
    }

    /** Why this person may not come in, as it was written to them. */
    private function reason(User $user): ?string
    {
        return match ($user->registration_status) {
            'rejected' => $user->rejection_reason,
            'suspended' => $user->suspension_reason,
            default => null,
        };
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
