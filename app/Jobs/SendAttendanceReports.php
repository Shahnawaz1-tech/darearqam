<?php

namespace App\Jobs;

use App\Models\Student;
use App\Models\Tenant;
use App\Services\Attendance\AlertSettings;
use App\Services\Attendance\ParentReports;
use App\Services\Attendance\SessionClock;
use App\Support\Homepage\PublicTenant;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Runs every hour. From eight in the morning, on the clock of each madrasa, it
 * sends the reports of the week and the month that just ended, where the
 * madrasa switched that on. A server that was off catches up for three days.
 */
class SendAttendanceReports implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const HOUR = 8;

    private const CATCH_UP_DAYS = 3;

    public function handle(): void
    {
        Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->orderBy('id')->each(function (Tenant $madrasa): void {
            if (! $madrasa->isWritable() || $madrasa->waitsForDatabase()) {
                return;
            }
            try {
                PublicTenant::run($madrasa, fn () => $this->send($madrasa));
            } catch (Throwable $exception) {
                // One madrasa's trouble does not keep the others from their reports.
                report($exception);
            }
        });
    }

    private function send(Tenant $madrasa): void
    {
        $settings = app(AlertSettings::class)->all();
        $kinds = array_keys(array_filter(['week' => $settings['report_weekly'], 'month' => $settings['report_monthly']]));
        $now = app(SessionClock::class)->now();
        if ($kinds === [] || $now->hour < self::HOUR || app(AlertSettings::class)->channels() === []) {
            return;
        }
        $reports = app(ParentReports::class);
        $today = CarbonImmutable::parse($now->toDateString());
        foreach ($kinds as $kind) {
            $ended = $reports->beside($reports->period($kind, $today->toDateString()), -1);
            if (CarbonImmutable::parse($ended['to'])->diffInDays($today) <= self::CATCH_UP_DAYS) {
                $ids = array_values(array_map(intval(...), Student::active()->whereNotNull('class_id')->orderBy('id')->pluck('id')->all()));
                $reports->send($madrasa, $ids, $ended, ParentReports::NEW);
            }
        }
    }
}
