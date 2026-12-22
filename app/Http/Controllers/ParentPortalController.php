<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Exam;
use App\Models\Fee;
use App\Models\HifzLog;
use App\Models\Notice;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\StudentGuardian;
use App\Models\StudentRemark;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ParentPortalController extends Controller
{
    public function index(Request $request, TenantContext $context): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);

        $students = Student::query()
            ->whereHas('guardians', fn ($query) => $query->where('user_id', $request->user()->id)->where('tenant_id', $tenant->id))
            ->with(['class:id,name', 'section:id,name', 'academicSession:id,name', 'guardians' => fn ($query) => $query->where('user_id', $request->user()->id)])
            ->orderBy('name')
            ->get();

        return Inertia::render('parent/dashboard', [
            'children' => $students->map(fn (Student $student): array => $this->childSummary($student))->values(),
        ]);
    }

    public function show(Request $request, Student $student, TenantContext $context): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant && (int) $student->tenant_id === (int) $tenant->id, 404);
        abort_unless(StudentGuardian::query()
            ->where('tenant_id', $tenant->id)
            ->where('student_id', $student->id)
            ->where('user_id', $request->user()->id)
            ->exists(), 404);
        Gate::authorize('view', $student);

        $student->load(['class:id,name', 'section:id,name', 'academicSession:id,name']);
        $summary = $this->childSummary($student);

        return Inertia::render('parent/child', [
            'child' => $summary,
            'profile' => [
                'fatherName' => $student->father_name,
                'motherName' => $student->mother_name,
                'dateOfBirth' => $student->date_of_birth?->toDateString(),
                'gender' => $student->gender,
                'address' => $student->address,
                'phone' => $student->phone,
            ],
            'attendance' => Attendance::query()->where('student_id', $student->id)
                ->orderByDesc('date')
                ->orderByRaw("CASE session WHEN 'morning' THEN 0 WHEN 'evening' THEN 1 ELSE 2 END")
                ->limit(30)
                ->get(['date', 'session', 'status']),
            'results' => Result::query()->where('student_id', $student->id)
                ->whereHas('exam', fn ($query) => $query->where('is_published', true))
                ->with(['exam:id,title,exam_date', 'subject:id,name'])
                ->latest()->limit(20)->get(['id', 'exam_id', 'subject_id', 'marks_obtained', 'grade']),
            'exams' => Exam::query()->where('class_id', $student->class_id)->published()->whereDate('exam_date', '>=', now()->toDateString())->orderBy('exam_date')->limit(20)->get(['id', 'title', 'type', 'exam_date', 'starts_at', 'ends_at', 'hall']),
            'fees' => Fee::query()->where('student_id', $student->id)->orderByDesc('due_date')->limit(20)->get(['title', 'amount', 'paid_amount', 'status', 'due_date']),
            'invoices' => StudentFeeInvoice::query()->where('student_id', $student->id)->with('payments:id,invoice_id,receipt_number,amount,paid_at')->orderByDesc('created_at')->limit(20)->get(['id', 'invoice_number', 'title', 'total', 'due_date', 'status']),
            'remarks' => StudentRemark::query()->where('student_id', $student->id)->orderByDesc('date')->limit(20)->get(['category', 'body', 'date']),
            'hifz' => HifzLog::query()->where('student_id', $student->id)->where('status', 'completed')->whereDate('date', '>=', now()->subDays(6)->toDateString())->orderByDesc('date')->get(['date', 'type', 'surah', 'sabaq_para', 'sabaq_revision', 'remarks', 'grade', 'total_lines', 'mistakes', 'prompts']),
            'notices' => Notice::query()->published()->orderByDesc('published_at')->limit(20)->get(['id', 'title', 'body', 'type', 'published_at']),
        ]);
    }

    /** @return array<string, mixed> */
    private function childSummary(Student $student): array
    {
        $attendances = Attendance::query()->where('student_id', $student->id)->where('date', '>=', now()->subDays(30)->toDateString());
        $sessions = (clone $attendances)->count();
        $present = (clone $attendances)->whereIn('status', ['present', 'late'])->count();
        $halfDays = (clone $attendances)->where('status', 'half_day')->count();
        $fees = Fee::query()->where('student_id', $student->id);

        return [
            'id' => (int) $student->id,
            'name' => $student->name,
            'photo' => $student->photo ? route('student-files.students.photo', $student) : null,
            'admissionNumber' => $student->admission_number,
            'class' => $student->class?->name,
            'section' => $student->section?->name,
            'session' => $student->academicSession?->name,
            'attendance' => [
                'present' => $present,
                'sessions' => $sessions,
                'percent' => $sessions ? round(($present + $halfDays * 0.5) / $sessions * 100, 1) : null,
            ],
            'fees' => ['total' => (int) (clone $fees)->sum('amount'), 'paid' => (int) (clone $fees)->sum('paid_amount')],
        ];
    }
}
