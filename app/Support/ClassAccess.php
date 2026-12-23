<?php

namespace App\Support;

use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The classes a person may work in: all of them for the owner and admins, a
 * branch admin's own branch, and a teacher's assigned classes.
 */
class ClassAccess
{
    public function __construct(private readonly StudentAccess $students) {}

    /** @return Builder<MadrasaClass> */
    public function query(User $user): Builder
    {
        $query = MadrasaClass::query();

        if ($user->isMadrasaAdmin()) {
            return $query;
        }

        $role = $this->role($user);
        $branchId = $this->students->branchLimit($user);

        if ($role === Tenant::ROLE_BRANCH_ADMIN) {
            return $query->where('classes.branch_id', $branchId ?? 0);
        }

        if (! in_array($role, [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER], true)) {
            return $query->whereRaw('1 = 0');
        }

        // The same assignments that decide which students a teacher sees.
        $tenantId = app(TenantContext::class)->current()?->getKey();
        $assigned = DB::table('teacher_class')->where('tenant_id', $tenantId)->where('user_id', $user->id)->select('class_id')
            ->union(DB::table('timetable_slots')->where('tenant_id', $tenantId)->where('teacher_id', $user->id)->select('class_id'))
            ->union(DB::table('courses')->where('tenant_id', $tenantId)->where('teacher_id', $user->id)->select('class_id'));

        return $query->whereIn('classes.id', $assigned)
            ->when($branchId !== null, fn (Builder $class) => $class->where('classes.branch_id', $branchId));
    }

    public function allows(User $user, int $classId): bool
    {
        return $this->query($user)->whereKey($classId)->exists();
    }

    /**
     * Active subjects taught in a class.
     *
     * @return Builder<Subject>
     */
    public function subjects(int $classId): Builder
    {
        return Subject::query()->active()
            ->where(fn (Builder $query) => $query->where('class_id', $classId)
                ->orWhereIn('id', DB::table('class_subject')->where('class_id', $classId)->select('subject_id')))
            ->orderBy('name');
    }

    /** @return Builder<StudentSection> */
    public function sections(int $classId): Builder
    {
        return StudentSection::query()->where('class_id', $classId)->where('is_active', true)->orderBy('name');
    }

    private function role(User $user): ?string
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();

        return $tenantId === null ? null : DB::table('tenant_user')
            ->where('tenant_id', $tenantId)->where('user_id', $user->id)->value('role');
    }
}
