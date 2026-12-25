<?php

namespace App\Http\Requests\Admin\Academics;

use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Services\Academics\AcademicOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveClassRequest extends AcademicRequest
{
    public const TYPES = ['hifz', 'nazra', 'dars_e_nizami', 'tajweed', 'arabic', 'modern', 'general'];

    public function authorize(): bool
    {
        $class = $this->record();

        return $class === null
            ? $this->user()?->can('create', MadrasaClass::class) ?? false
            : $this->user()?->can('update', $class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $class = $this->record();
        // A form that does not ask for the branch must not take it away.
        if ($class !== null && ! $this->has('branch_id')) {
            $this->merge(['branch_id' => $class->branch_id]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $class = $this->record();
        $sessionId = $this->input('academic_session_id');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('classes', 'name')
                ->where('tenant_id', $this->tenantId())
                ->where('academic_session_id', $sessionId)
                ->where('branch_id', $this->idOrNull('branch_id'))
                ->ignore($class?->id)],
            'code' => ['nullable', 'string', 'max:30', Rule::unique('classes', 'code')
                ->where('tenant_id', $this->tenantId())
                ->where('academic_session_id', $sessionId)
                ->ignore($class?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'type' => ['required', Rule::in(self::TYPES)],
            'department_id' => ['required', 'integer', $this->ours('admission_departments')
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $class?->department_id))],
            'branch_id' => ['nullable', 'integer', $this->ours('branches')],
            'academic_session_id' => ['required', 'integer', $this->ours('academic_sessions')
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $class?->academic_session_id))],
            'class_teacher_id' => ['nullable', 'integer'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'is_active' => ['boolean'],
            'subject_ids' => ['array'],
            'subject_ids.*' => ['integer', 'distinct', $this->ours('subjects')],
            'teacher_ids' => ['array'],
            'teacher_ids.*' => ['integer', 'distinct'],
            // Sections and subjects that are made together with the class.
            'sections' => ['array', 'max:20'],
            'sections.*.name' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'sections.*.room_number' => ['nullable', 'string', 'max:60'],
            'sections.*.capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'sections.*.teacher_id' => ['nullable', 'integer'],
            'new_subjects' => ['array', 'max:30'],
            'new_subjects.*.name' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'new_subjects.*.weekly_periods' => ['nullable', 'integer', 'min:1', 'max:60'],
            'new_subjects.*.teacher_id' => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $empty = __('Write a name, or remove this line.');
        $twice = __('This name is on the list twice.');

        return [
            'sections.*.name.required' => $empty,
            'sections.*.name.distinct' => $twice,
            'new_subjects.*.name.required' => $empty,
            'new_subjects.*.name.distinct' => $twice,
        ];
    }

    /** @return array<string, string> The messages stand beside the field, so they need no number of the line. */
    public function attributes(): array
    {
        $names = [
            'sections.*.name' => 'name', 'sections.*.room_number' => 'room_number', 'sections.*.capacity' => 'capacity',
            'new_subjects.*.name' => 'name', 'new_subjects.*.weekly_periods' => 'weekly_periods',
        ];

        return array_map(function (string $name): string {
            $word = trans("validation.attributes.{$name}");

            return is_string($word) && $word !== "validation.attributes.{$name}" ? $word : str_replace('_', ' ', $name);
        }, $names);
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $class = $this->record();
            $errors = $validator->errors();
            $branchId = $this->idOrNull('branch_id');

            if ($class !== null) {
                $students = $class->students()->where('status', 'active')->count();
                $this->checkCapacity($validator, $students);
                // Older classes know their session only by its name.
                $sessionId = $class->academicSession->id ?? app(AcademicOptions::class)->sessionNamed($class->session)?->id;
                if (! $errors->has('academic_session_id') && $this->integer('academic_session_id') !== $sessionId && $class->hasHistory()) {
                    $errors->add('academic_session_id', __('A class session cannot be changed after students, enrollment, attendance, exam, or application records are assigned.'));
                }
                if ($class->is_active && $this->has('is_active') && ! $this->boolean('is_active') && $students > 0) {
                    $errors->add('is_active', __(':count students are in this class. Move them before you switch it off.', ['count' => $students]));
                }
            }
            if ($errors->has('branch_id')) {
                return;
            }

            $this->checkTeacher($validator, 'class_teacher_id', $this->idOrNull('class_teacher_id'), $branchId, $branchId === $class?->branch_id ? $class?->class_teacher_id : null);
            foreach (array_map(intval(...), (array) $this->input('teacher_ids', [])) as $teacherId) {
                $this->checkTeacher($validator, 'teacher_ids', $teacherId, $branchId);
            }
            $this->checkSubjects($validator, $branchId, $class);
            foreach (['sections', 'new_subjects'] as $list) {
                foreach ($this->rows($list) as $line => $row) {
                    $teacherId = is_numeric($row['teacher_id'] ?? null) ? (int) $row['teacher_id'] : null;
                    $this->checkTeacher($validator, "{$list}.{$line}.teacher_id", $teacherId, $branchId);
                }
            }
            $this->checkNewNames($validator, 'sections', __('This class already has a section with this name.'), $class === null ? [] : StudentSection::query()
                ->where('class_id', $class->id)->pluck('name')->all());
            $this->checkNewNames($validator, 'new_subjects', __('This class already has a subject with this name.'), $this->subjectNames($class));
        }];
    }

    /** A subject belongs to its first class, so it goes to another branch's class only by mistake. */
    private function checkSubjects(Validator $validator, ?int $branchId, ?MadrasaClass $class): void
    {
        $subjectIds = array_map(intval(...), (array) $this->input('subject_ids', []));
        if ($subjectIds === [] || $validator->errors()->hasAny(['subject_ids', 'subject_ids.*'])) {
            return;
        }
        $foreign = Subject::query()->whereKey($subjectIds)
            ->when($class !== null, fn ($query) => $query->where('class_id', '!=', $class?->id))
            ->whereHas('class', fn ($home) => $home->whereNotNull('branch_id')->where('branch_id', '!=', $branchId ?? 0))
            ->pluck('name');
        if ($foreign->isNotEmpty()) {
            $validator->errors()->add('subject_ids', __('These subjects belong to another branch: :names', ['names' => $foreign->implode(', ')]));
        }
    }

    /** @return list<string> What the class is taught after saving, without the new subjects. */
    private function subjectNames(?MadrasaClass $class): array
    {
        $shared = $this->has('subject_ids') || $class === null
            ? array_map(intval(...), array_filter((array) $this->input('subject_ids', []), is_numeric(...)))
            : DB::table('class_subject')->where('class_id', $class->id)->pluck('subject_id')->all();

        return array_values(Subject::query()->whereNull('archived_at')
            ->where(fn ($query) => $query->whereKey($shared)->when($class !== null, fn ($own) => $own->orWhere('class_id', $class?->id)))
            ->pluck('name')->all());
    }

    /** @param array<int, string> $taken */
    private function checkNewNames(Validator $validator, string $list, string $message, array $taken): void
    {
        $plain = fn (string $name): string => Str::lower(Str::squish($name));
        $taken = array_map($plain, $taken);
        foreach ($this->rows($list) as $line => $row) {
            $field = "{$list}.{$line}.name";
            if (is_string($row['name'] ?? null) && ! $validator->errors()->has($field) && in_array($plain($row['name']), $taken, true)) {
                $validator->errors()->add($field, $message);
            }
        }
    }

    /** @return array<int|string, array<string, mixed>> */
    private function rows(string $list): array
    {
        $rows = $this->input($list, []);

        return is_array($rows) ? array_filter($rows, is_array(...)) : [];
    }

    private function record(): ?MadrasaClass
    {
        $class = $this->route('class');

        return $class instanceof MadrasaClass ? $class : null;
    }
}
