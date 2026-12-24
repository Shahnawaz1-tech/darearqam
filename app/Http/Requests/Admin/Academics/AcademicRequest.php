<?php

namespace App\Http\Requests\Admin\Academics;

use App\Services\Academics\TeacherAssignments;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

/** What the forms of the academic setup have in common. */
abstract class AcademicRequest extends FormRequest
{
    protected function tenantId(): int
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();
        abort_unless($tenantId !== null, 403);

        return (int) $tenantId;
    }

    /** A record of this madrasa. */
    protected function ours(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('tenant_id', $this->tenantId());
    }

    protected function idOrNull(string $field): ?int
    {
        return $this->filled($field) ? $this->integer($field) : null;
    }

    /** A teacher already in the place may stay there, even if the rules have changed since. */
    protected function checkTeacher(Validator $validator, string $field, ?int $userId, ?int $branchId, ?int $current = null): void
    {
        if ($userId === null || $userId === $current || $validator->errors()->has($field)) {
            return;
        }
        $refusal = app(TeacherAssignments::class)->refuse($userId, $branchId);
        if ($refusal !== null) {
            $validator->errors()->add($field, $refusal);
        }
    }

    protected function checkCapacity(Validator $validator, int $students): void
    {
        if (! $validator->errors()->has('capacity') && $this->filled('capacity') && $this->integer('capacity') < $students) {
            $validator->errors()->add('capacity', __(':count students are here now, so the capacity cannot be lower.', ['count' => $students]));
        }
    }
}
