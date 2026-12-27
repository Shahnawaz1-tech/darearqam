<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\MadrasaClass;
use App\Models\Result;
use App\Models\Student;
use App\Models\User;
use App\Support\ClassAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** How the classes of a teacher did, subject by subject. Only results the madrasa has published count. */
class PerformanceController extends Controller
{
    use ActsInMadrasa;

    private const BEST = 10;

    /** What a paper is out of. Old exams keep it with the subject. */
    private const TOTAL = 'NULLIF(COALESCE(exam_subjects.total_marks, subjects.total_marks), 0)';

    public function __construct(private readonly ClassAccess $access, private readonly StudentAccess $students) {}

    public function __invoke(Request $request): Response
    {
        $user = $this->user($request);
        $classes = $this->access->query($user)->orderBy('name')->get(['id', 'name']);
        $exams = Exam::query()->published()->notCancelled()->whereIn('class_id', $classes->modelKeys())
            ->orderByDesc('exam_date')->orderByDesc('id')->get(['id', 'title', 'class_id', 'exam_date']);
        // Another teacher's class or exam in the address counts as no choice.
        $classId = $classes->firstWhere('id', (int) $this->number($request, 'class_id'))?->id;
        $examId = $exams->when($classId !== null, fn ($some) => $some->where('class_id', $classId))->firstWhere('id', (int) $this->number($request, 'exam_id'))?->id;
        $chosen = $exams
            ->when($classId !== null, fn ($some) => $some->where('class_id', $classId))
            ->when($examId !== null, fn ($some) => $some->where('id', $examId))->modelKeys();
        $names = $classes->pluck('name', 'id');

        return Inertia::render('teacher/performance', [
            'subjects' => $this->subjects($user, $chosen)->map(fn (object $row): array => [
                'id' => $row->class_id.'-'.$row->subject_id,
                'name' => $row->name,
                'className' => $names[$row->class_id] ?? null,
                'isMine' => (int) $row->teacher_id === $user->id,
                'average' => round((float) $row->average, 1),
                'highest' => round((float) $row->highest, 1),
                'lowest' => round((float) $row->lowest, 1),
                'passed' => (int) $row->passed,
                'marks' => (int) $row->marks,
            ])->values(),
            'best' => $this->results($user, $chosen)->join('students', 'students.id', '=', 'results.student_id')->whereNull('students.deleted_at')
                ->groupBy('students.id', 'students.name', 'exams.class_id')
                ->selectRaw('students.id, students.name, exams.class_id, SUM(results.marks_obtained) * 100.0 / SUM('.self::TOTAL.') as percent')
                ->orderByDesc('percent')->orderBy('students.name')->limit(self::BEST)->toBase()->get()
                ->map(fn (object $row): array => [
                    'id' => $row->class_id.'-'.$row->id,
                    'name' => $row->name,
                    'className' => $names[$row->class_id] ?? null,
                    'percent' => round((float) $row->percent, 1),
                ])->values(),
            'classes' => $classes->map(fn (MadrasaClass $class): array => ['id' => $class->id, 'name' => $class->name])->values(),
            'exams' => $exams->map(fn (Exam $exam): array => ['id' => $exam->id, 'name' => $exam->title, 'classId' => $exam->class_id, 'date' => $exam->exam_date?->toDateString()])->values(),
            'filters' => ['class_id' => (string) $classId, 'exam_id' => (string) $examId],
        ]);
    }

    /**
     * One row per class and subject. Who was absent has no mark to count.
     *
     * @param  array<int, int>  $exams
     * @return Collection<int, \stdClass>
     */
    private function subjects(User $user, array $exams): Collection
    {
        $percent = 'results.marks_obtained * 100.0 / '.self::TOTAL;

        return $this->results($user, $exams)->where('results.is_absent', false)
            ->groupBy('exams.class_id', 'subjects.id', 'subjects.name', 'subjects.teacher_id')
            ->selectRaw('exams.class_id, subjects.id as subject_id, subjects.name, subjects.teacher_id, COUNT(*) as marks')
            ->selectRaw("AVG({$percent}) as average, MAX({$percent}) as highest, MIN({$percent}) as lowest")
            ->selectRaw('SUM(CASE WHEN results.marks_obtained >= COALESCE(exam_subjects.passing_marks, subjects.passing_marks) THEN 1 ELSE 0 END) as passed')
            ->orderBy('subjects.name')->orderBy('exams.class_id')->toBase()->get();
    }

    /**
     * @param  array<int, int>  $exams
     * @return Builder<Result>
     */
    private function results(User $user, array $exams): Builder
    {
        $branchId = $this->students->branchLimit($user);

        return Result::query()->whereIn('results.exam_id', $exams)
            ->join('exams', 'exams.id', '=', 'results.exam_id')
            ->join('subjects', 'subjects.id', '=', 'results.subject_id')
            ->leftJoin('exam_subjects', fn (JoinClause $join) => $join->on('exam_subjects.exam_id', '=', 'results.exam_id')->on('exam_subjects.subject_id', '=', 'results.subject_id'))
            ->when($branchId !== null, fn (Builder $query) => $query->whereIn('results.student_id', Student::withTrashed()->where('branch_id', $branchId)->select('id')));
    }
}
