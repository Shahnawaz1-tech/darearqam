<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\TeacherAssignments;
use App\Support\AccountProtection;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class StaffController extends Controller
{
    public function index(Request $request, TenantContext $context): Response
    {
        Gate::authorize('viewAny', User::class);

        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);

        $branchId = app(StudentAccess::class)->branchLimit($request->user());
        $staff = $tenant->users()
            ->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
            ->when($branchId !== null, fn ($query) => $query->where('tenant_user.branch_id', $branchId))
            ->get(['users.id', 'users.name', 'users.email'])
            ->map(function (User $user) use ($request, $tenant): array {
                $isSelf = $user->is($request->user());
                $classIds = DB::table('teacher_class')
                    ->where('tenant_id', $tenant->id)
                    ->where('user_id', $user->id)
                    ->distinct()
                    ->pluck('class_id');

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->pivot->role,
                    'is_protected' => ! $isSelf && AccountProtection::isProtected($user, $user->pivot->role),
                    'is_shared' => ! $isSelf && AccountProtection::isShared($user, $tenant),
                    'class_ids' => $classIds->map(fn ($id) => (int) $id)->values(),
                    'subject_ids' => DB::table('teacher_subject')
                        ->where('tenant_id', $tenant->id)
                        ->where('teacher_id', $user->id)
                        ->distinct()
                        ->pluck('subject_id')
                        ->map(fn ($id) => (int) $id)
                        ->values(),
                ];
            })
            ->values();

        $classes = MadrasaClass::active()
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get(['id', 'name', 'type', 'session'])
            ->map(fn (MadrasaClass $class): array => [
                'id' => $class->id,
                'name' => $class->name,
                'type' => $class->type,
                'session' => $class->session,
            ])
            ->values();

        return Inertia::render('admin/staff', [
            'staff' => $staff,
            'classes' => $classes,
            'subjects' => Subject::active()->orderBy('name')->get(['id', 'name', 'class_id']),
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'class_ids' => ['required', 'array'],
            'class_ids.*' => ['integer', 'distinct', Rule::exists('classes', 'id')->where('tenant_id', $tenant->id)],
            'subject_ids' => ['array'],
            'subject_ids.*' => ['integer', 'distinct', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
        ]);

        // All or nothing: the plan may have no place for another login.
        $user = DB::transaction(function () use ($tenant, $validated): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Str::password(32),
                'email_verified_at' => now(),
            ]);
            $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_STAFF]);

            $this->syncAssignments($tenant, $user, $validated['class_ids']);
            $this->syncSubjectAssignments($tenant, $user, $validated['subject_ids'] ?? [], $validated['class_ids']);

            return $user;
        });

        try {
            $status = Password::sendResetLink(['email' => $user->email]);
        } catch (Throwable) {
            $status = null;
        }

        return back()->with('success', $status === Password::RESET_LINK_SENT
            ? __('Teacher added and a password setup link was emailed.')
            : __('Teacher added, but the password setup email could not be sent. Check mail settings and retry with Forgot password.'));
    }

    public function update(Request $request, TenantContext $context, User $staff): RedirectResponse
    {
        Gate::authorize('update', $staff);

        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $this->authorizeTeacherAccount($request, $tenant, $staff);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')->ignore($staff->id)],
            'role' => ['required', 'in:staff,member'],
            'class_ids' => ['required', 'array'],
            'class_ids.*' => ['integer', 'distinct', Rule::exists('classes', 'id')->where('tenant_id', $tenant->id)],
            'subject_ids' => ['array'],
            'subject_ids.*' => ['integer', 'distinct', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
        ]);

        if (mb_strtolower($validated['email']) !== mb_strtolower($staff->email)) {
            throw ValidationException::withMessages(['email' => __('Only the account holder can change their login email, from their profile settings.')]);
        }
        if (! $staff->is($request->user()) && AccountProtection::isShared($staff, $tenant)) {
            if ($validated['name'] !== $staff->name) {
                throw ValidationException::withMessages(['name' => __('This account is also used outside this madrasa, so only its owner can change the name or phone.')]);
            }
        } else {
            $staff->update(['name' => $validated['name']]);
        }
        $tenant->users()->updateExistingPivot($staff->id, ['role' => $validated['role']]);
        $this->syncAssignments($tenant, $staff, $validated['class_ids']);
        $this->syncSubjectAssignments($tenant, $staff, $validated['subject_ids'] ?? [], $validated['class_ids']);

        return back()->with('success', __('Teacher assignments updated.'));
    }

    public function destroy(Request $request, TenantContext $context, User $staff): RedirectResponse
    {
        Gate::authorize('delete', $staff);

        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $this->authorizeTeacherAccount($request, $tenant, $staff);

        DB::transaction(function () use ($request, $tenant, $staff): void {
            // Every role in the classes becomes free; the history stays.
            app(TeacherAssignments::class)->release($staff, $request->user());
            $tenant->users()->detach($staff->id);
        });

        return back()->with('success', __('Teacher removed from madrasa.'));
    }

    /** The teacher screen may only act on teacher and staff memberships. */
    private function authorizeTeacherAccount(Request $request, Tenant $tenant, User $staff): void
    {
        $role = $tenant->users()->whereKey($staff->id)->first()?->pivot?->role;

        abort_unless(in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true), 403);
        abort_if(! $staff->is($request->user()) && AccountProtection::isProtected($staff, $role), 403);
    }

    /** @param array<int, int|string> $classIds */
    private function syncAssignments(Tenant $tenant, User $staff, array $classIds): void
    {
        $classIds = array_values(array_unique(array_map('intval', $classIds)));
        abort_unless(MadrasaClass::query()->whereKey($classIds)->count() === count($classIds), 422);

        $assignments = app(TeacherAssignments::class);
        $byRole = $assignments->classesByRole($staff)->diff($classIds);
        if ($byRole->isNotEmpty()) {
            throw ValidationException::withMessages(['class_ids' => __('This teacher leads or teaches in :names. Name another teacher there first.', [
                'names' => MadrasaClass::query()->whereKey($byRole)->orderBy('name')->pluck('name')->implode(', '),
            ])]);
        }
        $assignments->setExtraClasses($staff, $classIds, request()->user());
    }

    /** @param array<int, int|string> $subjectIds @param array<int, int|string> $classIds */
    private function syncSubjectAssignments(Tenant $tenant, User $staff, array $subjectIds, array $classIds): void
    {
        DB::table('teacher_subject')->where('tenant_id', $tenant->id)->where('teacher_id', $staff->id)->delete();
        $classIds = array_values(array_unique(array_map('intval', $classIds)));

        foreach (array_values(array_unique(array_map('intval', $subjectIds))) as $subjectId) {
            $subject = Subject::query()->whereKey($subjectId)->first();
            abort_unless($subject !== null, 422);
            $belongsToClass = DB::table('class_subject')
                ->where('tenant_id', $tenant->id)
                ->where('subject_id', $subjectId)
                ->whereIn('class_id', $classIds)
                ->exists()
                || (in_array((int) $subject->class_id, $classIds, true));
            abort_unless($belongsToClass, 422, __('A teacher can only be assigned subjects belonging to their assigned classes.'));

            DB::table('teacher_subject')->insert([
                'tenant_id' => $tenant->id,
                'teacher_id' => $staff->id,
                'subject_id' => $subjectId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
