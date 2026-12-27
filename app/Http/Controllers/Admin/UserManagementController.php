<?php

namespace App\Http\Controllers\Admin;

use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use App\Services\Academics\TeacherAssignments;
use App\Services\AccountSuspension;
use App\Support\AccountProtection;
use App\Support\BranchMembership;
use App\Support\StudentAccess;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\MadrasaHost;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserManagementController
{
    private const EDITABLE_ROLES = [Tenant::ROLE_MEMBER, Tenant::ROLE_STAFF, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_COMPUTER_OPERATOR];

    /** The tabs of the list, each with the roles in it. */
    private const GROUPS = [
        'student' => [Tenant::ROLE_STUDENT],
        'staff' => [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER],
        'parent' => [Tenant::ROLE_PARENT],
        'accountant' => [Tenant::ROLE_ACCOUNTANT],
        'computer_operator' => [Tenant::ROLE_COMPUTER_OPERATOR],
        'management' => [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN],
    ];

    /** How an account stands here. See standing(). */
    private const STANDINGS = ['pending', 'approved', 'rejected', 'suspended'];

    public function index(Request $request, TenantContext $context): Response
    {
        $tenant = $this->adminTenant($context);
        $search = $this->text($request, 'search');
        $role = $this->text($request, 'role', array_keys(self::GROUPS));
        $status = $this->text($request, 'status', self::STANDINGS);
        $teacher = $this->isTeacher($request, $tenant);
        $baseQuery = User::query()
            ->where(function ($query) use ($tenant): void {
                $query->whereHas('tenants', fn ($members) => $members->where('tenants.id', $tenant->id))
                    ->orWhere('registration_tenant_id', $tenant->id);
            })
            ->when($teacher, fn ($users) => $users->where(function ($visible) use ($tenant): void {
                $visible->whereHas('tenants', fn ($members) => $members->where('tenants.id', $tenant->id)->whereIn('tenant_user.role', [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT]))
                    ->orWhere(fn ($registration) => $registration
                        ->where('registration_tenant_id', $tenant->id)
                        ->whereIn('registration_role', [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT])
                        ->whereDoesntHave('tenants', fn ($members) => $members->where('tenants.id', $tenant->id)));
            }))
            ->with(['tenants' => fn ($members) => $members->where('tenants.id', $tenant->id)]);
        if ($request->user()->isBranchAdmin()) {
            // Their branch's people: staff assigned to it, and accounts of its students.
            $branchId = app(StudentAccess::class)->branchLimit($request->user()) ?? 0;
            $baseQuery->where(fn ($visible) => $visible
                ->where(fn ($members) => app(BranchMembership::class)->limit($members, $branchId, 'users.id', (int) $tenant->id))
                ->orWhereIn('users.id', app(MadrasaDatabases::class)->values(Student::query()->where('tenant_id', $tenant->id)
                    ->where('branch_id', $branchId)->whereNotNull('user_id'), 'user_id')));
        }
        $query = clone $baseQuery;

        if ($search !== '') {
            $query->where(fn ($users) => $users->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%"));
        }
        if ($status !== '') {
            $this->standing($query, $tenant, $status);
        }
        // Counted for the whole list, not for the page that is open.
        $groups = ['all' => (clone $query)->count()];
        foreach (self::GROUPS as $group => $roles) {
            $groups[$group] = $this->holding(clone $query, $tenant, $roles)->count();
        }
        if ($role !== '') {
            $this->holding($query, $tenant, self::GROUPS[$role]);
        }

        $users = $query->orderBy('name')->paginate(20)->withQueryString();
        $pendingAdmissionStudents = Student::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('user_id', $users->getCollection()->pluck('id'))
            ->where('status', 'pending_admission')
            ->get(['id', 'user_id', 'branch_id'])
            ->keyBy('user_id');
        $isOwner = $request->user()->tenants()->whereKey($tenant->id)->wherePivot('role', Tenant::ROLE_OWNER)->exists();
        // Only what the actions below accept is offered, so nobody presses a button that is refused.
        $manages = $request->user()->isMadrasaAdmin();
        $reviews = Gate::allows('review-registrations');
        $users->through(function (User $user) use ($request, $tenant, $pendingAdmissionStudents, $teacher, $isOwner, $manages, $reviews): array {
            $membership = $user->tenants->first();
            $isSelf = $user->is($request->user());
            $isProtected = ! $isSelf && AccountProtection::isProtected($user, $membership?->pivot?->role);
            $pendingStudent = $pendingAdmissionStudents->get($user->id);
            $role = $membership?->pivot?->role ?? $user->registration_role;
            $registeredHere = (int) $user->registration_tenant_id === (int) $tenant->id;

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar' => $user->avatar,
                'role' => $role,
                'status' => $user->registration_status,
                'is_active' => (bool) $user->is_active,
                'is_member' => $membership !== null,
                'access_stopped' => $membership?->pivot?->suspended_at !== null,
                'stop_reason' => $membership?->pivot->suspension_reason
                    ?? ($registeredHere && $user->registration_status === 'suspended' ? $user->suspension_reason : null),
                'has_registration' => $registeredHere && $reviews,
                'can_review' => $reviews && $registeredHere && $user->registration_status === 'pending' && ! $isSelf && ! $isProtected
                    && (! $teacher || in_array($role, [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT], true)),
                'can_edit' => $manages && $membership !== null && ! $isProtected,
                'is_privileged' => $membership !== null && in_array($membership->pivot->role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN], true),
                'is_self' => $isSelf,
                'is_protected' => $isProtected,
                // Only an owner stops or removes an admin; the actions check this again.
                'can_remove' => $manages && $membership !== null && ! $isSelf && ! $isProtected
                    && ($isOwner || ! in_array($membership->pivot->role, [Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN], true)),
                'is_shared' => ! $isSelf && AccountProtection::isShared($user, $tenant),
                'created_at' => $user->created_at?->toISOString(),
                'admission_student_id' => $user->registration_role === Tenant::ROLE_STUDENT
                    && $pendingStudent !== null
                    && Gate::allows('update', $pendingStudent)
                    ? $pendingStudent->id
                    : null,
            ];
        });

        return Inertia::render('admin/users', [
            'users' => $users,
            'filters' => ['search' => $search, 'role' => $role, 'status' => $status],
            'groups' => $groups,
            'counts' => [
                'total' => (clone $baseQuery)->count(),
                ...collect(self::STANDINGS)->mapWithKeys(fn (string $one): array => [$one => $this->standing(clone $baseQuery, $tenant, $one)->count()]),
            ],
            'canManageAdmissions' => Gate::allows('create', Student::class),
            'canEditAccounts' => $manages,
            'canCreate' => $manages || $teacher,
            'canReview' => $reviews,
            'registrationLink' => MadrasaHost::registration($tenant),
            'invitations' => $teacher || $request->user()->isBranchAdmin() ? [] : TenantInvitation::query()->where('tenant_id', $tenant->id)->pending()
                ->latest('id')->get()
                ->map(fn (TenantInvitation $invitation): array => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'role' => $invitation->role,
                    'expires_at' => $invitation->expires_at->toDateString(),
                ]),
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $tenant = $this->adminTenant($context);
        $this->authorizeUserManagement($request, $tenant, 'create');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'phone' => ['nullable', 'string', 'max:32'],
            'role' => ['required', Rule::in($this->isTeacher($request, $tenant) ? [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT] : self::EDITABLE_ROLES)],
            'password' => ['required', 'string', 'confirmed', Password::default()],
        ]);

        $user = DB::transaction(function () use ($data, $tenant, $request): User {
            $user = new User([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
            ]);
            $user->is_active = true;
            $user->is_parent_account = $data['role'] === Tenant::ROLE_PARENT;
            $user->registration_status = 'approved';
            $user->registration_role = $data['role'];
            $user->registration_tenant_id = $tenant->id;
            $user->approved_by = $request->user()->id;
            $user->approved_at = now();
            $user->must_change_password = true;
            // The office vouches for the address, as it does for a student or a teacher it adds.
            // An address given by a teacher is confirmed by its owner: an admission record is linked by it.
            $user->forceFill(['email_verified_at' => $request->user()->isMadrasaAdmin() ? now() : null]);
            $user->save();
            $tenant->users()->attach($user->id, ['role' => $data['role']]);
            PlatformDatabase::table('user_approval_logs')->insert([
                'user_id' => $user->id, 'performed_by' => $request->user()->id, 'action' => 'created', 'tenant_id' => $tenant->id,
                'previous_status' => null, 'new_status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $user;
        });
        if (! $user->hasVerifiedEmail()) {
            rescue(fn () => $user->sendEmailVerificationNotification());
        }

        return $this->toList()->with('success', __('User created. They will be asked to change their password at first sign in.'));
    }

    public function update(Request $request, User $user, TenantContext $context): RedirectResponse
    {
        $tenant = $this->adminTenant($context);
        $membership = $tenant->users()->whereKey($user->id)->first();
        abort_unless($membership !== null || (int) $user->registration_tenant_id === (int) $tenant->id, 404);
        $this->authorizeUserManagement($request, $tenant, 'update', $user);
        $isSelf = $user->is($request->user());
        abort_if(! $isSelf && AccountProtection::isProtected($user, $membership?->pivot?->role), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            'role' => ['nullable', Rule::in(self::EDITABLE_ROLES)],
        ]);

        if (isset($data['role']) && $membership !== null && in_array($membership->pivot->role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN], true)) {
            abort_unless($request->user()->tenants()->whereKey($tenant->id)->wherePivot('role', Tenant::ROLE_OWNER)->exists(), 403);
        }
        if ($isSelf && isset($data['role'])) {
            throw ValidationException::withMessages(['role' => __('You cannot change your own role here.')]);
        }

        if (mb_strtolower($data['email']) !== mb_strtolower($user->email)) {
            throw ValidationException::withMessages(['email' => __('Only the account holder can change their login email, from their profile settings.')]);
        }
        $isShared = ! $isSelf && AccountProtection::isShared($user, $tenant);
        if ($isShared && ($data['name'] !== $user->name || (array_key_exists('phone', $data) && $data['phone'] !== $user->phone))) {
            throw ValidationException::withMessages(['name' => __('This account is also used outside this madrasa, so only its owner can change the name or phone.')]);
        }

        DB::transaction(function () use ($tenant, $user, $data, $membership, $isShared): void {
            if (! $isShared) {
                $user->name = $data['name'];
                $user->phone = $data['phone'] ?? null;
                if (isset($data['role'])) {
                    $user->registration_role = $data['role'];
                    $user->is_parent_account = $data['role'] === Tenant::ROLE_PARENT;
                }
                $user->save();
            }
            if (isset($data['role']) && $membership !== null) {
                $tenant->users()->updateExistingPivot($user->id, ['role' => $data['role']]);
            }
        });

        return $this->toList(samePage: true)->with('success', __('User details updated.'));
    }

    public function destroy(Request $request, User $user, TenantContext $context): RedirectResponse
    {
        $tenant = $this->adminTenant($context);
        $membership = $tenant->users()->whereKey($user->id)->first();
        abort_unless($membership !== null || (int) $user->registration_tenant_id === (int) $tenant->id, 404);
        $this->authorizeUserManagement($request, $tenant, 'delete', $user);
        abort_if($user->is($request->user()), 403, __('You cannot remove your own account.'));
        abort_if(AccountProtection::isProtected($user, $membership?->pivot?->role), 403);
        if ($membership !== null && in_array($membership->pivot->role, [Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN], true)) {
            abort_unless($request->user()->tenants()->whereKey($tenant->id)->wherePivot('role', Tenant::ROLE_OWNER)->exists(), 403);
        }

        $isShared = AccountProtection::isShared($user, $tenant);

        DB::transaction(function () use ($tenant, $user, $request, $isShared): void {
            $previous = $user->registration_status;
            app(TeacherAssignments::class)->release($user, $request->user());
            $tenant->users()->detach($user->id);
            $registrationBelongsToTenant = (int) $user->registration_tenant_id === (int) $tenant->id;
            if ($registrationBelongsToTenant) {
                $user->registration_tenant_id = null;
            }
            $hasOtherMemberships = $user->tenants()->exists();
            if (! $hasOtherMemberships && ! $isShared) {
                $user->is_active = false;
                if ($registrationBelongsToTenant) {
                    $user->registration_status = 'removed';
                }
            }
            $user->save();
            PlatformDatabase::table('user_approval_logs')->insert([
                'user_id' => $user->id, 'performed_by' => $request->user()->id, 'action' => 'removed', 'tenant_id' => $tenant->id,
                'previous_status' => $previous, 'new_status' => 'removed', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return $this->toList()->with('success', __('User removed from this school.'));
    }

    /** Stops or restores a person's access to this madrasa only. */
    public function access(Request $request, User $user, TenantContext $context, AccountSuspension $suspension): RedirectResponse
    {
        $tenant = $this->adminTenant($context);
        $membership = $tenant->users()->whereKey($user->id)->first();
        abort_if($membership === null, 404);
        $this->authorizeUserManagement($request, $tenant, 'update', $user);
        abort_if($user->is($request->user()) || AccountProtection::isProtected($user, $membership->pivot->role), 403);
        if (in_array($membership->pivot->role, [Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN], true)) {
            abort_unless($request->user()->tenants()->whereKey($tenant->id)->wherePivot('role', Tenant::ROLE_OWNER)->exists(), 403);
        }

        $data = $request->validate([
            'action' => ['required', Rule::in(['stop', 'restore'])],
            'reason' => ['required_if:action,stop', 'nullable', 'string', 'max:500'],
        ]);

        if ($data['action'] === 'stop') {
            $suspension->suspend($user, $tenant, $request->user(), $data['reason']);
        } else {
            $suspension->restore($user, $tenant, $request->user());
        }

        return back()->with('success', $data['action'] === 'stop'
            ? __('This person can no longer open this madrasa.')
            : __('This person can open this madrasa again.'));
    }

    public function cancelInvitation(Request $request, TenantInvitation $invitation, TenantContext $context): RedirectResponse
    {
        $tenant = $this->adminTenant($context);
        abort_unless((int) $invitation->tenant_id === (int) $tenant->id, 404);
        abort_unless($request->user()->isMadrasaAdmin(), 403);
        if ($invitation->role === Tenant::ROLE_ADMIN) {
            abort_unless($request->user()->tenants()->whereKey($tenant->id)->wherePivot('role', Tenant::ROLE_OWNER)->exists(), 403);
        }

        $invitation->delete();

        return $this->toList()->with('success', __('Invitation cancelled.'));
    }

    /**
     * People with one of these roles here. The role somebody asked for when registering
     * counts only until they belong to the madrasa: the list shows it the same way.
     *
     * @param  Builder<User>  $users
     * @param  list<string>  $roles
     * @return Builder<User>
     */
    private function holding(Builder $users, Tenant $tenant, array $roles): Builder
    {
        return $users->where(fn (Builder $match) => $match
            ->whereHas('tenants', fn ($members) => $members->where('tenants.id', $tenant->id)->whereIn('tenant_user.role', $roles))
            ->orWhere(fn (Builder $waiting) => $waiting
                ->whereIn('registration_role', $roles)
                ->whereDoesntHave('tenants', fn ($members) => $members->where('tenants.id', $tenant->id))));
    }

    /**
     * People whose account stands like this in the madrasa. Whoever cannot open it counts
     * as stopped, whether the account or only the access to this madrasa was stopped.
     *
     * @param  Builder<User>  $users
     * @return Builder<User>
     */
    private function standing(Builder $users, Tenant $tenant, string $standing): Builder
    {
        $stopped = fn (Builder $match): Builder => $match->where('users.is_active', false)
            ->orWhereHas('tenants', fn ($members) => $members->where('tenants.id', $tenant->id)->whereNotNull('tenant_user.suspended_at'));

        return match ($standing) {
            'approved' => $users->where('registration_status', 'approved')->whereNot($stopped),
            'suspended' => $users->where(fn (Builder $match) => $match->where('registration_status', 'suspended')
                ->orWhere(fn (Builder $approved) => $approved->where('registration_status', 'approved')->where($stopped))),
            default => $users->where('registration_status', $standing),
        };
    }

    /**
     * A word from the address of the list. One that means nothing here is left out.
     *
     * @param  list<string>|null  $allowed
     */
    private function text(Request $request, string $key, ?array $allowed = null): string
    {
        $value = $request->query($key);
        $value = is_string($value) ? mb_substr(trim($value), 0, 100) : '';

        return $allowed === null || in_array($value, $allowed, true) ? $value : '';
    }

    private function adminTenant(TenantContext $context): Tenant
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant && in_array($tenant->pivot->role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true), 403);

        return $tenant;
    }

    private function isTeacher(Request $request, Tenant $tenant): bool
    {
        return $request->user()->tenants()->whereKey($tenant->id)->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])->exists();
    }

    private function authorizeUserManagement(Request $request, Tenant $tenant, string $ability, ?User $target = null): void
    {
        if ($this->isTeacher($request, $tenant)) {
            // Teachers may list and add student or parent accounts, never change or remove one.
            abort_unless(in_array($ability, ['create', 'viewAny'], true), 403);

            return;
        }

        Gate::authorize($ability, $target ?? User::class);
    }

    /** The list with the filters it was read with. After a removal its last page may be gone. */
    private function toList(bool $samePage = false): RedirectResponse
    {
        parse_str((string) parse_url(url()->previous(), PHP_URL_QUERY), $asked);
        $kept = url()->previousPath() === '/admin/users'
            ? Arr::only($asked, ['role', 'status', 'search', ...($samePage ? ['page'] : [])])
            : [];

        return to_route('admin.users.index', $kept);
    }
}
