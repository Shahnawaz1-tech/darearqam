<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Services\MadrasaEraser;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Throwable;

/** Saves and then erases a madrasa, after the platform's owner decided so. See MadrasaEraser. */
class EraseMadrasa implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public int $uniqueFor = 1800;

    public function __construct(private readonly int $madrasaId) {}

    public function uniqueId(): string
    {
        return (string) $this->madrasaId;
    }

    public function handle(MadrasaEraser $eraser): void
    {
        $madrasa = Tenant::query()->where('status', Tenant::STATUS_ERASING)->find($this->madrasaId);
        if ($madrasa === null) {
            return;
        }

        try {
            $eraser->run($madrasa);
        } catch (Throwable $exception) {
            // The message of a database error can contain people's data, so only the log gets it.
            report($exception);
            $eraser->stopped($this->madrasaId);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $eraser = app(MadrasaEraser::class);
        $madrasa = Tenant::query()->find($this->madrasaId);
        // A second worker was given the job while the first one is still busy with it.
        if ($exception instanceof MaxAttemptsExceededException && $madrasa !== null && $eraser->busy($madrasa)) {
            return;
        }
        $eraser->stopped($this->madrasaId);
    }
}
