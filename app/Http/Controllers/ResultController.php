<?php

namespace App\Http\Controllers;

use App\Models\Scopes\TenantScope;
use App\Models\Student;
use App\Models\WifaqEntry;
use App\Services\Exams\PublishedResults;
use App\Support\Homepage\PublicTenant;
use App\Support\Wifaq;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ResultController extends Controller
{
    public function __construct(private readonly PublishedResults $results) {}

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
     * Look up a Wifaq ul Madaris result by roll + registration number, and the
     * exam year where someone sat more than one.
     */
    public function wifaq(Request $request): RedirectResponse
    {
        $request->validate([
            'roll' => ['required', 'string', 'max:30'],
            'reg' => ['required', 'string', 'max:30'],
            'year' => ['nullable', 'integer', 'between:1440,1500'],
        ]);
        $year = $request->filled('year') ? $request->integer('year') : null;

        $roll = $request->string('roll')->trim()->value();
        $reg = $request->string('reg')->trim()->value();
        $result = $this->isSingleIdentifier($roll, $reg) ? null : $this->findWifaq($roll, $reg, $year);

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

            return $this->latest($students->sole(), ['internal', 'midterm', 'annual', 'test']);
        });
    }

    private function findWifaq(string $roll, string $reg, ?int $year): ?array
    {
        $tenant = PublicTenant::find();
        if ($tenant === null) {
            return null;
        }

        return PublicTenant::run($tenant, function () use ($roll, $reg, $year, $tenant): ?array {
            // A result recorded from Wifaq's own announcement, found by the
            // Wifaq roll number. Older madrasa-run "wifaq" exams follow below.
            $announced = $this->announcedWifaq($roll, $reg, $year);
            if ($announced !== null || $year !== null) {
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

            return $this->latest($students->sole(), ['wifaq']);
        });
    }

    /**
     * A published Wifaq result, for a Wifaq roll number together with the
     * student's Wifaq registration, registration or admission number. Nothing
     * is shown when the pair fits more than one student.
     *
     * @return array<string, mixed>|null
     */
    private function announcedWifaq(string $roll, string $reg, ?int $year): ?array
    {
        $entries = WifaqEntry::query()
            ->whereNotNull('published_at')
            ->whereNotNull('outcome')
            ->where('roll_number', $roll)
            ->when($year !== null, fn ($query) => $query->where('year', $year))
            ->whereHas('student', fn ($student) => $student->where(fn ($query) => $query
                ->where('wifaq_registration_number', $reg)
                ->orWhere('registration_number', $reg)
                ->orWhere('admission_number', $reg)))
            ->with(['student', 'marks.paper'])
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
            'course' => Wifaq::levelName($entry->level),
            'exam' => (string) __('Wifaq ul Madaris'),
            'session' => (string) $entry->year,
            'obtained' => $entry->marks_obtained,
            'total' => $entry->marks_total,
            'percent' => $entry->percentage(),
            'grade' => $entry->grade,
            'status' => $entry->outcome === 'passed' ? 'pass' : 'fail',
            // The word Wifaq used, which knows more than pass and fail.
            'outcome' => Wifaq::outcomeName($entry->outcome),
            'subjects' => $entry->subjects(),
        ];
    }

    /**
     * The latest published exam of these kinds, as the student portal shows it.
     *
     * @param  list<string>  $types
     * @return array<string, mixed>|null
     */
    private function latest(Student $student, array $types): ?array
    {
        $result = collect($this->results->of($student))->first(fn (array $result): bool => in_array($result['type'], $types, true));

        return $result === null ? null : [
            'name' => $student->name,
            'father' => $student->father_name ?? '',
            'course' => implode(' · ', array_filter([$result['class'], $result['section']])),
            'exam' => $result['exam'],
            'session' => $result['session'],
            'obtained' => $result['marks'],
            'total' => $result['total'],
            'percent' => $result['percent'],
            'grade' => $result['grade'],
            'status' => $result['status'],
            'outcome' => null,
            'subjects' => array_map(fn (array $subject): array => array_intersect_key($subject, array_flip(['name', 'marks', 'total', 'absent'])), $result['subjects']),
        ];
    }
}
