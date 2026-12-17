<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamResultAudit;
use App\Models\MadrasaClass;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\Subject;
use App\Support\SafeCsv;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExamController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Exam::class);

        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);

        $validated = $request->validate([
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenant->id)],
            'title' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(['internal', 'wifaq', 'midterm', 'annual', 'test'])],
            'exam_date' => ['nullable', 'date'],
            'session' => ['nullable', 'string', 'max:20'],
            'academic_year' => ['nullable', 'string', 'max:20'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'hall' => ['nullable', 'string', 'max:80'],
        ]);

        $class = MadrasaClass::findOrFail($validated['class_id']);
        Gate::authorize('view', $class);

        Exam::create($validated);

        return back()->with('success', 'Examination created.');
    }

    public function storeResult(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('enterResults', $exam);
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        abort_unless((int) $exam->tenant_id === (int) $tenant->id, 404);

        if ($exam->is_published && ! Gate::allows('unlockResults', $exam)) {
            abort(422, 'Published results are locked. Unpublish the exam or request result edit access.');
        }

        $validated = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where(fn ($query) => $query
                ->where('tenant_id', $tenant->id)
                ->whereNull('deleted_at')
                ->where('class_id', $exam->class_id))],
            'results' => ['required', 'array', 'min:1'],
            'results.*.subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
            'results.*.marks_obtained' => ['required', 'integer', 'min:0'],
            'results.*.grade' => ['nullable', Rule::in(['A+', 'A', 'B', 'C', 'D', 'F', 'absent'])],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $student = Student::findOrFail($validated['student_id']);
        Gate::authorize('manageExams', $student);

        DB::transaction(function () use ($exam, $validated, $request): void {
            foreach ($validated['results'] as $row) {
                $subject = Subject::findOrFail($row['subject_id']);
                abort_unless((int) $subject->class_id === (int) $exam->class_id, 422);
                abort_unless((int) $row['marks_obtained'] <= (int) $subject->total_marks, 422);

                $result = Result::query()->where([
                    'exam_id' => $exam->id,
                    'student_id' => $validated['student_id'],
                    'subject_id' => $row['subject_id'],
                ])->lockForUpdate()->first();
                $old = $result ? ['marks_obtained' => $result->marks_obtained, 'grade' => $result->grade] : null;
                $values = [
                    'marks_obtained' => $row['marks_obtained'],
                    'grade' => $row['grade'] ?? null,
                ];
                Result::updateOrCreate([
                    'exam_id' => $exam->id,
                    'student_id' => $validated['student_id'],
                    'subject_id' => $row['subject_id'],
                ], $values);

                if ($exam->is_published && $old !== $values) {
                    ExamResultAudit::create([
                        'tenant_id' => $exam->tenant_id,
                        'exam_id' => $exam->id,
                        'student_id' => $validated['student_id'],
                        'subject_id' => $row['subject_id'],
                        'action' => 'post_publish_edit',
                        'old_value' => $old,
                        'new_value' => $values,
                        'reason' => $request->input('reason'),
                        'user_id' => $request->user()?->id,
                    ]);
                }
            }

            $this->calculateSummary($exam);
        });

        return back()->with('success', 'Examination marks saved.');
    }

    public function publish(Exam $exam): RedirectResponse
    {
        Gate::authorize('publish', $exam);

        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        abort_unless((int) $exam->tenant_id === (int) $tenant->id, 404);

        $wasPublished = $exam->is_published;
        $this->calculateSummary($exam);
        DB::transaction(function () use ($exam, $wasPublished): void {
            $exam->update(['is_published' => true, 'published_at' => now()]);
            ExamResultAudit::create([
                'tenant_id' => $exam->tenant_id,
                'exam_id' => $exam->id,
                'student_id' => null,
                'subject_id' => null,
                'action' => 'publish',
                'old_value' => ['is_published' => $wasPublished],
                'new_value' => ['is_published' => true],
                'reason' => null,
                'user_id' => auth()->id(),
            ]);
        });

        return back()->with('success', 'Examination results published.');
    }

    public function unpublish(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('unpublish', $exam);
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        abort_unless((int) $exam->tenant_id === (int) $tenant->id, 404);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);

        DB::transaction(function () use ($exam, $validated, $request): void {
            $lockedExam = Exam::query()->whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $wasPublished = (bool) $lockedExam->is_published;
            $lockedExam->update(['is_published' => false]);
            ExamResultAudit::create([
                'tenant_id' => $lockedExam->tenant_id,
                'exam_id' => $lockedExam->id,
                'student_id' => null,
                'subject_id' => null,
                'action' => 'unpublish',
                'old_value' => ['is_published' => $wasPublished],
                'new_value' => ['is_published' => false],
                'reason' => $validated['reason'],
                'user_id' => $request->user()?->id,
            ]);
        });

        return back()->with('success', 'Examination results unpublished.');
    }

    public function reportCard(Exam $exam, Student $student): StreamedResponse
    {
        Gate::authorize('view', $student);
        Gate::authorize('view', $exam);
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        abort_unless((int) $exam->tenant_id === (int) $tenant->id, 404);
        abort_unless((int) $student->tenant_id === (int) $tenant->id, 404);
        abort_unless((int) $student->class_id === (int) $exam->class_id, 404);

        $summary = StudentExamSummary::where('exam_id', $exam->id)
            ->where('student_id', $student->id)
            ->first();
        $results = Result::with('subject:id,name,total_marks')
            ->where('exam_id', $exam->id)
            ->where('student_id', $student->id)
            ->get();

        abort_unless($exam->is_published && $summary !== null, 404);

        $filename = 'report-card-'.$student->admission_number.'-'.$exam->id.'.csv';

        return response()->streamDownload(function () use ($student, $exam, $summary, $results): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Dar-e-Arqam Report Card']);
            fputcsv($output, SafeCsv::row(['Student', $student->name]));
            fputcsv($output, SafeCsv::row(['Admission Number', $student->admission_number ?: $student->roll_number]));
            fputcsv($output, SafeCsv::row(['Exam', $exam->title]));
            fputcsv($output, SafeCsv::row(['Class', $student->class?->name]));
            fputcsv($output, []);
            fputcsv($output, ['Subject', 'Obtained', 'Total', 'Grade']);
            foreach ($results as $result) {
                fputcsv($output, SafeCsv::row([
                    $result->subject?->name,
                    $result->marks_obtained,
                    $result->subject?->total_marks,
                    $result->grade,
                ]));
            }
            fputcsv($output, []);
            fputcsv($output, ['Obtained', $summary->obtained_marks]);
            fputcsv($output, ['Total', $summary->total_marks]);
            fputcsv($output, ['Percentage', $summary->percentage.'%']);
            fputcsv($output, ['Grade', $summary->grade]);
            fputcsv($output, ['Position', $summary->position]);
            fputcsv($output, ['Result', $summary->passed ? 'Pass' : 'Fail']);
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function reportCardForStudent(Request $request, Exam $exam): StreamedResponse
    {
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        $student = Student::where('user_id', $request->user()->id)->first();
        abort_unless($student !== null, 403);
        Gate::authorize('view', $student);
        abort_unless((int) $exam->tenant_id === (int) $tenant->id, 404);
        abort_unless((int) $student->tenant_id === (int) $tenant->id, 404);
        abort_unless((int) $student->class_id === (int) $exam->class_id, 404);

        $summary = StudentExamSummary::where('exam_id', $exam->id)
            ->where('student_id', $student->id)
            ->first();
        $results = Result::with('subject:id,name,total_marks')
            ->where('exam_id', $exam->id)
            ->where('student_id', $student->id)
            ->get();

        abort_unless($exam->is_published && $summary !== null, 404);
        $filename = 'report-card-'.$student->admission_number.'-'.$exam->id.'.csv';

        return response()->streamDownload(function () use ($student, $exam, $summary, $results): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Dar-e-Arqam Report Card']);
            fputcsv($output, SafeCsv::row(['Student', $student->name]));
            fputcsv($output, SafeCsv::row(['Admission Number', $student->admission_number ?: $student->roll_number]));
            fputcsv($output, SafeCsv::row(['Exam', $exam->title]));
            fputcsv($output, SafeCsv::row(['Class', $student->class?->name]));
            fputcsv($output, []);
            fputcsv($output, ['Subject', 'Obtained', 'Total', 'Grade']);
            foreach ($results as $result) {
                fputcsv($output, SafeCsv::row([$result->subject?->name, $result->marks_obtained, $result->subject?->total_marks, $result->grade]));
            }
            fputcsv($output, []);
            fputcsv($output, ['Percentage', $summary->percentage.'%']);
            fputcsv($output, ['Grade', $summary->grade]);
            fputcsv($output, ['Position', $summary->position]);
            fputcsv($output, ['Result', $summary->passed ? 'Pass' : 'Fail']);
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function calculateSummary(Exam $exam): void
    {
        $studentIds = Result::where('exam_id', $exam->id)
            ->distinct()
            ->pluck('student_id');

        $summaries = [];

        foreach ($studentIds as $studentId) {
            $results = Result::with('subject:id,total_marks,passing_marks')
                ->where('exam_id', $exam->id)
                ->where('student_id', $studentId)
                ->get();
            $total = (int) $results->sum(fn (Result $result): int => (int) ($result->subject?->total_marks ?? 0));
            $obtained = (int) $results->sum('marks_obtained');
            $percentage = $total > 0 ? round(($obtained / $total) * 100, 2) : 0;
            $grade = match (true) {
                $percentage >= 90 => 'A+',
                $percentage >= 80 => 'A',
                $percentage >= 70 => 'B',
                $percentage >= 60 => 'C',
                $percentage >= 50 => 'D',
                default => 'F',
            };
            $passed = $results->every(fn (Result $result): bool => (int) $result->marks_obtained >= (int) ($result->subject?->passing_marks ?? 40));

            $summary = StudentExamSummary::updateOrCreate([
                'exam_id' => $exam->id,
                'student_id' => $studentId,
            ], [
                'total_marks' => $total,
                'obtained_marks' => $obtained,
                'percentage' => $percentage,
                'grade' => $grade,
                'passed' => $passed,
            ]);
            $summaries[$studentId] = $summary;
        }

        $ranked = collect($summaries)
            ->sortByDesc(fn (StudentExamSummary $summary): float => (float) $summary->percentage)
            ->values();
        $position = 0;
        $previousPercentage = null;

        foreach ($ranked as $summary) {
            if ($previousPercentage === null || (float) $summary->percentage !== $previousPercentage) {
                $position++;
            }
            $summary->update(['position' => $position]);
            $previousPercentage = (float) $summary->percentage;
        }
    }
}
