<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\Teacher\BulkAttendanceRequest;
use App\Models\Exam;
use App\Models\HifzLog;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use App\Models\StudentHifzEnrollment;
use App\Models\StudentHifzMonthlySummary;
use App\Models\Tenant;
use App\Support\SafeCsv;
use App\Services\AttendanceService;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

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

    public function attendance(BulkAttendanceRequest $request, TenantContext $context, AttendanceService $attendanceService)
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $classId = (int) $request->validated('class_id');
        abort_unless(in_array($classId, $this->assignedClassIds($request, $tenant), true), 403);

        $session = $request->validated('session');
        $studentIds = array_column($request->validated('entries'), 'student_id');
        $students = DB::table('students')->where('tenant_id', $tenant->id)->where('class_id', $classId)->where('status', 'active')->whereIn('id', $studentIds)
            ->when($request->user()->branch_id !== null, fn ($query) => $query->where('branch_id', $request->user()->branch_id))
            ->get(['id', 'class_id', 'section_id'])->keyBy('id');
        abort_unless($students->count() === count($studentIds), 403);

        $entries = array_map(function (array $entry) use ($students, $classId): array {
            $student = $students->get($entry['student_id']);
            abort_unless($student !== null, 403);
            return [
                'student_id' => (int) $student->id,
                'class_id' => $classId,
                'section_id' => $student->section_id === null ? null : (int) $student->section_id,
                'status' => $entry['status'],
                'note' => $entry['note'] ?? null,
            ];
        }, $request->validated('entries'));

        $attendanceService->saveStudentAttendance(
            $tenant,
            $request->validated('date'),
            $session,
            $entries,
            (int) $request->user()->id,
        );

        return back()->with('success', 'Attendance saved.');
    }

    public function grade(Request $request, HomeworkSubmission $submission)
    {
        $validated = $request->validate(['marks' => ['nullable', 'integer', 'min:0'], 'feedback' => ['nullable', 'string', 'max:2000']]);
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant instanceof Tenant && (int) $submission->tenant_id === (int) $tenant->id, 403);
        $homework = DB::table('homework')->where('tenant_id', $tenant->id)->where('id', $submission->homework_id)->first();
        abort_unless($homework !== null && in_array((int) $homework->class_id, $this->assignedClassIds($request, $tenant), true), 403);
        $submission->update(['status' => 'graded', 'marks' => $validated['marks'] ?? null, 'feedback' => $validated['feedback'] ?? null]);

        return back()->with('success', 'Homework graded.');
    }

    public function marks(Request $request, TenantContext $context)
    {
        $validated = $request->validate([
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'entries' => ['required', 'array'],
            'entries.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'entries.*.marks' => ['required', 'integer', 'min:0'],
            'publish' => ['sometimes', 'boolean'],
        ]);
        $tenant = $context->current();
        abort_unless(in_array((int) $validated['class_id'], $this->assignedClassIds($request, $tenant), true), 403);
        $exam = Exam::query()->where('tenant_id', $tenant->id)->where('class_id', $validated['class_id'])->whereKey($validated['exam_id'])->first();
        abort_unless($exam !== null, 403);
        // Published marks may only change on the admin screen, which records an audit entry.
        abort_if((bool) $exam->is_published, 422, 'Published results are locked. Ask an admin to correct or unpublish them.');
        if ($request->boolean('publish')) {
            Gate::authorize('publish', $exam);
        }
        abort_unless(DB::table('subjects')->where('tenant_id', $tenant->id)->where('id', $validated['subject_id'])->where('class_id', $validated['class_id'])->exists(), 403);
        $totalMarks = (int) DB::table('subjects')->where('tenant_id', $tenant->id)->where('id', $validated['subject_id'])->value('total_marks');
        abort_unless($totalMarks >= 0, 403);
        foreach ($validated['entries'] as $entry) {
            abort_unless((int) $entry['marks'] <= $totalMarks, 422);
        }
        DB::transaction(function () use ($validated, $tenant, $request): void {
            foreach ($validated['entries'] as $entry) {
                $student = DB::table('students')->where('tenant_id', $tenant->id)->where('id', $entry['student_id'])->where('class_id', $validated['class_id'])
                    ->when($request->user()->branch_id !== null, fn ($query) => $query->where('branch_id', $request->user()->branch_id))->first();
                abort_unless($student !== null, 403);
                DB::table('results')->updateOrInsert(
                    ['tenant_id' => $tenant->id, 'exam_id' => $validated['exam_id'], 'student_id' => $entry['student_id'], 'subject_id' => $validated['subject_id']],
                    ['marks_obtained' => $entry['marks'], 'updated_at' => now(), 'created_at' => now()],
                );
            }
            if ($validated['publish'] ?? false) {
                DB::table('exams')->where('tenant_id', $tenant->id)->where('id', $validated['exam_id'])->where('class_id', $validated['class_id'])->update(['is_published' => true]);
            }
        });

        return back()->with('success', 'Marks saved.');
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
        abort_if(($validated['line_from'] ?? 1) > $maxLines || ($validated['line_to'] ?? 1) > $maxLines, 422);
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

    public function remark(Request $request, TenantContext $context)
    {
        $validated = $request->validate(['student_id' => ['required', 'integer', 'exists:students,id'], 'category' => ['required', 'string', 'max:60'], 'body' => ['required', 'string', 'max:2000'], 'date' => ['required', 'date']]);
        $tenant = $context->current();
        $student = DB::table('students')->where('tenant_id', $tenant->id)->where('id', $validated['student_id'])
            ->when($request->user()->branch_id !== null, fn ($query) => $query->where('branch_id', $request->user()->branch_id))->first();
        abort_unless($student !== null && in_array((int) $student->class_id, $this->assignedClassIds($request, $tenant), true), 403);
        DB::table('student_remarks')->insert(array_merge(['tenant_id' => $tenant->id, 'student_id' => $validated['student_id'], 'teacher_id' => $request->user()->id, 'category' => $validated['category'], 'body' => $validated['body'], 'date' => $validated['date'], 'created_at' => now(), 'updated_at' => now()]));

        return back()->with('success', 'Remark saved.');
    }

    public function leave(Request $request, TenantContext $context, int $leave)
    {
        $validated = $request->validate(['status' => ['required', 'in:approved,rejected'], 'note' => ['nullable', 'string', 'max:2000']]);
        $tenant = $context->current();
        $row = DB::table('leave_requests')->join('students', 'students.id', '=', 'leave_requests.student_id')->where('leave_requests.tenant_id', $tenant->id)->where('leave_requests.id', $leave)
            ->when($request->user()->branch_id !== null, fn ($query) => $query->where('students.branch_id', $request->user()->branch_id))->select('leave_requests.*', 'students.class_id')->first();
        abort_unless($row !== null && in_array((int) $row->class_id, $this->assignedClassIds($request, $tenant), true), 403);
        DB::table('leave_requests')->where('id', $leave)->update(['status' => $validated['status'], 'decided_by' => $request->user()->id, 'decided_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Leave request updated.');
    }

    public function reply(Request $request, TenantContext $context, int $message)
    {
        $validated = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $tenant = $context->current();
        $row = DB::table('parent_messages')->join('students', 'students.id', '=', 'parent_messages.student_id')->where('parent_messages.tenant_id', $tenant->id)->where('parent_messages.id', $message)
            ->when($request->user()->branch_id !== null, fn ($query) => $query->where('students.branch_id', $request->user()->branch_id))->select('parent_messages.*')->first();
        abort_unless($row !== null, 403);
        abort_unless(in_array((int) $row->class_id, $this->assignedClassIds($request, $tenant), true), 403);
        DB::table('parent_messages')->insert(['tenant_id' => $tenant->id, 'class_id' => $row->class_id, 'student_id' => $row->student_id, 'guardian_name' => $row->guardian_name, 'channel' => $row->channel, 'subject' => 'Re: '.$row->subject, 'body' => $validated['body'], 'direction' => 'out', 'replied_to_id' => $message, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Reply sent.');
    }

    public function classDiary(Request $request, TenantContext $context)
    {
        $validated = $request->validate(['class_id' => ['required', 'integer', 'exists:classes,id'], 'date' => ['required', 'date'], 'topic' => ['nullable', 'string', 'max:200'], 'homework_note' => ['nullable', 'string', 'max:2000']]);
        $tenant = $context->current();
        abort_unless(in_array((int) $validated['class_id'], $this->assignedClassIds($request, $tenant), true), 403);
        DB::table('class_diary')->updateOrInsert(
            ['tenant_id' => $tenant->id, 'class_id' => $validated['class_id'], 'teacher_id' => $request->user()->id, 'date' => $validated['date']],
            ['topic' => $validated['topic'] ?? null, 'homework_note' => $validated['homework_note'] ?? null, 'updated_at' => now(), 'created_at' => now()],
        );

        return back()->with('success', 'Class diary saved.');
    }

    public function exportAttendance(Request $request, TenantContext $context)
    {
        $validated = $request->validate(['class_id' => ['required', 'integer', 'exists:classes,id'], 'week' => ['nullable', 'date']]);
        $tenant = $context->current();
        abort_unless(in_array((int) $validated['class_id'], $this->assignedClassIds($request, $tenant), true), 403);
        $rows = DB::table('attendances')->join('students', 'students.id', '=', 'attendances.student_id')->where('attendances.tenant_id', $tenant->id)->where('attendances.class_id', $validated['class_id'])
            ->when($request->user()->branch_id !== null, fn ($query) => $query->where('students.branch_id', $request->user()->branch_id))->orderBy('attendances.date')->get(['students.name', 'attendances.date', 'attendances.status']);

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Student', 'Date', 'Status']);

            foreach ($rows as $row) {
                fputcsv($output, SafeCsv::row([$row->name, $row->date, $row->status]));
            }

            fclose($output);
        }, 'attendance.csv', ['Content-Type' => 'text/csv']);
    }

    public function exportMarks(Request $request, TenantContext $context)
    {
        $validated = $request->validate([
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
        ]);
        $tenant = $context->current();
        abort_unless(in_array((int) $validated['class_id'], $this->assignedClassIds($request, $tenant), true), 403);
        abort_unless(DB::table('exams')->where('tenant_id', $tenant->id)->where('id', $validated['exam_id'])->where('class_id', $validated['class_id'])->exists(), 403);

        $rows = DB::table('results')
            ->join('students', 'students.id', '=', 'results.student_id')
            ->join('subjects', 'subjects.id', '=', 'results.subject_id')
            ->where('results.tenant_id', $tenant->id)
            ->where('results.exam_id', $validated['exam_id'])
            ->where('students.class_id', $validated['class_id'])
            ->when($request->user()->branch_id !== null, fn ($query) => $query->where('students.branch_id', $request->user()->branch_id))
            ->orderBy('students.name')
            ->get(['students.name', 'subjects.name as subject', 'results.marks_obtained']);

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Student', 'Subject', 'Marks']);

            foreach ($rows as $row) {
                fputcsv($output, SafeCsv::row([$row->name, $row->subject, $row->marks_obtained]));
            }

            fclose($output);
        }, 'marks.csv', ['Content-Type' => 'text/csv']);
    }
}
