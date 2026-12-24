<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentEnrollment;
use App\Models\StudentSection;
use App\Models\StudentStatusHistory;
use App\Services\StudentPlacementCapacity;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentEnrollmentController extends Controller
{
    public function promote(Request $request, Student $student): RedirectResponse
    {
        return $this->transition($request, $student, 'promote');
    }

    public function transfer(Request $request, Student $student): RedirectResponse
    {
        return $this->transition($request, $student, 'transfer');
    }

    public function reAdmit(Request $request, Student $student): RedirectResponse
    {
        return $this->transition($request, $student, 're-admit');
    }

    public function bulkPromote(Request $request): RedirectResponse
    {
        $tenantId = app(TenantContext::class)->current()?->id;
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'distinct', Rule::exists('students', 'id')->where('tenant_id', $tenantId)],
            ...$this->placementRules($tenantId),
        ]);
        $session = AcademicSession::query()->active()->findOrFail($validated['academic_session_id']);
        $sectionId = isset($validated['section_id']) ? (int) $validated['section_id'] : null;
        $studentIds = array_map('intval', $validated['student_ids']);
        $this->ensureCapacityOverrideAllowed($request, $validated);
        $promoted = 0;
        $skipped = 0;

        DB::transaction(function () use ($validated, $request, $session, $sectionId, $studentIds, &$promoted, &$skipped): void {
            $students = Student::query()
                ->whereKey($studentIds)
                ->where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($students->count() !== count($studentIds)) {
                throw ValidationException::withMessages([
                    'student_ids' => __('Only active students in your madrasa can be promoted.'),
                ]);
            }

            foreach ($students as $student) {
                Gate::authorize('manageAcademic', $student);
                $this->authorizePlacement($student, (int) $validated['class_id'], $sectionId, $session);

                $alreadyEnrolled = StudentEnrollment::query()
                    ->where('student_id', $student->id)
                    ->where(function ($query) use ($session): void {
                        $query->where('academic_session_id', $session->id)
                            ->orWhere('academic_year', $session->name);
                    })
                    ->where('class_id', $validated['class_id'])
                    ->exists();
                if ($alreadyEnrolled) {
                    $skipped++;

                    continue;
                }

                app(StudentPlacementCapacity::class)->ensureAvailable(
                    (int) $validated['class_id'],
                    $sectionId,
                    $student->id,
                    (bool) ($validated['capacity_override'] ?? false),
                );

                $startedAt = $validated['started_at'] ?? now()->toDateString();
                $this->closeActiveEnrollment($student, 'promoted', $startedAt);
                StudentEnrollment::create([
                    'student_id' => $student->id,
                    'class_id' => $validated['class_id'],
                    'section_id' => $sectionId,
                    'branch_id' => $student->branch_id,
                    'academic_year' => $session->name,
                    'academic_session_id' => $session->id,
                    'started_at' => $startedAt,
                    'status' => 'active',
                    'created_by' => $request->user()->id,
                ]);

                $previousStatus = $student->status;
                $student->update([
                    'class_id' => $validated['class_id'],
                    'section_id' => $sectionId,
                    'academic_year' => $session->name,
                    'academic_session_id' => $session->id,
                    'session' => $session->name,
                    'status' => 'active',
                    'updated_by' => $request->user()->id,
                ]);
                $this->recordStatusChange($student, $previousStatus, 'active', 'Student promoted in bulk', $request->user()->id);
                $this->activity($student, $request->user()->id, 'student_promoted', 'Student promoted in bulk');
                $promoted++;
            }
        });

        $message = "{$promoted} students promoted successfully.";
        if ($skipped > 0) {
            $message .= " {$skipped} already enrolled students were skipped.";
        }

        return back()->with('success', $message);
    }

    private function transition(Request $request, Student $student, string $action): RedirectResponse
    {
        Gate::authorize('manageAcademic', $student);
        $tenantId = app(TenantContext::class)->current()?->id;
        $validated = $request->validate($this->placementRules($tenantId, $action !== 'promote'));
        $session = AcademicSession::query()->active()->findOrFail($validated['academic_session_id']);
        $sectionId = isset($validated['section_id']) ? (int) $validated['section_id'] : null;
        $this->authorizePlacement($student, (int) $validated['class_id'], $sectionId, $session);

        DB::transaction(function () use ($student, $validated, $request, $session, $sectionId, $action): void {
            $student = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $this->authorizePlacement($student, (int) $validated['class_id'], $sectionId, $session);
            $this->ensureCapacityOverrideAllowed($request, $validated);
            app(StudentPlacementCapacity::class)->ensureAvailable(
                (int) $validated['class_id'],
                $sectionId,
                $student->id,
                (bool) ($validated['capacity_override'] ?? false),
            );

            $startedAt = $validated['started_at'] ?? now()->toDateString();
            $closeStatus = match ($action) {
                'transfer' => 'transferred',
                're-admit' => 'withdrawn',
                default => 'promoted',
            };
            $this->closeActiveEnrollment($student, $closeStatus, $startedAt);

            if (StudentEnrollment::query()
                ->where('student_id', $student->id)
                ->where(function ($query) use ($session): void {
                    $query->where('academic_session_id', $session->id)
                        ->orWhere('academic_year', $session->name);
                })
                ->where('class_id', $validated['class_id'])
                ->exists()) {
                throw ValidationException::withMessages([
                    'class_id' => __('This student already has an enrollment for the selected class and academic session.'),
                ]);
            }

            StudentEnrollment::create([
                'student_id' => $student->id,
                'class_id' => $validated['class_id'],
                'section_id' => $sectionId,
                'branch_id' => $student->branch_id,
                'academic_year' => $session->name,
                'academic_session_id' => $session->id,
                'started_at' => $startedAt,
                'status' => 'active',
                'created_by' => $request->user()->id,
            ]);

            $previousStatus = $student->status;
            $student->update([
                'class_id' => $validated['class_id'],
                'section_id' => $sectionId,
                'academic_year' => $session->name,
                'academic_session_id' => $session->id,
                'session' => $session->name,
                'status' => 'active',
                'updated_by' => $request->user()->id,
            ]);
            $reason = $validated['reason'] ?? 'Student promoted';
            $this->recordStatusChange($student, $previousStatus, 'active', $reason, $request->user()->id);
            $this->activity($student, $request->user()->id, match ($action) {
                'transfer' => 'student_transferred',
                're-admit' => 'student_readmitted',
                default => 'student_promoted',
            }, match ($action) {
                'transfer' => 'Student transferred to another class',
                're-admit' => 'Student re-admitted',
                default => 'Student promoted to a new class',
            });
        });

        $message = match ($action) {
            'transfer' => __('Student transferred successfully.'),
            're-admit' => __('Student re-admitted successfully.'),
            default => __('Student promoted successfully.'),
        };

        return back()->with('success', $message);
    }

    /** @return array<string, mixed> */
    private function placementRules(?int $tenantId, bool $reasonRequired = false): array
    {
        return [
            'class_id' => [
                'required',
                'integer',
                Rule::exists('classes', 'id')->where('tenant_id', $tenantId)->where('is_active', true),
            ],
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('student_sections', 'id')->where('tenant_id', $tenantId)->where('is_active', true),
            ],
            'academic_session_id' => [
                'required',
                'integer',
                Rule::exists('academic_sessions', 'id')->where('tenant_id', $tenantId)->where('is_active', true),
            ],
            'started_at' => ['nullable', 'date'],
            'reason' => [$reasonRequired ? 'required' : 'nullable', 'string', 'max:255'],
            'capacity_override' => ['nullable', 'boolean'],
        ];
    }

    private function authorizePlacement(
        Student $student,
        int $classId,
        ?int $sectionId,
        AcademicSession $session,
    ): void {
        $class = MadrasaClass::query()->findOrFail($classId);
        Gate::authorize('view', $class);

        if (! $class->is_active) {
            throw ValidationException::withMessages(['class_id' => __('Only active classes can receive students.')]);
        }
        if ($class->branch_id !== null && (int) $class->branch_id !== (int) $student->branch_id) {
            throw ValidationException::withMessages(['class_id' => __("The selected class does not belong to the student's branch.")]);
        }

        $sessionMatches = (int) $class->academic_session_id === (int) $session->id
            || $class->academicSessions()->whereKey($session->id)->exists()
            || in_array($class->session, [$session->name, $session->code], true);
        if (! $sessionMatches) {
            throw ValidationException::withMessages(['academic_session_id' => __('The selected class is not assigned to this academic session.')]);
        }

        $hasActiveSections = $class->sections()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $student->branch_id))
            ->exists();
        if ($sectionId === null && $hasActiveSections) {
            throw ValidationException::withMessages(['section_id' => __('Select an active section for the selected class.')]);
        }
        if ($sectionId === null) {
            return;
        }

        $section = StudentSection::query()
            ->whereKey($sectionId)
            ->where('class_id', $classId)
            ->where('is_active', true)
            ->first();
        if ($section === null) {
            throw ValidationException::withMessages(['section_id' => __('The selected active section does not belong to the selected class.')]);
        }
        if ($section->branch_id !== null && (int) $section->branch_id !== (int) $student->branch_id) {
            throw ValidationException::withMessages(['section_id' => __("The selected section does not belong to the student's branch.")]);
        }
    }

    /** @param array<string, mixed> $validated */
    private function ensureCapacityOverrideAllowed(Request $request, array $validated): void
    {
        if (($validated['capacity_override'] ?? false) && ! ($request->user()?->isMadrasaAdmin() ?? false)) {
            throw ValidationException::withMessages([
                'capacity_override' => __('Only a madrasa administrator can override class or section capacity.'),
            ]);
        }
    }

    private function closeActiveEnrollment(Student $student, string $status, string $endedAt): void
    {
        StudentEnrollment::query()
            ->where('student_id', $student->id)
            ->where('status', 'active')
            ->get()
            ->each(fn (StudentEnrollment $enrollment) => $enrollment->update([
                'status' => $status,
                'ended_at' => $endedAt,
            ]));
    }

    private function recordStatusChange(Student $student, string $previous, string $new, string $reason, int $userId): void
    {
        if ($previous === $new) {
            return;
        }

        StudentStatusHistory::create([
            'student_id' => $student->id,
            'previous_status' => $previous,
            'new_status' => $new,
            'reason' => $reason,
            'changed_by' => $userId,
        ]);
    }

    private function activity(Student $student, int $userId, string $action, string $description): void
    {
        StudentActivityLog::create([
            'student_id' => $student->id,
            'user_id' => $userId,
            'action' => $action,
            'description' => $description,
        ]);
    }
}
