<?php

namespace App\Http\Requests\Teacher;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();

        return [
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
            'date' => ['required', 'date_format:Y-m-d'],
            'session' => ['required', 'in:morning,evening'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.student_id' => ['required', 'integer', Rule::exists('students', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)->where('status', 'active')->whereNull('deleted_at'))],
            'entries.*.status' => ['required', 'in:present,absent,late,half_day,leave,excused'],
            'entries.*.note' => ['nullable', 'string', 'max:200'],
        ];
    }
}
