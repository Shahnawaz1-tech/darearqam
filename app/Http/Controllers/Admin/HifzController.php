<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HifzLog;
use App\Models\Student;
use App\Models\StudentHifzEnrollment;
use App\Models\StudentHifzMonthlySummary;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Support\BranchMembership;
use App\Support\SafeCsv;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HifzController extends Controller
{
    public function index(Request $request, StudentAccess $access, TenantContext $context): Response
    {
        Gate::authorize('viewAny', Student::class);
        $validated = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        // The month where the madrasa is: after midnight there, the server may still be in the month before.
        $month = $validated['month'] ?? $context->today()->format('Y-m');
        $students = $access->scopeStudents($request->user())
            ->whereHas('hifzEnrollment', fn ($query) => $query->where(fn ($program) => $program->where('hifz_program', true)->orWhere('nazra_program', true)))
            ->orderBy('name')->get(['id', 'name', 'roll_number', 'branch_id']);
        $reports = $students->map(function (Student $student) use ($month): array {
            $logs = HifzLog::query()->where('student_id', $student->id)->whereRaw('substr(date, 1, 7) = ?', [$month])->get();
            $completed = $logs->where('status', 'completed');
            $sabaq = $completed->where('type', 'sabaq')->count();
            $needsWork = $completed->where('grade', 'needs_work')->count();

            return [
                'student_id' => (int) $student->id,
                'name' => $student->name,
                'roll' => $student->roll_number,
                'sabaq' => $sabaq,
                'sabqi' => $completed->where('type', 'sabqi')->count(),
                'manzil' => $completed->where('type', 'manzil')->count(),
                'paras' => $completed->where('para_completed', true)->pluck('para')->filter()->unique()->count(),
                'needs_work' => $needsWork,
                'at_risk' => ($sabaq < 10) || ($completed->isNotEmpty() && $needsWork / $completed->count() > 0.5),
            ];
        })->values();
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);

        return Inertia::render('admin/hifz-report', [
            'month' => $month,
            'students' => $reports,
            'settings' => $request->user()->isMadrasaAdmin() ? ($tenant->hifz_settings ?? []) : null,
            'canEditSettings' => $request->user()->isMadrasaAdmin(),
        ]);
    }

    public function export(Request $request, StudentAccess $access): StreamedResponse
    {
        Gate::authorize('viewAny', Student::class);
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];
        $students = $access->scopeStudents($request->user())
            ->whereHas('hifzEnrollment', fn ($query) => $query->where(fn ($program) => $program->where('hifz_program', true)->orWhere('nazra_program', true)))
            ->orderBy('name')->get(['id', 'name', 'roll_number']);
        $rows = $students->map(function (Student $student) use ($month): array {
            $logs = HifzLog::query()->where('student_id', $student->id)->where('status', 'completed')->whereRaw('substr(date, 1, 7) = ?', [$month])->get();

            return [$student->name, $student->roll_number, $logs->where('type', 'sabaq')->count(), $logs->where('type', 'sabqi')->count(), $logs->where('type', 'manzil')->count(), $logs->where('grade', 'needs_work')->count()];
        });

        return response()->streamDownload(function () use ($rows): void {
            $stream = fopen('php://output', 'w');
            if ($stream === false) {
                return;
            }
            fputcsv($stream, SafeCsv::row(['طالب علم', 'رول نمبر', 'سبق', 'سبقی', 'منزل', 'مزید مشق']));
            foreach ($rows as $row) {
                fputcsv($stream, SafeCsv::row($row));
            }
            fclose($stream);
        }, 'hifz-'.$month.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isMadrasaAdmin(), 403);
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant instanceof Tenant, 403);
        $validated = $request->validate([
            'lines_per_page' => ['required', 'integer', 'in:15,16'],
            'sabqi_window_days' => ['required', 'integer', 'in:7,0'],
            'grade_thresholds.excellent' => ['required', 'integer', 'between:1,100'],
            'grade_thresholds.good' => ['required', 'integer', 'between:0,99', 'lt:grade_thresholds.excellent'],
        ], [
            'grade_thresholds.good.lt' => __('The score for Good must be lower than the score for Excellent.'),
        ]);
        $tenant->forceFill(['hifz_settings' => $validated])->save();

        return back()->with('success', __('Hifz settings updated.'));
    }

    public function updateEnrollment(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('update', $student);
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);

        $validated = $request->validate([
            'hifz_program' => ['required', 'boolean'],
            'nazra_program' => ['required', 'boolean'],
            'hifz_start_date' => ['nullable', 'date'],
            'quran_learning_level' => ['nullable', 'string', 'max:80'],
            'assigned_hifz_teacher_id' => ['nullable', 'integer', Rule::exists(TenantMembership::class, 'user_id')->where(
                fn ($query) => $query->where('tenant_id', app(TenantContext::class)->current()?->id)
                    ->whereIn('role', [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER]),
            )],
            'previous_hifz_progress' => ['nullable', 'string', 'max:2000'],
            'hifz_completion_date' => ['nullable', 'date'],
            'dastarbandi_date' => ['nullable', 'date', 'after_or_equal:hifz_completion_date'],
        ], [
            'assigned_hifz_teacher_id.exists' => __('Enter the user ID of a teacher in this madrasa.'),
            'dastarbandi_date.after_or_equal' => __('The Dastarbandi date cannot be before the Hifz completion date.'),
        ]);
        if (
            $request->user()->isBranchAdmin()
            && filled($validated['assigned_hifz_teacher_id'] ?? null)
        ) {
            $branchId = app(StudentAccess::class)->authorizedBranchId($request->user());
            abort_unless($branchId !== null, 403);
            $teacherBranchId = app(BranchMembership::class)->of(User::query()->findOrFail((int) $validated['assigned_hifz_teacher_id']), (int) app(TenantContext::class)->current()?->getKey());
            if ($teacherBranchId !== null && (int) $teacherBranchId !== $branchId) {
                throw ValidationException::withMessages([
                    'assigned_hifz_teacher_id' => __('Select a Hifz teacher assigned to this branch.'),
                ]);
            }
        }

        $milestones = array_intersect_key($validated, array_flip(['hifz_completion_date', 'dastarbandi_date']));
        if ($milestones !== []) {
            $student->forceFill($milestones)->save();
        }

        StudentHifzEnrollment::updateOrCreate(
            ['student_id' => $student->id],
            [
                ...$validated,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ],
        );

        return back()->with('success', __('Hifz enrollment updated.'));
    }

    public function storeLog(Request $request, Student $student): RedirectResponse
    {
        Gate::authorize('manageHifz', $student);
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        $enrollment = StudentHifzEnrollment::where('student_id', $student->id)
            ->where(fn ($query) => $query->where('hifz_program', true)->orWhere('nazra_program', true))
            ->first();
        abort_unless($enrollment !== null, 422);

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'type' => ['required', 'in:sabaq,sabqi,manzil'],
            'para' => ['nullable', 'integer', 'between:1,30'],
            'page_from' => ['nullable', 'integer', 'between:1,604'],
            'page_to' => ['nullable', 'integer', 'between:1,604', 'gte:page_from'],
            'line_from' => ['nullable', 'integer', 'between:1,16'],
            'line_to' => ['nullable', 'integer', 'between:1,16', 'gte:line_from'],
            'total_lines' => ['nullable', 'integer', 'min:1', 'max:320'],
            'mistakes' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'prompts' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'status' => ['nullable', 'in:completed,not_done'],
            'not_done_reason' => ['nullable', 'string', 'max:255', 'required_if:status,not_done'],
            'para_completed' => ['nullable', 'boolean'],
            'grade' => ['nullable', 'in:excellent,good,needs_work'],
            'surah' => ['nullable', 'string', 'max:120'],
            'ayat_from' => ['nullable', 'string', 'max:30'],
            'ayat_to' => ['nullable', 'string', 'max:30'],
            'sabaq_para' => ['nullable', 'string', 'max:40'],
            'sabaq_revision' => ['nullable', 'string', 'max:120'],
            'from_ref' => ['nullable', 'string', 'max:80'],
            'to_ref' => ['nullable', 'string', 'max:80'],
            'rating' => ['nullable', 'in:excellent,good,needs_work'],
            'memorization_quality' => ['nullable', 'integer', 'min:1', 'max:5'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], [
            'page_to.gte' => __('The last page cannot be before the first page.'),
            'line_to.gte' => __('The last line cannot be before the first line.'),
            'not_done_reason.required_if' => __('Write why the lesson was not done.'),
        ]);

        abort_unless((bool) $enrollment->hifz_program || $validated['type'] === 'sabaq', 422);
        $settings = is_array($tenant->hifz_settings) ? $tenant->hifz_settings : [];
        $maxLines = (int) ($settings['lines_per_page'] ?? 15);
        $tooFar = array_filter(['line_from', 'line_to'], fn (string $field): bool => ($validated[$field] ?? 1) > $maxLines);
        if ($tooFar !== []) {
            throw ValidationException::withMessages(array_fill_keys(
                $tooFar,
                (string) __('A page in this madrasa has only :count lines.', ['count' => $maxLines]),
            ));
        }
        $status = $validated['status'] ?? 'completed';
        $score = max(0, 100 - ((int) ($validated['mistakes'] ?? 0) * 5) - ((int) ($validated['prompts'] ?? 0) * 2));
        $thresholds = is_array($settings['grade_thresholds'] ?? null) ? $settings['grade_thresholds'] : [];
        $suggestedGrade = $score >= (int) ($thresholds['excellent'] ?? 90) ? 'excellent' : ($score >= (int) ($thresholds['good'] ?? 70) ? 'good' : 'needs_work');
        $gradeOverridden = isset($validated['grade']) && $validated['grade'] !== $suggestedGrade;
        $validated['from_ref'] = $validated['from_ref'] ?? (($validated['page_from'] ?? null) ? 'p'.$validated['page_from'] : '');
        $validated['to_ref'] = $validated['to_ref'] ?? (($validated['page_to'] ?? null) ? 'p'.$validated['page_to'] : '');

        $existingLog = HifzLog::where('student_id', $student->id)
            ->whereDate('date', $validated['date'])
            ->where('type', $validated['type'])->first();
        $alreadyCompletedPara = (bool) $existingLog?->para_completed;
        $logData = [
            ...$validated,
            'student_id' => $student->id,
            'tenant_id' => $tenant->id,
            'branch_id' => $student->branch_id,
            'recorded_by' => $request->user()->id,
            'status' => $status,
            'grade' => $validated['grade'] ?? $suggestedGrade,
            'grade_overridden' => $gradeOverridden,
            'para_completed_at' => ($validated['para_completed'] ?? false) ? $validated['date'] : null,
            'teacher_id' => $request->user()->id,
        ];
        if ($validated['type'] === 'manzil') {
            HifzLog::create($logData);
        } else {
            HifzLog::updateOrCreate([
                'student_id' => $student->id,
                'date' => $validated['date'],
                'type' => $validated['type'],
            ], $logData);
        }

        $completedPara = $status === 'completed' && (bool) ($validated['para_completed'] ?? false);
        if ($completedPara !== $alreadyCompletedPara) {
            if ($completedPara) {
                $student->increment('completed_para_count');
            } else {
                $student->decrement('completed_para_count', 1, ['completed_para_count' => max(0, (int) $student->completed_para_count - 1)]);
            }
            $student->refresh();
            if ($student->completed_para_count >= 30) {
                $student->forceFill(['hifz_completion_date' => $validated['date']])->save();
            } elseif ($student->hifz_completion_date !== null) {
                $student->forceFill(['hifz_completion_date' => null])->save();
            }
        }

        $this->refreshMonthlySummary($student);

        return back()->with('success', __('Hifz progress saved.'));
    }

    private function refreshMonthlySummary(Student $student): void
    {
        $months = HifzLog::where('student_id', $student->id)
            ->where('status', 'completed')->get(['date', 'type', 'grade', 'para', 'para_completed'])
            ->groupBy(fn (HifzLog $log): string => substr((string) $log->date, 0, 7));

        foreach ($months as $month => $logs) {
            StudentHifzMonthlySummary::updateOrCreate([
                'student_id' => $student->id,
                'month' => $month,
            ], [
                'tenant_id' => app(TenantContext::class)->current()?->id,
                'sabaq_count' => $logs->where('type', 'sabaq')->count(),
                'sabqi_count' => $logs->where('type', 'sabqi')->count(),
                'manzil_count' => $logs->where('type', 'manzil')->count(),
                'excellent_count' => $logs->where('grade', 'excellent')->count(),
                'good_count' => $logs->where('grade', 'good')->count(),
                'needs_work_count' => $logs->where('grade', 'needs_work')->count(),
                'completed_paras' => $logs->where('para_completed', true)->pluck('para')->filter()->unique()->count(),
            ]);
        }
    }
}
