<?php

namespace App\Services;

use App\Models\SyllabusCoverage;
use App\Models\SyllabusCoverageLog;
use App\Models\SyllabusTarget;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SyllabusCoverageService
{
    /** @return \Illuminate\Support\Collection<int, User> */
    public function assignedTeachers(SyllabusTarget $target): \Illuminate\Support\Collection
    {
        return $this->assignedTeachersForTargets(collect([$target]))->get($target->id, collect());
    }

    /** @param \Illuminate\Support\Collection<int, SyllabusTarget> $targets
     *  @return \Illuminate\Support\Collection<int, \Illuminate\Database\Eloquent\Collection<int, User>>
     */
    public function assignedTeachersForTargets(\Illuminate\Support\Collection $targets): \Illuminate\Support\Collection
    {
        if ($targets->isEmpty()) {
            return collect();
        }

        $tenantId = (int) $targets->first()->tenant_id;
        $subjectIds = $targets->pluck('subject_id')->unique()->values();
        $classIds = $targets->pluck('class_id')->unique()->values();
        $teacherSubject = DB::table('teacher_subject')->where('tenant_id', $tenantId)
            ->whereIn('subject_id', $subjectIds)->get(['subject_id', 'teacher_id']);
        $teacherClass = DB::table('teacher_class')->where('tenant_id', $tenantId)
            ->whereIn('class_id', $classIds)->get(['class_id', 'user_id']);

        $targetTeacherIds = collect();
        foreach ($targets as $target) {
            $ids = collect([$target->subject?->teacher_id])->filter()
                ->merge($teacherSubject->where('subject_id', $target->subject_id)->pluck('teacher_id'))
                ->merge($teacherClass->where('class_id', $target->class_id)->pluck('user_id'))
                ->unique()->values();
            $targetTeacherIds->put($target->id, $ids);
        }

        $allIds = $targetTeacherIds->flatten()->unique()->values();
        $tenantTeacherIds = PlatformDatabase::table('tenant_user')->where('tenant_id', $tenantId)
            ->where('role', Tenant::ROLE_STAFF)->pluck('user_id');
        $teachers = User::query()->whereIn('id', $allIds->intersect($tenantTeacherIds))
            ->orderBy('name')->get(['id', 'name', 'email'])->keyBy('id');

        return $targetTeacherIds->map(fn ($ids) => $ids->map(fn ($id) => $teachers->get($id))
            ->filter()->sortBy('name')->values());
    }

    /** @param array{completed_from?: ?string, completed_to?: ?string, status: string, remarks?: ?string} $data */
    public function save(SyllabusTarget $target, int $teacherId, User $actor, array $data): SyllabusCoverage
    {
        $tenantId = app(TenantContext::class)->current()?->getKey();
        abort_unless($tenantId !== null && (int) $target->tenant_id === (int) $tenantId, 404);

        if ($target->locked_at !== null && ! $actor->can('manageTargets', $target)) {
            throw ValidationException::withMessages(['status' => __('This term is locked for paper setting.')]);
        }

        return DB::transaction(function () use ($target, $teacherId, $actor, $data, $tenantId): SyllabusCoverage {
            $coverage = SyllabusCoverage::query()->firstOrNew([
                'syllabus_target_id' => $target->id,
                'teacher_id' => $teacherId,
            ]);
            $oldValues = $coverage->exists ? $coverage->only([
                'completed_from', 'completed_to', 'status', 'remarks', 'entered_by', 'source', 'submitted_at',
            ]) : null;
            $coverage->fill([
                'completed_from' => $data['completed_from'] ?? null,
                'completed_to' => $data['completed_to'] ?? null,
                'status' => $data['status'],
                'remarks' => $data['remarks'] ?? null,
                'entered_by' => $actor->id,
                'source' => (int) $actor->id === $teacherId ? 'teacher' : 'operator',
                'submitted_at' => now(),
            ]);
            $coverage->save();

            SyllabusCoverageLog::create([
                'coverage_id' => $coverage->id,
                'changed_by' => $actor->id,
                'old_values' => $oldValues,
                'new_values' => $coverage->only([
                    'completed_from', 'completed_to', 'status', 'remarks', 'entered_by', 'source', 'submitted_at',
                ]),
            ]);

            return $coverage;
        });
    }

    /** @return array{percent: int|null, remaining: float|int|null} */
    public function progress(SyllabusTarget $target, ?SyllabusCoverage $coverage): array
    {
        if ($target->subject?->unit_type === 'custom' || ! is_numeric($target->from_unit) || ! is_numeric($target->to_unit)) {
            return ['percent' => null, 'remaining' => null];
        }

        $start = (float) $target->from_unit;
        $end = (float) $target->to_unit;
        $total = max(0.0, $end - $start + 1);
        $covered = 0.0;

        if ($coverage?->status === 'completed') {
            $covered = $total;
        } elseif ($coverage?->status !== 'not_started'
            && is_numeric($coverage?->completed_from) && is_numeric($coverage?->completed_to)) {
            $covered = max(0.0, min($end, (float) $coverage->completed_to) - max($start, (float) $coverage->completed_from) + 1);
        }

        return [
            'percent' => $total > 0 ? (int) round(min(100, $covered / $total * 100)) : 0,
            'remaining' => max(0, $total - $covered),
        ];
    }
}
