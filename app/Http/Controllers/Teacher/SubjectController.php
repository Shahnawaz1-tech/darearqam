<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\Teacher\UpdateSubjectRequest;
use App\Models\Student;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\User;
use App\Support\TeacherScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class SubjectController extends Controller
{
    public function __construct(private readonly TeacherScope $teaching) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Subject::class);

        $user = $request->user();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $subjects = Subject::query()
            ->with(['class:id,name,type', 'classes:id,name,type', 'sectionLinks:id,subject_id,section_id,teacher_id'])
            ->whereKey($this->teaching->subjectIds($user))
            ->when(($filters['search'] ?? '') !== '', function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where(fn (Builder $subjectQuery) => $subjectQuery
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%"));
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        // Where this teacher takes each of them: the class, and the sections if not all.
        $places = $subjects->getCollection()->mapWithKeys(fn (Subject $subject): array => [$subject->id => $this->teaching->takes($user, $subject)]);
        $classIds = $places->flatMap(fn (array $own): array => array_keys($own))->unique();
        $sections = StudentSection::query()->whereKey($places->flatMap(fn (array $own): array => array_merge(...array_values(array_filter($own))))->unique())
            ->orderBy('name')->get(['id', 'name']);
        $sizes = $classIds->isEmpty() ? collect() : $this->active($user)->whereIn('class_id', $classIds)
            ->toBase()->selectRaw('class_id, section_id, COUNT(*) as total')->groupBy('class_id', 'section_id')->get();

        $subjects->through(function (Subject $subject) use ($places, $sections, $sizes, $user): array {
            $own = $places[$subject->id];
            $classes = $subject->classes->push($subject->class)->unique('id')->whereIn('id', array_keys($own))->sortBy('name');
            $class = $classes->first() ?? $subject->class;

            return [
                'id' => $subject->id,
                'name' => $subject->name,
                'code' => $subject->code,
                'description' => $subject->description,
                'class_id' => $class->id,
                'class_name' => $classes->pluck('name')->implode(', '),
                'class_type' => $class->type,
                // Empty: every section.
                'sections' => $sections->whereIn('id', array_merge(...array_values(array_filter($own))))->pluck('name')->values(),
                'is_active' => $subject->is_active,
                'total_marks' => $subject->total_marks,
                'is_mine' => $subject->teacher_id === $user->id || $subject->sectionLinks->contains('teacher_id', $user->id),
                'can_update' => $subject->teacher_id === $user->id,
                'student_count' => (int) $sizes->filter(fn (stdClass $row): bool => array_key_exists((int) $row->class_id, $own)
                    && ($own[(int) $row->class_id] === null || in_array((int) $row->section_id, $own[(int) $row->class_id], true)))->sum('total'),
            ];
        });

        return Inertia::render('teacher/subjects', [
            'subjects' => $subjects,
            'filters' => ['search' => $filters['search'] ?? ''],
        ]);
    }

    public function update(UpdateSubjectRequest $request, Subject $subject): RedirectResponse
    {
        $subject->update($request->validated());

        return back()->with('success', __('Subject updated.'));
    }

    public function students(Request $request, Subject $subject): Response
    {
        Gate::authorize('view', $subject);

        $user = $request->user();
        $places = $this->teaching->takes($user, $subject->load(['class', 'classes']));
        $class = $subject->classes->push($subject->class)->firstWhere('id', array_key_first($places)) ?? $subject->class;

        $students = $this->active($user)
            ->where(function (Builder $query) use ($places): void {
                $query->whereRaw('1 = 0');
                foreach ($places as $classId => $sectionIds) {
                    $query->orWhere(fn (Builder $place) => $place->where('class_id', $classId)
                        ->when($sectionIds !== null, fn (Builder $some) => $some->whereIn('section_id', $sectionIds)));
                }
            })
            ->orderBy('name')->orderBy('id')
            ->paginate(25, ['id', 'name', 'roll_number'])
            ->withQueryString()
            ->through(fn (Student $student): array => [
                'id' => $student->id,
                'name' => $student->name,
                'roll_number' => $student->roll_number,
            ]);

        return Inertia::render('teacher/subject-students', [
            'subject' => [
                'id' => $subject->id,
                'name' => $subject->name,
                'code' => $subject->code,
            ],
            'class' => [
                'id' => $class->id,
                'name' => $class->name,
                'session' => $class->session,
            ],
            'students' => $students,
        ]);
    }

    /**
     * Active students, of the teacher's branch if they have one.
     *
     * @return Builder<Student>
     */
    private function active(User $user): Builder
    {
        return Student::query()->active()
            ->when($user->branch_id !== null, fn (Builder $query) => $query->where('branch_id', $user->branch_id));
    }
}
