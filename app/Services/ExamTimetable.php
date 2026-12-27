<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\Subject;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

/** When each paper is written and who watches over it, with nobody in two places at once. */
class ExamTimetable
{
    public function __construct(private readonly TenantContext $context) {}

    /** One change at a time per madrasa, so two people cannot save clashing papers together. */
    public function lock(): void
    {
        Tenant::query()->whereKey($this->context->current()?->getKey())->lockForUpdate()->first();
    }

    /**
     * A class writes one paper at a time, and a teacher watches one hall. Papers
     * of subjects or exams for different sections may be written side by side.
     */
    public function refuseClash(Exam $exam, ExamSubject $paper, string $timeField = 'time', string $supervisorField = 'supervisor_id'): void
    {
        if ($paper->date === null || $paper->time === null) {
            return;
        }

        $others = ExamSubject::query()->join('exams', 'exams.id', '=', 'exam_subjects.exam_id')
            ->whereNull('exams.cancelled_at')
            ->whereDate('exam_subjects.date', $paper->date->toDateString())->whereNotNull('exam_subjects.time')
            ->when($paper->exists, fn ($query) => $query->where('exam_subjects.id', '!=', $paper->id))
            ->where(fn ($query) => $query->where('exams.class_id', $exam->class_id)
                ->when($paper->supervisor_id !== null, fn ($same) => $same->orWhere('exam_subjects.supervisor_id', $paper->supervisor_id)))
            ->get(['exam_subjects.*', 'exams.class_id', 'exams.hall as exam_hall'])
            ->filter(fn (ExamSubject $other): bool => $this->overlap($paper, $other));
        $learn = Subject::sectionsByClass([$exam->class_id])[$exam->class_id] ?? [];
        $exams = Exam::query()->with('sections:id,name')->whereIn('id', $others->pluck('exam_id'))->get()->keyBy('id');
        $who = function (?Exam $of, ?int $subjectId) use ($learn): ?array {
            [$chosen, $taught] = [$of?->sectionIds(), $learn[$subjectId] ?? null];

            return $chosen === null || $taught === null ? $chosen ?? $taught : array_intersect($chosen, $taught);
        };
        $own = $who($exam, $paper->subject_id);

        foreach ($others as $other) {
            $time = ['subject' => $other->subject, 'time' => substr((string) $other->time, 0, 5)];
            $theirs = $who($exams->get($other->exam_id), $other->subject_id);
            $apart = $own !== null && $theirs !== null && array_intersect($own, $theirs) === [];
            if ((int) $other->getAttribute('class_id') === $exam->class_id && ! $apart) {
                throw ValidationException::withMessages([$timeField => __('This class writes the paper of :subject at :time on that day.', $time)]);
            }
            // One person may watch several classes in the same hall.
            $hall = $paper->hall ?: $exam->hall;
            $sameHall = filled($hall) && $hall === ($other->hall ?: $other->getAttribute('exam_hall'));
            if ($paper->supervisor_id !== null && $other->supervisor_id === $paper->supervisor_id && ! $sameHall) {
                throw ValidationException::withMessages([$supervisorField => __('This teacher watches the paper of :subject at :time on that day.', $time)]);
            }
        }
    }

    /** An exam begins with its first paper. */
    public function moveStart(Exam $exam): void
    {
        $first = ExamSubject::query()->where('exam_id', $exam->id)->whereNotNull('date')->orderBy('date')->first()?->date;
        if ($first !== null) {
            $exam->update(['exam_date' => $first->toDateString()]);
        }
    }

    /** A paper whose end is not known only takes its first minute. */
    private function overlap(ExamSubject $one, ExamSubject $two): bool
    {
        $start = fn (ExamSubject $paper): string => substr((string) $paper->time, 0, 5);
        $end = fn (ExamSubject $paper): string => $paper->ends_at === null ? $start($paper).':01' : substr($paper->ends_at, 0, 5);

        return $start($one) < $end($two) && $start($two) < $end($one);
    }
}
