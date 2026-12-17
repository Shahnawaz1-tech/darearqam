<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Exam;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\StudentExamSummary;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class DocumentController extends Controller
{
    private const SECTIONS = [
        'id-cards',
        'result-cards',
        'fee-vouchers',
        'fee-receipts',
        'certificates',
        'student-reports',
    ];

    public function index(Request $request, string $section): Response
    {
        abort_unless(in_array($section, self::SECTIONS, true), 404);

        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);

        $studentQuery = app(StudentAccess::class)->scope(Student::with(['class:id,name', 'section:id,name', 'academicSession:id,name']), $request->user());
        $students = $studentQuery
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->string('search'));
                $query->where(fn ($q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('admission_number', 'like', "%{$search}%")
                    ->orWhere('roll_number', 'like', "%{$search}%"));
            })
            ->when($request->filled('class_id'), fn ($q) => $q->where('class_id', (int) $request->integer('class_id')))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Student $student): array => [
                'id' => $student->id,
                'name' => $student->name,
                'father_name' => $student->father_name,
                'admission_number' => $student->admission_number,
                'roll_number' => $student->roll_number,
                'class_name' => $student->class?->name,
                'section_name' => $student->section?->name,
                'session_name' => $student->academicSession?->name,
                'status' => $student->status,
                'photo' => $student->photo ? route('student-files.students.photo', $student) : null,
            ]);

        $branchId = app(StudentAccess::class)->authorizedBranchId($request->user());
        $classes = MadrasaClass::active()->where('tenant_id', $tenant->id)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('name')->get(['id', 'name']);
        $sessions = AcademicSession::active()->where('tenant_id', $tenant->id)
            ->orderByDesc('starts_at')->get(['id', 'name']);

        $exams = Exam::published()->where('tenant_id', $tenant->id)
            ->whereHas('class', fn ($q) => $branchId === null ? $q : $q->where('branch_id', $branchId))
            ->with('class:id,name')->latest('exam_date')->limit(100)
            ->get(['id', 'class_id', 'title', 'type', 'exam_date', 'academic_year', 'session'])
            ->map(fn (Exam $exam): array => [
                'id' => $exam->id,
                'title' => $exam->title,
                'class_name' => $exam->class?->name,
                'exam_date' => $exam->exam_date?->toDateString(),
                'type' => $exam->type,
            ]);

        $invoices = StudentFeeInvoice::with(['student:id,name,admission_number,roll_number,class_id', 'student.class:id,name'])
            ->whereHas('student', fn ($q) => app(StudentAccess::class)->scope($q, $request->user()))
            ->latest()->limit(100)->get()
            ->map(fn (StudentFeeInvoice $invoice): array => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'title' => $invoice->title,
                'student_name' => $invoice->student?->name,
                'admission_number' => $invoice->student?->admission_number,
                'class_name' => $invoice->student?->class?->name,
                'total' => $invoice->total,
                'paid' => $invoice->paid,
                'balance' => $invoice->balance,
                'status' => $invoice->status,
                'due_date' => $invoice->due_date?->toDateString(),
            ]);

        $payments = StudentFeePayment::with(['student:id,name,admission_number', 'invoice:id,invoice_number'])
            ->whereHas('student', fn ($q) => app(StudentAccess::class)->scope($q, $request->user()))
            ->latest('paid_at')->limit(100)->get()
            ->map(fn (StudentFeePayment $payment): array => [
                'id' => $payment->id,
                'receipt_number' => $payment->receipt_number,
                'student_name' => $payment->student?->name,
                'admission_number' => $payment->student?->admission_number,
                'invoice_number' => $payment->invoice?->invoice_number,
                'amount' => $payment->amount,
                'method' => $payment->method,
                'paid_at' => $payment->paid_at?->toDateString(),
            ]);

        $certificateStudentScope = fn ($query) => app(StudentAccess::class)->scope($query, $request->user());
        $certificateQuery = StudentCertificate::with(['student:id,name,admission_number,roll_number'])
            ->whereHas('student', $certificateStudentScope)
            ->when($section === 'certificates' && $request->filled('search'), function ($query) use ($request, $certificateStudentScope): void {
                $search = trim((string) $request->string('search'));
                $query->where(fn ($match) => $match
                    ->where('certificate_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($student) => $certificateStudentScope($student)->where(fn ($identity) => $identity
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('admission_number', 'like', "%{$search}%")
                        ->orWhere('roll_number', 'like', "%{$search}%"))));
            })
            ->when($section === 'certificates' && $request->filled('class_id'), fn ($query) => $query->whereHas('student', fn ($student) => $certificateStudentScope($student)->where('class_id', $request->integer('class_id'))))
            ->when($section === 'certificates' && $request->filled('certificate_type'), fn ($query) => $query->where('type', $request->string('certificate_type')->value()));
        $certificates = (clone $certificateQuery)->latest()->paginate(15)->withQueryString()
            ->through(fn (StudentCertificate $certificate): array => [
                'id' => $certificate->id,
                'certificate_number' => $certificate->certificate_number,
                'type' => $certificate->type,
                'title' => $certificate->title,
                'student_name' => $certificate->student?->name,
                'issue_date' => $certificate->issue_date->toDateString(),
                'verification_token' => $certificate->verification_token,
            ]);

        $reportSummary = [
            'students' => app(StudentAccess::class)->scope(Student::query(), $request->user())->count(),
            'active_students' => app(StudentAccess::class)->scope(Student::query(), $request->user())->where('status', 'active')->count(),
            'published_exams' => $exams->count(),
            'open_invoices' => $invoices->whereIn('status', ['pending', 'partial'])->count(),
            'certificates' => (clone $certificateQuery)->count(),
        ];

        return Inertia::render('admin/documents/index', [
            'section' => $section,
            'students' => $students,
            'classes' => $classes,
            'sessions' => $sessions,
            'exams' => $exams,
            'invoices' => $invoices,
            'payments' => $payments,
            'certificates' => $certificates,
            'summary' => $reportSummary,
            'filters' => $request->only(['search', 'class_id', 'certificate_type']),
            'school' => [
                'name' => $tenant->name,
                'phone' => $tenant->contact_phone,
                'address' => $tenant->address,
                'logo' => $tenant->logo_path ? asset('storage/'.$tenant->logo_path) : null,
            ],
        ]);
    }

    public function storeCertificate(Request $request): RedirectResponse
    {
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);

        $validated = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('tenant_id', $tenant->id)],
            'type' => ['required', Rule::in(['character', 'school_leaving', 'bonafide', 'admission', 'hifz_completion'])],
            'title' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string', 'max:5000'],
            'issue_date' => ['required', 'date'],
            'principal_name' => ['nullable', 'string', 'max:150'],
            'hifz_completion_date' => ['nullable', 'required_if:type,hifz_completion', 'date'],
            'quran_status' => ['nullable', 'required_if:type,hifz_completion', 'string', 'max:255'],
            'examiner_name' => ['nullable', 'required_if:type,hifz_completion', 'string', 'max:150'],
        ]);

        $student = Student::findOrFail($validated['student_id']);
        abort_unless(app(StudentAccess::class)->canView($request->user(), $student), 403);

        $certificate = DB::transaction(function () use ($tenant, $student, $validated, $request): StudentCertificate {
            $tenant->newQuery()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $sequence = StudentCertificate::where('tenant_id', $tenant->id)->count() + 1;
            $certificateNumber = 'CERT-'.$tenant->id.'-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);

            return StudentCertificate::create([
                'tenant_id' => $tenant->id,
                'student_id' => $student->id,
                'certificate_number' => $certificateNumber,
                'type' => $validated['type'],
                'title' => $validated['title'],
                'content' => $validated['content'],
                'data' => [
                    'hifz_completion_date' => $validated['hifz_completion_date'] ?? null,
                    'quran_status' => $validated['quran_status'] ?? null,
                    'examiner_name' => $validated['examiner_name'] ?? null,
                ],
                'verification_token' => Str::random(64),
                'issue_date' => $validated['issue_date'],
                'principal_name' => $validated['principal_name'] ?? null,
                'issued_by' => $request->user()->id,
            ]);
        });

        return back()->with('success', 'Certificate generated: '.$certificate->certificate_number);
    }

    public function printResultCard(Request $request, Exam $exam, Student $student): SymfonyResponse
    {
        Gate::authorize('view', $student);
        Gate::authorize('view', $exam);

        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        abort_unless((int) $exam->tenant_id === (int) $tenant->id, 404);
        abort_unless((int) $student->tenant_id === (int) $tenant->id, 404);
        abort_unless($exam->is_published, 404);
        abort_unless((int) $student->class_id === (int) $exam->class_id, 404);
        abort_unless(app(StudentAccess::class)->canView($request->user(), $student), 403);

        $summary = StudentExamSummary::where('exam_id', $exam->id)->where('student_id', $student->id)->firstOrFail();
        $results = $exam->results()->with('subject:id,name,total_marks,passing_marks')
            ->where('student_id', $student->id)->get();

        return response()->view('documents.result-card', [
            'tenant' => $tenant,
            'exam' => $exam,
            'student' => $student,
            'summary' => $summary,
            'results' => $results,
        ]);
    }

    public function printVoucher(Request $request, StudentFeeInvoice $invoice): SymfonyResponse
    {
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        abort_unless((int) $invoice->tenant_id === (int) $tenant->id, 404);
        abort_unless(app(StudentAccess::class)->canView($request->user(), $invoice->student), 403);

        return response()->view('documents.fee-voucher', [
            'tenant' => $tenant,
            'invoice' => $invoice->load(['student.class', 'fee', 'discounts', 'payments']),
        ]);
    }

    public function printReceipt(Request $request, StudentFeePayment $payment): SymfonyResponse
    {
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        abort_unless((int) $payment->tenant_id === (int) $tenant->id, 404);
        abort_unless(app(StudentAccess::class)->canView($request->user(), $payment->student), 403);

        $invoice = $payment->invoice()->with(['student.class'])->firstOrFail();

        return response()->view('documents.fee-receipt', [
            'tenant' => $tenant,
            'payment' => $payment->load(['recordedBy']),
            'invoice' => $invoice,
        ]);
    }

    public function printCertificate(Request $request, StudentCertificate $certificate): SymfonyResponse
    {
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        abort_unless((int) $certificate->tenant_id === (int) $tenant->id, 404);
        abort_unless(app(StudentAccess::class)->canView($request->user(), $certificate->student), 403);

        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle(180),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );
        $writer = new \BaconQrCode\Writer($renderer);
        $qrSvg = $writer->writeString(route('documents.verify-certificate', ['token' => $certificate->verification_token]));

        return response()->view('documents.certificate', [
            'tenant' => $tenant,
            'certificate' => $certificate->load(['student.class', 'student.academicSession']),
            'qrSvg' => $qrSvg,
        ]);
    }
}
