<?php

namespace App\Services\Admissions;

use App\Enums\AdmissionStatus;
use App\Jobs\DeliverAdmissionMessage;
use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationAuditLog;
use App\Models\AdmissionAssessment;
use App\Models\AdmissionAssessmentTemplate;
use App\Models\AdmissionDocument;
use App\Models\AdmissionInterview;
use App\Models\AdmissionMessage;
use App\Models\Student;
use App\Models\StudentFeeConcession;
use App\Models\StudentFeeInvoice;
use App\Models\User;
use App\Services\Finance\ChallanMaker;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;

/** One application, put together for the office's page. */
class AdmissionPresenter
{
    public function __construct(
        private readonly AdmissionForm $form,
        private readonly AdmissionOptions $options,
        private readonly AdmissionDocuments $documents,
        private readonly AdmissionWorkflow $workflow,
        private readonly AdmissionAppointments $appointments,
        private readonly AdmissionConversion $conversion,
        private readonly AdmissionNotifier $notifier,
        private readonly ChallanMaker $challans,
        private readonly StudentAccess $access,
        private readonly TenantContext $context,
    ) {}

    /** @return array<string, mixed> */
    public static function row(AdmissionApplication $application): array
    {
        return [
            'id' => $application->id,
            'number' => $application->admission_number,
            'student' => $application->student_name,
            'father' => $application->father_name,
            'phone' => $application->father_mobile,
            'department' => $application->department?->localName(),
            'branch' => $application->branch?->name,
            'status' => $application->status,
            'channel' => $application->channel,
            'sent_at' => ($application->submitted_at ?? $application->created_at)?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function page(AdmissionApplication $application, User $user): array
    {
        $application->loadMissing(['department', 'branch', 'academicSession', 'inquiry']);
        $stage = $application->stage();
        $student = $application->student_id === null ? null : Student::query()->withTrashed()->find($application->student_id);
        $open = $stage->isOpen();

        return [
            'application' => [
                ...self::row($application),
                'source' => $application->getAttribute('source'),
                'session' => $application->academicSession?->name,
                'message' => $application->family_message,
                'confirmed_at' => $application->confirmed_at?->toIso8601String(),
                'inquiry' => $application->inquiry?->getAttribute('name'),
                'sections' => $this->form->read($application),
                'documents' => array_map(fn (array $row): array => $this->paper($row), $this->documents->overview($application)),
                'assessments' => $application->assessments()->with(['application', 'template'])->orderBy('scheduled_on')->orderBy('id')->get()
                    ->map(fn (AdmissionAssessment $test): array => self::assessment($test))->values(),
                'interviews' => $application->interviews()->orderBy('scheduled_on')->orderBy('id')->get()
                    ->map(fn (AdmissionInterview $interview): array => self::interview($interview))->values(),
                'messages' => $this->messages($application),
                'history' => $this->history($application),
                'record' => $student === null ? null : ['id' => $student->id, 'waiting' => $student->status === 'pending_admission', 'archived' => $student->trashed()],
            ],
            // Only what the server would accept now, so that no button leads to a refusal.
            'steps' => [
                'moves' => array_values(array_map(fn (AdmissionStatus $to): string => $to->value, array_filter(
                    AdmissionWorkflow::MOVES,
                    fn (AdmissionStatus $to): bool => $stage->canBecome($to) || ($stage === $to && $to->waitsForFamily()),
                ))),
                'accept' => $open,
                'missing' => $open ? $this->workflow->missingForApproval($application, $this->documents) : [],
                'plan' => $open,
                'correct' => $open || $stage === AdmissionStatus::Draft,
                'confirm' => $stage === AdmissionStatus::Enrolled && $application->confirmed_at === null,
            ],
            'whatsapp' => $this->notifier->byHand($application),
            'lookalikes' => $open ? $this->lookalikes($application, $user) : [],
            'planning' => $open ? $this->planning($application) : null,
            'fee' => $student === null || $student->trashed() || $student->status !== 'active' ? null : $this->fee($student, $user),
        ];
    }

    /** @return array<string, mixed> */
    public static function assessment(AdmissionAssessment $test): array
    {
        return [
            ...self::meeting($test, $test->evaluator_id, $test->evaluator_name),
            'name' => $test->name,
            'category' => $test->category,
            // What the madrasa tells its examiners about this test.
            'instructions' => $test->template?->instructions,
            'total' => $test->total_marks,
            'passing' => $test->passing_marks,
            'criteria' => $test->criteria ?? [],
            'scores' => $test->scores,
            'marks' => $test->marks === null ? null : (float) $test->marks,
            'passed' => $test->passed,
        ];
    }

    /** @return array<string, mixed> */
    public static function interview(AdmissionInterview $interview): array
    {
        return [
            ...self::meeting($interview, $interview->interviewer_id, $interview->interviewer_name),
            'student_attended' => $interview->student_attended,
            'parent_attended' => $interview->parent_attended,
            'recommendation' => $interview->recommendation,
        ];
    }

    /** @return array<string, mixed> */
    private static function meeting(AdmissionAssessment|AdmissionInterview $meeting, ?int $examiner, ?string $name): array
    {
        return [
            'id' => $meeting->id,
            'date' => $meeting->scheduled_on->toDateString(),
            'time' => $meeting->scheduled_time,
            'place' => $meeting->place,
            'examiner_id' => $examiner,
            'examiner' => $name,
            'status' => $meeting->status,
            'remarks' => $meeting->remarks,
        ];
    }

    /**
     * @param  array{key: string, type_id: int|null, field_key: string|null, name: string, required: bool, status: string, current: AdmissionDocument|null, older: list<AdmissionDocument>}  $row
     * @return array<string, mixed>
     */
    private function paper(array $row): array
    {
        $file = fn (AdmissionDocument $document): array => [
            'id' => $document->id,
            'file' => $document->original_filename,
            'size_kb' => (int) ceil($document->size_bytes / 1024),
            'status' => $document->status,
            'remarks' => $document->remarks,
            'checked_by' => $document->checkedBy?->name,
            'checked_at' => $document->checked_at?->toIso8601String(),
            'sent_at' => $document->created_at?->toIso8601String(),
        ];

        return [
            'key' => $row['key'], 'type_id' => $row['type_id'], 'field_key' => $row['field_key'], 'name' => $row['name'],
            'required' => $row['required'], 'status' => $row['status'],
            'current' => $row['current'] === null ? null : $file($row['current']),
            'older' => array_map($file, $row['older']),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function messages(AdmissionApplication $application): array
    {
        return array_values($application->messages()->latest('id')->limit(40)->get()->map(fn (AdmissionMessage $message): array => [
            'id' => $message->id, 'event' => $message->event, 'channel' => $message->channel, 'to' => $message->recipient,
            'body' => $message->body, 'status' => $message->status, 'error' => $message->error,
            'at' => ($message->sent_at ?? $message->created_at)?->toIso8601String(),
            'can_retry' => in_array($message->status, ['failed', 'skipped'], true) && $message->recipient !== null && DeliverAdmissionMessage::ready($message->channel),
        ])->all());
    }

    /** @return list<array<string, mixed>> Newest first. */
    private function history(AdmissionApplication $application): array
    {
        $logs = $application->auditLogs()->latest('id')->get();
        $actors = User::query()->whereKey($logs->pluck('actor_id')->filter()->unique())->pluck('name', 'id');

        return array_values($logs->map(fn (AdmissionApplicationAuditLog $log): array => [
            'id' => $log->id,
            'action' => $log->action,
            'by' => $actors[$log->actor_id] ?? null,
            'from' => $log->previous_status,
            'to' => $log->new_status,
            'changed' => $log->changed_fields ?? [],
            'details' => $log->details,
            'remarks' => $log->remarks,
            'at' => $log->created_at?->toIso8601String(),
        ])->all());
    }

    /** @return list<array{id: int, name: string, father: string|null, number: string|null, class: string|null, status: string, same_b_form: bool, can_return: bool}> */
    private function lookalikes(AdmissionApplication $application, User $user): array
    {
        $students = [];
        foreach ($this->conversion->lookalikes($application) as $student) {
            $sameForm = filled($application->getAttribute('b_form')) && $student->getAttribute('b_form') === $application->getAttribute('b_form');
            // Another branch's student is not described here, only that there is one.
            $visible = $this->access->canView($user, $student);
            $students[] = [
                'id' => $visible ? $student->id : 0,
                'name' => $student->name,
                'father' => $student->getAttribute('father_name'),
                'number' => $visible ? $student->admission_number : null,
                'class' => $visible ? $student->class?->name : null,
                'status' => $student->status,
                'same_b_form' => $sameForm,
                'can_return' => $visible && ! in_array($student->status, ['active', 'suspended', 'pending_admission'], true),
            ];
        }

        return $students;
    }

    /** @return array<string, mixed> What the planning forms offer. */
    private function planning(AdmissionApplication $application): array
    {
        $settings = $this->options->all();

        return [
            'templates' => AdmissionAssessmentTemplate::query()->where('is_active', true)
                ->where(fn ($query) => $query->whereNull('department_id')->orWhere('department_id', $application->department_id))
                ->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (AdmissionAssessmentTemplate $template): array => [
                    'id' => $template->id, 'name' => $template->localName(), 'total' => $template->total_marks, 'passing' => $template->passing_marks,
                ])->values(),
            'examiners' => $this->appointments->examiners($application->branch_id),
            'today' => $this->context->today()->toDateString(),
            'assessment_place' => $settings['assessment']['place'],
            'interview_place' => $settings['interview']['place'],
        ];
    }

    /** @return array<string, mixed>|null The first fee, once the child has a class. */
    private function fee(Student $student, User $user): ?array
    {
        if (Gate::forUser($user)->denies('manageFees', $student)) {
            return null;
        }
        $month = $this->context->today()->format('Y-m');
        $concession = StudentFeeConcession::query()->standing()->where('student_id', $student->id)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $this->context->today()->toDateString()))
            ->latest('id')->first();
        $bills = StudentFeeInvoice::forFamily($student->id, 6);

        return [
            'student_id' => $student->id,
            'month' => $month,
            'plan' => $this->challans->summary($month, $this->challans->students($user, null, null)->whereKey($student->id)),
            'bills' => $bills,
            'settled' => $bills !== [] && array_sum(array_column($bills, 'balance')) === 0,
            'required' => $this->options->on('steps.fee_required'),
            'due_day' => $this->context->current()?->financeSetting('due_day'),
            'can_approve' => Gate::forUser($user)->allows('approveFees', $student),
            'concession' => $concession === null ? null : [
                'kind' => $concession->kind, 'value' => $concession->value, 'applies_to' => $concession->applies_to, 'reason' => $concession->reason,
            ],
        ];
    }
}
