<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\Result;
use App\Models\Scopes\TenantScope;
use App\Models\Student;
use App\Models\WifaqEntry;
use App\Services\ExamResultService;
use App\Support\Homepage\PublicTenant;
use App\Support\Wifaq;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        $result = $this->isSingleIdentifier($roll, $reg) ? null : $this->findInternal($roll, $reg);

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
        $result = $this->isSingleIdentifier($roll, $reg) ? null : $this->findWifaq($roll, $reg);

        if ($result === null) {
            return back()->with('wifaq_error', __('result.not_found'));
        }

        return back()->with('wifaq_data', $result);
    }

    /**
     * Whether the two boxes fail to give two identifiers: one is typed twice,
     * or one counts as blank. The database decides, because it matches far
     * more spellings than PHP does (letter case, accents, other digit scripts,
     * invisible marks). This compares with the connection's collation, which
     * the migrations also give the columns.
     */
    private function isSingleIdentifier(string $roll, string $reg): bool
    {
        return (bool) DB::scalar("select ? = ? or ? = '' or ? = ''", [$roll, $reg, $roll, $reg]);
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
            // A result recorded from Wifaq's own announcement, found by the
            // Wifaq roll number. Older madrasa-run "wifaq" exams follow below.
            if (($announced = $this->announcedWifaq($roll, $reg)) !== null) {
                return $announced;
            }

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

    /**
     * A published Wifaq result, for a Wifaq roll number together with the
     * student's Wifaq registration, registration or admission number. Nothing
     * is shown when the pair fits more than one student.
     *
     * @return array<string, mixed>|null
     */
    private function announcedWifaq(string $roll, string $reg): ?array
    {
        $entries = WifaqEntry::query()
            ->whereNotNull('published_at')
            ->whereNotNull('outcome')
            ->where('roll_number', $roll)
            ->whereHas('student', fn ($student) => $student->where(fn ($query) => $query
                ->where('wifaq_registration_number', $reg)
                ->orWhere('registration_number', $reg)
                ->orWhere('admission_number', $reg)))
            ->with('student')
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get();

        if ($entries->unique('student_id')->count() !== 1) {
            return null;
        }
        $entry = $entries->first();

        return [
            'name' => $entry->student->name,
            'father' => $entry->student->father_name ?? '',
            'course' => Wifaq::levelName($entry->level).' · '.$entry->year,
            'subjects' => [],
            'announced' => [
                'obtained' => $entry->marks_obtained,
                'total' => $entry->marks_total,
                'grade' => $entry->grade,
                'outcome' => Wifaq::outcomeName($entry->outcome),
            ],
        ];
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
