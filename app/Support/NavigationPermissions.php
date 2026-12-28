<?php

namespace App\Support;

use App\Enums\PlatformRole;
use App\Models\AcademicSession;
use App\Models\AdmissionAssessment;
use App\Models\AdmissionInterview;
use App\Models\HostelResidency;
use App\Models\MadrasaClass;
use App\Models\SalaryPerson;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Syllabus\SyllabusSettings;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

/**
 * Capabilities shared with the frontend so navigation only shows what the user
 * can open. Derived from the same role gates the routes enforce (see
 * routes/web.php RequireTenantRole groups) and the model policies.
 *
 * This is for UX only. Every route still authorizes on the backend.
 */
class NavigationPermissions
{
    private const ADMIN_ROLES = [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN];

    private const FINANCE_ROLES = [...self::ADMIN_ROLES, Tenant::ROLE_ACCOUNTANT];

    /** @return array<string, bool> */
    public function for(?User $user): array
    {
        $role = app(TenantContext::class)->current()?->pivot?->role;

        if ($user === null) {
            return [];
        }

        // Platform administration does not depend on a madrasa membership.
        $work = $user->platformRole();
        $platform = $work === null ? [] : array_filter([
            'platform.view' => true,
            'platform.manage' => $work === PlatformRole::Owner,
            'platform.money' => $work->seesMoney(),
            'platform.help' => $work->helpsMadrasas(),
        ]);

        if ($role === null) {
            return $platform;
        }

        $isAdminRole = in_array($role, self::ADMIN_ROLES, true);
        // Works here: anyone but students and parents.
        $isStaffSide = ! in_array($role, [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT], true);
        $own = app(OwnStudents::class);

        return [
            ...$platform,
            // Any role in this madrasa. The platform owner may have none.
            'madrasa.member' => true,
            'admin.dashboard' => $isAdminRole,
            'admission.manage' => $isAdminRole,
            // Shown to a teacher only while a test or interview is theirs.
            'admission.examine' => in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true)
                && (AdmissionAssessment::query()->where('evaluator_id', $user->id)->where('status', 'scheduled')->exists()
                    || AdmissionInterview::query()->where('interviewer_id', $user->id)->where('status', 'scheduled')->exists()),
            'students.view' => in_array($role, self::FINANCE_ROLES, true),
            'classes.view' => $isAdminRole && Gate::forUser($user)->allows('viewAny', MadrasaClass::class),
            'sessions.view' => $isAdminRole && Gate::forUser($user)->allows('viewAny', AcademicSession::class),
            'staff.view' => $isAdminRole && Gate::forUser($user)->allows('viewAny', User::class),
            'users.manage' => in_array($role, [...self::ADMIN_ROLES, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true),
            'registrations.review' => Gate::forUser($user)->allows('review-registrations'),
            'attendance.view' => $isAdminRole,
            'attendance.scan' => $isAdminRole || in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true),
            'fees.view' => in_array($role, self::FINANCE_ROLES, true),
            'money.record' => in_array($role, self::FINANCE_ROLES, true) && app(FinanceAccess::class)->canRecord($user),
            'salary.own' => $isStaffSide && SalaryPerson::query()->where('user_id', $user->id)->exists(),
            // A warden or librarian is named, not a role of its own.
            'hostel.work' => $isStaffSide && app(HostelAccess::class)->canOpenAny($user),
            'library.work' => $isStaffSide && app(LibraryAccess::class)->canWork($user),
            // Own pages show only when there is something on them.
            'hostel.own' => ! $isStaffSide
                && HostelResidency::query()->current()->whereIn('student_id', $own->of($user)->select('id'))->exists(),
            'library.own' => $role !== Tenant::ROLE_PARENT && $own->loans($user)->exists(),
            'notices.manage' => $isAdminRole,
            'homepage.manage' => in_array($role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN], true),
            'branches.manage' => in_array($role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN], true),
            'plan.view' => in_array($role, [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN], true),
            'branding.update' => $isAdminRole && Gate::forUser($user)->allows('update', Tenant::class),
            'search.use' => $isAdminRole,
            'notifications.view' => $isAdminRole,
            'notifications.own' => true,
            'staff.dashboard' => in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true),
            'student.portal' => $role === Tenant::ROLE_STUDENT,
            'parent.dashboard' => $role === Tenant::ROLE_PARENT,
            'exams.manage' => $isAdminRole,
            'exams.teach' => in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true),
            'syllabus.admin' => $isAdminRole,
            'syllabus.teacher' => $role === Tenant::ROLE_STAFF,
            'syllabus.operator' => $role === Tenant::ROLE_COMPUTER_OPERATOR,
            // Operators read the teaching progress only where the madrasa allows it.
            'miqdar.read' => $role === Tenant::ROLE_COMPUTER_OPERATOR && app(SyllabusSettings::class)->all()['operators_view'],
            // Matches the roles allowed on the offline routes.
            'offline.prepare' => $role !== Tenant::ROLE_COMPUTER_OPERATOR,
        ];
    }
}
