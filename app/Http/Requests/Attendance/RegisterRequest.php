<?php

namespace App\Http\Requests\Attendance;

use App\Http\Requests\Admin\Academics\AcademicRequest;
use App\Models\Student;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\SessionClock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The register of a class. Whether the person may mark these students is asked per student. */
class RegisterRequest extends AcademicRequest
{
    /** @var Collection<int, Student>|null */
    private ?Collection $students = null;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'session' => ['nullable', Rule::in(app(AttendanceSettings::class)->keys())],
            'attendance' => ['required_without:submit', 'array', 'max:500'],
            'attendance.*.student_id' => ['required', 'integer', 'distinct'],
            'attendance.*.class_id' => ['required', 'integer'],
            'attendance.*.section_id' => ['nullable', 'integer'],
            'attendance.*.status' => ['nullable', Rule::in(AttendanceSettings::STATUSES)],
            'attendance.*.note' => ['nullable', 'string', 'max:200'],
            'attendance.*.check_in' => ['nullable', 'date_format:H:i'],
            'attendance.*.check_out' => ['nullable', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:500'],
            'submit' => ['sometimes', 'boolean'],
            'confirm_unmarked' => ['sometimes', 'boolean'],
            'class_id' => ['nullable', 'required_if:submit,true', 'integer', $this->ours('classes')],
            'section_id' => ['nullable', 'integer', $this->ours('student_sections')->where('class_id', $this->integer('class_id'))],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $settings = app(AttendanceSettings::class);
            // Older days may be corrected also after a class left the session.
            $hours = $this->input('date') < app(SessionClock::class)->today() ? null : $settings->session($this->attendanceSession());
            foreach ($this->entries() as $index => $entry) {
                $student = $this->students()->find($entry['student_id']);
                if ($student === null) {
                    $validator->errors()->add("attendance.{$index}.student_id", __('validation.exists', ['attribute' => __('Student')]));
                } elseif ((int) $student->class_id !== (int) $entry['class_id']) {
                    $validator->errors()->add("attendance.{$index}.class_id", __('The selected class does not match this student.'));
                } elseif (isset($entry['section_id']) && (int) $entry['section_id'] !== (int) $student->section_id) {
                    $validator->errors()->add("attendance.{$index}.section_id", __('The selected section does not match this student.'));
                }
                $own = $hours === null || ! isset($entry['status']) ? null : $this->students()->firstWhere('id', (int) $entry['student_id']);
                if ($own !== null && ! AttendanceSettings::takesPart($hours, (int) $own->class_id, (int) $own->section_id)) {
                    $validator->errors()->add("attendance.{$index}.student_id", __('The class of this student does not take part in this session.'));
                }
                if (isset($entry['check_in'], $entry['check_out']) && $entry['check_out'] < $entry['check_in']) {
                    $validator->errors()->add("attendance.{$index}.check_out", __('Nobody can leave before they came.'));
                }
            }
        }];
    }

    /** @return Collection<int, Student> Of this madrasa. */
    public function students(): Collection
    {
        return $this->students ??= Student::query()->whereKey(array_column($this->entries(), 'student_id'))->get();
    }

    /** @return array<int, array<string, mixed>> */
    public function entries(): array
    {
        return array_filter((array) $this->input('attendance', []), is_array(...));
    }

    public function attendanceSession(): string
    {
        return $this->input('session') ?? app(SessionClock::class)->current()['key'] ?? AttendanceSettings::LEGACY;
    }
}
