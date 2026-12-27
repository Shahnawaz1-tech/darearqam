<?php

namespace App\Services\Exams;

use App\Models\Exam;
use App\Models\ExamRecheck;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ExamRecheckNews;
use App\Services\ExamResultService;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A mistake found after the marks are locked. The teacher asks for one mark of
 * one student, the office answers, and an approval opens that mark for a single
 * correction. Nothing else of the exam is opened, and all of it stays on record.
 */
class Rechecks
{
    public function __construct(
        private readonly ExamResultService $results,
        private readonly MarkSheets $sheets,
        private readonly MarksEntry $entry,
        private readonly TenantContext $context,
        private readonly StudentAccess $access,
    ) {}

    /**
     * The requests a person may see: the office those of the exams it may
     * change, a teacher the own ones.
     *
     * @return Builder<ExamRecheck>
     */
    public function visible(User $user): Builder
    {
        $query = ExamRecheck::query();
        if ($user->isMadrasaAdmin()) {
            return $query;
        }
        if (! $user->isBranchAdmin()) {
            return $query->where('exam_rechecks.requested_by', $user->id);
        }
        $branchId = $this->access->authorizedBranchId($user) ?? 0;

        return $query->whereHas('exam.class', fn (Builder $class) => $class->where('classes.branch_id', $branchId))
            ->whereIn('exam_rechecks.student_id', $this->access->scope(Student::withTrashed(), $user)->select('students.id'));
    }

    /** What waits for this person: an answer from the office, or a correction by the teacher. */
    public function waiting(User $user): int
    {
        return $this->visible($user)->where('exam_rechecks.status', $user->isMadrasaAdmin() || $user->isBranchAdmin() ? 'pending' : 'approved')->count();
    }

    public function ask(Exam $exam, int $subjectId, int $studentId, User $user, string $reason): ExamRecheck
    {
        $recheck = DB::transaction(function () use ($exam, $subjectId, $studentId, $user, $reason): ExamRecheck {
            $exam = $this->results->lock($exam);
            $this->results->refuseCancelled($exam);
            $sheet = $this->sheets->open($exam, $user);
            if ($sheet->isOffice() || ! $sheet->writes($subjectId, $studentId) || ! $sheet->mine($subjectId, $studentId)) {
                throw new AuthorizationException(__('You can only ask for a recheck of marks in your own subjects.'));
            }
            if ($sheet->open($subjectId, $studentId)) {
                throw ValidationException::withMessages(['recheck' => __('This mark is still open. You can change it yourself.')]);
            }
            $this->refuseSecond($exam, $subjectId, $studentId);
            $mark = $sheet->mark($subjectId, $studentId);

            return ExamRecheck::query()->create([
                'exam_id' => $exam->id, 'subject_id' => $subjectId, 'student_id' => $studentId, 'reason' => $reason, 'requested_by' => $user->id,
                'original_marks' => $mark === null || $mark['absent'] ? null : $mark['marks'], 'original_absent' => $mark['absent'] ?? false,
            ]);
        });
        $this->tellOffice($recheck, $user);

        return $recheck;
    }

    /**
     * Say yes or no. A yes that has not been used yet can still be taken back.
     */
    public function answer(ExamRecheck $recheck, User $user, bool $approve, ?string $note): void
    {
        $recheck = DB::transaction(function () use ($recheck, $user, $approve, $note): ExamRecheck {
            [$exam, $recheck] = $this->lock($recheck);
            if ($recheck->is_open === null || ($approve && $recheck->status !== 'pending')) {
                throw ValidationException::withMessages(['message' => __('This request has already been answered.')]);
            }
            if ($approve) {
                $this->results->refuseCancelled($exam);
            }
            $recheck->update([
                'status' => $approve ? 'approved' : 'rejected', 'is_open' => $approve ? 1 : null,
                'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note,
            ]);

            return $recheck;
        });
        $this->tellTeacher($recheck);
    }

    /** The one correction an approval allows. The mark is locked again right after it. */
    public function correct(ExamRecheck $recheck, User $user, ?int $marks, bool $absent): void
    {
        DB::transaction(function () use ($recheck, $user, $marks, $absent): void {
            [$exam, $recheck] = $this->lock($recheck);
            $this->results->refuseCancelled($exam);
            if ($recheck->status !== 'approved') {
                throw ValidationException::withMessages(['marks' => __('This mark is locked. The office has not opened it for a correction.')]);
            }
            $sheet = $this->sheets->open($exam, $user);
            if (! $sheet->mine($recheck->subject_id, $recheck->student_id)) {
                throw new AuthorizationException(__('You can only correct marks in your own subjects.'));
            }
            $paper = $this->results->papers($exam)->firstWhere('subject_id', $recheck->subject_id);
            if ($paper === null) {
                throw ValidationException::withMessages(['marks' => __('This subject is not part of the exam.')]);
            }
            $new = $this->entry->value($paper, $marks, $absent);
            if ($new === null) {
                throw ValidationException::withMessages(['marks' => __('Enter the correct mark or mark the student absent.')]);
            }

            $old = $sheet->mark($recheck->subject_id, $recheck->student_id);
            if ($old !== $new) {
                $this->entry->put($exam, $paper, $recheck->student_id, $old, $new, $user, $recheck->reason, 'recheck_corrected');
                if ($exam->is_published) {
                    $this->results->recalculate($exam);
                }
            }
            $recheck->update([
                'status' => 'corrected', 'is_open' => null, 'corrected_marks' => $absent ? null : $new['marks'], 'corrected_absent' => $absent,
                'corrected_by' => $user->id, 'corrected_at' => now(),
            ]);
        });
    }

    /** Taken back by the teacher before anybody answered. */
    public function withdraw(ExamRecheck $recheck): void
    {
        $taken = ExamRecheck::query()->whereKey($recheck->id)->where('status', 'pending')->update(['status' => 'withdrawn', 'is_open' => null]);
        if ($taken === 0) {
            throw ValidationException::withMessages(['message' => __('This request has already been answered.')]);
        }
    }

    /** @return array{Exam, ExamRecheck} The exam first, as everywhere, so two steps never wait for each other. */
    private function lock(ExamRecheck $recheck): array
    {
        $exam = $this->results->lock(Exam::query()->findOrFail($recheck->exam_id));

        return [$exam, ExamRecheck::query()->whereKey($recheck->id)->lockForUpdate()->firstOrFail()];
    }

    private function refuseSecond(Exam $exam, int $subjectId, int $studentId): void
    {
        if (ExamRecheck::query()->where(['exam_id' => $exam->id, 'subject_id' => $subjectId, 'student_id' => $studentId, 'is_open' => 1])->exists()) {
            throw ValidationException::withMessages(['recheck' => __('There is already an open request for this mark.')]);
        }
    }

    /** The owner, the admins and the branch admin of the class. */
    private function tellOffice(ExamRecheck $recheck, User $from): void
    {
        $tenant = $this->context->current();
        if (! $tenant instanceof Tenant) {
            return;
        }
        $branchId = $recheck->exam?->class?->branch_id;
        $office = $tenant->users()->wherePivotIn('role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN])->wherePivotNull('suspended_at')->get();
        if ($branchId !== null) {
            $office = $office->concat($tenant->users()->wherePivot('role', Tenant::ROLE_BRANCH_ADMIN)
                ->wherePivot('branch_id', $branchId)->wherePivotNull('suspended_at')->get());
        }

        $this->tell($office->toBase(), $recheck, $tenant, 'asked', '/admin/rechecks', ['teacher' => $from->name]);
    }

    private function tellTeacher(ExamRecheck $recheck): void
    {
        $tenant = $this->context->current();
        $teacher = $recheck->requester;
        if ($tenant instanceof Tenant && $teacher !== null) {
            $this->tell(collect([$teacher]), $recheck, $tenant, $recheck->status, '/teacher/rechecks', []);
        }
    }

    /**
     * News that cannot be delivered does not undo the step it is about.
     *
     * @param  Collection<int, User>  $people
     * @param  array<string, string>  $words
     */
    private function tell(Collection $people, ExamRecheck $recheck, Tenant $tenant, string $what, string $url, array $words): void
    {
        $words = [
            ...$words,
            'student' => (string) Student::withTrashed()->whereKey($recheck->student_id)->value('name'),
            'subject' => (string) $recheck->subject?->name,
            'exam' => (string) $recheck->exam?->title,
        ];
        foreach ($people as $person) {
            $locale = (string) ($person->getAttribute('locale') ?: $tenant->default_locale ?: config('app.locale'));
            try {
                $person->notify(new ExamRecheckNews($tenant->id, $what, $words, $url, $locale));
            } catch (\Throwable $exception) {
                logger()->warning('Could not send the news of an exam recheck.', [
                    'tenant_id' => $tenant->id, 'recheck_id' => $recheck->id, 'notification_user_id' => $person->id, 'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
