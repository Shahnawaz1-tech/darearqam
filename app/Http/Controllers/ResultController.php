<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\Result;
use App\Models\Scopes\TenantScope;
use App\Models\Student;
use App\Services\ExamResultService;
use App\Support\Homepage\PublicTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ResultController extends Controller
{
    public function internal(Request $request): RedirectResponse
    {
        $request->validate([
            'roll' => ['required', 'string', 'max:30'],
            'reg' => ['required', 'string', 'max:30'],
        ]);

        $roll = $request->string('roll')->trim()->value();
        $reg = $request->string('reg')->trim()->value();
        $result = $roll === $reg ? null : $this->findInternal($roll, $reg);

        if ($result === null) {
            return back()->with('result_error', __('result.not_found'));
        }

        return back()->with('result_data', $result);
    }

    /**
     * Look up a Wifaq ul Madaris result by roll + registration number.
     */
    public function wifaq(Request $request): RedirectResponse
    {
        $request->validate([
            'roll' => ['required', 'string', 'max:30'],
            'reg' => ['required', 'string', 'max:30'],
        ]);

        $roll = $request->string('roll')->trim()->value();
        $reg = $request->string('reg')->trim()->value();
        $result = $roll === $reg ? null : $this->findWifaq($roll, $reg);

        if ($result === null) {
            return back()->with('wifaq_error', __('result.not_found'));
        }

        return back()->with('wifaq_data', $result);
    }

    private function findInternal(string $roll, string $reg): ?array
    {
        $tenant = PublicTenant::find();
        if ($tenant === null) {
            return null;
        }

        return PublicTenant::run($tenant, function () use ($roll, $reg, $tenant): ?array {
            $students = Student::withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenant->id)
                ->where(function ($query) use ($roll): void {
                    $query->where('roll_number', $roll)
                        ->orWhere('admission_number', $roll);
                })
                ->where(function ($query) use ($reg): void {
                    $query->where('registration_number', $reg)
                        ->orWhere('admission_number', $reg);
                })
                ->with(['class:id,name'])
                ->get();

            if ($students->count() !== 1) {
                return null;
            }
            $student = $students->first();

            $exam = Exam::withoutGlobalScope(TenantScope::class)
                ->published()
                ->where('tenant_id', $student->tenant_id)
                // The latest exam the student sat, which may be from an earlier class.
                ->whereIn('id', Result::query()->where('student_id', $student->id)->select('exam_id'))
                ->whereIn('type', ['internal', 'midterm', 'annual', 'test'])
                ->latest('exam_date')
                ->first();

            return $this->publishedResultData($student, $exam);
        });
    }

    private function findWifaq(string $roll, string $reg): ?array
    {
        $tenant = PublicTenant::find();
        if ($tenant === null) {
            return null;
        }

        return PublicTenant::run($tenant, function () use ($roll, $reg, $tenant): ?array {
            $students = Student::withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenant->id)
                ->where(function ($query) use ($roll): void {
                    $query->where('roll_number', $roll)
                        ->orWhere('admission_number', $roll);
                })
                ->where(function ($query) use ($reg): void {
                    $query->where('registration_number', $reg)
                        ->orWhere('admission_number', $reg);
                })
                ->with(['class:id,name'])
                ->get();

            if ($students->count() !== 1) {
                return null;
            }
            $student = $students->first();

            $exam = Exam::withoutGlobalScope(TenantScope::class)
                ->published()
                ->where('tenant_id', $student->tenant_id)
                ->whereIn('id', Result::query()->where('student_id', $student->id)->select('exam_id'))
                ->where('type', 'wifaq')
                ->latest('exam_date')
                ->first();

            return $this->publishedResultData($student, $exam);
        });
    }

    private function publishedResultData(Student $student, ?Exam $exam): ?array
    {
        if ($exam === null) {
            return null;
        }

        $results = collect(app(ExamResultService::class)->rows($exam, $student))
            ->filter(fn (array $row): bool => $row['obtained'] !== null || $row['absent']);

        if ($results->isEmpty()) {
            return null;
        }

        return [
            'name' => $student->name,
            'father' => $student->father_name ?? '',
            'course' => $exam->class->name ?? '',
            'subjects' => $results->map(fn (array $row): array => [
                'name' => $row['subject'],
                'marks' => (int) $row['obtained'],
                'total' => $row['total'],
            ])->values()->all(),
        ];
    }
}
