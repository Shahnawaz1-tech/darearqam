<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentEnrollment;
use App\Models\StudentSection;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class BranchService
{
    /** Tables holding the people or history of a branch. A branch they use is kept. Memberships are the platform's. */
    private const USED_BY = [
        'classes', 'student_sections', 'students', 'student_enrollments', 'hifz_logs',
        'student_fee_invoices', 'student_fee_payments', 'finance_audit_logs', 'fee_structures', 'expenses', 'salary_people', 'salary_slips', 'donations', 'cash_transfers', 'hostels', 'library_books',
    ];

    public function isUsed(Branch $branch): bool
    {
        foreach (self::USED_BY as $table) {
            if (DB::table($table)->where('branch_id', $branch->id)->exists()) {
                return true;
            }
        }

        return $branch->hasMembers();
    }

    /**
     * Move a class, its sections and its students to a branch, or to none, so
     * the branch sees the whole class. Returns how many students moved.
     */
    public function moveClass(MadrasaClass $class, ?Branch $branch, User $actor): int
    {
        $branchId = $branch?->id;

        return DB::transaction(function () use ($class, $branchId, $actor): int {
            $class->forceFill(['branch_id' => $branchId])->save();
            StudentSection::query()->where('class_id', $class->id)->update(['branch_id' => $branchId]);

            // Archived students move too, so a restored one is not left behind.
            $students = Student::withTrashed()->where('class_id', $class->id)->lockForUpdate()->get(['id', 'tenant_id', 'branch_id'])
                ->filter(fn (Student $student): bool => $student->branch_id !== $branchId);

            foreach ($students as $student) {
                StudentActivityLog::create([
                    'student_id' => $student->id,
                    'user_id' => $actor->id,
                    'action' => 'branch_changed',
                    'description' => 'Branch changed with the class',
                    'metadata' => ['from' => $student->branch_id, 'to' => $branchId, 'class_id' => $class->id],
                ]);
            }

            $ids = $students->modelKeys();
            Student::withTrashed()->whereKey($ids)->update(['branch_id' => $branchId]);
            StudentEnrollment::query()->active()->where('class_id', $class->id)->whereIn('student_id', $ids)
                ->update(['branch_id' => $branchId]);

            return count($ids);
        });
    }
}
