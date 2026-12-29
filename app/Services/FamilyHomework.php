<?php

namespace App\Services;

use App\Models\Homework;
use App\Models\Student;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The same homework history and counts for a student and their family. */
class FamilyHomework
{
    private const STATUSES = ['pending', 'overdue', 'submitted', 'late', 'graded'];

    private function query(Student $student): Builder
    {
        return Homework::query()
            ->where(function (Builder $work) use ($student): void {
                $work->whereHas('submissions', fn (Builder $sent) => $sent->where('student_id', $student->id));
                if ($student->class_id !== null) {
                    $work->orWhere(fn (Builder $class) => $class->where('class_id', $student->class_id)
                        ->where(fn (Builder $section) => $section->whereNull('section_id')
                            ->when($student->section_id !== null, fn (Builder $own) => $own->orWhere('section_id', $student->section_id))));
                }
            });
    }

    /** @return array{items: list<array<string, mixed>>, pagination: array<string, mixed>, filters: array{search: string, status: string}, pending: int, overdue: int} */
    public function page(Student $student, Request $request, bool $parent = false, bool $history = true): array
    {
        $base = $this->query($student);
        $pending = fn (Builder $query) => $query->whereDoesntHave('submissions', fn (Builder $sent) => $sent
            ->where('student_id', $student->id)->where('status', '!=', 'pending'));
        $pendingCount = $pending(clone $base)->count();
        $overdueCount = $pending(clone $base)->where('due_at', '<', now())->count();
        $search = $history && is_string($request->query('hw_search')) ? mb_substr(trim($request->query('hw_search')), 0, 150) : '';
        $status = $history && in_array($request->query('hw_status'), self::STATUSES, true) ? $request->query('hw_status') : '';

        if ($search !== '') {
            $base->where(fn (Builder $query) => $query->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhereHas('subject', fn (Builder $subject) => $subject->where('name', 'like', "%{$search}%"))
                ->orWhereHas('course', fn (Builder $course) => $course->where('title', 'like', "%{$search}%")));
        }
        if ($status === 'pending' || $status === 'overdue') {
            $pending($base);
            if ($status === 'overdue') {
                $base->where('due_at', '<', now());
            }
        } elseif ($status !== '') {
            $base->whereHas('submissions', fn (Builder $sent) => $sent->where('student_id', $student->id)->where('status', $status));
        }

        // The overview should surface unfinished work even when newer work was checked.
        if (! $history) {
            $base->withExists(['submissions as has_sent' => fn (Builder $sent) => $sent
                ->where('student_id', $student->id)->where('status', '!=', 'pending')])->orderBy('has_sent');
        }

        $page = $base->with(['subject:id,name', 'course:id,title', 'submissions' => fn ($sent) => $sent->where('student_id', $student->id)])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($history ? 15 : 5, ['*'], 'hw_page', $history ? max(1, (int) $request->query('hw_page', 1)) : 1)
            ->appends(array_filter(['view' => $parent ? 'studies' : null, 'hw_search' => $search, 'hw_status' => $status], fn ($value) => $value !== null && $value !== ''));

        $items = $page->getCollection()->map(function (Homework $work) use ($student, $parent): array {
            $sent = $work->submissions->first();
            $zone = $this->timezone($student);
            $status = $sent?->status ?? 'pending';
            $due = $work->due_at?->setTimezone($zone)->toDateString();
            $overdue = $status === 'pending' && $work->due_at !== null && $work->due_at->isPast();
            $subject = $work->subject?->name ?? $work->course?->title ?? '';
            if ($parent) {
                return ['id' => $work->id, 'title' => $work->title, 'details' => $work->description,
                    'subject' => $subject, 'due' => $due, 'status' => $status, 'overdue' => $overdue,
                    'marks' => $sent?->marks, 'total' => $work->total_marks, 'feedback' => $sent?->feedback,
                    'file' => $work->attachment_path ? route('parent.children.homework.attachment', [$student, $work->id], false) : null];
            }

            return ['id' => $work->id, 'title' => $work->title, 'description' => $work->description ?? '', 'canEdit' => $work->isFor($student),
                'course' => $subject, 'dueAt' => $due, 'overdue' => $overdue, 'totalMarks' => $work->total_marks,
                'status' => $status, 'attachment' => $work->attachment_path ? route('student.homework.attachment', $work->id) : null,
                'submissionText' => $sent?->text, 'submissionFile' => $sent?->file_path ? route('student.homework-submissions.download', $sent->id) : null,
                'feedback' => $sent?->feedback, 'marks' => $sent?->marks];
        })->values()->all();

        return ['items' => $items, 'pagination' => ['page' => $page->currentPage(), 'last' => $page->lastPage(),
            'total' => $page->total(), 'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()],
            'filters' => ['search' => $search, 'status' => $status], 'pending' => $pendingCount, 'overdue' => $overdueCount];
    }

    private function timezone(Student $student): string
    {
        return app(TenantContext::class)->current()?->timezone ?: 'Asia/Karachi';
    }
}
