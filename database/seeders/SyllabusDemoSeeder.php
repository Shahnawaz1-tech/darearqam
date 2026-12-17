<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\SyllabusTarget;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SyllabusDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Syllabus demo data must not be seeded in production.');
        }

        $tenant = Tenant::query()->where('name', 'Dar-e-Arqam Demo Madrasa')->first();
        if ($tenant === null) {
            $this->command?->warn('Run MadrasaDemoSeeder first; no demo madrasa was found.');

            return;
        }

        $context = app(TenantContext::class);
        $previousTenant = $context->current();
        $previousTenants = $context->tenants();
        $context->initialize(new Collection([$tenant]), $tenant);

        try {
            $year = AcademicSession::query()->where('code', '2026')->first();
            if ($year === null) {
                $year = AcademicSession::create([
                    'name' => '2026–2027',
                    'code' => '2026',
                    'hijri_label' => '۱۴۴۸–۱۴۴۹ھ',
                    'starts_at' => '2026-08-01',
                    'ends_at' => '2027-07-31',
                    'is_active' => true,
                    'is_current' => true,
                ]);
            }
            DB::table('classes')->where('tenant_id', $tenant->id)
                ->where('session', '2026')->whereNull('academic_session_id')
                ->update(['academic_session_id' => $year->id]);

            $subjects = Subject::query()->with('class')->where('is_active', true)->get();
            foreach ($subjects as $subject) {
                $teacherId = $subject->teacher_id
                    ?: DB::table('teacher_subject')->where('tenant_id', $tenant->id)->where('subject_id', $subject->id)->value('teacher_id')
                    ?: DB::table('teacher_class')->where('tenant_id', $tenant->id)->where('class_id', $subject->class_id)->value('user_id');
                if ($teacherId === null || $subject->class === null) {
                    continue;
                }

                $type = match (true) {
                    str_contains(mb_strtolower($subject->name), 'hadith'), str_contains($subject->name, 'حدیث') => 'hadith',
                    str_contains(mb_strtolower($subject->name), 'fiqh'), str_contains($subject->name, 'فقہ') => 'chapter',
                    default => 'para',
                };
                $subject->update([
                    'unit_type' => $type,
                    'total_units' => $subject->total_units ?: ($type === 'para' ? 30 : null),
                ]);
                SyllabusTarget::query()->firstOrCreate([
                    'academic_year_id' => $year->id,
                    'term' => 'quarterly',
                    'class_id' => $subject->class_id,
                    'subject_id' => $subject->id,
                ], [
                    'from_unit' => '1',
                    'to_unit' => $type === 'para' ? '5' : '10',
                    'description' => $type === 'para' ? 'پارہ ۱ تا ۵' : 'باب ۱ تا ۱۰',
                    'created_by' => $tenant->users()->wherePivotIn('role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN])->value('users.id'),
                ]);
            }
        } finally {
            $context->initialize($previousTenants, $previousTenant);
        }
    }
}
