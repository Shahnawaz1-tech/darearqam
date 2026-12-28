<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceQrCredential;
use App\Models\AttendanceScan;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Attendance\ApprovedLeave;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Days;
use App\Services\Attendance\MarkingRules;
use App\Services\Attendance\Register;
use App\Services\Attendance\SessionClock;
use App\Support\MoneyText;
use App\Support\StudentAccess;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Who an operator may record at the scanner, and the recording itself.
 * Card scans and manual search share these rules, and both leave a line in the
 * scan log, also when they are refused.
 *
 * A card can be read by any phone, so it proves nothing alone: only a signed in
 * operator records with it, and a second scan never changes the first.
 *
 * @phpstan-type Desk array{date: string, session: string, direction: 'in'|'out', method: 'card'|'manual'}
 */
class QrCheckInService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AttendanceSettings $settings,
        private readonly SessionClock $clock,
        private readonly MarkingRules $rules,
        private readonly ApprovedLeave $leave,
        private readonly StudentAccess $access,
    ) {}

    /**
     * A card held to the camera. $only is the kind of people this desk records.
     *
     * @param  Desk  $desk
     * @return array<string, mixed>
     */
    public function card(Tenant $tenant, User $actor, string $token, ?string $only, array $desk): array
    {
        // The barcode is a number of its own, for scanners that cannot read a QR code.
        $credential = AttendanceQrCredential::query()->where('tenant_id', $tenant->id)
            ->when(strlen($token) === AttendanceQrCredentialService::BARCODE, fn (Builder $query) => $query->where('barcode', $token), fn (Builder $query) => $query->where('token_hash', hash('sha256', $token)))->first();
        if ($credential === null || ! in_array($credential->subject_type, ['student', 'user'], true)) {
            $this->refuse($actor, $desk, 'invalid_card', __('This card is not valid. It may have been replaced.'));
        }
        if (! $credential->is_active) {
            $this->refuse($actor, $desk, 'blocked_card', __('This card is blocked. The office can unblock it or make a new one.'), $credential->id);
        }
        if ($credential->expires_on !== null && $credential->expires_on->toDateString() < $this->clock->today()) {
            $this->refuse($actor, $desk, 'expired_card', __('This card is no longer valid. It was valid until :date. Ask the office for a new one.', ['date' => MoneyText::day($credential->expires_on)]), $credential->id);
        }
        $kind = $credential->subject_type === 'student' ? 'student' : 'staff';
        if ($only !== null && $only !== $kind) {
            $this->refuse($actor, $desk, 'other_kind', $only === 'student'
                ? __('This is the card of a staff member. Switch the scanner to staff.')
                : __('This is the card of a student. Switch the scanner to students.'));
        }

        $result = $this->person($tenant, $actor, $kind, (int) $credential->subject_id, $desk, $credential->id);
        $credential->update(['last_used_at' => now()]);

        return $result;
    }

    /**
     * @param  Desk  $desk
     * @return array<string, mixed>
     */
    public function person(Tenant $tenant, User $actor, string $kind, int $id, array $desk, ?int $credentialId = null): array
    {
        return $kind === 'student' ? $this->student($tenant, $actor, $id, $desk, $credentialId) : $this->staff($tenant, $actor, $id, $desk, $credentialId);
    }

    /** What the operator may choose: earlier days are for the office only. */
    public function maySetDate(User $actor): bool
    {
        return $this->rules->isOffice($actor);
    }

    /**
     * @param  Desk  $desk
     * @return array<string, mixed>
     */
    private function student(Tenant $tenant, User $actor, int $studentId, array $desk, ?int $credentialId): array
    {
        // Permission first, so a refusal says nothing about the person.
        $student = $this->access->scopeStudents($actor)->whereKey($studentId)->with(['class:id,name', 'section:id,name', 'user:id,avatar_path'])->first();
        if ($student === null || Gate::forUser($actor)->denies('manageAttendance', $student)) {
            $this->refuse($actor, $desk, 'not_allowed', __('You are not allowed to record attendance for this person.'), $credentialId);
        }
        $about = ['student_id' => $student->id];
        if (! $this->settings->all()['scan_students']) {
            $this->refuse($actor, $desk, 'switched_off', __('Scanning student cards is switched off in the attendance settings.'), $credentialId, $about);
        }
        if ($student->status !== 'active') {
            $this->refuse($actor, $desk, 'not_active', __('This person is not active.'), $credentialId, $about);
        }
        if ($student->class_id === null) {
            $this->refuse($actor, $desk, 'no_class', __('This student needs a class before attendance can be recorded.'), $credentialId, $about);
        }
        $session = $this->settings->session($desk['session']);
        if ($session !== null && ! AttendanceSettings::takesPart($session, (int) $student->class_id, (int) $student->section_id)) {
            $this->refuse($actor, $desk, 'other_session', __('The class of this student does not take part in this session.'), $credentialId, $about);
        }
        $this->checkDay($actor, $desk, $student->branch_id, $credentialId, $about);
        if ($this->rules->isLocked($actor, $student->class_id, $student->section_id, $desk['date'], $desk['session'])) {
            $this->refuse($actor, $desk, 'handed_in', __('This register has been handed in. Ask for a correction to change it.'), $credentialId, $about);
        }

        $find = fn (): ?Attendance => Days::between(Attendance::query(), 'date', $desk['date'], $desk['date'])
            ->where('student_id', $student->id)->where('session', $desk['session'])->first();
        $save = fn (array $values, array $origin): int => $this->attendance->saveStudentAttendance($tenant, $desk['date'], $desk['session'], [[
            'student_id' => $student->id, 'class_id' => (int) $student->class_id, 'section_id' => $student->section_id, ...$values,
        ]], $actor->id, $origin);

        return [
            ...$this->record($actor, $desk, $find, $save, $credentialId, $about),
            'kind' => 'student',
            'name' => $student->name,
            'identifier' => $student->admission_number ?? $student->roll_number,
            'className' => $student->class?->name,
            'sectionName' => $student->section?->name,
            // The same photo as on the card, so the two can be compared.
            'photo' => $student->photoUrl(),
            'onLeave' => $this->leave->ofStudents([$student->id], $desk['date']) !== [],
        ];
    }

    /**
     * @param  Desk  $desk
     * @return array<string, mixed>
     */
    private function staff(Tenant $tenant, User $actor, int $userId, array $desk, ?int $credentialId): array
    {
        if ($userId === $actor->id && ! $actor->isMadrasaAdmin()) {
            $this->refuse($actor, $desk, 'own_card', __('You cannot check yourself in. Ask an administrator to scan your card.'), $credentialId);
        }
        $person = $this->people($tenant, $actor)?->whereKey($userId)->first();
        if ($person === null) {
            $this->refuse($actor, $desk, 'not_allowed', __('You are not allowed to record attendance for this person.'), $credentialId);
        }
        $about = ['user_id' => $person->id];
        if (! $this->settings->all()['scan_staff']) {
            $this->refuse($actor, $desk, 'switched_off', __('Scanning staff cards is switched off in the attendance settings.'), $credentialId, $about);
        }
        if (! $person->is_active) {
            $this->refuse($actor, $desk, 'not_active', __('This person is not active.'), $credentialId, $about);
        }
        $this->checkDay($actor, $desk, $this->access->branchLimit($actor), $credentialId, $about);

        $find = fn (): ?StaffAttendance => Days::between(StaffAttendance::query(), 'date', $desk['date'], $desk['date'])
            ->where('user_id', $person->id)->where('session', $desk['session'])->first();
        $save = fn (array $values, array $origin): int => $this->attendance->saveStaffAttendance($tenant, $desk['date'], $desk['session'],
            [['user_id' => $person->id, ...$values]], $actor->id, $origin);

        return [
            ...$this->record($actor, $desk, $find, $save, $credentialId, $about),
            'kind' => 'staff',
            'name' => $person->name,
            'identifier' => null,
            'className' => null,
            'sectionName' => null,
            'photo' => $person->avatar,
            'onLeave' => $this->leave->ofStaff([$person->id], $desk['date']) !== [],
        ];
    }

    /**
     * Manual fallback for a missing or unreadable card.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function search(Tenant $tenant, User $actor, string $term, ?string $only = null): Collection
    {
        if (mb_strlen($term) < 2) {
            return collect();
        }

        $students = $only === 'staff' ? collect() : Register::matching($this->access->scopeStudents($actor)->where('status', 'active'), $term)
            ->with(['class:id,name', 'section:id,name'])
            ->orderBy('name')->limit(10)->get()->toBase()
            ->map(fn (Student $student): array => [
                'type' => 'student',
                'id' => $student->id,
                'name' => $student->name,
                'identifier' => $student->admission_number ?? $student->roll_number,
                'detail' => trim(($student->class?->name ?? '').' '.($student->section?->name ?? '')),
            ]);
        $staff = $only === 'student' ? collect() : ($this->people($tenant, $actor, $term)?->orderBy('users.name')->limit(10)->get()->toBase()
            ->map(fn (User $user): array => [
                'type' => 'staff', 'id' => $user->id, 'name' => $user->name, 'identifier' => null, 'detail' => '',
            ]) ?? collect());

        return $students->concat($staff)->values();
    }

    /** @return BelongsToMany<User, Tenant>|null Null when the operator may not record staff at all. */
    private function people(Tenant $tenant, User $actor, string $search = ''): ?BelongsToMany
    {
        return Gate::forUser($actor)->denies('create', StaffAttendance::class) ? null
            : Register::people($tenant, search: $search, branchId: $this->access->branchLimit($actor));
    }

    /**
     * @param  Desk  $desk
     * @param  array<string, int>  $about
     */
    private function checkDay(User $actor, array $desk, ?int $branchId, ?int $credentialId, array $about): void
    {
        if ($desk['date'] !== $this->clock->today() && ! $this->maySetDate($actor)) {
            $this->refuse($actor, $desk, 'other_day', __('Only the office can record an earlier day at the scanner.'), $credentialId, $about);
        }
        $refusal = $this->rules->refusal($actor, $desk['date'], $branchId);
        if ($refusal !== null) {
            $this->refuse($actor, $desk, 'day_closed', $refusal, $credentialId, $about);
        }
        $session = $this->settings->session($desk['session']);
        $state = $session === null || $desk['date'] !== $this->clock->today() ? 'open' : $this->clock->state($session);
        if ($state === 'early') {
            $this->refuse($actor, $desk, 'too_early', __('This session is not open yet.'), $credentialId, $about);
        }
        // Going home is recorded after the end as a matter of course.
        if ($state === 'closed' && $desk['direction'] === 'in' && ! $this->settings->all()['scan_after_close']) {
            $this->refuse($actor, $desk, 'closed', __('This session is over. Use the register or a correction.'), $credentialId, $about);
        }
    }

    /**
     * @template TRecord of Attendance|StaffAttendance
     *
     * @param  Desk  $desk
     * @param  \Closure(): (TRecord|null)  $find
     * @param  \Closure(array<string, mixed>, array<string, mixed>): int  $save
     * @param  array<string, int>  $about
     * @return array<string, mixed>
     */
    private function record(User $actor, array $desk, \Closure $find, \Closure $save, ?int $credentialId, array $about): array
    {
        $isToday = $desk['date'] === $this->clock->today();
        $time = $isToday ? $this->clock->now()->format('H:i') : null;
        $session = $this->settings->session($desk['session']);
        $origin = ['source' => $desk['method'] === 'card' ? 'qr' : 'desk'];
        $before = $find();

        if ($desk['direction'] === 'out') {
            if ($before === null || ! in_array($before->status, AttendanceSettings::ATTENDED, true)) {
                $this->refuse($actor, $desk, 'not_here', __('No arrival is recorded for this session, so nobody can leave it.'), $credentialId, $about);
            }
            if ($time === null) {
                $this->refuse($actor, $desk, 'other_day', __('Leaving can only be scanned today. Write the time in the register.'), $credentialId, $about);
            }
            $outcome = 'duplicate';
            if ($before->check_out === null) {
                $save(['status' => $this->clock->departure($session, $time, $before->status), 'check_out' => $time], $origin);
                $outcome = 'left';
            }
        } else {
            $saved = $before === null ? $save(
                ['status' => $time === null ? 'present' : $this->clock->arrival($session, $time), 'check_in' => $time],
                [...$origin, 'keep_existing' => true],
            ) : 0;
            $outcome = $saved > 0 ? 'recorded' : null;
        }

        $record = $find();
        // Somebody else may have been quicker; what they saved stays.
        $outcome ??= $record !== null && in_array($record->status, AttendanceSettings::ATTENDED, true) ? 'duplicate' : 'unchanged';
        $this->log($actor, $desk, $outcome, null, $credentialId, $about);
        $markedAt = $record?->marked_at;
        $isNew = in_array($outcome, ['recorded', 'left'], true);

        return [
            'outcome' => $outcome,
            'direction' => $desk['direction'],
            'status' => $record->status ?? 'present',
            'session' => $desk['session'],
            'sessionName' => $this->settings->name($desk['session']),
            'date' => $desk['date'],
            'time' => $isNew ? $this->clock->now()->format('H:i')
                : ($markedAt instanceof CarbonInterface ? $markedAt->setTimezone($this->clock->now()->timezone)->format('H:i') : null),
            'checkIn' => $record?->check_in === null ? null : substr($record->check_in, 0, 5),
            'checkOut' => $record?->check_out === null ? null : substr($record->check_out, 0, 5),
            'leftEarly' => $outcome === 'left' && $time !== null && $this->clock->leavesEarly($session, $time),
            'recordedBy' => $isNew ? $actor->name : User::query()->whereKey($record?->marked_by)->value('name'),
            'reference' => (string) str()->uuid(),
        ];
    }

    /**
     * @param  Desk  $desk
     * @param  array<string, int>  $about
     */
    private function refuse(User $actor, array $desk, string $code, string $message, ?int $credentialId = null, array $about = []): never
    {
        $this->log($actor, $desk, 'refused', $code, $credentialId, $about);

        throw ValidationException::withMessages(['token' => $message]);
    }

    /**
     * @param  Desk  $desk
     * @param  array<string, int>  $about
     */
    private function log(User $actor, array $desk, string $outcome, ?string $reason, ?int $credentialId, array $about): void
    {
        AttendanceScan::query()->create([
            'credential_id' => $credentialId, ...$about, 'date' => $desk['date'], 'session' => $desk['session'], 'direction' => $desk['direction'],
            'method' => $desk['method'], 'outcome' => $outcome, 'reason' => $reason, 'scanned_by' => $actor->id,
        ]);
    }

    /**
     * The last scans of this operator; the office sees those of everybody it may see.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function recent(User $actor, string $date): Collection
    {
        $branchId = $this->access->branchLimit($actor);
        $names = $this->settings->names();

        return Days::between(AttendanceScan::query(), 'date', $date, $date)
            ->when(! $actor->isMadrasaAdmin(), fn (Builder $query) => $query->where(fn (Builder $own) => $own->where('scanned_by', $actor->id)
                ->when($actor->isBranchAdmin(), fn (Builder $more) => $more->orWhereIn('student_id', Student::query()->where('branch_id', $branchId)->select('students.id')))))
            ->with(['student:id,name,tenant_id', 'user:id,name'])->orderByDesc('id')->limit(15)->get()->toBase()
            ->map(fn (AttendanceScan $scan): array => [
                'id' => $scan->id,
                'name' => $scan->student->name ?? $scan->user?->name,
                'kind' => $scan->user_id === null ? 'student' : 'staff',
                'outcome' => $scan->outcome,
                'reason' => $scan->reason,
                'direction' => $scan->direction,
                'method' => $scan->method,
                'session' => $names[$scan->session] ?? $scan->session,
                'at' => $scan->created_at?->toIso8601String(),
            ]);
    }
}
