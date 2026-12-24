<?php

namespace App\Http\Requests\Admin\Academics;

use App\Models\AdmissionDepartment;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveDepartmentRequest extends AcademicRequest
{
    public function authorize(): bool
    {
        $department = $this->record();

        return $department === null
            ? $this->user()?->can('create', AdmissionDepartment::class) ?? false
            : $this->user()?->can('update', $department) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'name_ur' => ['nullable', 'string', 'max:150'],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:40', Rule::unique('admission_departments', 'code')->where('tenant_id', $this->tenantId())->ignore($this->record()?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('name') && self::nameTaken((string) $this->input('name'), $this->record()?->id)) {
                $validator->errors()->add('name', __('A department with this name already exists.'));
            }
        }];
    }

    /** "Hifz" and " hifz " are the same department. */
    public static function nameTaken(string $name, ?int $except): bool
    {
        $wanted = Str::lower(Str::squish($name));

        return AdmissionDepartment::query()->when($except !== null, fn ($query) => $query->whereKeyNot($except))->pluck('name')
            ->contains(fn (string $other): bool => Str::lower(Str::squish($other)) === $wanted);
    }

    private function record(): ?AdmissionDepartment
    {
        $department = $this->route('department');

        return $department instanceof AdmissionDepartment ? $department : null;
    }
}
