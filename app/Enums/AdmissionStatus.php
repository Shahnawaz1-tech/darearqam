<?php

namespace App\Enums;

/** Where an application stands, and where it may go from there. */
enum AdmissionStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case UnderReview = 'under_review';
    case DocumentsIncomplete = 'documents_incomplete';
    case CorrectionRequested = 'correction_requested';
    case AssessmentScheduled = 'assessment_scheduled';
    case AssessmentCompleted = 'assessment_completed';
    case InterviewScheduled = 'interview_scheduled';
    case InterviewCompleted = 'interview_completed';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Enrolled = 'enrolled';

    /** Sent to the madrasa and still waiting for its decision. */
    public function isOpen(): bool
    {
        return ! in_array($this, [self::Draft, self::Approved, self::Rejected, self::Enrolled], true);
    }

    /** The next step belongs to the family. */
    public function waitsForFamily(): bool
    {
        return in_array($this, [self::DocumentsIncomplete, self::CorrectionRequested], true);
    }

    /** Accepted: from here on the student's record is changed, not the application. */
    public function isAccepted(): bool
    {
        return in_array($this, [self::Approved, self::Enrolled], true);
    }

    public function canBecome(self $next): bool
    {
        return in_array($next, $this->next(), true);
    }

    /** @return list<self> */
    public function next(): array
    {
        $decide = [self::Approved, self::Rejected];
        $ask = [self::DocumentsIncomplete, self::CorrectionRequested];
        $plan = [self::AssessmentScheduled, self::InterviewScheduled];

        return match ($this) {
            self::Draft => [self::Pending],
            self::Pending => [self::UnderReview, ...$ask, ...$plan, ...$decide],
            self::UnderReview => [...$ask, ...$plan, self::AssessmentCompleted, self::InterviewCompleted, ...$decide],
            self::DocumentsIncomplete => [self::UnderReview, self::CorrectionRequested, ...$plan, ...$decide],
            self::CorrectionRequested => [self::UnderReview, self::DocumentsIncomplete, ...$plan, ...$decide],
            // Something is still planned: enter its result or cancel it before accepting.
            self::AssessmentScheduled => [self::UnderReview, ...$ask, self::InterviewScheduled, self::AssessmentCompleted, self::InterviewCompleted, self::Rejected],
            self::InterviewScheduled => [self::UnderReview, ...$ask, self::AssessmentScheduled, self::AssessmentCompleted, self::InterviewCompleted, self::Rejected],
            self::AssessmentCompleted => [self::UnderReview, ...$ask, ...$plan, self::InterviewCompleted, ...$decide],
            self::InterviewCompleted => [self::UnderReview, ...$ask, ...$plan, self::AssessmentCompleted, ...$decide],
            self::Approved => [self::Enrolled],
            self::Rejected => [self::UnderReview],
            self::Enrolled => [],
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return list<string> */
    public static function open(): array
    {
        return array_values(array_map(fn (self $status): string => $status->value, array_filter(self::cases(), fn (self $status): bool => $status->isOpen())));
    }
}
