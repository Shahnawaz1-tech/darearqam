<?php

namespace App\Jobs;

use App\Models\AttendanceAlertLog;
use App\Models\Tenant;
use App\Services\AttendanceAlertMessenger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class DeliverAttendanceAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [30, 120, 600];

    public function __construct(
        private readonly int $tenantId,
        private readonly int $studentId,
        private readonly string $alertType,
        private readonly string $date,
        private readonly string $session,
        private readonly int $occurrences,
        private readonly int $lookbackDays,
        private readonly bool $whatsappEnabled,
        private readonly bool $smsEnabled,
    ) {}

    public function handle(AttendanceAlertMessenger $messenger): void
    {
        $log = AttendanceAlertLog::query()
            ->where('tenant_id', $this->tenantId)
            ->where('student_id', $this->studentId)
            ->where('alert_type', $this->alertType)
            ->whereDate('alert_date', $this->date)
            ->first();
        if ($log === null || in_array($log->status, ['sent', 'partial', 'skipped'], true)) {
            return;
        }

        $tenant = Tenant::query()->find($this->tenantId);
        $settings = $tenant?->attendance_alert_settings ?? [];
        if ($tenant === null || ! ($settings['enabled'] ?? false)) {
            $log->update(['status' => 'skipped', 'delivery_results' => ['reason' => 'Attendance alerts are disabled.']]);
            return;
        }

        $whatsappEnabled = $this->whatsappEnabled && (bool) ($settings['whatsapp_enabled'] ?? false);
        $smsEnabled = $this->smsEnabled && (bool) ($settings['sms_enabled'] ?? false);

        $guardian = DB::table('student_guardians')
            ->where('tenant_id', $this->tenantId)
            ->where('student_id', $this->studentId)
            ->where('can_receive_attendance_alerts', true)
            ->orderByDesc('is_primary')
            ->first(['name', 'phone', 'whatsapp_number']);
        $student = DB::table('students')->where('tenant_id', $this->tenantId)->where('id', $this->studentId)->where('status', 'active')->whereNull('deleted_at')->first(['name']);

        if ($guardian === null || $student === null) {
            $log->update(['status' => 'skipped', 'delivery_results' => ['reason' => 'No opted-in guardian contact is available.']]);
            return;
        }

        $results = $messenger->send(
            studentName: $student->name,
            guardianName: (string) ($guardian->name ?: 'Parent'),
            alertType: $this->alertType,
            date: $this->date,
            session: $this->session,
            occurrences: $this->occurrences,
            lookbackDays: $this->lookbackDays,
            whatsapp: $whatsappEnabled ? ($guardian->whatsapp_number ?: $guardian->phone) : null,
            sms: $smsEnabled ? $guardian->phone : null,
        );

        $successes = collect($results)->where('ok', true)->count();
        $status = $successes === count($results) && $successes > 0
            ? 'sent'
            : ($successes > 0 ? 'partial' : 'failed');
        $log->update(['status' => $status, 'delivery_results' => $results]);
    }

    public function failed(): void
    {
        DB::table('attendance_alert_logs')
            ->where('tenant_id', $this->tenantId)
            ->where('student_id', $this->studentId)
            ->where('alert_type', $this->alertType)
            ->whereDate('alert_date', $this->date)
            ->where('status', 'pending')
            ->update([
                'status' => 'failed',
                'delivery_results' => json_encode(['reason' => 'Delivery job exhausted its retry attempts.']),
                'updated_at' => now(),
            ]);
    }
}
