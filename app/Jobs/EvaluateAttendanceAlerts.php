<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Notifications\AttendanceAlertRaised;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class EvaluateAttendanceAlerts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public function __construct(
        private readonly int $tenantId,
        private readonly array $studentIds,
        private readonly string $date,
        private readonly string $session,
    ) {}

    public function handle(): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }

        $settings = array_merge([
            'enabled' => false,
            'late_threshold' => 3,
            'absent_threshold' => 2,
            'lookback_days' => 30,
            'whatsapp_enabled' => true,
            'sms_enabled' => false,
        ], $tenant->attendance_alert_settings ?? []);

        if (! $settings['enabled'] || ! in_array($this->session, ['morning', 'evening'], true)) {
            return;
        }

        $todayStatus = DB::table('attendances')
            ->where('tenant_id', $this->tenantId)
            ->whereIn('student_id', $this->studentIds)
            ->whereDate('date', $this->date)
            ->where('session', $this->session)
            ->pluck('status', 'student_id');

        $since = Carbon::parse($this->date)->subDays((int) $settings['lookback_days'] - 1)->toDateString();

        foreach ($this->studentIds as $studentId) {
            $studentId = (int) $studentId;
            $currentStatus = $todayStatus->get($studentId);
            foreach (['late', 'absent'] as $alertType) {
                if ($currentStatus !== $alertType) {
                    continue;
                }

                $occurrences = DB::table('attendances')
                    ->where('tenant_id', $this->tenantId)
                    ->where('student_id', $studentId)
                    ->whereIn('session', ['morning', 'evening'])
                    ->whereBetween('date', [$since, $this->date])
                    ->where('status', $alertType)
                    ->count();
                $threshold = (int) $settings[$alertType.'_threshold'];
                if ($occurrences < $threshold) {
                    continue;
                }

                $student = DB::table('students')
                    ->where('tenant_id', $this->tenantId)
                    ->where('id', $studentId)
                    ->where('status', 'active')
                    ->whereNull('deleted_at')
                    ->first(['name', 'branch_id']);
                if ($student === null) {
                    continue;
                }

                $inserted = DB::table('attendance_alert_logs')->insertOrIgnore([
                    'tenant_id' => $this->tenantId,
                    'student_id' => $studentId,
                    'alert_type' => $alertType,
                    'alert_date' => $this->date,
                    'session' => $this->session,
                    'occurrences' => $occurrences,
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($inserted === 0) {
                    continue;
                }

                $notification = new AttendanceAlertRaised(
                    $this->tenantId,
                    $studentId,
                    $student->name,
                    $alertType,
                    $occurrences,
                    (int) $settings['lookback_days'],
                );
                $admins = $tenant->users()
                    ->wherePivotIn('role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN])
                    ->get();
                if ($student->branch_id !== null) {
                    $admins = $admins->concat($tenant->users()
                        ->wherePivot('role', Tenant::ROLE_BRANCH_ADMIN)
                        ->where('users.branch_id', $student->branch_id)
                        ->get());
                }
                foreach ($admins as $admin) {
                    try {
                        $admin->notify($notification);
                    } catch (\Throwable $exception) {
                        logger()->warning('Could not broadcast an attendance alert to an admin.', [
                            'tenant_id' => $this->tenantId,
                            'notification_user_id' => $admin->id,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }

                DeliverAttendanceAlert::dispatch(
                    $this->tenantId,
                    $studentId,
                    $alertType,
                    $this->date,
                    $this->session,
                    $occurrences,
                    (int) $settings['lookback_days'],
                    (bool) $settings['whatsapp_enabled'],
                    (bool) $settings['sms_enabled'],
                );
            }
        }
    }
}
