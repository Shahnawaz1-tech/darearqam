<?php

namespace App\Services\Academics;

use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The sections and subjects that are written on the form of their class. The
 * caller saves them in one transaction with the class, and brings the rights
 * of the teachers up to date afterwards.
 */
class ClassParts
{
    /** What a new subject begins with, here and on its own form. */
    public const TOTAL_MARKS = 100;

    public const PASSING_MARKS = 40;

    public function __construct(private readonly AcademicLog $log) {}

    /** The place of the last section: new ones stand after it, in the order in which they are written. */
    public function lastOf(MadrasaClass $class): int
    {
        return (int) $class->sections()->max('sort_order');
    }

    /** @param array<int, array<string, mixed>> $rows Checked by SaveClassRequest. */
    public function addSections(MadrasaClass $class, array $rows, User $by): void
    {
        $order = $this->lastOf($class);
        foreach ($rows as $row) {
            $section = StudentSection::create([
                'class_id' => $class->id,
                'branch_id' => $class->branch_id,
                'name' => $row['name'],
                'room_number' => $row['room_number'] ?? null,
                'capacity' => $row['capacity'] ?? null,
                'teacher_id' => $row['teacher_id'] ?? null,
                'sort_order' => ++$order,
                'is_active' => true,
            ]);
            $this->log->record('created', $section, $by);
        }
    }

    /** @param array<int, array<string, mixed>> $rows Checked by SaveClassRequest. */
    public function addSubjects(MadrasaClass $class, array $rows, User $by): void
    {
        foreach ($rows as $row) {
            $subject = Subject::create([
                'class_id' => $class->id,
                'name' => $row['name'],
                'teacher_id' => $row['teacher_id'] ?? null,
                'weekly_periods' => $row['weekly_periods'] ?? null,
                'total_marks' => self::TOTAL_MARKS,
                'passing_marks' => self::PASSING_MARKS,
                'sort_order' => 0,
                'is_active' => true,
            ]);
            $times = ['created_at' => now(), 'updated_at' => now()];
            DB::table('class_subject')->insertOrIgnore(['tenant_id' => $class->tenant_id, 'class_id' => $class->id, 'subject_id' => $subject->id, ...$times]);
            if ($subject->teacher_id !== null) {
                DB::table('teacher_subject')->insertOrIgnore(['tenant_id' => $class->tenant_id, 'teacher_id' => $subject->teacher_id, 'subject_id' => $subject->id, ...$times]);
            }
            $this->log->record('created', $subject, $by);
        }
    }
}
