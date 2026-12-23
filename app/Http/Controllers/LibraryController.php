<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\LibraryBook;
use App\Models\LibraryCopy;
use App\Models\LibraryLibrarian;
use App\Models\LibraryLoan;
use App\Models\User;
use App\Services\Finance\FinanceNumbers;
use App\Support\LibraryAccess;
use App\Support\StaffAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Kutub Khana: the books, their copies, and who runs the library. */
class LibraryController extends Controller
{
    use ActsInMadrasa;

    private const MOST_COPIES = 100;

    public function __construct(private readonly LibraryAccess $access, private readonly FinanceNumbers $numbers) {}

    public function index(Request $request): Response
    {
        $user = $this->librarian($request);
        $filters = [
            'search' => $this->text($request, 'search'),
            'category' => $this->text($request, 'category'),
            'branch_id' => $this->number($request, 'branch_id'),
        ];
        $books = $this->access->scope(LibraryBook::query(), $user)
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('title', 'like', $this->like($filters['search']))
                ->orWhere('author', 'like', $this->like($filters['search']))
                ->orWhere('shelf', 'like', $this->like($filters['search']))
                ->orWhereHas('copies', fn (Builder $copy) => $copy->where('number', 'like', $this->like($filters['search'])))))
            ->when($filters['category'] !== '', fn (Builder $query) => $query->where('category', $filters['category']))
            ->when($filters['branch_id'] !== '', fn (Builder $query) => $query->where('branch_id', (int) $filters['branch_id']));
        $canName = $this->access->canName($user);

        return Inertia::render('library/index', [
            'rows' => $books->with('branch:id,name')
                ->withCount([
                    'copies',
                    'copies as available_count' => fn (Builder $copy) => $copy->where('status', 'available')->whereDoesntHave('openLoan'),
                    'copies as out_count' => fn (Builder $copy) => $copy->whereHas('openLoan'),
                ])
                ->orderBy('title')->orderBy('id')->paginate(25)->withQueryString()
                ->through(fn (LibraryBook $book): array => [
                    ...$this->book($book),
                    'copies' => (int) $book->getAttribute('copies_count'),
                    'available' => (int) $book->getAttribute('available_count'),
                    'out' => (int) $book->getAttribute('out_count'),
                ]),
            'filters' => $filters,
            'categories' => $this->access->scope(LibraryBook::query(), $user)->whereNotNull('category')
                ->distinct()->orderBy('category')->limit(200)->pluck('category'),
            'branches' => $this->access->branches($user),
            'canName' => $canName,
            'librarians' => $canName ? $this->librarians($user) : [],
            'staff' => $canName ? StaffAccounts::options($this->access->limit($user)) : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->librarian($request);
        $data = $this->bookData($request, $user);
        $copies = (int) ($request->validate(['copies' => ['nullable', 'integer', 'min:0', 'max:'.self::MOST_COPIES]])['copies'] ?? 1);
        $book = DB::transaction(function () use ($data, $user, $copies): LibraryBook {
            $book = LibraryBook::create([...$data, 'created_by_name' => $user->name]);
            $this->addNumbered($book, $copies);

            return $book;
        });

        return to_route('library.books.show', $book)->with('success', __('Book saved.'));
    }

    public function show(Request $request, LibraryBook $book): Response
    {
        $user = $this->librarian($request);
        $this->access->authorizeBranch($user, $book->branch_id);

        return Inertia::render('library/book', [
            'book' => $this->book($book),
            'copies' => $book->copies()->with('openLoan')->withExists('loans')->orderBy('number')->get()
                ->map(fn (LibraryCopy $copy): array => [
                    'id' => $copy->id,
                    'number' => $copy->number,
                    'status' => $copy->status,
                    'everLent' => (bool) $copy->getAttribute('loans_exists'),
                    'loan' => $copy->openLoan === null ? null : [
                        'id' => $copy->openLoan->id,
                        'borrower' => $copy->openLoan->borrower_name,
                        'due' => substr($copy->openLoan->due_on, 0, 10),
                    ],
                ]),
            'history' => LibraryLoan::query()->whereIn('copy_id', $book->copies()->select('id'))->with('copy:id,number')
                ->latest('borrowed_on')->latest('id')->limit(20)->get()
                ->map(fn (LibraryLoan $loan): array => [
                    'id' => $loan->id,
                    'number' => (string) $loan->copy?->number,
                    'borrower' => $loan->borrower_name,
                    'borrowedOn' => substr($loan->borrowed_on, 0, 10),
                    'returnedOn' => $loan->returned_on === null ? null : substr($loan->returned_on, 0, 10),
                    'outcome' => $loan->outcome,
                ]),
            'branches' => $this->access->branches($user),
            'today' => $this->today()->toDateString(),
        ]);
    }

    public function update(Request $request, LibraryBook $book): RedirectResponse
    {
        $user = $this->librarian($request);
        $this->access->authorizeBranch($user, $book->branch_id);
        $book->update($this->bookData($request, $user));

        return back()->with('success', __('Book saved.'));
    }

    public function destroy(Request $request, LibraryBook $book): RedirectResponse
    {
        $this->access->authorizeBranch($this->librarian($request), $book->branch_id);
        if (LibraryLoan::query()->whereIn('copy_id', $book->copies()->select('id'))->exists()) {
            throw ValidationException::withMessages(['message' => __('This book has been lent, so it cannot be deleted. Mark its copies withdrawn instead.')]);
        }
        DB::transaction(function () use ($book): void {
            $book->copies()->get()->each->delete();
            $book->delete();
        });

        return to_route('library.index')->with('success', __('Book deleted.'));
    }

    public function storeCopies(Request $request, LibraryBook $book): RedirectResponse
    {
        $this->access->authorizeBranch($this->librarian($request), $book->branch_id);
        $data = $request->validate([
            'copies' => ['required', 'integer', 'min:1', 'max:'.self::MOST_COPIES],
            'number' => ['nullable', 'string', 'max:30', Rule::unique('library_copies', 'number')->where('tenant_id', $this->tenant()->id)],
        ]);
        DB::transaction(function () use ($book, $data): void {
            if (isset($data['number'])) {
                // The number already written on the book. One copy at a time.
                LibraryCopy::create(['book_id' => $book->id, 'number' => $data['number'], 'status' => 'available']);
            } else {
                $this->addNumbered($book, (int) $data['copies']);
            }
        });

        return back()->with('success', __('Copy added.'));
    }

    public function updateCopy(Request $request, LibraryCopy $copy): RedirectResponse
    {
        $this->access->authorizeBranch($this->librarian($request), $copy->book()->firstOrFail()->branch_id);
        $data = $request->validate(['status' => ['required', Rule::in(LibraryCopy::STATUSES)]]);
        if ($copy->openLoan()->exists()) {
            throw ValidationException::withMessages(['message' => __('This copy is lent out. Take it back or mark it lost from the loan.')]);
        }
        $copy->update($data);

        return back()->with('success', __('Copy saved.'));
    }

    public function destroyCopy(Request $request, LibraryCopy $copy): RedirectResponse
    {
        $this->access->authorizeBranch($this->librarian($request), $copy->book()->firstOrFail()->branch_id);
        if ($copy->loans()->exists()) {
            throw ValidationException::withMessages(['message' => __('This copy has been lent, so it cannot be deleted. Mark it withdrawn instead.')]);
        }
        $copy->delete();

        return back()->with('success', __('Copy deleted.'));
    }

    public function storeLibrarian(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($this->access->canName($user), 403);
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        if (! collect(StaffAccounts::options($this->access->limit($user)))->contains('id', (int) $data['user_id'])) {
            throw ValidationException::withMessages(['user_id' => __('This account is not one of your staff.')]);
        }
        LibraryLibrarian::query()->firstOrCreate(['user_id' => (int) $data['user_id']], ['named_by_name' => $user->name]);

        return back()->with('success', __('Librarian added.'));
    }

    public function destroyLibrarian(Request $request, LibraryLibrarian $librarian): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($this->access->canName($user)
            && collect($this->librarians($user))->contains('id', $librarian->id), 403);
        $librarian->delete();

        return back()->with('success', __('Librarian removed.'));
    }

    private function librarian(Request $request): User
    {
        $user = $this->user($request);
        $this->access->authorize($user);

        return $user;
    }

    /** @return list<array{id: int, name: string}> The librarians this person may remove. */
    private function librarians(User $user): array
    {
        $allowed = collect(StaffAccounts::options($this->access->limit($user)))->keyBy('id');

        return array_values(LibraryLibrarian::query()->get()
            ->filter(fn (LibraryLibrarian $librarian): bool => $allowed->has($librarian->user_id))
            ->map(fn (LibraryLibrarian $librarian): array => ['id' => (int) $librarian->id, 'name' => (string) $allowed[$librarian->user_id]['name']])
            ->sortBy('name')->all());
    }

    /** @return array<string, mixed> */
    private function book(LibraryBook $book): array
    {
        return [
            'id' => $book->id,
            'title' => $book->title,
            'author' => $book->author,
            'category' => $book->category,
            'language' => $book->language,
            'publisher' => $book->publisher,
            'shelf' => $book->shelf,
            'branchId' => $book->branch_id,
            'branch' => $book->branch?->name,
        ];
    }

    /** @return array<string, mixed> */
    private function bookData(Request $request, User $user): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:100'],
            'language' => ['nullable', 'string', 'max:50'],
            'publisher' => ['nullable', 'string', 'max:150'],
            'shelf' => ['nullable', 'string', 'max:50'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $this->tenant()->id)],
        ]);
        // A person limited to a branch cannot put a book elsewhere.
        $data['branch_id'] = $this->access->limit($user) ?? (isset($data['branch_id']) ? (int) $data['branch_id'] : null);

        return $data;
    }

    /** New copies with the next free numbers. Call inside a transaction. */
    private function addNumbered(LibraryBook $book, int $count): void
    {
        $left = $count;
        while ($left > 0) {
            $numbers = $this->numbers->take(FinanceNumbers::LIBRARY_COPY, $left);
            // A number typed by hand may already be taken.
            $used = LibraryCopy::query()->whereIn('number', $numbers)->pluck('number')->all();
            foreach (array_diff($numbers, $used) as $number) {
                LibraryCopy::create(['book_id' => $book->id, 'number' => $number, 'status' => 'available']);
                $left--;
            }
        }
    }
}
