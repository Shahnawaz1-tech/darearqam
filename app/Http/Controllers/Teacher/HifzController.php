<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\HifzLog;
use App\Models\Student;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class HifzController extends Controller
{
    public function index(Request $request, TenantContext $context): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $date = $request->validate(['date' => ['nullable', 'date']])['date'] ?? now()->toDateString();
        $settings = $tenant->hifz_settings ?? [];
        $sabqiWindowDays = (int) ($settings['sabqi_window_days'] ?? 7);
        $classIds = DB::table('teacher_class')->where('tenant_id', $tenant->id)->where('user_id', $request->user()->id)->select('class_id')
            ->union(DB::table('timetable_slots')->where('tenant_id', $tenant->id)->where('teacher_id', $request->user()->id)->select('class_id'))
            ->union(DB::table('courses')->where('tenant_id', $tenant->id)->where('teacher_id', $request->user()->id)->select('class_id'));
        $students = Student::query()->whereIn('class_id', $classIds)
            ->when($request->user()->branch_id !== null, fn ($query) => $query->where('branch_id', $request->user()->branch_id))
            ->whereHas('hifzEnrollment', fn ($query) => $query->where(fn ($program) => $program->where('hifz_program', true)->orWhere('nazra_program', true)))
            ->with('hifzEnrollment:id,student_id,hifz_program,nazra_program')
            ->orderBy('name')->get(['id', 'name', 'roll_number', 'class_id', 'branch_id']);

        return Inertia::render('teacher/hifz', [
            'date' => $date,
            'linesPerPage' => (int) ($settings['lines_per_page'] ?? 15),
            'gradeThresholds' => $settings['grade_thresholds'] ?? ['excellent' => 90, 'good' => 70],
            'students' => $students->map(fn (Student $student): array => [
                'id' => (int) $student->id,
                'name' => $student->name,
                'roll' => $student->roll_number,
                'hifz' => (bool) $student->hifzEnrollment?->hifz_program,
                'sabqiSuggestions' => $this->sabqiSuggestions($student, $date, $sabqiWindowDays),
                'logs' => HifzLog::query()->where('student_id', $student->id)->whereDate('date', $date)->orderBy('id')
                    ->get(['id', 'type', 'page_from', 'page_to', 'line_from', 'line_to', 'total_lines', 'mistakes', 'prompts', 'grade', 'status'])
                    ->map(fn (HifzLog $log): array => [
                        'id' => (int) $log->id,
                        'type' => $log->type,
                        'page_from' => $log->page_from,
                        'page_to' => $log->page_to,
                        'line_from' => $log->line_from,
                        'line_to' => $log->line_to,
                        'total_lines' => $log->total_lines,
                        'mistakes' => $log->mistakes,
                        'prompts' => $log->prompts,
                        'grade' => $log->grade,
                        'status' => $log->status,
                    ])->all(),
            ])->values()->all(),
        ]);
    }

    /** @return array<int, array{para: int|null, page_from: int|null, page_to: int|null}> */
    private function sabqiSuggestions(Student $student, string $date, int $windowDays): array
    {
        $logs = HifzLog::query()->where('student_id', $student->id)->where('status', 'completed')->where('type', 'sabaq');
        if ($windowDays === 0) {
            $currentPara = (clone $logs)->whereDate('date', '<=', $date)->orderByDesc('date')->value('para');
            if ($currentPara === null) {
                return [];
            }
            $logs->where('para', $currentPara);
        } else {
            $logs->whereBetween('date', [CarbonImmutable::parse($date)->subDays($windowDays)->toDateString(), $date]);
        }

        return $logs->orderByDesc('date')->limit(5)->get(['para', 'page_from', 'page_to'])
            ->map(fn (HifzLog $log): array => ['para' => $log->para, 'page_from' => $log->page_from, 'page_to' => $log->page_to])
            ->all();
    }
}
