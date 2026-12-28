<?php

namespace App\Services;

use App\Models\AttendanceQrCredential;
use App\Models\Branch;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Barcode;
use App\Support\StudentAccess;
use App\Tenancy\MadrasaHost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * The people who can have an ID card, and what is printed on it.
 *
 * @phpstan-type CardFilters array{type: string, search: string, class_id: int|null, branch_id: int|null, person_id: int|null}
 */
class IdCards
{
    private const PER_PAGE = 50;

    /** Teachers and other staff. */
    private const STAFF = [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER];

    public function __construct(
        private readonly AttendanceQrCredentialService $credentials,
        private readonly StudentAccess $access,
    ) {}

    /** The branch a list is limited to: the viewer's own, or else the one they chose. */
    public function branchFor(User $viewer, ?int $chosen): ?int
    {
        return $this->access->branchLimit($viewer) ?? $chosen;
    }

    /**
     * The branches a viewer may choose between. Empty when there is no choice.
     *
     * @return Collection<int, Branch>
     */
    public function branchChoices(Tenant $tenant, User $viewer): Collection
    {
        if (! $this->access->seesWholeMadrasa($viewer)) {
            return collect();
        }

        $branches = Branch::query()->where('tenant_id', $tenant->id)->orderBy('name')->get(['id', 'name']);

        return $branches->count() > 1 ? $branches->toBase() : collect();
    }

    /**
     * One page of cards. A person without a working QR code gets one here.
     *
     * @param  CardFilters  $filters
     * @return LengthAwarePaginator<int, covariant mixed>
     */
    public function page(Tenant $tenant, User $viewer, array $filters): LengthAwarePaginator
    {
        $filters['branch_id'] = $this->branchFor($viewer, $filters['branch_id']);

        return $filters['type'] === 'student'
            ? $this->students($tenant, $filters)
            : $this->staff($tenant, $filters);
    }

    /**
     * @param  CardFilters  $filters
     * @return LengthAwarePaginator<int, covariant mixed>
     */
    private function students(Tenant $tenant, array $filters): LengthAwarePaginator
    {
        $search = $filters['search'];
        $page = Student::query()->where('tenant_id', $tenant->id)->where('status', 'active')
            ->with(['class:id,name', 'section:id,name', 'academicSession:id,name', 'user:id,avatar_path'])
            ->when($filters['person_id'] !== null, fn (Builder $query) => $query->whereKey($filters['person_id']))
            ->when($filters['branch_id'] !== null, fn (Builder $query) => $query->where('branch_id', $filters['branch_id']))
            ->when($filters['class_id'] !== null, fn (Builder $query) => $query->where('class_id', $filters['class_id']))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('name', 'like', "%{$search}%")
                ->orWhere('admission_number', 'like', "%{$search}%")
                ->orWhere('roll_number', 'like', "%{$search}%")))
            ->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();

        $issued = $this->credentials->issueFor((int) $tenant->id, 'student', $page->getCollection()->modelKeys());
        $branches = $this->branchNames($tenant);

        return $page->through(fn (Student $student): array => $this->studentCard(
            $student,
            $issued[$student->id],
            $branches[$student->branch_id] ?? null,
        ));
    }

    /**
     * The card of one student, as the office prints it. Only an active student
     * has one.
     *
     * @return array<string, mixed>|null
     */
    public function forStudent(Tenant $tenant, Student $student): ?array
    {
        if ($student->status !== 'active' || (int) $student->tenant_id !== (int) $tenant->id) {
            return null;
        }

        return $this->studentCard(
            $student,
            $this->credentials->issue((int) $tenant->id, 'student', (int) $student->id),
            $this->branchNames($tenant)[$student->branch_id] ?? null,
        );
    }

    /** @return array{name: string, phone: string|null, address: string|null, logo: string} The madrasa, as named on a card. */
    public function school(Tenant $tenant): array
    {
        return [
            'name' => $tenant->name,
            'phone' => $tenant->contact_phone,
            'address' => $tenant->address,
            'logo' => $tenant->logoUrl(),
        ];
    }

    /** @return array<string, mixed> */
    private function studentCard(Student $student, AttendanceQrCredential $credential, ?string $branch): array
    {
        return [
            'id' => $student->id,
            'name' => $student->name,
            'role' => Tenant::ROLE_STUDENT,
            'email' => $student->email,
            'father_name' => $student->father_name,
            'admission_number' => $student->admission_number,
            'roll_number' => $student->roll_number,
            'class_name' => $student->class?->name,
            'section_name' => $student->section?->name,
            'session_name' => $student->academicSession?->name ?? $student->academic_year ?? $student->session,
            'branch_name' => $branch,
            'date_of_birth' => $student->date_of_birth?->toDateString(),
            'blood_group' => $student->blood_group,
            'phone' => $student->phone,
            'address' => $student->address,
            'admission_date' => $student->admission_date?->toDateString(),
            'photo' => $student->photoUrl(),
            'issued_at' => $credential->issued_at->toIso8601String(),
            ...$this->state($credential),
            // Anyone can scan a student's card to check that it is real.
            'qrSvg' => $this->credentials->svg(MadrasaHost::lastingRoute('documents.verify-id-card', ['token' => $this->credentials->token($credential)])),
        ];
    }

    /**
     * @param  CardFilters  $filters
     * @return LengthAwarePaginator<int, covariant mixed>
     */
    private function staff(Tenant $tenant, array $filters): LengthAwarePaginator
    {
        $search = $filters['search'];
        $page = $tenant->users()->wherePivotIn('role', self::STAFF)
            ->when($filters['person_id'] !== null, fn (Builder $query) => $query->where('users.id', $filters['person_id']))
            ->when($filters['branch_id'] !== null, fn (Builder $query) => $query->where('tenant_user.branch_id', $filters['branch_id']))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('users.name', 'like', "%{$search}%")
                ->orWhere('users.email', 'like', "%{$search}%")))
            ->orderBy('users.name')->orderBy('users.id')->paginate(self::PER_PAGE)->withQueryString();

        $issued = $this->credentials->issueFor((int) $tenant->id, 'user', $page->getCollection()->modelKeys());
        $branches = $this->branchNames($tenant);

        return $page->through(fn (User $user): array => $this->staffCard(
            $user,
            $issued[$user->id],
            $branches[$user->pivot->branch_id] ?? null,
        ));
    }

    /**
     * The card of one teacher or staff member, as the office prints it. Nobody
     * else in the madrasa has one.
     *
     * @return array<string, mixed>|null
     */
    public function forStaff(Tenant $tenant, User $user): ?array
    {
        $member = $tenant->users()->whereKey($user->id)->wherePivotIn('role', self::STAFF)->first();

        return $member === null ? null : $this->staffCard(
            $member,
            $this->credentials->issue((int) $tenant->id, 'user', (int) $member->id),
            $this->branchNames($tenant)[$member->pivot->branch_id] ?? null,
        );
    }

    /** @return array<string, mixed> */
    private function staffCard(User $member, AttendanceQrCredential $credential, ?string $branch): array
    {
        return [
            'id' => $member->id,
            'name' => $member->name,
            'role' => $member->pivot->role,
            'email' => $member->email,
            'father_name' => null,
            'admission_number' => null,
            'roll_number' => null,
            'class_name' => null,
            'section_name' => null,
            'session_name' => null,
            'branch_name' => $branch,
            'date_of_birth' => null,
            'blood_group' => null,
            'phone' => $member->phone,
            'address' => null,
            'admission_date' => null,
            'photo' => $member->avatar,
            'issued_at' => $credential->issued_at->toIso8601String(),
            ...$this->state($credential),
            'qrSvg' => $this->credentials->svg($this->credentials->token($credential)),
        ];
    }

    /** @return array{expires_on: string|null, is_blocked: bool, barcodeSvg: string|null} */
    private function state(AttendanceQrCredential $credential): array
    {
        return [
            'expires_on' => $credential->expires_on?->toDateString(),
            'is_blocked' => $credential->blocked_at !== null,
            'barcodeSvg' => $credential->barcode === null ? null : Barcode::svg($credential->barcode),
        ];
    }

    /** @return Collection<int, string> by branch id */
    private function branchNames(Tenant $tenant): Collection
    {
        return Branch::query()->where('tenant_id', $tenant->id)->pluck('name', 'id');
    }
}
