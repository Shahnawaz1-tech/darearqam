<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveSyllabusCoverageRequest;
use App\Models\SyllabusTarget;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SyllabusCoverageReminder;
use App\Services\SyllabusCoverageService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SyllabusCoverageController extends Controller
{
    public function teacher(Request $request, SyllabusCoverageService $service, TenantContext $context): Response
    {
        abort_unless($context->current()?->pivot?->role === Tenant::ROLE_STAFF, 403);
        $teacherId = (int) $request->user()->id;
        $targets = $this->targets($request)->get();
        $teachers = $service->assignedTeachersForTargets($targets);

        return Inertia::render('teacher/syllabus', [
            'targets' => $this->serialize($targets, $teachers, $service, $teacherId),
            'operatorMode' => false,
        ]);
    }

    public function operator(Request $request, SyllabusCoverageService $service, TenantContext $context): Response
    {
        abort_unless($context->current()?->pivot?->role === Tenant::ROLE_COMPUTER_OPERATOR, 403);
        $filters = $request->validate([
            'teacher_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ]);
        $targets = $this->targets($request)->get();
        $teachers = $service->assignedTeachersForTargets($targets);
        $options = $teachers->flatten(1)->unique('id')->sortBy('name')->values()->map(fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
        ]);
        $teacherId = isset($filters['teacher_id']) ? (int) $filters['teacher_id'] : null;

        return Inertia::render('teacher/syllabus', [
            'targets' => $this->serialize($targets, $teachers, $service, $teacherId),
            'operatorMode' => true,
            'teacherOptions' => $options,
            'selectedTeacherId' => $teacherId,
        ]);
    }

    public function storeOwn(SaveSyllabusCoverageRequest $request, SyllabusTarget $target, SyllabusCoverageService $service): RedirectResponse
    {
        abort_unless($request->user()->can('viewTarget', $target), 403);
        $service->save($target, (int) $request->user()->id, $request->user(), $request->validated());

        return back()->with('success', __('syllabus.saved'));
    }

    public function storeForTeacher(SaveSyllabusCoverageRequest $request, SyllabusTarget $target, User $teacher, SyllabusCoverageService $service): RedirectResponse
    {
        abort_unless($request->user()->can('submitCoverage', [$target, (int) $teacher->id]), 403);
        $service->save($target, (int) $teacher->id, $request->user(), $request->validated());

        return back()->with('success', __('syllabus.saved'));
    }

    public function reminder(Request $request, SyllabusTarget $target, SyllabusCoverageService $service): RedirectResponse
    {
        abort_unless($request->user()->can('manageTargets', $target), 403);
        $teachers = $service->assignedTeachers($target);
        $submitted = $target->coverages()->pluck('teacher_id');
        $pending = $teachers->whereNotIn('id', $submitted);
        foreach ($pending as $teacher) {
            $teacher->notify(new SyllabusCoverageReminder($target->id, $target->subject->name, $target->term));
        }

        return back()->with('success', __('syllabus.reminders_sent', ['count' => $pending->count()]));
    }

    private function targets(Request $request)
    {
        return SyllabusTarget::query()
            ->with([
                'academicYear:id,name', 'madrasaClass:id,name', 'subject:id,name,unit_type,total_units,teacher_id',
                'coverages',
            ])
            ->whereHas('subject', fn ($query) => $query->where('is_active', true))
            ->whereHas('madrasaClass', fn ($query) => $query->where('is_active', true))
            ->orderByDesc('academic_year_id')->orderBy('term')->orderBy('class_id');
    }

    private function serialize($targets, $teachersByTarget, SyllabusCoverageService $service, ?int $teacherId): array
    {
        $items = [];
        foreach ($targets as $target) {
            $teachers = $teachersByTarget->get($target->id, collect());
            if ($teacherId !== null) {
                $teachers = $teachers->where('id', $teacherId)->values();
            }
            foreach ($teachers as $teacher) {
                $coverage = $target->coverages->firstWhere('teacher_id', $teacher->id);
                $progress = $service->progress($target, $coverage);
                $items[] = [
                    'id' => $target->id,
                    'academic_year' => $target->academicYear?->name,
                    'academic_year_id' => $target->academic_year_id,
                    'term' => $target->term,
                    'class' => $target->madrasaClass?->name,
                    'class_id' => $target->class_id,
                    'subject' => $target->subject?->name,
                    'subject_id' => $target->subject_id,
                    'unit_type' => $target->subject?->unit_type,
                    'total_units' => $target->subject?->total_units,
                    'from_unit' => $target->from_unit,
                    'to_unit' => $target->to_unit,
                    'description' => $target->description,
                    'locked' => $target->locked_at !== null,
                    'teacher_id' => $teacher->id,
                    'teacher_name' => $teacher->name,
                    'coverage' => $coverage === null ? null : [
                        'completed_from' => $coverage->completed_from,
                        'completed_to' => $coverage->completed_to,
                        'status' => $coverage->status,
                        'remarks' => $coverage->remarks,
                        'submitted_at' => $coverage->submitted_at?->toIso8601String(),
                        'source' => $coverage->source,
                    ],
                    'progress' => $progress,
                ];
            }
        }

        return $items;
    }
}
