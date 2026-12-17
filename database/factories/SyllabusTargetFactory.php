<?php

namespace Database\Factories;

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\SyllabusTarget;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use LogicException;

/** @extends Factory<SyllabusTarget> */
class SyllabusTargetFactory extends Factory
{
    protected $model = SyllabusTarget::class;

    public function definition(): array
    {
        $tenant = app(TenantContext::class)->current();
        if ($tenant === null) {
            throw new LogicException('Initialize a tenant before creating syllabus targets with a factory.');
        }

        $class = MadrasaClass::query()->firstOrFail();
        $subject = Subject::query()->where('class_id', $class->id)->firstOrFail();
        $yearId = $class->academic_session_id ?: AcademicSession::query()->value('id');
        if ($yearId === null) {
            throw new LogicException('Create an academic session before creating syllabus targets with a factory.');
        }

        return [
            'academic_year_id' => $yearId,
            'term' => 'quarterly',
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'from_unit' => '1',
            'to_unit' => '5',
            'description' => 'پارہ ۱ تا ۵',
            'created_by' => null,
        ];
    }
}
