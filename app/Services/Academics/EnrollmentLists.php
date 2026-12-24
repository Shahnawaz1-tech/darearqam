<?php

namespace App\Services\Academics;

use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentPlacement;
use App\Models\User;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lists of places and students, always limited to what the user may see.
 *
 * @phpstan-type Filters array{search?: string, academic_session_id?: string, department_id?: string, branch_id?: string, class_id?: string, section_id?: string, kind?: string}
 */
class EnrollmentLists
{
    public function __construct(private readonly StudentAccess $access, private readonly AcademicOptions $options) {}

    /**
     * Places in use now.
     *
     * @param  Filters  $filters
     * @return Builder<StudentEnrollment>
     */
    public function enrolled(User $user, array $filters = []): Builder
    {
        return $this->places($user, $filters)->active()->with(['student', 'class:id,name', 'section:id,name', 'academicSession:id,name'])
            ->orderBy(Student::query()->select('name')->whereColumn('students.id', 'student_enrollments.student_id'))->orderBy('student_enrollments.id');
    }

    /**
     * Every place, also those of earlier sessions.
     *
     * @param  Filters  $filters
     * @return Builder<StudentEnrollment>
     */
    public function places(User $user, array $filters = []): Builder
    {
        $session = ($filters['academic_session_id'] ?? '') === '' ? null : $this->options->session((int) $filters['academic_session_id']);

        return StudentEnrollment::query()
            ->whereIn('student_enrollments.student_id', $this->students($user, $filters)->select('students.id'))
            ->when(($filters['academic_session_id'] ?? '') !== '', fn (Builder $query) => $query
                ->where(fn (Builder $either) => $either->where('academic_session_id', $session->id ?? 0)
                    // Old records know their session only by its name.
                    ->orWhere(fn (Builder $old) => $old->whereNull('academic_session_id')->where('academic_year', $session?->name))))
            ->when(($filters['class_id'] ?? '') !== '', fn (Builder $query) => $query->where('student_enrollments.class_id', $filters['class_id'] ?? ''))
            ->when(($filters['section_id'] ?? '') !== '', fn (Builder $query) => $query->where('student_enrollments.section_id', $filters['section_id'] ?? ''))
            ->when(($filters['department_id'] ?? '') !== '', fn (Builder $query) => $query
                ->whereHas('class', fn (Builder $class) => $class->where('department_id', $filters['department_id'] ?? '')));
    }

    /**
     * Accepted on their application, but not placed in a class yet.
     *
     * @param  Filters  $filters
     * @return Builder<Student>
     */
    public function pending(User $user, array $filters = []): Builder
    {
        return $this->students($user, $filters)->where('students.status', 'pending_admission')
            ->with(['class:id,name', 'admissionApplications.department', 'admissionApplications.madrasaClass:id,name'])
            ->when(($filters['department_id'] ?? '') !== '', fn (Builder $query) => $query
                ->whereHas('admissionApplications', fn (Builder $application) => $application->where('department_id', $filters['department_id'] ?? '')))
            ->orderBy('students.created_at')->orderBy('students.id');
    }

    /**
     * Students of the madrasa without a place in any class.
     *
     * @param  Filters  $filters
     * @return Builder<Student>
     */
    public function unplaced(User $user, array $filters = []): Builder
    {
        return $this->students($user, $filters)->where('students.status', 'active')
            ->whereDoesntHave('enrollments', fn (Builder $enrollment) => $enrollment->where('status', 'active'))
            ->with(['class:id,name', 'admissionApplications.department', 'admissionApplications.madrasaClass:id,name'])
            ->orderBy('students.name')->orderBy('students.id');
    }

    /**
     * @param  Filters  $filters
     * @return Builder<StudentPlacement>
     */
    public function history(User $user, array $filters = []): Builder
    {
        $either = fn (Builder $query, string $what, string $value): Builder => $query
            ->where(fn (Builder $match) => $match->where("from_{$what}_id", $value)->orWhere("to_{$what}_id", $value));

        return StudentPlacement::query()->with(AcademicPresenter::PLACEMENT_WITH)
            ->whereIn('student_id', $this->students($user, $filters)->withTrashed()->select('students.id'))
            ->when(($filters['academic_session_id'] ?? '') !== '', fn (Builder $query) => $either($query, 'session', $filters['academic_session_id'] ?? ''))
            ->when(($filters['class_id'] ?? '') !== '', fn (Builder $query) => $either($query, 'class', $filters['class_id'] ?? ''))
            ->when(($filters['section_id'] ?? '') !== '', fn (Builder $query) => $either($query, 'section', $filters['section_id'] ?? ''))
            ->when(($filters['department_id'] ?? '') !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereHas('fromClass', fn (Builder $class) => $class->where('department_id', $filters['department_id'] ?? ''))
                ->orWhereHas('toClass', fn (Builder $class) => $class->where('department_id', $filters['department_id'] ?? ''))))
            ->when(($filters['kind'] ?? '') !== '', fn (Builder $query) => $query->where('kind', $filters['kind'] ?? ''))
            ->orderByDesc('effective_on')->orderByDesc('id');
    }

    /**
     * @param  Filters  $filters
     * @return Builder<Student>
     */
    private function students(User $user, array $filters): Builder
    {
        $search = $filters['search'] ?? '';
        $like = '%'.addcslashes($search, '%_\\').'%';

        return $this->access->scopeStudents($user)
            ->when(($filters['branch_id'] ?? '') !== '', fn (Builder $query) => $query->where('students.branch_id', $filters['branch_id'] ?? ''))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('students.name', 'like', $like)->orWhere('students.father_name', 'like', $like)
                ->orWhere('students.roll_number', 'like', $like)->orWhere('students.admission_number', 'like', $like)));
    }
}
