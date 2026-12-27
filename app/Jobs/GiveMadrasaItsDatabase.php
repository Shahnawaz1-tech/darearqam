<?php

namespace App\Jobs;

use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Services\MadrasaMove;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\PlatformDatabase;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Throwable;

/**
 * Makes the database of a new madrasa, which stays closed until it is ready. It
 * can be run again after a failure: it starts over, and the records it copies
 * from are never touched.
 */
class GiveMadrasaItsDatabase implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    public function __construct(private readonly int $madrasaId) {}

    public function uniqueId(): string
    {
        return (string) $this->madrasaId;
    }

    public function handle(MadrasaMove $move): void
    {
        $madrasa = Tenant::query()->whereIn('database_state', [MadrasaDatabases::PREPARING, MadrasaDatabases::FAILED])->find($this->madrasaId);
        if ($madrasa === null) {
            return;
        }

        $this->note(MadrasaDatabases::PREPARING, ['database_note' => null]);

        try {
            $move->run($madrasa, fn (string $step) => $this->note(MadrasaDatabases::PREPARING, ['database_note' => $step]));
        } catch (Throwable $exception) {
            // The message of a database error can contain people's data, so only the log gets it.
            report($exception);
            $this->failed();
        }
    }

    public function failed(?Throwable $exception = null): void
    {
        $madrasa = Tenant::query()->find($this->madrasaId);
        // A second worker was given the job while the first one is still busy with it.
        if ($exception instanceof MaxAttemptsExceededException && $madrasa !== null && app(MadrasaMove::class)->busy($madrasa)) {
            return;
        }
        $this->note(MadrasaDatabases::FAILED);
        PlatformAuditLog::record(null, 'database_failed', null, [], $madrasa);
    }

    /**
     * After a failure the last step stays: it says where it stopped.
     *
     * @param  array{database_note?: string|null}  $also
     */
    private function note(string $state, array $also = []): void
    {
        PlatformDatabase::table('tenants')->where('id', $this->madrasaId)
            ->whereIn('database_state', [MadrasaDatabases::PREPARING, MadrasaDatabases::FAILED])
            ->update(['database_state' => $state, 'database_since' => now(), ...$also]);
    }
}
