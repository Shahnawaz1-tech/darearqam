<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\User;
use App\Services\LibraryLending;
use App\Support\LibraryAccess;
use App\Support\StaffAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Books out, books late, and books returned. */
class LibraryLoanController extends Controller
{
    use ActsInMadrasa;

    private const SHOW = ['out', 'late', 'closed'];

    public function __construct(private readonly LibraryAccess $access, private readonly LibraryLending $lending) {}

    public function index(Request $request): Response
    {
        $user = $this->librarian($request);
        $show = $this->text($request, 'show');
        $filters = ['show' => in_array($show, self::SHOW, true) ? $show : 'out', 'search' => $this->text($request, 'search')];
        $today = $this->today()->toDateString();
        $loans = $this->loans($user)
            ->when($filters['show'] === 'out', fn (Builder $query) => $query->whereNull('returned_on'))
            ->when($filters['show'] === 'late', fn (Builder $query) => $query->whereNull('returned_on')->whereDate('due_on', '<', $today))
            ->when($filters['show'] === 'closed', fn (Builder $query) => $query->whereNotNull('returned_on'))
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('borrower_name', 'like', $this->like($filters['search']))
                ->orWhereHas('copy', fn (Builder $copy) => $copy->where('number', 'like', $this->like($filters['search']))
                    ->orWhereHas('book', fn (Builder $book) => $book->where('title', 'like', $this->like($filters['search']))))));

        return Inertia::render('library/loans', [
            'rows' => $loans->with(['copy:id,number,book_id', 'copy.book:id,title', 'student:id,admission_number,class_id', 'student.class:id,name'])
                ->when($filters['show'] === 'closed', fn (Builder $query) => $query->latest('returned_on')->latest('id'), fn (Builder $query) => $query->orderBy('due_on')->orderBy('id'))
                ->paginate(25)->withQueryString()->through(fn (LibraryLoan $loan): array => [
                    'id' => $loan->id,
                    'title' => (string) $loan->copy?->book?->title,
                    'number' => (string) $loan->copy?->number,
                    'borrower' => $loan->borrower_name,
                    'who' => $loan->student === null ? null : implode(' · ', array_filter([$loan->student->admission_number, $loan->student->class?->name])),
                    'staff' => $loan->student_id === null,
                    'borrowedOn' => substr($loan->borrowed_on, 0, 10),
                    'dueOn' => substr($loan->due_on, 0, 10),
                    'returnedOn' => $loan->returned_on === null ? null : substr($loan->returned_on, 0, 10),
                    'outcome' => $loan->outcome,
                    'late' => $loan->returned_on === null && substr($loan->due_on, 0, 10) < $today,
                ]),
            'filters' => $filters,
            // A copy number sent from the book's page, to lend it straight away.
            'lend' => $this->text($request, 'lend', 30),
            'lateCount' => $this->loans($user)->whereNull('returned_on')->whereDate('due_on', '<', $today)->count(),
            'classes' => $this->classes($user),
            'students' => Inertia::optional(fn (): array => $this->students($user, $request->integer('for_class'))),
            'staff' => StaffAccounts::options($this->access->limit($user)),
            'today' => $today,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->librarian($request);
        $today = $this->today()->toDateString();
        $data = $request->validate([
            'number' => ['required', 'string', 'max:30'],
            'student_id' => ['nullable', 'integer', 'required_without:user_id', 'prohibits:user_id'],
            'user_id' => ['nullable', 'integer'],
            'borrowed_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$today],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:borrowed_on'],
        ]);
        if ($data['due_on'] > CarbonImmutable::parse($data['borrowed_on'])->addYear()->toDateString()) {
            throw ValidationException::withMessages(['due_on' => __('A book can be lent for a year at most.')]);
        }
        $copy = LibraryCopy::query()->where('number', $data['number'])
            ->whereHas('book', fn (Builder $book) => $this->access->scope($book, $user))->first();
        if ($copy === null) {
            throw ValidationException::withMessages(['number' => __('No book has this number.')]);
        }
        $this->lending->issue($copy, $this->borrower($user, $data), $data['borrowed_on'], $data['due_on'], $user);

        return back()->with('success', __('Book lent.'));
    }

    public function giveBack(Request $request, LibraryLoan $loan): RedirectResponse
    {
        return $this->close($request, $loan, 'returned', __('Book returned.'));
    }

    public function lost(Request $request, LibraryLoan $loan): RedirectResponse
    {
        return $this->close($request, $loan, 'lost', __('Book marked lost.'));
    }

    private function close(Request $request, LibraryLoan $loan, string $outcome, string $message): RedirectResponse
    {
        $user = $this->librarian($request);
        $this->access->authorizeBranch($user, $loan->copy()->firstOrFail()->book()->firstOrFail()->branch_id);
        $data = $request->validate([
            'returned_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()->toDateString()],
        ]);
        $this->lending->close($loan, $outcome, $data['returned_on'], $user);

        return back()->with('success', $message);
    }

    private function librarian(Request $request): User
    {
        $user = $this->user($request);
        $this->access->authorize($user);

        return $user;
    }

    /** @return Builder<LibraryLoan> Loans of the books this person looks after. */
    private function loans(User $user): Builder
    {
        return LibraryLoan::query()->whereHas('copy.book', fn (Builder $book) => $this->access->scope($book, $user));
    }

    /**
     * @param  array{student_id?: int|string|null, user_id?: int|string|null}  $data
     * @return array{student_id: int|null, user_id: int|null, name: string}
     */
    private function borrower(User $user, array $data): array
    {
        if (isset($data['student_id'])) {
            $student = $this->borrowers($user)->whereKey((int) $data['student_id'])->first();
            if ($student === null) {
                throw ValidationException::withMessages(['student_id' => __('Choose an active student.')]);
            }

            return ['student_id' => (int) $student->id, 'user_id' => null, 'name' => (string) $student->name];
        }
        $staff = collect(StaffAccounts::options($this->access->limit($user)))->firstWhere('id', (int) ($data['user_id'] ?? 0));
        if ($staff === null) {
            throw ValidationException::withMessages(['user_id' => __('This account is not one of your staff.')]);
        }

        return ['student_id' => null, 'user_id' => $staff['id'], 'name' => $staff['name']];
    }

    /**
     * Students a librarian may lend to. Not limited to the classes a librarian
     * teaches: the library serves the whole branch.
     *
     * @return Builder<Student>
     */
    private function borrowers(User $user): Builder
    {
        $limit = $this->access->limit($user);

        return Student::query()->where('status', 'active')
            ->when($limit !== null, fn (Builder $query) => $query->where('branch_id', $limit));
    }

    /** @return list<array{id: int, name: string, number: string|null, hasParent: bool}> */
    private function students(User $user, int $classId): array
    {
        return array_values($this->borrowers($user)->where('class_id', $classId)->orderBy('name')
            ->get(['id', 'name', 'admission_number'])
            ->map(fn (Student $student): array => [
                'id' => (int) $student->id,
                'name' => (string) $student->name,
                'number' => $student->admission_number,
                'hasParent' => false,
            ])->all());
    }

    /** @return list<array{id: int, name: string}> */
    private function classes(User $user): array
    {
        $limit = $this->access->limit($user);

        return array_values(MadrasaClass::query()->where('is_active', true)
            ->when($limit !== null, fn (Builder $query) => $query->where('branch_id', $limit))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (MadrasaClass $class): array => ['id' => (int) $class->id, 'name' => (string) $class->name])->all());
    }
}
