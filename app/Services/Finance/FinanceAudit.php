<?php

namespace App\Services\Finance;

use App\Models\FinanceAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Writes and reads the history of money changes. */
class FinanceAudit
{
    /** @param array<string, mixed> $details */
    public function record(string $action, Model $subject, User $by, ?int $amount = null, array $details = [], ?int $branchId = null): void
    {
        FinanceAuditLog::create([
            'branch_id' => $branchId ?? $subject->getAttribute('branch_id'),
            'actor_id' => $by->id,
            'actor_name' => $by->name,
            'action' => $action,
            'subject_type' => $this->type($subject),
            'subject_id' => $subject->getKey(),
            'amount' => $amount,
            'details' => $details === [] ? null : $details,
        ]);
    }

    /** @return list<array{id: int, action: string, by: string|null, amount: int|null, reason: string|null, at: string}> */
    public function history(Model $subject): array
    {
        /** @var Collection<int, FinanceAuditLog> $logs */
        $logs = FinanceAuditLog::query()
            ->where('subject_type', $this->type($subject))->where('subject_id', $subject->getKey())
            ->latest('id')->limit(100)->get();

        return array_values($logs->map(fn (FinanceAuditLog $log): array => [
            'id' => $log->id,
            'action' => $log->action,
            'by' => $log->actor_name,
            'amount' => $log->amount,
            'reason' => isset($log->details['reason']) ? (string) $log->details['reason'] : null,
            'at' => $log->created_at->toIso8601String(),
        ])->all());
    }

    private function type(Model $subject): string
    {
        return Str::snake(class_basename($subject));
    }
}
