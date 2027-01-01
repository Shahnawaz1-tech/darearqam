<?php

namespace App\Services\Admissions;

use App\Enums\AdmissionStatus;
use App\Models\AdmissionApplication;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place where an application changes its status. Each change locks the
 * application, checks that the step is allowed and writes the history.
 */
class AdmissionWorkflow
{
    /** Steps the office takes with a button of their own. The others follow from their work. */
    public const MOVES = [
        AdmissionStatus::UnderReview, AdmissionStatus::DocumentsIncomplete, AdmissionStatus::CorrectionRequested, AdmissionStatus::Rejected,
    ];

    public function __construct(private readonly AdmissionNotifier $notifier, private readonly AdmissionOptions $options) {}

    public function move(AdmissionApplication $application, AdmissionStatus $to, ?string $message, User $by): void
    {
        try {
            DB::transaction(function () use ($application, $to, $message, $by): void {
                $application = $this->lock($application);
                $this->ensureNotAccepted($application);
                $from = $application->stage();
                // Asking again with other words is a new request, not a repeat.
                $again = $from === $to && $to->waitsForFamily() && $message !== $application->family_message;
                if (! $again && ! $from->canBecome($to)) {
                    throw ValidationException::withMessages(['status' => __('This application has already changed. Open it again to see where it stands.')]);
                }
                if ($to === AdmissionStatus::Rejected) {
                    $this->cancelPlanned($application, $by);
                }
                $this->change($application, $to, $by, $to->value, $message, [
                    'family_message' => $message,
                    'reviewed_at' => now(),
                    'decided_at' => $to === AdmissionStatus::Rejected ? now() : null,
                ]);
                match ($to) {
                    AdmissionStatus::Rejected => $this->notifier->send($application, 'rejected'),
                    AdmissionStatus::CorrectionRequested, AdmissionStatus::DocumentsIncomplete => $this->notifier->send($application, 'correction_requested'),
                    default => null,
                };
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['status' => __('Another application for this child is open now. Work with that one.')]);
        }
    }

    /**
     * Where the application stands after a test or interview was planned, held or
     * cancelled. The nearest planned meeting counts first, then what is done. The
     * caller writes the history, together with what happened.
     *
     * @param  AdmissionApplication  $application  Locked.
     */
    public function settle(AdmissionApplication $application, bool $planned = false): void
    {
        $from = $application->stage();
        // The family still owes an answer. Only a new appointment takes over from that.
        if (! $from->isOpen() || ($from->waitsForFamily() && ! $planned)) {
            return;
        }
        $has = fn (string $kind, string $status): bool => $application->{$kind}()->where('status', $status)->exists();
        $scheduled = fn (string $kind) => $application->{$kind}()->where('status', 'scheduled')
            ->orderBy('scheduled_on')
            ->orderByRaw('CASE WHEN scheduled_time IS NULL THEN 1 ELSE 0 END')
            ->orderBy('scheduled_time')->first();
        $next = collect([
            ['kind' => AdmissionStatus::InterviewScheduled, 'meeting' => $scheduled('interviews')],
            ['kind' => AdmissionStatus::AssessmentScheduled, 'meeting' => $scheduled('assessments')],
        ])->filter(fn (array $entry): bool => $entry['meeting'] !== null)
            ->sortBy(fn (array $entry): string => $entry['meeting']->scheduled_on->toDateString().' '.($entry['meeting']->scheduled_time ?? '99:99'))
            ->first();
        $to = match (true) {
            $next !== null => $next['kind'],
            $has('interviews', 'completed') => AdmissionStatus::InterviewCompleted,
            $has('assessments', 'completed') => AdmissionStatus::AssessmentCompleted,
            default => AdmissionStatus::UnderReview,
        };
        if ($from !== $to) {
            $application->update(['status' => $to->value, 'reviewed_at' => now()]);
        }
    }

    /**
     * What still stands between this application and "accept", as the madrasa
     * set it up. Keys, so that the page can say it in the reader's language.
     *
     * @return list<string>
     */
    public function missingForApproval(AdmissionApplication $application, AdmissionDocuments $documents): array
    {
        $steps = $this->options->all()['steps'];
        $missing = [];
        if ($application->assessments()->where('status', 'scheduled')->exists()) {
            $missing[] = 'assessment_open';
        } elseif ($steps['assessment_required'] && ! $application->assessments()->where('status', 'completed')->exists()) {
            $missing[] = 'assessment';
        }
        if ($application->interviews()->where('status', 'scheduled')->exists()) {
            $missing[] = 'interview_open';
        } elseif ($steps['interview_required'] && ! $application->interviews()->where('status', 'completed')->exists()) {
            $missing[] = 'interview';
        }
        if ($steps['documents_required'] && $documents->unverified($application) !== []) {
            $missing[] = 'documents';
        }

        return $missing;
    }

    /** The student record was completed on the admission form: the application is finished too. */
    public function studentEnrolled(Student $student): void
    {
        $by = auth()->user();
        $by = $by instanceof User ? $by : null;

        foreach (AdmissionApplication::query()->where('student_id', $student->id)->where('status', AdmissionStatus::Approved->value)->lockForUpdate()->get() as $application) {
            $this->change($application, AdmissionStatus::Enrolled, $by, 'enrolled', null, ['enrolled_at' => now()]);
            if (! $this->options->on('steps.fee_required')) {
                $this->finish($application, $by);
            }
        }
    }

    /** The last step where the madrasa wants the first fee paid before an admission counts. */
    public function confirm(AdmissionApplication $application, User $by): void
    {
        DB::transaction(function () use ($application, $by): void {
            $application = $this->lock($application);
            if ($application->confirmed_at !== null) {
                return;
            }
            if ($application->stage() !== AdmissionStatus::Enrolled) {
                throw ValidationException::withMessages(['status' => __('Give the student a class first. Then the admission can be confirmed.')]);
            }
            if ($this->options->on('steps.fee_required') && ! $this->feeSettled($application)) {
                throw ValidationException::withMessages(['status' => __('The first fee is not paid yet. Record the payment, then confirm.')]);
            }
            $this->finish($application, $by);
        });
    }

    public function feeSettled(AdmissionApplication $application): bool
    {
        $bills = StudentFeeInvoice::query()->live()->where('student_id', $application->student_id);

        return (clone $bills)->exists() && ! (clone $bills)->owing()->exists();
    }

    /**
     * @param  AdmissionApplication  $application  Locked.
     * @param  array<string, mixed>  $with
     */
    public function change(AdmissionApplication $application, AdmissionStatus $to, ?User $by, string $action, ?string $remarks = null, array $with = []): void
    {
        $previous = $application->status;
        $application->update([...$with, 'status' => $to->value]);
        $this->log($application, $by, $action, $previous, $remarks);
    }

    /** Must run inside a transaction. */
    public function lock(AdmissionApplication $application): AdmissionApplication
    {
        return AdmissionApplication::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
    }

    public function ensureNotAccepted(AdmissionApplication $application): void
    {
        if ($application->stage()->isAccepted()) {
            throw ValidationException::withMessages(['status' => __('This application is already accepted. Change the student’s record instead.')]);
        }
    }

    public function ensureUndecided(AdmissionApplication $application): void
    {
        $this->ensureNotAccepted($application);
        if ($application->stage() === AdmissionStatus::Rejected) {
            throw ValidationException::withMessages(['status' => __('This application was refused. Open it again first.')]);
        }
    }

    /**
     * @param  list<string>|null  $changed
     * @param  array<string, mixed>|null  $details
     */
    public function log(AdmissionApplication $application, ?User $by, string $action, ?string $previous, ?string $remarks = null, ?array $changed = null, ?array $details = null): void
    {
        $application->auditLogs()->create([
            'actor_id' => $by?->id,
            'action' => $action,
            'previous_status' => $previous,
            'new_status' => $application->status,
            'changed_fields' => $changed,
            'remarks' => $remarks,
            'details' => $details,
        ]);
    }

    private function finish(AdmissionApplication $application, ?User $by): void
    {
        $application->update(['confirmed_at' => now(), 'confirmed_by_id' => $by?->id]);
        $this->log($application, $by, 'confirmed', $application->status);
        $this->notifier->send($application, 'confirmed');
    }

    private function cancelPlanned(AdmissionApplication $application, User $by): void
    {
        $application->assessments()->where('status', 'scheduled')->update(['status' => 'cancelled', 'recorded_by_id' => $by->id]);
        $application->interviews()->where('status', 'scheduled')->update(['status' => 'cancelled', 'recorded_by_id' => $by->id]);
    }
}
