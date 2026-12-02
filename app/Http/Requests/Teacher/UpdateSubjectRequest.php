<?php

namespace App\Http\Requests\Teacher;

use App\Models\Subject;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $subject = $this->route('subject');

        return $subject instanceof Subject && ($this->user()?->can('update', $subject) ?? false);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'description' => ['nullable', 'string', 'max:1000'],
            'class_id' => ['prohibited'],
            'teacher_id' => ['prohibited'],
            'name' => ['prohibited'],
            'code' => ['prohibited'],
            'is_active' => ['prohibited'],
            'total_marks' => ['prohibited'],
            'passing_marks' => ['prohibited'],
            'tenant_id' => ['prohibited'],
        ];
    }
}
