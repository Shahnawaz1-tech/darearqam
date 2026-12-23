<?php

namespace App\Services;

use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Connects login accounts that already exist in the madrasa to a student who is
 * already admitted: the student's own login, and the logins of the parents.
 */
class StudentLoginLinks
{
    /**
     * Logins of this madrasa that match. With $exactEmail only a complete email
     * matches, for people who may not browse everyone's accounts. "linked" is
     * "here" (this student), "elsewhere" (another student) or null.
     *
     * @return list<array{name: string, email: string, active: bool, linked: string|null}>
     */
    public function search(Tenant $tenant, Student $student, string $role, string $term, bool $exactEmail): array
    {
        $like = '%'.addcslashes($term, '%_\\').'%';
        $users = $tenant->users()->wherePivot('role', $role)
            ->where(fn ($query) => $exactEmail
                ? $query->whereRaw('LOWER(users.email) = ?', [mb_strtolower($term)])
                : $query->where('users.name', 'like', $like)->orWhere('users.email', 'like', $like)->orWhere('users.phone', 'like', $like))
            ->orderBy('users.name')->orderBy('users.id')->limit(10)
            ->get(['users.id', 'users.name', 'users.email', 'users.is_active']);

        $here = $role === Tenant::ROLE_PARENT
            ? $student->guardians()->whereIn('user_id', $users->modelKeys())->pluck('user_id')
            : collect([$student->user_id]);
        $elsewhere = $role === Tenant::ROLE_PARENT
            ? collect()
            : Student::withTrashed()->whereIn('user_id', $users->modelKeys())->whereKeyNot($student->id)->get()
                ->reject(fn (Student $other): bool => $this->isBlankApplication($other))->pluck('user_id');

        return array_values($users->map(fn (User $user): array => [
            'name' => $user->name,
            'email' => $user->email,
            'active' => $user->is_active && $user->pivot->suspended_at === null,
            'linked' => $here->contains($user->id) ? 'here' : ($elsewhere->contains($user->id) ? 'elsewhere' : null),
        ])->all());
    }

    /** @return array{name: string, email: string, state: 'active'|'disabled'|'no_access'}|null */
    public function describe(Tenant $tenant, ?User $login, string $role): ?array
    {
        if ($login === null) {
            return null;
        }
        $member = $tenant->users()->whereKey($login->id)->wherePivot('role', $role)->first();

        return [
            'name' => $login->name,
            'email' => $login->email,
            'state' => $member === null ? 'no_access' : ($login->is_active && $member->pivot->suspended_at === null ? 'active' : 'disabled'),
        ];
    }

    /** Link a parent to a guardian on record, or add them as a new guardian. */
    public function linkParent(Tenant $tenant, Student $student, string $email, ?int $guardianId, ?string $relationship, User $actor): void
    {
        DB::transaction(function () use ($tenant, $student, $email, $guardianId, $relationship, $actor): void {
            $student = Student::query()->lockForUpdate()->findOrFail($student->id);
            $login = $this->member($tenant, $email, Tenant::ROLE_PARENT);

            if ($student->guardians()->where('user_id', $login->id)->exists()) {
                $this->refuse(__('This login is already linked to this student.'));
            }

            if ($guardianId !== null) {
                $guardian = $student->guardians()->lockForUpdate()->findOrFail($guardianId);
                if ($guardian->user_id !== null) {
                    $this->refuse(__('This parent already has a login. Remove it first.'));
                }
                $guardian->update(['user_id' => $login->id]);
            } else {
                $first = ! $student->guardians()->exists();
                $guardian = StudentGuardian::create([
                    'student_id' => $student->id,
                    'user_id' => $login->id,
                    'name' => mb_substr($login->name, 0, 100),
                    'relationship' => $relationship ?? 'Guardian',
                    'phone' => $login->phone,
                    'email' => $login->email,
                    'is_primary' => $first,
                    'can_receive_fee_alerts' => $first,
                ]);
            }

            $this->log($student, $actor, 'parent_login_linked', 'Parent login was linked', ['login_id' => $login->id, 'guardian_id' => $guardian->id]);
        });
    }

    public function linkStudent(Tenant $tenant, Student $student, string $email, User $actor): void
    {
        DB::transaction(function () use ($tenant, $student, $email, $actor): void {
            $student = Student::query()->lockForUpdate()->findOrFail($student->id);
            if ($student->user_id !== null) {
                $this->refuse(__('This student already has a login. Remove it first.'));
            }
            $login = $this->member($tenant, $email, Tenant::ROLE_STUDENT);

            $archived = [];
            foreach (Student::withTrashed()->where('user_id', $login->id)->lockForUpdate()->get() as $other) {
                if (! $this->isBlankApplication($other)) {
                    $this->refuse($other->trashed()
                        ? __('This login belongs to an archived student. Restore that student and remove the login there first.')
                        : __('This login already belongs to another student. Remove it there first.'));
                }
                if (Gate::forUser($actor)->denies('delete', $other)) {
                    $this->refuse(__('This login has an unfinished admission. Ask the owner or an admin to link it.'));
                }
                // The portal opened this empty record at first sign-in. The real one replaces it.
                $other->forceFill(['user_id' => null])->save();
                $this->log($other, $actor, 'student_archived', 'Empty application was archived; its login moved to the admitted student', ['student_id' => $student->id]);
                $other->delete();
                $archived[] = $other->id;
            }

            $student->update(['user_id' => $login->id]);
            $this->log($student, $actor, 'student_login_linked', 'Student login was linked', ['login_id' => $login->id, 'archived_applications' => $archived]);
        });
    }

    public function unlinkParent(Student $student, StudentGuardian $guardian, User $actor): void
    {
        DB::transaction(function () use ($student, $guardian, $actor): void {
            $guardian = $student->guardians()->lockForUpdate()->findOrFail($guardian->id);
            if ($guardian->user_id === null) {
                return;
            }
            $loginId = $guardian->user_id;
            $guardian->update(['user_id' => null]);
            $this->log($student, $actor, 'parent_login_unlinked', 'Parent login was removed from the student', ['login_id' => $loginId, 'guardian_id' => $guardian->id]);
        });
    }

    public function unlinkStudent(Student $student, User $actor): void
    {
        DB::transaction(function () use ($student, $actor): void {
            $student = Student::query()->with('user')->lockForUpdate()->findOrFail($student->id);
            if ($student->user_id === null) {
                return;
            }
            // StudentAccountProvisioner links by email at the next sign-in, which would undo this.
            if ($student->email !== null && mb_strtolower($student->email) === mb_strtolower((string) $student->user?->email)) {
                $this->refuse(__('The student record has the same email as this login, so it would link itself again. Change the email on the student record first.'));
            }
            $loginId = $student->user_id;
            $student->update(['user_id' => null]);
            $this->log($student, $actor, 'student_login_unlinked', 'Student login was removed from the student', ['login_id' => $loginId]);
        });
    }

    /** A member of this madrasa in that role. Locked, so one login cannot be linked twice at the same moment. */
    private function member(Tenant $tenant, string $email, string $role): User
    {
        $login = $tenant->users()->wherePivot('role', $role)
            ->whereRaw('LOWER(users.email) = ?', [mb_strtolower(trim($email))])->lockForUpdate()->first();
        if (! $login instanceof User) {
            $this->refuse($role === Tenant::ROLE_PARENT
                ? __('No parent login with this email was found in this madrasa.')
                : __('No student login with this email was found in this madrasa.'));
        }

        return $login;
    }

    /** The record the student portal creates for a login nobody has admitted yet. */
    private function isBlankApplication(Student $student): bool
    {
        return ! $student->trashed()
            && $student->status === 'pending_admission'
            && $student->class_id === null
            && blank($student->admission_number)
            && blank($student->father_name)
            && ! $student->guardians()->exists()
            && ! $student->enrollments()->exists()
            && ! $student->documents()->exists();
    }

    /** @param  array<string, mixed>  $metadata */
    private function log(Student $student, User $actor, string $action, string $description, array $metadata): void
    {
        StudentActivityLog::create([
            'student_id' => $student->id,
            'user_id' => $actor->id,
            'action' => $action,
            'description' => $description,
            'metadata' => $metadata,
        ]);
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['login' => $message]);
    }
}
