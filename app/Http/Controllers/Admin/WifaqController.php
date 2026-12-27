<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WifaqEntry;
use App\Models\WifaqMark;
use App\Models\WifaqPaper;
use App\Services\WifaqPapers;
use App\Services\WifaqSheet;
use App\Services\WifaqSpreadsheet;
use App\Support\MoneyList;
use App\Support\StudentAccess;
use App\Support\Wifaq;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Wifaq ul Madaris admission lists and results, for the owner, admins and
 * branch admins. A branch admin works only with their own branch's students.
 * The office still types each admission into Wifaq's website; this keeps the
 * list it types from, the numbers Wifaq gives back, and the results.
 */
class WifaqController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(
        private readonly StudentAccess $access,
        private readonly TenantContext $tenants,
        private readonly WifaqSheet $sheet,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'between:1440,1500'],
            'level' => ['nullable', Rule::in(Wifaq::levels())],
            'view' => ['nullable', Rule::in(['list', 'results'])],
            'show' => ['nullable', Rule::in(['missing', 'noresult'])],
            'search' => ['nullable', 'string', 'max:100'],
            'add_class' => ['nullable', 'integer'],
        ]);
        $user = $request->user();

        // Counts of this person's entries, to open where the work is.
        $counts = $this->visible($user)
            ->selectRaw('year, level, count(*) as total')
            ->groupBy('year', 'level')
            ->toBase()
            ->get();
        $current = Wifaq::currentYear();
        $year = (int) ($filters['year'] ?? $counts->max('year') ?? $current);
        $inYear = $counts->where('year', $year)->pluck('total', 'level');
        $level = (string) ($filters['level'] ?? collect(Wifaq::levels())->first(fn (string $level): bool => $inYear->has($level)) ?? Wifaq::levels()[0]);

        $all = $this->rows($this->entries($user, $year, $level));
        $search = trim((string) ($filters['search'] ?? ''));
        $show = $filters['show'] ?? null;
        $shown = $all
            ->when($show === 'missing', fn ($rows) => $rows->filter(fn (array $row): bool => $row['missing'] !== []))
            ->when($show === 'noresult', fn ($rows) => $rows->filter(fn (array $row): bool => $row['outcome'] === null))
            ->when($search !== '', fn ($rows) => $rows->filter(fn (array $row): bool => collect([$row['name'], $row['father'], $row['number'], $row['registration'], $row['rollNumber']])
                ->contains(fn (?string $value): bool => $value !== null && mb_stripos($value, $search) !== false)))
            ->values();
        $page = max(1, $request->integer('page', 1));
        $paginator = new LengthAwarePaginator($shown->forPage($page, self::PER_PAGE)->values(), $shown->count(), self::PER_PAGE, $page, [
            'path' => route('admin.wifaq.index'),
            'query' => $request->except('page'),
        ]);

        $addClass = isset($filters['add_class']) ? (int) $filters['add_class'] : null;
        $papers = WifaqPapers::of($year, $level);

        return Inertia::render('wifaq/index', [
            'rows' => $paginator,
            'papers' => $papers->map(fn (WifaqPaper $paper): array => ['id' => $paper->id, 'name' => $paper->name, 'total' => $paper->total_marks]),
            // Usually the same subjects as last time, for the office to check.
            'suggestedPapers' => $papers->isEmpty() ? WifaqPapers::suggested($year, $level) : [],
            'filters' => [
                'year' => $year,
                'level' => $level,
                'view' => $filters['view'] ?? 'list',
                'show' => $show ?? '',
                'search' => $search,
                'addClass' => $addClass,
            ],
            'years' => $counts->pluck('year')->map(fn ($value): int => (int) $value)
                ->merge([$current - 1, $current, $current + 1, $year])
                ->unique()->sortDesc()->values(),
            'levels' => collect(Wifaq::levels())->map(fn (string $value): array => [
                'value' => $value,
                'name' => Wifaq::levelName($value),
                'count' => (int) ($inYear[$value] ?? 0),
            ]),
            'summary' => [
                'total' => $all->count(),
                'missing' => $all->filter(fn (array $row): bool => $row['missing'] !== [])->count(),
                'results' => $all->whereNotNull('outcome')->count(),
                'published' => $all->where('published', true)->count(),
            ],
            'outcomes' => collect(Wifaq::OUTCOMES)->map(fn (string $value): array => ['value' => $value, 'name' => Wifaq::outcomeName($value)]),
            'classes' => MadrasaClass::query()
                ->whereIn('id', $this->access->scopeStudents($user)->where('students.status', 'active')->select('students.class_id'))
                ->orderBy('name')
                ->get(['id', 'name']),
            'candidates' => $addClass === null ? [] : $this->access->scopeStudents($user)
                ->where('students.status', 'active')
                ->where('students.class_id', $addClass)
                ->whereNotIn('students.id', WifaqEntry::query()->where('year', $year)->where('level', $level)->select('student_id'))
                ->orderBy('students.name')
                ->get(['students.id', 'students.name', 'students.father_name'])
                ->map(fn (Student $student): array => ['id' => $student->id, 'name' => $student->name, 'father' => $student->father_name]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$year, $level] = $this->exam($request);
        $ids = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['integer', 'distinct'],
        ])['student_ids'];
        $user = $request->user();
        $students = $this->access->scopeStudents($user)->where('students.status', 'active')->whereKey($ids)->pluck('students.id');

        if ($students->count() !== count($ids)) {
            throw ValidationException::withMessages(['student_ids' => __('Choose students from your own list.')]);
        }

        $added = DB::transaction(function () use ($students, $year, $level, $user): int {
            $listed = WifaqEntry::query()->where('year', $year)->where('level', $level)->whereIn('student_id', $students)->pluck('student_id')->all();
            $new = $students->diff($listed);
            foreach ($new as $studentId) {
                WifaqEntry::create(['student_id' => $studentId, 'year' => $year, 'level' => $level, 'added_by_name' => $user->name]);
            }

            return $new->count();
        });

        return back()->with('success', __(':count students added to the list.', ['count' => $added]));
    }

    public function destroy(Request $request, WifaqEntry $entry): RedirectResponse
    {
        $student = $entry->student;
        abort_unless($student !== null && $this->access->canView($request->user(), $student), 404);

        if ($entry->published_at !== null) {
            throw ValidationException::withMessages(['message' => __('This result is published. Unpublish it first.')]);
        }

        DB::transaction(function () use ($entry, $request): void {
            $this->sheet->log($entry, $request->user(), 'wifaq_removed', [...$entry->only(['roll_number', 'outcome', 'marks_obtained', 'marks_total', 'grade']),
                'papers' => $entry->marks()->with('paper')->get()->mapWithKeys(fn (WifaqMark $mark): array => [(string) $mark->paper?->name => $mark->is_absent ? 'absent' : $mark->marks_obtained])->all()]);
            $entry->delete();
        });

        return back()->with('success', __('Removed from the list.'));
    }

    /**
     * Save the rows typed on screen.
     */
    public function save(Request $request): RedirectResponse
    {
        [$year, $level] = $this->exam($request);
        $rows = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:'.self::PER_PAGE],
            'rows.*' => ['array'],
            'rows.*.id' => ['required', 'integer', 'distinct'],
            'rows.*.registration' => ['nullable', 'string', 'max:40'],
            'rows.*.roll_number' => ['nullable', 'string', 'max:30'],
            'rows.*.marks_obtained' => ['nullable', 'integer', 'between:0,5000'],
            'rows.*.marks_total' => ['nullable', 'integer', 'between:1,5000'],
            'rows.*.grade' => ['nullable', 'string', 'max:60'],
            'rows.*.outcome' => ['nullable', Rule::in(Wifaq::OUTCOMES)],
            // Paper id => marks, "absent", or nothing to clear it.
            'rows.*.papers' => ['sometimes', 'array', 'max:40'],
            'rows.*.papers.*' => ['nullable', 'regex:/^.{0,10}$/u'],
        ])['rows'];

        $changes = [];
        foreach ($rows as $row) {
            $changes[(int) $row['id']] = array_diff_key($row, ['id' => true]);
        }
        $entries = $this->entries($request->user(), $year, $level)->only(array_keys($changes))->keyBy('id');
        abort_unless($entries->count() === count($changes), 404);

        $result = $this->sheet->apply($entries, $changes, $request->user());

        if ($result['errors'] !== []) {
            $messages = [];
            foreach ($result['errors'] as $id => $fields) {
                foreach ($fields as $field => $message) {
                    $messages["rows.{$id}.{$field}"] = $message;
                }
            }
            throw ValidationException::withMessages([...$messages, 'message' => __('Nothing was saved. Correct the marked boxes.')]);
        }

        return back()->with('success', __('Saved.'));
    }

    /** The subjects of a darja in one year, with their total marks. */
    public function papers(Request $request, WifaqPapers $papers): RedirectResponse
    {
        [$year, $level] = $this->exam($request);
        $rows = $request->validate([
            'papers' => ['present', 'array', 'max:40'],
            'papers.*.id' => ['nullable', 'integer', 'distinct'],
            'papers.*.name' => ['required', 'string', 'max:120'],
            'papers.*.total' => ['required', 'integer', 'between:1,1000'],
        ])['papers'];
        $papers->save($year, $level, array_values(array_map(fn (array $row): array => [
            'id' => isset($row['id']) ? (int) $row['id'] : null, 'name' => trim($row['name']), 'total' => (int) $row['total'],
        ], $rows)), $this->visible($request->user())->where('year', $year)->where('level', $level)->pluck('id')->all(), $request->user());

        return back()->with('success', __('Saved.'));
    }

    public function publish(Request $request): RedirectResponse
    {
        [$year, $level] = $this->exam($request);
        $publish = $request->validate(['publish' => ['required', 'boolean']])['publish'];
        $user = $request->user();

        $count = DB::transaction(function () use ($user, $year, $level, $publish): int {
            $entries = $this->entries($user, $year, $level)->filter(fn (WifaqEntry $entry): bool => $publish
                ? $entry->outcome !== null && $entry->published_at === null
                : $entry->published_at !== null);

            foreach ($entries as $entry) {
                $entry->update(['published_at' => $publish ? now() : null]);
                $this->sheet->log($entry, $user, $publish ? 'wifaq_published' : 'wifaq_unpublished');
            }

            return $entries->count();
        });

        if ($count === 0) {
            throw ValidationException::withMessages(['message' => $publish ? __('There are no new results to publish. Enter and save them first.') : __('Nothing is published in this darja.')]);
        }

        return back()->with('success', $publish
            ? __(':count results published.', ['count' => $count])
            : __(':count results hidden again.', ['count' => $count]));
    }

    /** The list as a spreadsheet, which can be filled in and uploaded again. */
    public function export(Request $request, WifaqSpreadsheet $spreadsheet): StreamedResponse
    {
        [$year, $level] = $this->exam($request);

        $papers = WifaqPapers::of($year, $level);

        return MoneyList::csv("wifaq-{$year}-{$level}.csv", $spreadsheet->headings($papers), $spreadsheet->rows($this->rows($this->entries($request->user(), $year, $level)), $papers));
    }

    public function import(Request $request, WifaqSpreadsheet $spreadsheet): RedirectResponse
    {
        [$year, $level] = $this->exam($request);
        $file = $request->validate(['file' => ['required', 'file', 'max:1024', 'mimes:csv,txt']])['file'];

        $result = $spreadsheet->import((string) $file->getRealPath(), $this->entries($request->user(), $year, $level), WifaqPapers::of($year, $level), $request->user());

        if ($result['errors'] !== []) {
            $shown = array_slice($result['errors'], 0, 10);
            $more = count($result['errors']) - count($shown);
            if ($more > 0) {
                $shown[] = __('And :count more.', ['count' => $more]);
            }
            throw ValidationException::withMessages(['file' => __('Nothing was saved.').' '.implode(' ', $shown)]);
        }

        return back()->with('success', __(':count students updated from the file.', ['count' => $result['saved']]));
    }

    /** The list to sign and send, or the results for the notice board. */
    public function print(Request $request): HttpResponse
    {
        [$year, $level] = $this->exam($request);
        $results = $request->validate(['sheet' => ['nullable', Rule::in(['list', 'results'])]])['sheet'] ?? 'list';
        $rows = $this->rows($this->entries($request->user(), $year, $level))
            ->when($results === 'results', fn ($rows) => $rows->whereNotNull('outcome')->values());
        $tenant = $this->tenants->current();
        abort_unless($tenant instanceof Tenant, 403);

        return response()
            ->view('documents.wifaq-list', [
                'tenant' => $tenant,
                'rtl' => in_array(app()->getLocale(), ['ur', 'ar'], true),
                'year' => $year,
                'level' => Wifaq::levelName($level),
                'attach' => config("madrasa.wifaq_levels.{$level}.attach"),
                'results' => $results === 'results',
                'groups' => $rows->groupBy('gender'),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    /** One student's recorded result, to print and hand to the family. */
    public function card(Request $request, WifaqEntry $entry): HttpResponse
    {
        $student = $entry->student;
        abort_unless($student !== null && $this->access->canView($request->user(), $student), 404);
        abort_if($entry->outcome === null, 404);
        $tenant = $this->tenants->current();
        abort_unless($tenant instanceof Tenant, 403);

        return response()
            ->view('documents.wifaq-card', [
                'tenant' => $tenant,
                'rtl' => in_array(app()->getLocale(), ['ur', 'ar'], true),
                'year' => $entry->year,
                'level' => Wifaq::levelName($entry->level),
                'row' => $this->rows(new Collection([$entry]))->first(),
                'papers' => $entry->subjects(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    /** @return array{0: int, 1: string} the year and darja being worked on */
    private function exam(Request $request): array
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:1440,1500'],
            'level' => ['required', Rule::in(Wifaq::levels())],
        ]);

        return [(int) $data['year'], (string) $data['level']];
    }

    /** @return Builder<WifaqEntry> entries of the students this person may see */
    private function visible(User $user): Builder
    {
        return WifaqEntry::query()->whereIn('student_id', $this->access->scopeStudents($user)->select('students.id'));
    }

    /** @return Collection<int, WifaqEntry> by student name */
    private function entries(User $user, int $year, string $level): Collection
    {
        return $this->visible($user)
            ->where('year', $year)
            ->where('level', $level)
            ->with(['student', 'marks'])
            ->get()
            ->sortBy(fn (WifaqEntry $entry): string => mb_strtolower((string) $entry->student?->name))
            ->values();
    }

    /**
     * @param  Collection<int, WifaqEntry>  $entries
     * @return \Illuminate\Support\Collection<int, covariant array<string, mixed>>
     */
    private function rows(Collection $entries): \Illuminate\Support\Collection
    {
        return $entries->toBase()->map(function (WifaqEntry $entry): array {
            $student = $entry->student;
            $missing = Wifaq::missing($student, $entry->level);

            return [
                'id' => $entry->id,
                'studentId' => $student->id,
                'name' => $student->name,
                'father' => $student->father_name,
                'number' => $student->admission_number ?: $student->roll_number,
                'gender' => $student->gender,
                'dateOfBirth' => $student->date_of_birth?->toDateString(),
                'bForm' => Wifaq::identityNumber($student->b_form),
                'registration' => $student->wifaq_registration_number,
                'photoBox' => Wifaq::wantsPhoto($entry->level, $student->gender),
                'missing' => $missing,
                'missingNames' => array_map(Wifaq::missingName(...), $missing),
                'rollNumber' => $entry->roll_number,
                'obtained' => $entry->marks_obtained,
                'total' => $entry->marks_total,
                'grade' => $entry->grade,
                'outcome' => $entry->outcome,
                'published' => $entry->published_at !== null,
                'marks' => $entry->marks->mapWithKeys(fn (WifaqMark $mark): array => [
                    $mark->wifaq_paper_id => ['marks' => $mark->marks_obtained, 'absent' => $mark->is_absent],
                ])->all(),
            ];
        })->values();
    }
}
