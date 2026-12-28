<?php

namespace App\Services\Attendance;

use App\Jobs\DeliverAttendanceAlert;
use App\Models\AttendanceAlertLog;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Who hears of a leave request and of its answer. Parents hear through the same
 * channels, switches and message history as for an absence.
 */
class LeaveNews
{
    /** What happened => how the message log calls it. */
    private const TYPES = ['asked' => 'leave_asked', 'approved' => 'leave_approved', 'rejected' => 'leave_refused'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AttendanceNews $news,
        private readonly ResponsibleTeachers $teachers,
        private readonly AttendanceSettings $settings,
        private readonly AlertSettings $alerts,
    ) {}

    public function asked(LeaveRequest $leave, User $by): void
    {
        $tenant = $this->tenant();
        $student = $leave->student;
        $name = $student->name ?? $leave->user?->name;
        $ofStaff = $student === null;
        $branchId = $student === null ? $this->branchOf($tenant, (int) $leave->user_id) : $student->branch_id;
        $words = fn (string $area): \Closure => fn (string $locale): array => [
            'title' => (string) __('New leave request', [], $locale),
            'text' => (string) __(':name asks for leave: :dates. Reason: :reason', ['name' => $name, 'dates' => self::dates($leave, $locale), 'reason' => Str::limit($leave->reason, 120)], $locale),
            'url' => "{$area}/leave-requests".($ofStaff ? '?people=staff' : ''),
            'action' => (string) __('Review', [], $locale),
        ];
        $office = $this->news->office($tenant, $branchId)->reject(fn (User $person): bool => $person->is($by));
        $this->news->tell($tenant, $office, 'leave', $words('/admin'), $leave->student_id);

        if ($student !== null) {
            if ($this->settings->all()['leave_by_teachers']) {
                $this->news->tell($tenant, $this->teachersOf($tenant, $student)->diff($office), 'leave', $words('/teacher'), $student->id);
            }
            $this->tellFamily($tenant, $student, $leave, 'asked');
        }
    }

    public function answered(LeaveRequest $leave, User $by): void
    {
        $tenant = $this->tenant();
        $approved = $leave->status === 'approved';
        if ($leave->user !== null) {
            $this->news->tell($tenant, [$leave->user], 'leave', fn (string $locale): array => [
                'title' => (string) ($approved ? __('Leave approved', [], $locale) : __('Leave refused', [], $locale)),
                'text' => self::text($leave, $leave->user->name, $locale), 'url' => '/staff/attendance',
            ]);

            return;
        }
        $student = $leave->student;
        if ($student === null) {
            return;
        }
        // A teacher plans with an approval; a refusal changes nothing for the class.
        if ($approved) {
            $this->news->tell($tenant, $this->teachersOf($tenant, $student)->reject(fn (User $person): bool => $person->is($by)), 'leave', fn (string $locale, User $person): array => [
                'title' => (string) __('Student on leave', [], $locale), 'text' => self::text($leave, $student->name, $locale),
                'url' => AttendanceNews::area($person).'/leave-requests?status=approved',
            ], $student->id);
        }
        $this->tellFamily($tenant, $student, $leave, $leave->status);
    }

    /** @return LeaveRequest|null The request a message in the log is about. */
    public static function ofLog(AttendanceAlertLog $log): ?LeaveRequest
    {
        return in_array($log->alert_type, self::TYPES, true)
            ? LeaveRequest::query()->with('student')->find((int) (explode(':', (string) $log->event_key)[1] ?? 0)) : null;
    }

    public static function title(string $type, string $locale): string
    {
        return (string) match ($type) {
            'leave_asked' => __('Leave request received', [], $locale),
            'leave_approved' => __('Leave approved', [], $locale),
            default => __('Leave refused', [], $locale),
        };
    }

    /** What the message of the log says, also when the request got another answer meanwhile. */
    public static function text(LeaveRequest $leave, string $name, string $locale, ?string $type = null): string
    {
        $words = ['name' => $name, 'dates' => self::dates($leave, $locale)];
        $text = (string) match ($type ?? self::TYPES[$leave->status] ?? '') {
            'leave_asked' => __('We received the leave request of :name for :dates. You will hear from us.', $words, $locale),
            'leave_approved' => __('The leave of :name is approved: :dates.', $words, $locale),
            default => __('The leave of :name was refused: :dates.', $words, $locale),
        };

        return $type === 'leave_asked' || blank($leave->decision_note) ? $text : $text.' '.__('Note: :note', ['note' => $leave->decision_note], $locale);
    }

    private function tellFamily(Tenant $tenant, Student $student, LeaveRequest $leave, string $what): void
    {
        $type = self::TYPES[$what];
        $settings = $this->alerts->all();
        if (! $settings['enabled'] || ! $settings[AlertSettings::TYPES[$type]]) {
            return;
        }
        $log = AttendanceAlertLog::query()->createOrFirst([
            // An answer can change, and each one is told once.
            'student_id' => $student->id, 'event_key' => implode(':', [$type, $leave->id, $leave->decided_at?->getTimestamp() ?? 0]),
        ], ['alert_type' => $type, 'alert_date' => $leave->from_date->toDateString(), 'session' => '', 'occurrences' => 1, 'status' => 'pending']);
        if ($log->wasRecentlyCreated) {
            DeliverAttendanceAlert::dispatch($tenant->id, $log->id);
        }
    }

    /** @return Collection<int, User> */
    private function teachersOf(Tenant $tenant, Student $student): Collection
    {
        return $student->class_id === null ? new Collection : $this->teachers->one($tenant, (int) $student->class_id, $student->section_id);
    }

    private function branchOf(Tenant $tenant, int $userId): ?int
    {
        $branch = $tenant->users()->whereKey($userId)->first()?->pivot->branch_id;

        return $branch === null ? null : (int) $branch;
    }

    private static function dates(LeaveRequest $leave, string $locale): string
    {
        $from = AttendanceNews::day($leave->from_date->toDateString(), $locale);
        $to = AttendanceNews::day($leave->to_date->toDateString(), $locale);

        return $from === $to ? $from : "{$from} – {$to}";
    }

    private function tenant(): Tenant
    {
        return $this->context->current() ?? throw new \LogicException('Leave belongs to an open madrasa.');
    }
}
