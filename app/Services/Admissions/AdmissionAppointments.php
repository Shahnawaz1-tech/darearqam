<?php

namespace App\Services\Admissions;

use App\Models\AdmissionApplication;
use App\Models\AdmissionAssessment;
use App\Models\AdmissionAssessmentTemplate;
use App\Models\AdmissionInterview;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tests and interviews of applicants: planning them, and writing down how they went. */
class AdmissionAppointments
{
    /** Roles that can test or interview a child. */
    public const EXAMINERS = [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER];

    public function __construct(
        private readonly AdmissionWorkflow $workflow,
        private readonly AdmissionNotifier $notifier,
        private readonly TenantContext $context,
    ) {}

    /** @return list<array{id: int, name: string}> People who may examine an applicant of this branch. */
    public function examiners(?int $branchId): array
    {
        $madrasa = $this->context->current() ?? abort(403);

        return array_values($madrasa->users()->wherePivotIn('role', self::EXAMINERS)->wherePivotNull('suspended_at')
            ->where('users.is_active', true)
            ->when($branchId !== null, fn ($query) => $query->where(fn ($member) => $member
                ->whereNull('tenant_user.branch_id')->orWhere('tenant_user.branch_id', $branchId)))
            ->get(['users.id', 'users.name'])
            ->map(fn (User $user): array => ['id' => (int) $user->id, 'name' => $user->name])->all());
    }

    /** @param  array{scheduled_on: string, scheduled_time?: string|null, place?: string|null, examiner_id?: int|null}  $data */
    public function planAssessment(AdmissionApplication $application, AdmissionAssessmentTemplate $template, array $data, User $by): AdmissionAssessment
    {
        return DB::transaction(function () use ($application, $template, $data, $by): AdmissionAssessment {
            $application = $this->open($application);
            if ($application->assessments()->where('status', 'scheduled')->where('template_id', $template->id)->exists()) {
                throw ValidationException::withMessages(['template_id' => __('This test is already planned. Change its day instead.')]);
            }
            $examiner = $this->examiner($data['examiner_id'] ?? null, $application);
            $assessment = AdmissionAssessment::create([
                'admission_application_id' => $application->id,
                'template_id' => $template->id,
                'name' => $template->name,
                'category' => $template->category,
                'total_marks' => $template->total_marks,
                'passing_marks' => $template->passing_marks,
                'criteria' => $template->criteria,
                'evaluator_id' => $examiner['id'] ?? null,
                'evaluator_name' => $examiner['name'] ?? null,
                ...$this->when($data),
                'created_by_id' => $by->id,
            ]);
            $this->record($application, $by, 'assessment_planned', planned: true, details: ['name' => $assessment->name, ...$this->said($assessment)]);
            $this->notifier->send($application, 'assessment_scheduled', $this->said($assessment));

            return $assessment;
        });
    }

    /** @param  array{scheduled_on: string, scheduled_time?: string|null, place?: string|null, examiner_id?: int|null}  $data */
    public function planInterview(AdmissionApplication $application, array $data, User $by): AdmissionInterview
    {
        return DB::transaction(function () use ($application, $data, $by): AdmissionInterview {
            $application = $this->open($application);
            if ($application->interviews()->where('status', 'scheduled')->exists()) {
                throw ValidationException::withMessages(['scheduled_on' => __('An interview is already planned. Change its day instead.')]);
            }
            $examiner = $this->examiner($data['examiner_id'] ?? null, $application);
            $interview = AdmissionInterview::create([
                'admission_application_id' => $application->id,
                'interviewer_id' => $examiner['id'] ?? null,
                'interviewer_name' => $examiner['name'] ?? null,
                ...$this->when($data),
                'created_by_id' => $by->id,
            ]);
            $this->record($application, $by, 'interview_planned', planned: true, details: $this->said($interview));
            $this->notifier->send($application, 'interview_scheduled', $this->said($interview));

            return $interview;
        });
    }

    /** @param  array{scheduled_on: string, scheduled_time?: string|null, place?: string|null, examiner_id?: int|null}  $data */
    public function replan(AdmissionAssessment|AdmissionInterview $meeting, array $data, User $by): void
    {
        DB::transaction(function () use ($meeting, $data, $by): void {
            [$application, $meeting] = $this->planned($meeting);
            $before = $this->said($meeting);
            $examiner = $this->examiner($data['examiner_id'] ?? null, $application);
            $isTest = $meeting instanceof AdmissionAssessment;
            $who = $isTest ? 'evaluator' : 'interviewer';
            $meeting->update(["{$who}_id" => $examiner['id'] ?? null, "{$who}_name" => $examiner['name'] ?? null, ...$this->when($data)]);
            $this->record($application, $by, $isTest ? 'assessment_replanned' : 'interview_replanned', details: $this->said($meeting));
            // Only a new day, time or place matters to the family.
            if ($before !== $this->said($meeting)) {
                $this->notifier->send($application, $isTest ? 'assessment_scheduled' : 'interview_scheduled', $this->said($meeting));
            }
        });
    }

    public function cancel(AdmissionAssessment|AdmissionInterview $meeting, User $by, bool $missed = false): void
    {
        DB::transaction(function () use ($meeting, $by, $missed): void {
            [$application, $meeting] = $this->planned($meeting);
            $status = $missed ? 'missed' : 'cancelled';
            $meeting->update(['status' => $status, 'recorded_by_id' => $by->id]);
            $this->record($application, $by, ($meeting instanceof AdmissionAssessment ? 'assessment_' : 'interview_').$status);
        });
    }

    /**
     * With parts, the marks are their sum. Whether the child passed follows from
     * the pass mark, and is never typed in.
     *
     * @param  array{marks?: float|int|string|null, scores?: array<int, float|int|string>|null, remarks?: string|null}  $data
     */
    public function recordAssessment(AdmissionAssessment $assessment, array $data, User $by): void
    {
        DB::transaction(function () use ($assessment, $data, $by): void {
            [$application, $assessment] = $this->planned($assessment, again: true);
            $scores = null;
            $criteria = $assessment->criteria ?? [];
            if ($criteria !== []) {
                $scores = array_map(floatval(...), array_values($data['scores'] ?? []));
                if (count($scores) !== count($criteria)) {
                    throw ValidationException::withMessages(['scores' => __('Write the marks of every part.')]);
                }
                foreach ($criteria as $position => $part) {
                    if ($scores[$position] < 0 || $scores[$position] > $part['marks']) {
                        throw ValidationException::withMessages(["scores.{$position}" => __('Marks go from 0 to :total.', ['total' => $part['marks']])]);
                    }
                }
                $marks = array_sum($scores);
            } else {
                $marks = (float) ($data['marks'] ?? -1);
                if ($marks < 0 || $marks > $assessment->total_marks) {
                    throw ValidationException::withMessages(['marks' => __('Marks go from 0 to :total.', ['total' => $assessment->total_marks])]);
                }
            }
            $passed = $marks >= $assessment->passing_marks;
            $assessment->update([
                'status' => 'completed', 'scores' => $scores, 'marks' => $marks, 'passed' => $passed,
                'remarks' => $data['remarks'] ?? null, 'completed_at' => now(), 'recorded_by_id' => $by->id,
            ]);
            $this->record($application, $by, 'assessment_recorded', details: ['name' => $assessment->name, 'marks' => $marks, 'total' => $assessment->total_marks, 'passed' => $passed]);
        });
    }

    /** @param  array{student_attended: bool, parent_attended: bool, recommendation: string, remarks?: string|null}  $data */
    public function recordInterview(AdmissionInterview $interview, array $data, User $by): void
    {
        DB::transaction(function () use ($interview, $data, $by): void {
            [$application, $interview] = $this->planned($interview, again: true);
            $interview->update([
                'status' => 'completed', 'student_attended' => $data['student_attended'], 'parent_attended' => $data['parent_attended'],
                'recommendation' => $data['recommendation'], 'remarks' => $data['remarks'] ?? null, 'completed_at' => now(), 'recorded_by_id' => $by->id,
            ]);
            $this->record($application, $by, 'interview_recorded', details: ['recommendation' => $data['recommendation']]);
        });
    }

    /** @param  array<string, mixed>|null  $details */
    private function record(AdmissionApplication $application, User $by, string $action, bool $planned = false, ?array $details = null): void
    {
        $previous = $application->status;
        $this->workflow->settle($application, $planned);
        $this->workflow->log($application, $by, $action, $previous, details: $details);
    }

    private function open(AdmissionApplication $application): AdmissionApplication
    {
        $application = $this->workflow->lock($application);
        $this->workflow->ensureUndecided($application);
        if (! $application->stage()->isOpen()) {
            throw ValidationException::withMessages(['status' => __('Send this application first. It is still a draft.')]);
        }

        return $application;
    }

    /**
     * Locks the application first and then reads the meeting again, so that two
     * people cannot enter two results.
     *
     * @template TMeeting of AdmissionAssessment|AdmissionInterview
     *
     * @param  TMeeting  $meeting
     * @param  bool  $again  A result may be corrected until the application is decided.
     * @return array{AdmissionApplication, TMeeting}
     */
    private function planned(AdmissionAssessment|AdmissionInterview $meeting, bool $again = false): array
    {
        $application = $this->open($meeting->application()->firstOrFail());
        /** @var TMeeting $fresh */
        $fresh = $meeting->newQuery()->whereKey($meeting->id)->lockForUpdate()->firstOrFail();
        if ($fresh->status !== 'scheduled' && ! ($again && $fresh->status === 'completed')) {
            throw ValidationException::withMessages(['status' => __('This is already recorded or cancelled. Open the application again.')]);
        }

        return [$application, $fresh];
    }

    /** @return array{id: int, name: string}|null */
    private function examiner(?int $id, AdmissionApplication $application): ?array
    {
        if ($id === null) {
            return null;
        }
        foreach ($this->examiners($application->branch_id) as $person) {
            if ($person['id'] === $id) {
                return $person;
            }
        }

        throw ValidationException::withMessages(['examiner_id' => __('Choose someone who works in this branch.')]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{scheduled_on: string, scheduled_time: string|null, place: string|null}
     */
    private function when(array $data): array
    {
        return ['scheduled_on' => $data['scheduled_on'], 'scheduled_time' => $data['scheduled_time'] ?? null, 'place' => $data['place'] ?? null];
    }

    /** @return array{date: string, time: string|null, place: string|null} */
    private function said(AdmissionAssessment|AdmissionInterview $meeting): array
    {
        return ['date' => $meeting->scheduled_on->toDateString(), 'time' => $meeting->scheduled_time, 'place' => $meeting->place];
    }
}
