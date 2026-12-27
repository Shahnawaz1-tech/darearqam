<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Student;
use App\Services\Academics\StudentPlacements;
use App\Services\StudentPlacementCapacity;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentEnrollmentController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly StudentPlacements $placements) {}

    public function promote(Request $request, Student $student): RedirectResponse
    {
        return $this->transition($request, $student, 'promoted');
    }

    public function transfer(Request $request, Student $student): RedirectResponse
    {
        return $this->transition($request, $student, 'class_transfer');
    }

    public function reAdmit(Request $request, Student $student): RedirectResponse
    {
        return $this->transition($request, $student, 're_admitted');
    }

    public function bulkPromote(Request $request): RedirectResponse
    {
        $tenantId = app(TenantContext::class)->current()?->id;
        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['integer', 'distinct', Rule::exists('students', 'id')->where('tenant_id', $tenantId)],
            ...$this->placementRules($tenantId),
        ]);
        $session = AcademicSession::query()->active()->findOrFail((int) $validated['academic_session_id']);
        $classId = (int) $validated['class_id'];
        $sectionId = isset($validated['section_id']) ? (int) $validated['section_id'] : null;
        $studentIds = array_map('intval', $validated['student_ids']);
        $user = $this->user($request);
        $batch = (string) Str::uuid();
        $promoted = 0;
        $skipped = 0;

        DB::transaction(function () use ($validated, $user, $session, $classId, $sectionId, $studentIds, $batch, &$promoted, &$skipped): void {
            // Before the students are locked: an admission waits in the same order.
            app(StudentPlacementCapacity::class)->queue();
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
                $this->placements->check($student, $session, $classId, $sectionId, $user);
                if ($this->placements->inSession($student, $session)->where('class_id', $classId)->exists()) {
                    $skipped++;

                    continue;
                }

                $this->placements->place($student, $session, $classId, $sectionId, 'promoted', $user, [
                    ...$this->options($validated), 'reason' => $validated['reason'] ?? 'Student promoted in bulk', 'batch' => $batch,
                ]);
                $promoted++;
            }
        });

        $message = "{$promoted} students promoted successfully.";
        if ($skipped > 0) {
            $message .= " {$skipped} already enrolled students were skipped.";
        }

        return back()->with('success', $message);
    }

    /** @param  'promoted'|'class_transfer'|'re_admitted'  $kind */
    private function transition(Request $request, Student $student, string $kind): RedirectResponse
    {
        Gate::authorize('manageAcademic', $student);
        $tenantId = app(TenantContext::class)->current()?->id;
        $validated = $request->validate($this->placementRules($tenantId, $kind !== 'promoted'));
        $session = AcademicSession::query()->active()->findOrFail((int) $validated['academic_session_id']);

        $this->placements->place(
            $student,
            $session,
            (int) $validated['class_id'],
            isset($validated['section_id']) ? (int) $validated['section_id'] : null,
            $kind,
            $this->user($request),
            $this->options($validated),
        );

        $message = match ($kind) {
            'class_transfer' => __('Student transferred successfully.'),
            're_admitted' => __('Student re-admitted successfully.'),
            'promoted' => __('Student promoted successfully.'),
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

    /**
     * @param  array<string, mixed>  $validated
     * @return array{date: string|null, reason: string|null, override: bool}
     */
    private function options(array $validated): array
    {
        return [
            'date' => $validated['started_at'] ?? null,
            'reason' => $validated['reason'] ?? null,
            'override' => (bool) ($validated['capacity_override'] ?? false),
        ];
    }
}
