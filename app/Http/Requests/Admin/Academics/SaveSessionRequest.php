<?php

namespace App\Http\Requests\Admin\Academics;

use App\Models\AcademicSession;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveSessionRequest extends AcademicRequest
{
    /** Classes, students and enrollments keep the name of their session in a column this long. */
    private const NAME_LENGTH = 20;

    public function authorize(): bool
    {
        $session = $this->record();

        return $session === null
            ? $this->user()?->can('create', AcademicSession::class) ?? false
            : $this->user()?->can('update', $session) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $session = $this->record();

        $this->merge([
            'code' => $this->filled('code') ? $this->input('code') : ($session !== null ? $session->code : $this->input('name')),
            'hijri_label' => $this->filled('hijri_label') ? $this->input('hijri_label') : $this->input('name'),
            // Not said: it stays the current session, or becomes it when there is none.
            'is_current' => $this->has('is_current')
                ? $this->boolean('is_current')
                : $this->boolean('is_active') && ($session?->is_current
                    || AcademicSession::query()->when($session !== null, fn ($query) => $query->whereKeyNot($session?->id))->current()->doesntExist()),
        ]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $session = $this->record();
        $unique = fn (string $column) => Rule::unique('academic_sessions', $column)->where('tenant_id', $this->tenantId())->ignore($session?->id);
        $length = max(self::NAME_LENGTH, mb_strlen((string) $session?->name));

        return [
            'name' => ['required', 'string', "max:{$length}", $unique('name')],
            'code' => ['required', 'string', 'max:30', $unique('code')],
            'hijri_label' => ['nullable', 'string', 'max:30'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'admissions_open_at' => ['nullable', 'date'],
            'admissions_close_at' => ['nullable', 'date', 'after_or_equal:admissions_open_at'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
            'is_current' => ['required', 'boolean'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $session = $this->record();
            $errors = $validator->errors();

            if ($session !== null && ($session->closed_at !== null || $session->archived_at !== null)) {
                $errors->add('is_active', __('This session is closed. Reopen it first.'));

                return;
            }
            if ($this->boolean('is_current') && ! $this->boolean('is_active')) {
                $errors->add('is_current', __('The current academic session must be active.'));
            }
            if (! $errors->hasAny(['ends_at', 'admissions_open_at', 'admissions_close_at']) && $this->filled('ends_at')) {
                foreach (['admissions_open_at', 'admissions_close_at'] as $field) {
                    if ($this->filled($field) && $this->date($field)?->greaterThan($this->date('ends_at'))) {
                        $errors->add($field, __('Admissions cannot go on after the session has ended.'));
                    }
                }
            }
        }];
    }

    /** The session being changed. "session" itself is a method of the request. */
    private function record(): ?AcademicSession
    {
        $session = $this->route('session');

        return $session instanceof AcademicSession ? $session : null;
    }
}
