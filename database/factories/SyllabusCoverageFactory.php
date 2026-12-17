<?php

namespace Database\Factories;

use App\Models\SyllabusCoverage;
use App\Models\SyllabusTarget;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use LogicException;

/** @extends Factory<SyllabusCoverage> */
class SyllabusCoverageFactory extends Factory
{
    protected $model = SyllabusCoverage::class;

    public function definition(): array
    {
        $tenant = app(TenantContext::class)->current();
        if ($tenant === null) {
            throw new LogicException('Initialize a tenant before creating syllabus coverage with a factory.');
        }

        $target = SyllabusTarget::query()->firstOrFail();
        $teacherId = $target->subject?->teacher_id
            ?: DB::table('teacher_subject')->where('tenant_id', $tenant->id)->where('subject_id', $target->subject_id)->value('teacher_id')
            ?: DB::table('teacher_class')->where('tenant_id', $tenant->id)->where('class_id', $target->class_id)->value('user_id');
        if ($teacherId === null || ! $tenant->users()->whereKey($teacherId)->wherePivot('role', Tenant::ROLE_STAFF)->exists()) {
            throw new LogicException('Assign a teacher to the target before creating syllabus coverage with a factory.');
        }
        $teacher = User::query()->findOrFail($teacherId);

        return [
            'syllabus_target_id' => $target->id,
            'teacher_id' => $teacher->id,
            'completed_from' => '1',
            'completed_to' => '3',
            'status' => 'partial',
            'remarks' => 'پارہ ۴ اور ۵ باقی ہیں',
            'entered_by' => $teacher->id,
            'source' => 'teacher',
            'submitted_at' => now(),
        ];
    }
}
