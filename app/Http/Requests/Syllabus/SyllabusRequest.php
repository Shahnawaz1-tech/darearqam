<?php

namespace App\Http\Requests\Syllabus;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Models\AcademicSession;
use App\Models\Syllabus;
use App\Models\User;
use App\Services\Syllabus\SyllabusCatalog;
use App\Support\StudentAccess;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SyllabusRequest extends AcademicRequest
{
    public function authorize(): bool
    {
        $syllabus = $this->route('syllabus');

        return $syllabus instanceof Syllabus ? Gate::allows('update', $syllabus) : Gate::allows('create', Syllabus::class);
    }

    protected function prepareForValidation(): void
    {
        $user = $this->user();
        // A branch admin writes only for the branch, whatever the browser says.
        if ($user instanceof User && ! $user->isMadrasaAdmin()) {
            $this->merge(['branch_id' => app(StudentAccess::class)->authorizedBranchId($user) ?? 0]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isNew = ! $this->route('syllabus') instanceof Syllabus;

        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'program' => ['required', 'string', Rule::in(array_column(app(SyllabusCatalog::class)->programs(), 'key'))],
            'is_template' => ['boolean'],
            'academic_session_id' => [Rule::requiredIf(! $this->isTemplate()), 'nullable', 'integer', $this->ours('academic_sessions')],
            'department_id' => ['nullable', 'integer', $this->ours('admission_departments')],
            'branch_id' => ['nullable', 'integer', $this->ours('branches')],
            'starts_on' => ['nullable', 'date'],
            'target_on' => ['nullable', 'date', 'after:starts_on'],
            'revision_counts' => ['boolean'],
            'start_with' => [Rule::requiredIf($isNew), Rule::in(['empty', 'starter', 'copy'])],
            'copy_from' => ['nullable', 'required_if:start_with,copy', 'integer', $this->ours('syllabi')],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->isTemplate()) {
                return;
            }
            $session = AcademicSession::query()->findOrFail($this->integer('academic_session_id'));
            if ($session->closed_at !== null || $session->archived_at !== null) {
                $validator->errors()->add('academic_session_id', __('This session is closed.'));
            }
            foreach (['starts_on', 'target_on'] as $field) {
                $day = $this->date($field);
                if ($day !== null && (($session->starts_at !== null && $day->toDateString() < $session->starts_at->toDateString())
                    || ($session->ends_at !== null && $day->toDateString() > $session->ends_at->toDateString()))) {
                    $validator->errors()->add($field, __('This day is outside the session :name.', ['name' => $session->name]));
                }
            }
        }];
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $program = collect(app(SyllabusCatalog::class)->programs())->firstWhere('key', $this->input('program'));

        return [
            ...$this->safe()->only(['title', 'description', 'starts_on', 'target_on']),
            'academic_session_id' => $this->isTemplate() ? null : $this->idOrNull('academic_session_id'),
            'department_id' => $this->idOrNull('department_id'),
            'branch_id' => $this->idOrNull('branch_id'),
            'is_template' => $this->isTemplate(),
            'revision_counts' => $this->boolean('revision_counts'),
            'program' => $program['program'] ?? 'general',
            'program_id' => $program['program_id'] ?? null,
        ];
    }

    private function isTemplate(): bool
    {
        $syllabus = $this->route('syllabus');

        return $syllabus instanceof Syllabus ? $syllabus->is_template : $this->boolean('is_template');
    }
}
