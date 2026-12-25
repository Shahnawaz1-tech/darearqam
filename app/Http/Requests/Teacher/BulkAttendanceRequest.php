<?php

namespace App\Http\Requests\Teacher;

use App\Services\Attendance\AttendanceSettings;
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
            'session' => ['required', Rule::in(app(AttendanceSettings::class)->keys())],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.student_id' => ['required', 'integer', Rule::exists('students', 'id')->where(fn ($query) => $query->where('tenant_id', $tenantId)->where('status', 'active')->whereNull('deleted_at'))],
            'entries.*.status' => ['required', Rule::in(AttendanceSettings::STATUSES)],
            'entries.*.note' => ['nullable', 'string', 'max:200'],
        ];
    }
}
