<?php

namespace App\Http\Controllers;

use App\Http\Requests\Student\LeaveRequestForm;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\ClassDiary;
use App\Models\Exam;
use App\Models\HifzLog;
use App\Models\LeaveRequest;
use App\Models\Notice;
use App\Models\ParentMessage;
use App\Models\PaymentAccount;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\StudentFeeInvoice;
use App\Models\StudentGuardian;
use App\Models\StudentRemark;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TimetableSlot;
use App\Models\WifaqEntry;
use App\Notifications\AttendanceAlertRaised;
use App\Services\Attendance\Days;
use App\Services\Attendance\ParentReports;
use App\Services\Attendance\Rate;
use App\Services\Attendance\SessionClock;
use App\Services\ExamResultService;
use App\Services\LeaveRequestService;
use App\Services\ParentMessageService;
use App\Services\ResultCardPrinter;
use App\Services\StudentProfile;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ParentPortalController extends Controller
{
    /** The tabs of the page of a child. */
    private const VIEWS = ['overview', 'attendance', 'studies', 'timetable', 'results', 'fees', 'notices'];

    public function index(Request $request, TenantContext $context, ParentMessageService $messages): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);

        $students = $this->children($request, $tenant)
            ->with(['class:id,name', 'section:id,name', 'academicSession:id,name', 'guardians' => fn ($query) => $query->where('user_id', $request->user()->id)])
            ->orderBy('name')
            ->get();

        return Inertia::render('parent/dashboard', [
            'children' => $students->map(fn (Student $student): array => [
                ...$this->childSummary($student),
                'unreadMessages' => $messages->unreadForParent($student, $request->user()),
            ])->values(),
            'news' => $this->attendanceNews($request, $tenant)->latest()->limit(10)->get()->map(fn (DatabaseNotification $news): array => [
                'id' => $news->id,
                'title' => $news->data['title'] ?? '',
                'message' => $news->data['message'] ?? '',
                // Only the child of this parent is opened; its page checks that again.
                'child' => $child = $students->contains('id', $news->data['student_id'] ?? null) ? (int) $news->data['student_id'] : null,
                'report' => $child !== null && str_starts_with((string) ($news->data['action_url'] ?? ''), "/parent/children/{$child}/attendance-report?") ? $news->data['action_url'] : null,
                'at' => $news->created_at?->toIso8601String(),
                'isNew' => $news->read_at === null,
            ])->values(),
        ]);
    }

    /** @return Builder<Student> The children this parent is the guardian of, in this madrasa. */
    private function children(Request $request, Tenant $tenant): Builder
    {
        return Student::query()
            ->whereHas('guardians', fn ($query) => $query->where('user_id', $request->user()->id)->where('tenant_id', $tenant->id));
    }

    /** The parent has seen the news about attendance. */
    public function readNews(Request $request, TenantContext $context): RedirectResponse
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $this->attendanceNews($request, $tenant)->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    /** @return Builder<DatabaseNotification> What this madrasa told this parent about attendance. */
    private function attendanceNews(Request $request, Tenant $tenant): Builder
    {
        return DatabaseNotification::on(PlatformDatabase::name())
            ->where('notifiable_type', $request->user()->getMorphClass())->where('notifiable_id', $request->user()->id)
            ->where('type', AttendanceAlertRaised::class)->where('data->tenant_id', $tenant->id);
    }

    public function show(Request $request, Student $student, TenantContext $context, ExamResultService $examResults, ParentMessageService $messages, StudentProfile $profile): Response
    {
        $tenant = $context->current();
        $this->authorizeChild($request, $student, $tenant);
        abort_unless($tenant instanceof Tenant, 403);

        $student->load(['class:id,name,class_teacher_id', 'class.classTeacher:id,name', 'section:id,name,teacher_id', 'section.teacher:id,name', 'academicSession:id,name']);
        $summary = $this->childSummary($student);
        $today = $context->today();
        $view = $request->query('view');

        return Inertia::render('parent/child', [
            'view' => in_array($view, self::VIEWS, true) ? $view : 'overview',
            'child' => [...$summary, 'unreadMessages' => $messages->unreadForParent($student, $request->user())],
            // The other children of this parent, to go from one to the next.
            'children' => $this->children($request, $tenant)->with(['class:id,name', 'section:id,name'])->orderBy('name')->get()
                ->map(fn (Student $child): array => [
                    'id' => (int) $child->id, 'name' => $child->name, 'class' => $child->class?->name, 'section' => $child->section?->name,
                    'photo' => $child->photo ? route('student-files.students.photo', $child) : null,
                ])->values(),
            'admission' => [
                'date' => $student->admission_date?->toDateString(),
                'number' => $student->admission_number,
                'rollNumber' => $student->roll_number,
                'status' => $student->status,
                'branch' => $student->branch_id === null ? null : Branch::query()->whereKey($student->branch_id)->value('name'),
                'previousSchool' => $student->getAttribute('previous_school'),
                'previousClass' => $student->getAttribute('previous_class'),
                'classTeacher' => $student->class?->classTeacher?->name,
                'sectionTeacher' => $student->section?->teacher?->name,
            ],
            'profile' => [
                'fatherName' => $student->father_name,
                'motherName' => $student->mother_name,
                'dateOfBirth' => $student->date_of_birth?->toDateString(),
                'gender' => $student->gender,
                'address' => $student->address,
                'phone' => $student->phone,
            ],
            'attendance' => Attendance::forFamily((int) $student->id),
            'homework' => $this->homework($student, $profile),
            'results' => $this->publishedResults($student, $examResults),
            'howToPay' => PaymentAccount::forOwing((int) $student->id),
            'wifaqResults' => WifaqEntry::publishedFor($student->id),
            'resultCards' => StudentExamSummary::query()
                ->where('student_id', $student->id)
                ->whereHas('exam', fn ($query) => $query->where('is_published', true))
                ->with('exam:id,title')
                ->latest('exam_id')
                ->limit(10)
                ->get()
                ->map(fn (StudentExamSummary $summary): array => [
                    'examId' => $summary->exam_id,
                    'title' => $summary->exam?->title,
                    'percentage' => (float) $summary->percentage,
                    'grade' => $summary->grade,
                    'passed' => $summary->passed,
                    'position' => $summary->position,
                ])->values(),
            'exams' => Exam::comingFor($student, $today->toDateString(), 30),
            'subjects' => Subject::forFamily($student->class_id, $student->section_id),
            'bills' => StudentFeeInvoice::forFamily($student->id, 24),
            'leave' => LeaveRequest::query()->where('student_id', $student->id)->orderByDesc('id')->limit(20)->get()
                ->map(fn (LeaveRequest $leave): array => $leave->forFamily())->values(),
            'remarks' => StudentRemark::query()->with('teacher:id,name')->where('student_id', $student->id)->orderByDesc('date')->orderByDesc('id')->limit(20)->get()
                ->map(fn (StudentRemark $remark): array => [
                    'id' => $remark->id, 'category' => $remark->category, 'body' => $remark->body,
                    'date' => $remark->date->toDateString(), 'teacher' => $remark->teacher?->name,
                ])->values(),
            'diary' => ClassDiary::forFamily($student),
            'timetable' => TimetableSlot::forFamily($student),
            'hifz' => HifzLog::query()->where('student_id', $student->id)->where('status', 'completed')->whereDate('date', '>=', $today->subDays(6)->toDateString())->orderByDesc('date')->orderByDesc('id')->get(['id', 'date', 'type', 'para', 'page_from', 'page_to', 'surah', 'sabaq_para', 'sabaq_revision', 'remarks', 'grade', 'total_lines', 'mistakes', 'prompts']),
            'notices' => Notice::query()->published()
                // A notice for one class is not for the parents of another.
                ->where(fn ($query) => $query->whereIn('audience', ['all', 'students'])
                    ->orWhere(fn ($class) => $class->where('audience', 'class')->where('class_id', $student->class_id)))
                ->orderByDesc('published_at')->limit(20)->get(['id', 'title', 'body', 'type', 'published_at']),
        ]);
    }

    public function askLeave(LeaveRequestForm $request, Student $student, TenantContext $context, LeaveRequestService $leaves): RedirectResponse
    {
        $this->authorizeChild($request, $student, $context->current());
        $leaves->ask($student, $request->user(), $request->validated());

        return back()->with('success', __('Your leave request was sent.'));
    }

    public function withdrawLeave(Request $request, Student $student, LeaveRequest $leave, TenantContext $context, LeaveRequestService $leaves): RedirectResponse
    {
        $this->authorizeChild($request, $student, $context->current());
        abort_unless($leave->student_id === (int) $student->id, 404);
        $leaves->withdraw($leave);

        return back()->with('success', __('Leave request taken back.'));
    }

    public function messages(Request $request, Student $student, TenantContext $context, ParentMessageService $messages): Response
    {
        $this->authorizeChild($request, $student, $context->current());

        return Inertia::render('parent/messages', [
            'child' => ['id' => (int) $student->id, 'name' => $student->name, 'hasClass' => $student->class_id !== null],
            'conversations' => $messages->forParent($student, $request->user())
                ->with(['latestReply', 'sender:id,name'])
                ->withCount(['replies as unread_replies' => fn ($query) => $query->where('direction', ParentMessageService::FROM_MADRASA)->whereNull('read_at')])
                ->orderByDesc('updated_at')->orderByDesc('id')->paginate(20)
                ->through(function (ParentMessage $item): array {
                    $last = $item->latestReply ?? $item;

                    return [
                        'id' => $item->id,
                        'subject' => $item->subject,
                        'last' => str($last->body)->limit(140)->toString(),
                        'at' => $last->created_at?->toIso8601String(),
                        'isNew' => (int) $item->getAttribute('unread_replies') > 0
                            || ($item->direction === ParentMessageService::FROM_MADRASA && $item->read_at === null),
                    ];
                }),
        ]);
    }

    public function sendMessage(Request $request, Student $student, TenantContext $context, ParentMessageService $messages): RedirectResponse
    {
        $this->authorizeChild($request, $student, $context->current());
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:2000'],
        ]);
        $message = $messages->start($student, $request->user(), ParentMessageService::FROM_PARENT, $data);

        return redirect()->route('parent.children.messages.show', [$student, $message])->with('success', __('Message sent.'));
    }

    public function message(Request $request, Student $student, ParentMessage $message, TenantContext $context, ParentMessageService $messages): Response
    {
        $this->authorizeChild($request, $student, $context->current());
        abort_unless($messages->forParent($student, $request->user())->whereKey($message->id)->exists(), 404);

        return Inertia::render('parent/message', [
            'child' => ['id' => (int) $student->id, 'name' => $student->name],
            'conversation' => ['id' => $message->id, 'subject' => $message->subject],
            'messages' => $messages->open($message, $request->user(), ParentMessageService::FROM_PARENT),
        ]);
    }

    public function replyMessage(Request $request, Student $student, ParentMessage $message, TenantContext $context, ParentMessageService $messages): RedirectResponse
    {
        $this->authorizeChild($request, $student, $context->current());
        abort_unless($messages->forParent($student, $request->user())->whereKey($message->id)->exists(), 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $messages->reply($message, $request->user(), ParentMessageService::FROM_PARENT, $data['body']);

        return back()->with('success', __('Message sent.'));
    }

    public function resultCard(Request $request, Student $student, Exam $exam, TenantContext $context, ResultCardPrinter $printer): HttpResponse
    {
        $this->authorizeChild($request, $student, $context->current());

        return $printer->cards($exam, [$student]);
    }

    /** The weekly or monthly report, as the madrasa sends it. */
    public function attendanceReport(Request $request, Student $student, TenantContext $context, ParentReports $reports, SessionClock $clock): HttpResponse
    {
        $this->authorizeChild($request, $student, $context->current());
        $asked = $request->validate(['kind' => ['required', 'in:week,month'], 'from' => ['nullable', 'date_format:Y-m-d']]);
        $student->load(['class:id,name', 'section:id,name']);

        return $reports->print(collect([$student]), $reports->period($asked['kind'], min($asked['from'] ?? $clock->today(), $clock->today())));
    }

    /** A parent may open only a child they are linked to as guardian. */
    private function authorizeChild(Request $request, Student $student, ?Tenant $tenant): void
    {
        abort_unless($tenant instanceof Tenant && (int) $student->tenant_id === (int) $tenant->id, 404);
        abort_unless(StudentGuardian::query()
            ->where('tenant_id', $tenant->id)
            ->where('student_id', $student->id)
            ->where('user_id', $request->user()->id)
            ->exists(), 404);
        Gate::authorize('view', $student);
    }

    /**
     * Subject marks from the latest published exams.
     *
     * @return list<array<string, mixed>>
     */
    private function publishedResults(Student $student, ExamResultService $examResults): array
    {
        $exams = Exam::query()->published()
            ->whereIn('id', Result::query()->where('student_id', $student->id)->select('exam_id'))
            ->orderByDesc('exam_date')->orderByDesc('id')->limit(5)->get();
        $rows = [];

        foreach ($exams as $exam) {
            foreach ($examResults->rows($exam, $student) as $row) {
                if ($row['obtained'] === null && ! $row['absent']) {
                    continue;
                }
                $rows[] = [
                    'id' => $row['result_id'],
                    'exam' => ['id' => $exam->id, 'title' => $exam->title],
                    'subject' => ['name' => $row['subject']],
                    'marks_obtained' => $row['obtained'],
                    'grade' => $row['absent'] ? __('Absent') : $row['grade'],
                ];
            }
        }

        return $rows;
    }

    /**
     * The homework of the class, and how far this child is with it.
     *
     * @return list<array<string, mixed>>
     */
    private function homework(Student $student, StudentProfile $profile): array
    {
        return array_map(function (array $work) use ($student): array {
            $file = $work['has_file'] ? route('parent.children.homework.attachment', [$student, $work['id']], false) : null;
            // The page behind this address is for the office.
            unset($work['url'], $work['has_file']);

            return [...$work, 'file' => $file];
        }, $profile->homework($student));
    }

    /** @return array<string, mixed> */
    private function childSummary(Student $student): array
    {
        $today = CarbonImmutable::parse(app(SessionClock::class)->today());
        $counts = Days::between(Attendance::query(), 'date', $today->subDays(30)->toDateString(), $today->toDateString())->where('student_id', $student->id)
            ->toBase()->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status')->map(fn (mixed $value): int => (int) $value);
        $fees = StudentFeeInvoice::live()->where('student_id', $student->id);

        return [
            'id' => (int) $student->id,
            'name' => $student->name,
            'photo' => $student->photo ? route('student-files.students.photo', $student) : null,
            'admissionNumber' => $student->admission_number,
            'class' => $student->class?->name,
            'section' => $student->section?->name,
            'session' => $student->academicSession?->name,
            'attendance' => [
                'present' => $counts->get('present', 0) + $counts->get('late', 0),
                'sessions' => $counts->sum(),
                'percent' => Rate::here($counts->all()),
            ],
            'fees' => ['total' => (int) (clone $fees)->sum('total'), 'paid' => (int) (clone $fees)->sum('paid_amount')],
        ];
    }
}
