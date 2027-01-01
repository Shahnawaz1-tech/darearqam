<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\AdmissionDepartment;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AcademicSetupDemoSeeder
{
    /** @return array<string, int> */
    public function seed(Tenant $tenant): array
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Academic demo data must not be seeded in production.');
        }

        app(TenantContext::class)->initialize(Tenant::whereKey($tenant->id)->get(), $tenant);

        return DB::connection((new AcademicSession)->getConnectionName())->transaction(function () use ($tenant): array {
            $current = AcademicSession::query()->current()->first();
            if ($current === null) {
                throw new RuntimeException('A current academic session is required.');
            }

            $sessionCounts = 0;
            $hijri = preg_match('/^(\\d{4})[-–](\\d{4}) AH$/', $current->name, $years) === 1;
            if ($hijri && $current->starts_at !== null) {
                $previousName = ((int) $years[1] - 1).'-'.((int) $years[2] - 1).' AH';
                $previous = AcademicSession::firstOrCreate(
                    ['code' => $previousName],
                    [
                        'name' => $previousName, 'hijri_label' => $previousName,
                        'starts_at' => $current->starts_at->copy()->subYear(),
                        'ends_at' => $current->starts_at->copy()->subDay(),
                        'is_active' => false, 'is_current' => false,
                        'description' => 'Archived demo academic session.',
                    ],
                );
                if ($previous->wasRecentlyCreated) {
                    $previous->forceFill(['closed_at' => $previous->ends_at, 'archived_at' => $previous->ends_at])->save();
                    $sessionCounts++;
                }
            }

            $next = $current->ends_at?->copy()->addDay();
            if ($next !== null) {
                $label = $hijri
                    ? ((int) $years[1] + 1).'-'.((int) $years[2] + 1).' AH'
                    : $next->format('Y').'-'.($next->year + 1);
                // Use the existing session's end date to keep the next period contiguous.
                AcademicSession::firstOrCreate(
                    ['code' => $label],
                    [
                        'name' => $label, 'hijri_label' => $hijri ? $label : null,
                        'starts_at' => $next,
                        'ends_at' => $next->copy()->addYear()->subDay(),
                        'is_active' => true,
                        'is_current' => false,
                        'description' => 'Planned demo academic session.',
                    ],
                )->wasRecentlyCreated && $sessionCounts++;
            }

            $catalog = [
                ['NAZRA', 'Nazra I', 'NZ1', 'nazra', ['A', 'B'], [['Qaida', 10], ['Nazra Quran', 12], ['Tajweed Basics', 5]]],
                ['NAZRA', 'Nazra II', 'NZ2', 'nazra', ['A'], [['Nazra Quran', 12], ['Tajweed Basics', 5]]],
                ['HIFZ', 'Hifz I', 'HF1', 'hifz', ['A', 'B'], [['Sabaq', 12], ['Sabqi', 8], ['Manzil', 6]]],
                ['HIFZ', 'Hifz II', 'HF2', 'hifz', ['A'], [['Sabaq', 12], ['Manzil', 8], ['Tajweed', 5]]],
                ['TAJWEED', 'Tajweed I', 'TJ1', 'tajweed', ['A'], [['Makharij', 5], ['Sifat', 5], ['Practical Tajweed', 8]]],
                ['DARS_NIZAMI', 'Sanvia Aama I', 'SA1', 'dars_e_nizami', ['A'], [['Arabic Grammar', 5], ['Sarf', 5], ['Fiqh', 4]]],
                ['DARS_NIZAMI', 'Sanvia Aama II', 'SA2', 'dars_e_nizami', ['A'], [['Tafseer', 5], ['Hadith', 5], ['Fiqh', 4]]],
            ];

            $counts = ['sessions' => $sessionCounts, 'classes' => 0, 'sections' => 0, 'subjects' => 0];
            $room = 10;
            foreach ($catalog as $order => [$departmentCode, $name, $code, $type, $sections, $subjects]) {
                $department = AdmissionDepartment::query()->where('code', $departmentCode)->firstOrFail();
                $class = MadrasaClass::firstOrCreate(
                    ['academic_session_id' => $current->id, 'name' => $name],
                    [
                        'code' => $code, 'type' => $type, 'session' => substr($current->name, 0, 20),
                        'department_id' => $department->id, 'capacity' => count($sections) * 30,
                        'sort_order' => $order + 1, 'is_active' => true, 'is_demo' => true,
                    ],
                );
                $counts['classes'] += (int) $class->wasRecentlyCreated;
                if (! $class->is_demo) {
                    continue;
                }
                DB::table('class_academic_session')->insertOrIgnore([
                    'tenant_id' => $tenant->id, 'class_id' => $class->id,
                    'academic_session_id' => $current->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach ($sections as $position => $sectionName) {
                    $section = StudentSection::firstOrCreate(
                        ['class_id' => $class->id, 'name' => $sectionName],
                        ['room_number' => 'Room '.sprintf('%02d', $room++), 'capacity' => 30,
                            'sort_order' => $position + 1, 'is_active' => true],
                    );
                    $counts['sections'] += (int) $section->wasRecentlyCreated;
                }
                foreach ($subjects as $position => [$subjectName, $periods]) {
                    $subject = Subject::firstOrCreate(
                        ['class_id' => $class->id, 'name' => $subjectName],
                        ['category' => $department->name, 'weekly_periods' => $periods,
                            'total_marks' => 100, 'passing_marks' => 40, 'is_compulsory' => true,
                            'sort_order' => $position + 1, 'is_active' => true, 'is_demo' => true],
                    );
                    $counts['subjects'] += (int) $subject->wasRecentlyCreated;
                    DB::table('class_subject')->insertOrIgnore([
                        'tenant_id' => $tenant->id, 'class_id' => $class->id,
                        'subject_id' => $subject->id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            return $counts;
        });
    }
}
