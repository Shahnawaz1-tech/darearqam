<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Exam;
use App\Models\HifzLog;
use App\Models\Homework;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentAttendanceHistory;
use App\Models\StudentCertificate;
use App\Models\StudentDocument;
use App\Models\StudentEnrollment;
use App\Models\StudentExamSummary;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Models\StudentGuardian;
use App\Models\StudentHifzMonthlySummary;
use App\Models\StudentPlacement;
use App\Models\StudentRemark;
use App\Models\StudentStatusHistory;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\AcademicOptions;
use App\Services\Academics\AcademicPresenter;
use App\Services\Attendance\AlertSettings;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\Days;
use App\Services\Attendance\Rate;
use App\Services\Attendance\Streaks;
use App\Support\StudentAccess;
use App\Support\WhatsApp;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * One student as the office sees them. Every part of the profile has its own
 * address, and only the part that is open is read. Callers check that the user
 * may view the student.
 */
class StudentProfile
{
    /** The parts of the page, in the order of its menu. */
    public const TABS = [
        'overview', 'details', 'academic', 'attendance', 'fees', 'results', 'hifz', 'homework', 'documents', 'logins', 'activity',
    ];

    /** Someone who has left needs no photo or section any more. */
    private const HERE = ['active', 'pending_admission', 'suspended', 'inactive'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly StudentAccess $access,
        private readonly ExamResultService $results,
        private readonly AcademicOptions $academics,
    ) {}

    /** @return array<string, mixed> Who it is, for the head of the page and the key facts. */
    public function identity(Student $student): array
    {
        $student->loadMissing(['class:id,name', 'section:id,name', 'academicSession:id,name', 'user']);
        $birth = $student->date_of_birth;

        return [
            'id' => $student->id,
            'name' => $student->name,
            'name_ur' => $student->name_ur === $student->name ? null : $student->name_ur,
            'photo' => $student->photoUrl(),
            'status' => $student->status,
            'admission_number' => $student->admission_number,
            'roll_number' => $student->roll_number,
            'registration_number' => $student->registration_number,
            'class' => $student->class?->name,
            'section' => $student->section?->name,
            'session' => $student->academicSession->name ?? $student->getAttribute('academic_year') ?? $student->session,
            'branch' => $student->branch_id === null ? null : Branch::query()
                ->where('tenant_id', $student->tenant_id)->whereKey($student->branch_id)->value('name'),
            'teacher' => $student->getAttribute('assigned_teacher_id') === null ? null : $this->tenant()->users()
                ->where('users.id', $student->getAttribute('assigned_teacher_id'))->value('users.name'),
            'admission_date' => $student->admission_date?->toDateString(),
            'date_of_leaving' => $student->date_of_leaving?->toDateString(),
            'father_name' => $student->father_name,
            'date_of_birth' => $birth?->toDateString(),
            'age' => $birth === null || $birth->isFuture() ? null : $birth->age,
            'gender' => $student->getAttribute('gender'),
            'phone' => $student->getAttribute('phone'),
            'city' => $student->getAttribute('city'),
        ];
    }

    /** @return array<string, mixed> The rest of the admission form. */
    public function details(Student $student): array
    {
        return [
            'personal' => $student->only([
                'mother_name', 'blood_group', 'nationality', 'religion', 'b_form', 'distinguishing_mark', 'email', 'emergency_contact',
                'address', 'district', 'province', 'country', 'wifaq_registration_number', 'department', 'study_program',
                'previous_school', 'previous_class', 'academic_qualification', 'leaving_reason',
            ]),
            'guardians' => $this->guardians($student, withId: true),
        ];
    }

    /** @return list<array<string, mixed>> Parents and guardians, the main contact first. */
    public function guardians(Student $student, bool $withId = false): array
    {
        $guardians = $student->guardians->sortBy([['is_primary', 'desc'], ['id', 'asc']]);

        // An older record names the guardian on the student only.
        if ($guardians->isEmpty() && ($student->getAttribute('guardian_name') || $student->getAttribute('guardian_phone'))) {
            $guardians = collect([new StudentGuardian([
                'name' => $student->getAttribute('guardian_name') ?? $student->father_name,
                'relationship' => $student->getAttribute('guardian_relationship'),
                'phone' => $student->getAttribute('guardian_phone'),
                'email' => $student->getAttribute('guardian_email'),
                'address' => $student->getAttribute('guardian_address'),
                'is_primary' => true,
            ])]);
        }

        return array_values($guardians->map(fn (StudentGuardian $guardian): array => [
            'id' => $guardian->getKey(),
            'name' => $guardian->getAttribute('name'),
            'relationship' => $guardian->getAttribute('relationship'),
            'phone' => $guardian->getAttribute('phone'),
            'whatsapp' => WhatsApp::number($guardian->getAttribute('whatsapp_number')) ?? WhatsApp::number($guardian->getAttribute('phone')),
            'email' => $guardian->getAttribute('email'),
            'address' => $guardian->getAttribute('address'),
            ...($withId ? ['cnic' => $guardian->getAttribute('cnic')] : []),
            'occupation' => $guardian->getAttribute('occupation'),
            'emergency_contact' => $guardian->getAttribute('emergency_contact'),
            'is_primary' => (bool) $guardian->getAttribute('is_primary'),
            'attendance_alerts' => (bool) $guardian->getAttribute('can_receive_attendance_alerts'),
            'fee_alerts' => (bool) $guardian->getAttribute('can_receive_fee_alerts'),
        ])->all());
    }

    /** @return array<string, mixed> */
    public function overview(Student $student): array
    {
        $months = $this->attendanceByMonth($student);
        $fees = $this->feeTotals($student);
        $exam = $this->summaries($student)->first();

        return [
            'attendance' => $this->sum($months),
            'months' => array_slice($months, -6),
            'fees' => $fees,
            'exam' => $exam === null ? null : [
                'title' => $exam->exam?->title,
                'date' => $exam->exam?->exam_date?->toDateString(),
                ...$this->summary($exam),
            ],
            'hifz' => $this->hifzBrief($student),
            'attention' => $this->attention($student, $fees),
            'recent' => array_slice($this->timeline($student, 6), 0, 6),
        ];
    }

    /** @return array<string, bool> The papers the office ticked off on the admission form. */
    private function papers(Student $student): array
    {
        return array_map(boolval(...), $student->only(['has_two_photos', 'has_b_form_copy', 'has_father_cnic_copy', 'has_previous_certificate']));
    }

    /** @return array<string, mixed> */
    public function academic(Student $student, User $user): array
    {
        return [
            'enrollments' => $student->enrollments()->with(['class:id,name', 'section:id,name', 'academicSession:id,name'])
                ->orderByDesc('started_at')->orderByDesc('id')->get()
                ->map(fn (StudentEnrollment $enrollment): array => [
                    'id' => $enrollment->id,
                    'session' => $enrollment->academicSession->name ?? $enrollment->academic_year,
                    'class' => $enrollment->class?->name,
                    'section' => $enrollment->section?->name,
                    'status' => $enrollment->status,
                    'from' => $enrollment->started_at->toDateString(),
                    'until' => $enrollment->ended_at?->toDateString(),
                ])->all(),
            'history' => StudentPlacement::query()->with(AcademicPresenter::PLACEMENT_WITH)->where('student_id', $student->id)
                ->orderByDesc('effective_on')->orderByDesc('id')->limit(50)->get()->map(AcademicPresenter::placement(...))->all(),
            // What the form to move the student offers; null for someone who may not.
            'move' => Gate::forUser($user)->denies('manageAcademic', $student) ? null : [
                'classes' => $this->academics->classes($user),
                'sessions' => $this->academics->sessions(),
                'branch_id' => $student->branch_id === null ? null : (int) $student->branch_id,
                'may_override' => $user->isMadrasaAdmin(),
            ],
        ];
    }

    /** @return array<string, mixed> One month day by day, and the months next to each other. */
    public function attendance(Student $student, ?string $month): array
    {
        $today = $this->context->today();
        $first = $month !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1
            ? CarbonImmutable::parse("{$month}-01")
            : $today->startOfMonth();
        $period = [$first->toDateString(), $first->endOfMonth()->toDateString()];
        $months = $this->attendanceByMonth($student);
        $names = app(AttendanceSettings::class)->names();

        $records = Days::between(Attendance::query(), 'date', ...$period)->where('student_id', $student->id)
            ->with('markedBy:id,name')->orderByDesc('date')->orderBy('id')->get();
        $changes = Days::between(StudentAttendanceHistory::query(), 'date', ...$period)->where('student_id', $student->id)
            ->with('changedBy:id,name')->latest('id')->limit(100)->get();

        return [
            'month' => $first->format('Y-m'),
            'today' => $today->toDateString(),
            'total' => $this->sum($months),
            'months' => array_slice($months, -12),
            'summary' => $this->counts($records->countBy('status')->all()),
            'records' => $records->map(fn (Attendance $record): array => [
                'id' => $record->id,
                'date' => $record->date->toDateString(),
                'session' => $names[$record->session] ?? $record->session,
                'status' => $record->status,
                'note' => $record->note,
                'check_in' => $record->check_in === null ? null : substr($record->check_in, 0, 5),
                'check_out' => $record->check_out === null ? null : substr($record->check_out, 0, 5),
                'by' => $record->markedBy?->name,
            ])->all(),
            'changes' => $changes->map(fn (StudentAttendanceHistory $change): array => [
                'id' => $change->id,
                'date' => $change->date->toDateString(),
                'session' => $names[$change->session] ?? $change->session,
                'from' => $change->previous_status,
                'to' => $change->new_status,
                'reason' => $change->reason,
                'by' => $change->changedBy?->name,
                'at' => $change->created_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function fees(Student $student): array
    {
        $bills = StudentFeeInvoice::query()->where('student_id', $student->id)->latest('due_date')->latest('id')->limit(100)->get();
        $payments = StudentFeePayment::query()->where('student_id', $student->id)->with(['invoice:id,title,tenant_id', 'reversals'])
            ->latest('paid_at')->latest('id')->limit(50)->get();

        return [
            'totals' => $this->feeTotals($student),
            'bills' => $bills->map(fn (StudentFeeInvoice $bill): array => [
                'id' => $bill->id,
                'number' => $bill->invoice_number,
                'title' => $bill->title,
                'total' => $bill->total,
                'paid' => $bill->paid_amount,
                'left' => $bill->balance,
                'status' => $bill->status,
                'late' => $bill->isOverdue(),
                'due' => $bill->due_date?->toDateString(),
            ])->all(),
            'payments' => $payments->map(fn (StudentFeePayment $payment): array => [
                'id' => $payment->id,
                'receipt' => $payment->receipt_number,
                'bill' => $payment->invoice?->title,
                'amount' => $payment->amount,
                'reversed' => (int) $payment->reversals->sum('amount'),
                'method' => $payment->method,
                'on' => $payment->paid_at->toDateString(),
                'print' => route('admin.documents.fee-receipts.print', $payment),
            ])->all(),
        ];
    }

    /** @return list<array<string, mixed>> The exams with the marks of each subject, the latest first. */
    public function exams(Student $student): array
    {
        $summaries = $this->summaries($student)->keyBy('exam_id');
        $ids = Result::query()->where('student_id', $student->id)->distinct()->pluck('exam_id')->concat($summaries->keys())->unique();

        return array_values(Exam::query()->notCancelled()->whereIn('id', $ids)->orderByDesc('exam_date')->orderByDesc('id')->limit(20)->get()
            ->map(function (Exam $exam) use ($student, $summaries): array {
                $summary = $exam->is_published ? $summaries->get($exam->id) : null;

                return [
                    'id' => $exam->id,
                    'title' => $exam->title,
                    'type' => $exam->type,
                    'date' => $exam->exam_date?->toDateString(),
                    'published' => $exam->is_published,
                    'summary' => $summary === null ? null : $this->summary($summary),
                    'subjects' => $this->results->rows($exam, $student),
                    // A card is printed from published results only.
                    'print' => $summary === null ? null : route('admin.documents.result-cards.print', [$exam, $student]),
                ];
            })->all());
    }

    /** @return array<string, mixed> */
    public function hifz(Student $student, User $user): array
    {
        $enrollment = $student->hifzEnrollment;
        $settings = $this->tenant()->hifz_settings;
        $branchId = $this->access->branchLimit($user);
        $teacherId = $enrollment?->getAttribute('assigned_hifz_teacher_id');
        $logs = HifzLog::query()->where('student_id', $student->id)->orderByDesc('date')->orderByDesc('id')->limit(60)->get();
        $teachers = User::query()->whereIn('id', $logs->pluck('teacher_id')->push($teacherId)->filter()->unique())->pluck('name', 'id');

        return [
            ...$this->hifzBrief($student),
            'started' => $enrollment?->getAttribute('hifz_start_date')?->toDateString(),
            'level' => $enrollment?->getAttribute('quran_learning_level'),
            'before' => $enrollment?->getAttribute('previous_hifz_progress'),
            'teacher' => $teacherId === null ? null : ['id' => (int) $teacherId, 'name' => $teachers[$teacherId] ?? null],
            'done_paras' => HifzLog::query()->where('student_id', $student->id)->where('status', 'completed')->where('para_completed', true)
                ->whereNotNull('para')->distinct()->orderBy('para')->pluck('para')->map(fn (mixed $para): int => (int) $para)->all(),
            'logs' => $logs->map(fn (HifzLog $log): array => [
                ...$log->only([
                    'id', 'type', 'para', 'page_from', 'page_to', 'line_from', 'line_to', 'total_lines', 'mistakes', 'prompts',
                    'status', 'not_done_reason', 'para_completed', 'surah', 'ayat_from', 'ayat_to', 'from_ref', 'to_ref', 'remarks',
                ]),
                // Lessons from before grades were kept have the teacher's rating only.
                'grade' => $log->getAttribute('grade') ?? $log->getAttribute('rating'),
                'date' => $log->getAttribute('date')->toDateString(),
                'teacher' => $teachers[$log->getAttribute('teacher_id')] ?? null,
            ])->all(),
            'months' => StudentHifzMonthlySummary::query()->where('student_id', $student->id)->orderByDesc('month')->limit(12)
                ->get(['id', 'month', 'sabaq_count', 'sabqi_count', 'manzil_count', 'excellent_count', 'good_count', 'needs_work_count', 'completed_paras'])->toArray(),
            'teachers' => $this->tenant()->users()->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
                ->when($branchId !== null, fn ($query) => $query->where(fn ($own) => $own->whereNull('tenant_user.branch_id')->orWhere('tenant_user.branch_id', $branchId)))
                ->orderBy('users.name')->get(['users.id', 'users.name'])->unique('id')
                ->map(fn (User $teacher): array => ['id' => $teacher->id, 'name' => $teacher->name])->values()->all(),
            'lines_per_page' => (int) ($settings['lines_per_page'] ?? 15),
            'today' => $this->context->today()->toDateString(),
        ];
    }

    /** @return list<array<string, mixed>> The work set for the student's class, and what was handed in elsewhere before. */
    public function homework(Student $student): array
    {
        $zone = $this->context->today()->getTimezone();

        return array_values(Homework::query()->with(['subject:id,name', 'course:id,title', 'submissions' => fn ($query) => $query->where('student_id', $student->id)])
            ->where(fn (Builder $query) => $query->whereHas('submissions', fn (Builder $sent) => $sent->where('student_id', $student->id))
                ->when($student->class_id !== null, fn (Builder $query) => $query->orWhere(fn (Builder $class) => $class
                    ->where('class_id', $student->class_id)
                    ->where(fn (Builder $section) => $section->whereNull('section_id')
                        ->when($student->section_id !== null, fn (Builder $section) => $section->orWhere('section_id', $student->section_id))))))
            ->latest()->latest('id')->limit(60)->get()
            ->map(function (Homework $work) use ($zone): array {
                $sent = $work->submissions->first();
                $status = $sent->status ?? 'pending';

                return [
                    'id' => $work->id,
                    'title' => $work->title,
                    'details' => $work->description,
                    'has_file' => filled($work->attachment_path),
                    'subject' => $work->subject->name ?? $work->course->title ?? null,
                    'due' => $work->due_at?->setTimezone($zone)->toDateString(),
                    'status' => $status,
                    'overdue' => $status === 'pending' && $work->due_at !== null && $work->due_at->isPast(),
                    'marks' => $sent?->marks,
                    'total' => $work->total_marks,
                    'feedback' => $sent?->feedback,
                    'url' => route('admin.homework.show', $work, false),
                ];
            })->all());
    }

    /** @return array<string, mixed> */
    public function documents(Student $student): array
    {
        return [
            'files' => $student->documents()->with('uploader:id,name')->latest('id')->get()
                ->map(fn (StudentDocument $document): array => [
                    'id' => $document->id,
                    'type' => $document->type,
                    'title' => $document->title,
                    'mime_type' => $document->mime_type,
                    'file_size' => $document->file_size,
                    'url' => route('admin.students.documents.download', [$student, $document]),
                    'uploaded_by' => $document->uploader?->name,
                    'created_at' => $document->created_at?->toIso8601String(),
                ])->all(),
            'papers' => $this->papers($student),
            'certificates' => StudentCertificate::query()->where('student_id', $student->id)->latest('issue_date')->latest('id')->limit(30)->get()
                ->map(fn (StudentCertificate $certificate): array => [
                    'id' => $certificate->id,
                    'title' => $certificate->title,
                    'number' => $certificate->certificate_number,
                    'on' => $certificate->issue_date?->toDateString(),
                    'print' => route('admin.documents.certificates.print', $certificate),
                ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function activity(Student $student): array
    {
        return [
            'items' => $this->timeline($student, 100),
            'remarks' => StudentRemark::query()->where('student_id', $student->id)->with('teacher:id,name')
                ->orderByDesc('date')->orderByDesc('id')->limit(100)->get()
                ->map(fn (StudentRemark $remark): array => [
                    'id' => $remark->id,
                    'category' => $remark->category,
                    'body' => $remark->body,
                    'date' => CarbonImmutable::parse($remark->date)->toDateString(),
                    'teacher' => $remark->teacher?->name,
                ])->all(),
        ];
    }

    /** @return list<array<string, mixed>> What was done with the record, and every change of status, the latest first. */
    private function timeline(Student $student, int $limit): array
    {
        $done = $student->activityLogs()->with('user:id,name')->latest('id')->limit($limit)->get()
            ->map(fn (StudentActivityLog $log): array => [
                'id' => "log-{$log->id}", 'action' => $log->action, 'detail' => $log->metadata['title'] ?? null,
                'from' => null, 'to' => null, 'reason' => null,
                'by' => $log->user?->name, 'at' => $log->created_at?->toIso8601String(),
            ]);
        $statuses = $student->statusHistories()->with('changedBy:id,name')->latest('id')->limit($limit)->get()
            ->map(fn (StudentStatusHistory $change): array => [
                'id' => "status-{$change->id}", 'action' => null, 'detail' => null,
                'from' => $change->previous_status, 'to' => $change->new_status, 'reason' => $change->reason,
                'by' => $change->changedBy?->name, 'at' => $change->created_at?->toIso8601String(),
            ]);

        return array_values($done->toBase()->concat($statuses)->sortByDesc('at')->take($limit)->all());
    }

    /**
     * What the office should look at, the most pressing first.
     *
     * @param  array{owed: int, late: int, late_amount: int}  $fees
     * @return list<array{key: string, tab: string|null, count: int}> Without a tab it is put right on the student's form.
     */
    private function attention(Student $student, array $fees): array
    {
        $here = in_array($student->status, self::HERE, true);
        $missed = $student->status === 'active'
            ? Streaks::open([$student->id], $this->context->today()->toDateString())[$student->id]['days'] ?? 0
            : 0;
        $guardians = collect($this->guardians($student));

        return array_values(array_filter([
            $student->status === 'pending_admission' ? ['key' => 'pending', 'tab' => null, 'count' => 0] : null,
            $missed >= max(1, app(AlertSettings::class)->all()['consecutive_threshold']) ? ['key' => 'absent', 'tab' => 'attendance', 'count' => $missed] : null,
            $fees['late'] > 0 ? ['key' => 'late_fees', 'tab' => 'fees', 'count' => $fees['late']] : null,
            $student->status === 'active' && $student->class_id === null ? ['key' => 'class', 'tab' => 'academic', 'count' => 0] : null,
            $here && $guardians->whereNotNull('phone')->isEmpty() ? ['key' => 'phone', 'tab' => null, 'count' => 0] : null,
            $here && $student->date_of_birth === null ? ['key' => 'birth', 'tab' => null, 'count' => 0] : null,
            $here && $student->photoUrl() === null ? ['key' => 'photo', 'tab' => null, 'count' => 0] : null,
            $here && ! $student->documents()->exists() ? ['key' => 'documents', 'tab' => 'documents', 'count' => 0] : null,
        ]));
    }

    /** @return array{billed: int, paid: int, owed: int, late: int, late_amount: int, next: array{title: string, due: string|null, left: int}|null} */
    private function feeTotals(Student $student): array
    {
        $bills = StudentFeeInvoice::query()->where('student_id', $student->id);
        $all = (clone $bills)->live()->toBase()->selectRaw('coalesce(sum(total), 0) as billed, coalesce(sum(paid_amount), 0) as paid')->first();
        $owing = (clone $bills)->owing()->orderByRaw('case when due_date is null then 1 else 0 end')->orderBy('due_date')->orderBy('id')->get();
        $late = $owing->filter(fn (StudentFeeInvoice $bill): bool => $bill->isOverdue());
        // Late bills are counted already, so the next date is one that is still to come.
        $next = $owing->first(fn (StudentFeeInvoice $bill): bool => $bill->due_date !== null && ! $bill->isOverdue());

        return [
            'billed' => (int) ($all->billed ?? 0),
            'paid' => (int) ($all->paid ?? 0),
            'owed' => (int) $owing->sum(fn (StudentFeeInvoice $bill): int => $bill->balance),
            'late' => $late->count(),
            'late_amount' => (int) $late->sum(fn (StudentFeeInvoice $bill): int => $bill->balance),
            'next' => $next === null ? null : ['title' => $next->title, 'due' => $next->due_date?->toDateString(), 'left' => $next->balance],
        ];
    }

    /** @return Collection<int, StudentExamSummary> Published results, the latest exam first. */
    private function summaries(Student $student): Collection
    {
        return StudentExamSummary::query()->with('exam:id,title,exam_date,is_published,cancelled_at,tenant_id')->where('student_id', $student->id)->get()
            ->filter(fn (StudentExamSummary $summary): bool => $summary->exam !== null && $summary->exam->is_published && $summary->exam->cancelled_at === null)
            ->sortByDesc(fn (StudentExamSummary $summary): string => ($summary->exam?->exam_date?->toDateString() ?? '0000-00-00').sprintf('%012d', $summary->exam_id))
            ->values()->toBase();
    }

    /** @return array<string, mixed> */
    private function summary(StudentExamSummary $summary): array
    {
        return [
            'obtained' => (int) $summary->getAttribute('obtained_marks'),
            'total' => (int) $summary->getAttribute('total_marks'),
            'percentage' => (float) $summary->getAttribute('percentage'),
            'grade' => $summary->getAttribute('grade'),
            'position' => $summary->getAttribute('position') === null ? null : (int) $summary->getAttribute('position'),
            'passed' => (bool) $summary->getAttribute('passed'),
            'incomplete' => ($summary->missing_subjects ?? []) !== [],
        ];
    }

    /** @return array<string, mixed> */
    private function hifzBrief(Student $student): array
    {
        return [
            'hifz' => (bool) $student->hifzEnrollment?->getAttribute('hifz_program'),
            'nazra' => (bool) $student->hifzEnrollment?->getAttribute('nazra_program'),
            'paras' => min(30, (int) $student->getAttribute('completed_para_count')),
            'completed_on' => $student->hifz_completion_date?->toDateString(),
            'dastarbandi_on' => $student->dastarbandi_date?->toDateString(),
        ];
    }

    /** @return list<array<string, mixed>> Every month with records, the oldest first. */
    private function attendanceByMonth(Student $student): array
    {
        return array_values(Attendance::query()->where('student_id', $student->id)->toBase()
            ->selectRaw('substr(date, 1, 7) as period, status, COUNT(*) as total')->groupBy('period', 'status')->orderBy('period')->get()
            ->groupBy('period')
            ->map(fn (Collection $rows, string $period): array => ['period' => $period, ...$this->counts($rows->pluck('total', 'status')->all())])
            ->all());
    }

    /**
     * @param  list<array<string, mixed>>  $months
     * @return array<string, mixed>
     */
    private function sum(array $months): array
    {
        $statuses = ['present', 'absent', 'late', 'half_day', 'leave', 'excused'];

        return [
            'since' => $months[0]['period'] ?? null,
            ...$this->counts(array_combine($statuses, array_map(fn (string $status): int => (int) array_sum(array_column($months, $status)), $statuses))),
        ];
    }

    /**
     * @param  array<string, int|string|null>  $counts
     * @return array<string, int|float|null> The same shape as the figures of the attendance pages.
     */
    private function counts(array $counts): array
    {
        $of = fn (string $status): int => (int) ($counts[$status] ?? 0);
        $marked = (int) array_sum(array_map(intval(...), $counts));

        return [
            'people' => 1, 'expected' => $marked, 'marked' => $marked, 'unmarked' => 0,
            'present' => $of('present'), 'absent' => $of('absent'), 'late' => $of('late'),
            'half_day' => $of('half_day'), 'leave' => $of('leave'), 'excused' => $of('excused'),
            'percentage' => Rate::here($counts),
        ];
    }

    private function tenant(): Tenant
    {
        $tenant = $this->context->current();
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }
}
