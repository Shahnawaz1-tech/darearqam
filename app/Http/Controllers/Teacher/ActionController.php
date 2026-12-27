<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\Teacher\BulkAttendanceRequest;
use App\Models\Attendance;
use App\Models\Exam;
use App\Models\HifzLog;
use App\Models\Student;
use App\Models\StudentHifzEnrollment;
use App\Models\StudentHifzMonthlySummary;
use App\Models\Tenant;
use App\Services\Attendance\MarkingRules;
use App\Services\AttendanceService;
use App\Services\ExamResultService;
use App\Services\Exams\MarksEntry;
use App\Support\SafeCsv;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ActionController extends Controller
{
    private function assignedClassIds(Request $request, Tenant $tenant): array
    {
        $branchId = $request->user()->branch_id;

        return DB::table('teacher_class as tc')->join('classes as cl', 'cl.id', '=', 'tc.class_id')
            ->where('tc.tenant_id', $tenant->id)->where('tc.user_id', $request->user()->id)->where('cl.tenant_id', $tenant->id)
            ->when($branchId !== null, fn ($query) => $query->where('cl.branch_id', $branchId))->pluck('tc.class_id')
            ->merge(DB::table('timetable_slots as ts')->join('classes as cl', 'cl.id', '=', 'ts.class_id')->where('ts.tenant_id', $tenant->id)->where('ts.teacher_id', $request->user()->id)->where('cl.tenant_id', $tenant->id)
                ->when($branchId !== null, fn ($query) => $query->where('cl.branch_id', $branchId))->pluck('ts.class_id'))
            ->merge(DB::table('courses as c')->join('classes as cl', 'cl.id', '=', 'c.class_id')->where('c.tenant_id', $tenant->id)->where('c.teacher_id', $request->user()->id)->where('cl.tenant_id', $tenant->id)
                ->when($branchId !== null, fn ($query) => $query->where('cl.branch_id', $branchId))->pluck('c.class_id'))
            ->unique()->map(fn ($id) => (int) $id)->values()->all();
    }

    public function attendance(BulkAttendanceRequest $request, TenantContext $context, AttendanceService $attendanceService, MarkingRules $rules)
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $classId = (int) $request->validated('class_id');
        abort_unless(in_array($classId, $this->assignedClassIds($request, $tenant), true), 403);

        $session = $request->validated('session');
        $studentIds = array_column($request->validated('entries'), 'student_id');
        $students = DB::table('students')->where('tenant_id', $tenant->id)->where('class_id', $classId)->where('status', 'active')->whereIn('id', $studentIds)
            ->when($request->user()->branch_id !== null, fn ($query) => $query->where('branch_id', $request->user()->branch_id))
            ->get(['id', 'class_id', 'section_id', 'branch_id'])->keyBy('id');
        abort_unless($students->count() === count($studentIds), 403);
        $rules->check($request->user(), $request->validated('date'), $students->first()?->branch_id);

        $entries = array_map(function (array $entry) use ($students, $classId): array {
            $student = $students->get($entry['student_id']);
            abort_unless($student !== null, 403);

            // A note is only touched when the form sent one.
            return [
                ...$entry,
                'student_id' => (int) $student->id,
                'class_id' => $classId,
                'section_id' => $student->section_id === null ? null : (int) $student->section_id,
            ];
        }, $request->validated('entries'));
        foreach ($students->unique('section_id') as $student) {
            if ($rules->isLocked($request->user(), $classId, $student->section_id, $request->validated('date'), $session)) {
                throw ValidationException::withMessages(['date' => __('This register has been handed in. Ask for a correction to change it.')]);
            }
        }
        $rules->checkReason(Attendance::class, 'student_id', $entries, $request->validated('date'), $session, null);

        $attendanceService->saveStudentAttendance(
            $tenant,
            $request->validated('date'),
            $session,
            $entries,
            (int) $request->user()->id,
        );

        return back()->with('success', __('Attendance saved.'));
    }

    public function marks(Request $request, TenantContext $context, ExamResultService $results, MarksEntry $marks): RedirectResponse
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $validated = $request->validate([
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->where('tenant_id', $tenant->id)],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenant->id)],
            'entries' => ['required', 'array'],
            'entries.*.student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('tenant_id', $tenant->id)],
            'entries.*.marks' => ['required', 'integer', 'min:0'],
            'publish' => ['sometimes', 'boolean'],
        ]);
        abort_unless(in_array((int) $validated['class_id'], $this->assignedClassIds($request, $tenant), true), 403);
        $exam = Exam::query()->where('tenant_id', $tenant->id)->where('class_id', $validated['class_id'])->whereKey($validated['exam_id'])->first();
        abort_unless($exam !== null, 403);
        // Published marks may only change on the admin screen, which records an audit entry.
        abort_if((bool) $exam->is_published, 422, __('Published results are locked. Ask an admin to correct or unpublish them.'));
        if ($request->boolean('publish')) {
            Gate::authorize('publish', $exam);
        }

        DB::transaction(function () use ($validated, $request, $exam, $results, $marks): void {
            $marks->save($exam, array_values(array_map(fn (array $entry): array => [
                'student_id' => (int) $entry['student_id'],
                'subject_id' => (int) $validated['subject_id'],
                'marks' => (int) $entry['marks'],
                'absent' => false,
            ], $validated['entries'])), $request->user());

            if ($request->boolean('publish')) {
                $results->publish($exam, $request->user());
            }
        });

        return back()->with('success', __('Marks saved.'));
    }

    public function hifz(Request $request, TenantContext $context)
    {
        $tenant = $context->current();
        abort_unless($tenant !== null, 403);
        $student = Student::query()->findOrFail((int) $request->input('student_id'));
        Gate::authorize('manageHifz', $student);
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'date' => ['required', 'date'],
            'type' => ['required', 'in:sabaq,sabqi,manzil'],
            'para' => ['nullable', 'integer', 'between:1,30'],
            'page_from' => ['nullable', 'integer', 'between:1,604'],
            'page_to' => ['nullable', 'integer', 'between:1,604', 'gte:page_from'],
            'line_from' => ['nullable', 'integer', 'between:1,16'],
            'line_to' => ['nullable', 'integer', 'between:1,16', 'gte:line_from'],
            'total_lines' => ['nullable', 'integer', 'min:1', 'max:320'],
            'mistakes' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'prompts' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'status' => ['nullable', 'in:completed,not_done'],
            'not_done_reason' => ['nullable', 'string', 'max:255', 'required_if:status,not_done'],
            'para_completed' => ['nullable', 'boolean'],
            'grade' => ['nullable', 'in:excellent,good,needs_work'],
            'surah' => ['nullable', 'string', 'max:120'],
            'ayat_from' => ['nullable', 'string', 'max:30'],
            'ayat_to' => ['nullable', 'string', 'max:30'],
            'sabaq_para' => ['nullable', 'string', 'max:40'],
            'sabaq_revision' => ['nullable', 'string', 'max:120'],
            'from_ref' => ['nullable', 'string', 'max:80'],
            'to_ref' => ['nullable', 'string', 'max:80'],
            'rating' => ['nullable', 'in:excellent,good,needs_work'],
            'memorization_quality' => ['nullable', 'integer', 'min:1', 'max:5'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], [
            'page_to.gte' => __('The last page cannot be before the first page.'),
            'line_to.gte' => __('The last line cannot be before the first line.'),
            'not_done_reason.required_if' => __('Write why the lesson was not done.'),
        ]);
        $enrollment = StudentHifzEnrollment::where('student_id', $student->id)
            ->where(fn ($query) => $query->where('hifz_program', true)->orWhere('nazra_program', true))
            ->first();
        abort_unless($enrollment !== null, 422);
        abort_unless((bool) $enrollment->hifz_program || $validated['type'] === 'sabaq', 422);

        $isAdmin = $request->user()->isMadrasaAdmin();
        $isAssignedHifzTeacher = (int) $enrollment->assigned_hifz_teacher_id === (int) $request->user()->id;
        $isAssignedClassTeacher = in_array((int) $student->class_id, $this->assignedClassIds($request, $tenant), true);
        abort_unless($isAdmin || $isAssignedHifzTeacher || $isAssignedClassTeacher, 403);

        $settings = is_array($tenant->hifz_settings) ? $tenant->hifz_settings : [];
        $maxLines = (int) ($settings['lines_per_page'] ?? 15);
        $tooFar = array_filter(['line_from', 'line_to'], fn (string $field): bool => ($validated[$field] ?? 1) > $maxLines);
        if ($tooFar !== []) {
            throw ValidationException::withMessages(array_fill_keys(
                $tooFar,
                (string) __('A page in this madrasa has only :count lines.', ['count' => $maxLines]),
            ));
        }
        $validated['from_ref'] = $validated['from_ref'] ?? (($validated['page_from'] ?? null) ? 'p'.$validated['page_from'] : '');
        $validated['to_ref'] = $validated['to_ref'] ?? (($validated['page_to'] ?? null) ? 'p'.$validated['page_to'] : '');
        $status = $validated['status'] ?? 'completed';
        $score = max(0, 100 - ((int) ($validated['mistakes'] ?? 0) * 5) - ((int) ($validated['prompts'] ?? 0) * 2));
        $thresholds = is_array($settings['grade_thresholds'] ?? null) ? $settings['grade_thresholds'] : [];
        $suggestedGrade = $score >= (int) ($thresholds['excellent'] ?? 90) ? 'excellent' : ($score >= (int) ($thresholds['good'] ?? 70) ? 'good' : 'needs_work');
        $grade = $validated['grade'] ?? $suggestedGrade;
        $existingLog = $validated['type'] === 'manzil' ? null : HifzLog::where('student_id', $student->id)
            ->whereDate('date', $validated['date'])->where('type', $validated['type'])->first();
        $alreadyCompletedPara = (bool) $existingLog?->para_completed;
        $logData = [
            ...$validated,
            'student_id' => $student->id,
            'tenant_id' => $tenant->id,
            'branch_id' => $student->branch_id,
            'recorded_by' => $request->user()->id,
            'status' => $status,
            'grade' => $grade,
            'grade_overridden' => isset($validated['grade']) && $validated['grade'] !== $suggestedGrade,
            'para_completed' => $status === 'completed' && (bool) ($validated['para_completed'] ?? false),
            'para_completed_at' => ($status === 'completed' && ($validated['para_completed'] ?? false)) ? $validated['date'] : null,
            'teacher_id' => $request->user()->id,
        ];
        if ($validated['type'] === 'manzil') {
            HifzLog::create($logData);
        } else {
            HifzLog::updateOrCreate([
                'student_id' => $student->id,
                'date' => $validated['date'],
                'type' => $validated['type'],
            ], $logData);
        }
        $completedPara = $status === 'completed' && (bool) ($validated['para_completed'] ?? false);
        if ($completedPara !== $alreadyCompletedPara) {
            if ($completedPara) {
                $student->increment('completed_para_count');
            } else {
                $student->decrement('completed_para_count', 1, ['completed_para_count' => max(0, (int) $student->completed_para_count - 1)]);
            }
        }

        $month = substr($validated['date'], 0, 7);
        $logs = HifzLog::where('student_id', $student->id)
            ->whereRaw('substr(date, 1, 7) = ?', [$month])
            ->where('status', 'completed')->get();
        $completedParas = $logs
            ->where('para_completed', true)->pluck('para')->filter()->unique()->count();

        StudentHifzMonthlySummary::updateOrCreate([
            'student_id' => $student->id,
            'month' => $month,
        ], [
            'tenant_id' => $tenant->id,
            'sabaq_count' => $logs->where('type', 'sabaq')->count(),
            'sabqi_count' => $logs->where('type', 'sabqi')->count(),
            'manzil_count' => $logs->where('type', 'manzil')->count(),
            'excellent_count' => $logs->where('grade', 'excellent')->count(),
            'good_count' => $logs->where('grade', 'good')->count(),
            'needs_work_count' => $logs->where('grade', 'needs_work')->count(),
            'completed_paras' => $completedParas,
        ]);

        return back()->with('success', __('Hifz progress saved.'));
    }

    public function exportAttendance(Request $request, TenantContext $context)
    {
        $validated = $request->validate(['class_id' => ['required', 'integer', 'exists:classes,id'], 'week' => ['nullable', 'date']]);
        $tenant = $context->current();
        abort_unless(in_array((int) $validated['class_id'], $this->assignedClassIds($request, $tenant), true), 403);
        $rows = DB::table('attendances')->join('students', 'students.id', '=', 'attendances.student_id')->where('attendances.tenant_id', $tenant->id)->where('attendances.class_id', $validated['class_id'])
            ->when($request->user()->branch_id !== null, fn ($query) => $query->where('students.branch_id', $request->user()->branch_id))->orderBy('attendances.date')->orderBy('students.name')->get(['students.name', 'attendances.date', 'attendances.session', 'attendances.status']);

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }
            fputcsv($output, ['Student', 'Date', 'Session', 'Status']);

            foreach ($rows as $row) {
                fputcsv($output, SafeCsv::row([$row->name, substr((string) $row->date, 0, 10), $row->session, $row->status]));
            }

            fclose($output);
        }, 'attendance.csv', ['Content-Type' => 'text/csv']);
    }
}
