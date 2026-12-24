<?php

namespace App\Services\Academics;

use App\Models\AcademicActivity;
use App\Models\AcademicSession;
use App\Models\AdmissionDepartment;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/** Remembers who changed the academic setup, for the dashboard and the detail pages. */
class AcademicLog
{
    /** @param array<string, mixed> $details */
    public function record(string $action, AcademicSession|AdmissionDepartment|MadrasaClass|StudentSection|Subject $record, ?User $by, array $details = []): AcademicActivity
    {
        $type = match (true) {
            $record instanceof AcademicSession => 'session',
            $record instanceof AdmissionDepartment => 'department',
            $record instanceof MadrasaClass => 'class',
            $record instanceof StudentSection => 'section',
            $record instanceof Subject => 'subject',
        };

        Log::info("academic_{$type}.{$action}", [
            'tenant_id' => $record->tenant_id,
            'actor_id' => $by?->id,
            "{$type}_id" => $record->getKey(),
            ...array_intersect_key($details, ['changed' => true]),
        ]);

        return AcademicActivity::create([
            // A branch admin sees only what happened in the branch.
            'branch_id' => match (true) {
                $record instanceof MadrasaClass => $record->branch_id,
                $record instanceof StudentSection => $record->branch_id ?? $record->class?->branch_id,
                $record instanceof Subject => MadrasaClass::query()->whereKey($record->class_id)->value('branch_id'),
                default => null,
            },
            'user_id' => $by?->id,
            'action' => $action,
            'subject_type' => $type,
            'subject_id' => $record->getKey(),
            'title' => mb_substr((string) $record->getAttribute('name'), 0, 150),
            'details' => $details === [] ? null : $details,
        ]);
    }

    /**
     * A step that concerns students, such as a promotion.
     *
     * @param  array<string, mixed>  $details
     */
    public function students(string $action, string $title, ?int $branchId, User $by, array $details): AcademicActivity
    {
        return AcademicActivity::create([
            'branch_id' => $branchId,
            'user_id' => $by->id,
            'action' => $action,
            'subject_type' => 'students',
            'title' => mb_substr($title, 0, 150),
            'details' => $details,
        ]);
    }
}
