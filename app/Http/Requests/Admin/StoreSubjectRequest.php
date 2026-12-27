<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSubjectRequest extends AcademicRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Subject::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $subject = $this->record();

        return [
            'class_id' => ['required', 'integer', $this->ours('classes')
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $subject?->class_id))],
            // Other classes that share the subject with the first one.
            'class_ids' => ['sometimes', 'array', 'max:100'],
            'class_ids.*' => ['integer', 'distinct', $this->ours('classes')],
            // The sections that learn it. A class with none of them named learns it as a whole.
            'section_ids' => ['sometimes', 'array', 'max:200'],
            'section_ids.*' => ['integer', 'distinct', $this->ours('student_sections')],
            // Sections where somebody else teaches it.
            'section_teachers' => ['sometimes', 'array', 'max:200'],
            'section_teachers.*.section_id' => ['required', 'integer', 'distinct', $this->ours('student_sections')],
            'section_teachers.*.teacher_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:30', Rule::unique('subjects', 'code')
                ->where('tenant_id', $this->tenantId())
                ->where('class_id', $this->input('class_id'))
                ->ignore($subject?->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['nullable', 'string', 'max:80'],
            'weekly_periods' => ['nullable', 'integer', 'min:1', 'max:60'],
            'teacher_id' => ['nullable', 'integer'],
            'is_compulsory' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'is_active' => ['required', 'boolean'],
            'total_marks' => ['required', 'integer', 'min:1', 'max:9999'],
            'passing_marks' => ['required', 'integer', 'min:0', 'max:9999'],
            'unit_type' => ['sometimes', Rule::in(['para', 'page', 'chapter', 'lesson', 'hadith', 'custom'])],
            'total_units' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $errors = $validator->errors();
            if (! $errors->hasAny(['total_marks', 'passing_marks']) && $this->integer('passing_marks') > $this->integer('total_marks')) {
                $errors->add('passing_marks', __('Passing marks cannot exceed total marks.'));
            }
            if ($errors->hasAny(['class_id', 'class_ids', 'class_ids.*'])) {
                $this->checkTeacher($validator, 'teacher_id', $this->idOrNull('teacher_id'), null, $this->record()?->teacher_id);

                return;
            }

            $classes = $this->classes();
            $branches = $classes->pluck('branch_id')->filter()->unique();
            if ($branches->count() > 1) {
                $errors->add('class_ids', __('A subject can be shared only by classes of one branch.'));

                return;
            }
            $branchId = $branches->isEmpty() ? null : (int) $branches->first();
            $this->checkTeacher($validator, 'teacher_id', $this->idOrNull('teacher_id'), $branchId, $this->keptTeacher($branchId));
            $this->checkName($validator, $classes);
            $this->checkSections($validator, $branchId);
        }];
    }

    /** @return list<int>|null Null when the form does not say. */
    public function sectionIds(): ?array
    {
        return $this->has('section_ids') ? array_values(array_map(intval(...), (array) $this->input('section_ids'))) : null;
    }

    /** @return array<int, int>|null Section => teacher. Null when the form does not say. */
    public function sectionTeachers(): ?array
    {
        if (! $this->has('section_teachers')) {
            return null;
        }

        return collect((array) $this->input('section_teachers'))->mapWithKeys(fn (array $row): array => [(int) $row['section_id'] => (int) $row['teacher_id']])->all();
    }

    /**
     * Every class the subject will be taught in, its first class included.
     *
     * @return list<int>
     */
    public function classIds(): array
    {
        return array_values(array_unique([
            $this->integer('class_id'),
            ...array_map(intval(...), $this->has('class_ids') ? (array) $this->input('class_ids') : $this->otherClasses()),
        ]));
    }

    protected function record(): ?Subject
    {
        return null;
    }

    /** @return list<int> Classes that shared the subject before, when the form does not ask. */
    protected function otherClasses(): array
    {
        return [];
    }

    protected function keptTeacher(?int $branchId): ?int
    {
        return null;
    }

    /** The sections are in the chosen classes, and nobody teaches a section that does not learn it. */
    private function checkSections(Validator $validator, ?int $branchId): void
    {
        $errors = $validator->errors();
        if ($errors->hasAny(['section_ids', 'section_ids.*', 'section_teachers', 'section_teachers.*'])) {
            return;
        }
        $here = StudentSection::query()->whereIn('class_id', $this->classIds())->pluck('class_id', 'id');
        $chosen = $this->sectionIds();
        if ($chosen !== null && $here->only($chosen)->count() !== count($chosen)) {
            $errors->add('section_ids', __('Choose sections of the chosen classes.'));

            return;
        }

        $kept = $this->record()?->sectionLinks()->pluck('teacher_id', 'section_id');
        $limited = $here->only($chosen ?? [])->unique();
        foreach ($this->sectionTeachers() ?? [] as $sectionId => $teacherId) {
            if (! $here->has($sectionId) || ($chosen !== null && $limited->contains($here[$sectionId]) && ! in_array($sectionId, $chosen, true))) {
                $errors->add('section_teachers', __('Choose teachers only for sections that learn this subject.'));

                return;
            }
            $this->checkTeacher($validator, 'section_teachers', $teacherId, $branchId, $kept?->get($sectionId));
        }
    }

    /** @return Collection<int, MadrasaClass> */
    private function classes(): Collection
    {
        return MadrasaClass::query()->whereKey($this->classIds())->get(['id', 'name', 'branch_id']);
    }

    /** @param Collection<int, MadrasaClass> $classes */
    private function checkName(Validator $validator, Collection $classes): void
    {
        $subject = $this->record();
        $name = Str::lower(Str::squish((string) $this->input('name')));
        // Unchanged names of older records may stay as they are.
        if ($validator->errors()->has('name') || ($subject !== null && Str::lower(Str::squish($subject->name)) === $name && $classes->modelKeys() === $this->before($subject))) {
            return;
        }

        $taken = Subject::query()->whereNull('archived_at')
            ->when($subject !== null, fn ($query) => $query->whereKeyNot($subject?->id))
            ->where(fn ($query) => $query->whereIn('class_id', $classes->modelKeys())
                ->orWhereIn('id', DB::table('class_subject')->whereIn('class_id', $classes->modelKeys())->select('subject_id')))
            ->pluck('name')
            ->contains(fn (string $other): bool => Str::lower(Str::squish($other)) === $name);
        if ($taken) {
            $validator->errors()->add('name', __('This subject is already taught in one of the chosen classes.'));
        }
    }

    /** @return list<int> */
    private function before(Subject $subject): array
    {
        return array_values(MadrasaClass::query()->whereKey([$subject->class_id, ...$subject->classes()->pluck('classes.id')->all()])->pluck('id')->map(intval(...))->all());
    }
}
