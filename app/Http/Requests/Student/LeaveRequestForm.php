<?php

namespace App\Http\Requests\Student;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

class LeaveRequestForm extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from_date' => ['required', 'date', 'after_or_equal:'.app(TenantContext::class)->today()->toDateString()],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }
}
