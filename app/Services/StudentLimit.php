<?php

namespace App\Services;

use App\Models\Scopes\TenantScope;
use App\Models\Student;
use App\Models\Tenant;
use Illuminate\Validation\ValidationException;

/**
 * Keeps a madrasa within the number of active students of its plan. Called by
 * the Student model itself, so no way of admitting a student can skip it.
 * Students already active are never touched.
 */
class StudentLimit
{
    public function ensureRoom(int $tenantId): void
    {
        if (Tenant::query()->find($tenantId)?->studentLimit() === null) {
            return;
        }

        // One admission at a time, so two cannot both take the last place.
        $madrasa = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
        $limit = $madrasa->studentLimit();

        if ($limit !== null && $this->active($tenantId) >= $limit) {
            throw ValidationException::withMessages(['student_limit' => __(
                'The plan of this madrasa allows :limit active students, and all places are used. Ask the owner to change the plan.',
                ['limit' => $limit],
            )]);
        }
    }

    public function active(int $tenantId): int
    {
        return Student::query()->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)->where('status', 'active')->count();
    }
}
