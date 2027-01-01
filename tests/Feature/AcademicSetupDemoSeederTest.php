<?php

use App\Models\AcademicSession;
use App\Models\AdmissionDepartment;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Database\Seeders\AcademicSetupDemoSeeder;

test('academic demo setup preserves the current session and is repeatable', function () {
    $tenant = Tenant::create(['name' => 'Demo setup test']);
    app(TenantContext::class)->initialize(Tenant::whereKey($tenant->id)->get(), $tenant);
    foreach (['NAZRA', 'HIFZ', 'TAJWEED', 'DARS_NIZAMI'] as $code) {
        AdmissionDepartment::create(['name' => $code, 'code' => $code]);
    }
    $current = AcademicSession::create([
        'name' => '1447-1448 AH', 'code' => '1447-1448 AH',
        'starts_at' => '2026-03-20', 'ends_at' => '2027-02-07',
        'is_active' => true, 'is_current' => true,
    ]);
    $seeder = app(AcademicSetupDemoSeeder::class);
    expect($seeder->seed($tenant))->toBe([
        'sessions' => 2, 'classes' => 7, 'sections' => 9, 'subjects' => 20,
    ]);
    expect($seeder->seed($tenant))->toBe([
        'sessions' => 0, 'classes' => 0, 'sections' => 0, 'subjects' => 0,
    ]);
    expect($current->fresh()->is_current)->toBeTrue()
        ->and(AcademicSession::current()->count())->toBe(1)
        ->and(MadrasaClass::count())->toBe(7)
        ->and(StudentSection::count())->toBe(9)
        ->and(Subject::count())->toBe(20);
});
