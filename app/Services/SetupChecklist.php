<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;

/** The first steps of a new madrasa, each read from its real records. */
class SetupChecklist
{
    /** @return list<array{key: string, done: bool}>|null Null when finished or hidden. */
    public function for(Tenant $tenant): ?array
    {
        if ($tenant->setup_dismissed_at !== null) {
            return null;
        }

        $steps = [
            ['key' => 'details', 'done' => filled($tenant->contact_phone) && filled($tenant->address)],
            ['key' => 'session', 'done' => AcademicSession::query()->exists()],
            ['key' => 'classes', 'done' => MadrasaClass::query()->exists()],
            ['key' => 'teachers', 'done' => $tenant->users()->wherePivotIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])->exists()],
            ['key' => 'students', 'done' => Student::query()->exists()],
        ];

        return in_array(false, array_column($steps, 'done'), true) ? $steps : null;
    }
}
