<?php

use App\Models\LibraryBook;
use App\Models\LibraryCopy;
use App\Models\LibraryLibrarian;
use App\Models\LibraryLoan;
use App\Models\Tenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    $this->student = $this->mine['main']['student'];
    openAs($this->mine['owner'], $this->mine['tenant']);
});

/** A book with copies, added the way the librarian adds it. */
function addBook(string $title = 'Nahw Meer', int $copies = 2, array $more = []): LibraryBook
{
    test()->post(route('library.books.store'), ['title' => $title, 'copies' => $copies, ...$more])->assertSessionHasNoErrors();

    return LibraryBook::query()->where('title', $title)->sole();
}

function lend(string $number, array $more)
{
    return test()->post(route('library.loans.store'), ['number' => $number, 'borrowed_on' => '2026-12-10', 'due_on' => '2026-12-15', ...$more]);
}

test('books get numbered copies and a number is never used twice', function (): void {
    $book = addBook(copies: 2, more: ['author' => 'Mir Sayyid', 'category' => 'Nahw']);
    expect($book->copies()->orderBy('number')->pluck('number')->all())->toBe(['K-000001', 'K-000002']);

    $add = fn (array $data) => $this->post(route('library.copies.store', $book), $data);
    $add(['copies' => 1, 'number' => 'K-000003'])->assertSessionHasNoErrors();
    $add(['copies' => 1, 'number' => 'K-000001'])->assertSessionHasErrors('number');
    $add(['copies' => 2])->assertSessionHasNoErrors();
    expect($book->copies()->orderBy('number')->pluck('number')->all())->toBe(['K-000001', 'K-000002', 'K-000003', 'K-000004', 'K-000005']);

    $this->get(route('library.index', ['search' => 'K-000004']))->assertInertia(fn (Assert $page) => $page->component('library/index')
        ->where('rows.total', 1)->where('rows.data.0.copies', 5)->where('rows.data.0.available', 5)->where('categories', ['Nahw']));
    $this->get(route('library.index', ['search' => 'nothing']))->assertInertia(fn (Assert $page) => $page->where('rows.total', 0));
});

test('one copy goes to one borrower, comes back, and late ones are listed', function (): void {
    addBook();
    $teacher = member($this->mine['tenant'], Tenant::ROLE_STAFF);

    lend('K-000001', ['student_id' => $this->student->id])->assertSessionHasNoErrors();
    lend('K-000001', ['user_id' => $teacher->id])->assertSessionHasErrors('number');
    lend('K-999999', ['user_id' => $teacher->id])->assertSessionHasErrors('number');
    lend('K-000002', [])->assertSessionHasErrors('student_id');
    lend('K-000002', ['student_id' => $this->student->id, 'user_id' => $teacher->id])->assertSessionHasErrors('student_id');
    lend('K-000002', ['user_id' => User::factory()->create()->id])->assertSessionHasErrors('user_id');
    lend('K-000002', ['user_id' => $teacher->id, 'borrowed_on' => '2026-12-21', 'due_on' => '2026-12-25'])->assertSessionHasErrors('borrowed_on');
    lend('K-000002', ['user_id' => $teacher->id, 'due_on' => '2026-12-09'])->assertSessionHasErrors('due_on');
    lend('K-000002', ['user_id' => $teacher->id, 'due_on' => '2028-01-01'])->assertSessionHasErrors('due_on');
    lend('K-000002', ['user_id' => $teacher->id, 'due_on' => '2026-12-31'])->assertSessionHasNoErrors();

    $this->get(route('library.loans.index', ['show' => 'late']))->assertInertia(fn (Assert $page) => $page->component('library/loans')
        ->where('rows.total', 1)->where('rows.data.0.borrower', $this->student->name)->where('rows.data.0.late', true)->where('lateCount', 1));
    $this->get(route('library.loans.index', ['search' => $teacher->name]))->assertInertia(fn (Assert $page) => $page->where('rows.total', 1)->where('rows.data.0.staff', true));

    $loan = LibraryLoan::query()->whereNotNull('student_id')->sole();
    $this->post(route('library.loans.return', $loan), ['returned_on' => '2026-12-09'])->assertSessionHasErrors('returned_on');
    $this->post(route('library.loans.return', $loan), ['returned_on' => '2026-12-20'])->assertSessionHasNoErrors();
    $this->post(route('library.loans.return', $loan), ['returned_on' => '2026-12-20'])->assertSessionHasErrors('message');
    expect($loan->fresh())->outcome->toBe('returned')->open_key->toBeNull();
    lend('K-000001', ['user_id' => $teacher->id])->assertSessionHasNoErrors();
    $this->get(route('library.loans.index', ['show' => 'closed']))->assertInertia(fn (Assert $page) => $page->where('rows.total', 1));
});

test('lost and lent books are kept on record', function (): void {
    $book = addBook();
    $unused = addBook('Never lent', 1);
    lend('K-000001', ['student_id' => $this->student->id]);
    [$first, $second] = $book->copies()->orderBy('number')->get()->all();

    $this->put(route('library.copies.update', $first), ['status' => 'withdrawn'])->assertSessionHasErrors('message');
    $this->post(route('library.loans.lost', LibraryLoan::sole()), ['returned_on' => '2026-12-20'])->assertSessionHasNoErrors();
    expect($first->fresh()->status)->toBe('lost');
    lend('K-000001', ['student_id' => $this->student->id])->assertSessionHasErrors('number');

    $this->delete(route('library.copies.destroy', $first))->assertSessionHasErrors('message');
    $this->delete(route('library.books.destroy', $book))->assertSessionHasErrors('message');
    $this->put(route('library.copies.update', $first), ['status' => 'available'])->assertSessionHasNoErrors();
    $this->delete(route('library.copies.destroy', $second))->assertSessionHasNoErrors();
    $this->delete(route('library.books.destroy', $unused))->assertRedirect(route('library.index'));
    expect(LibraryBook::count())->toBe(1)->and(LibraryCopy::count())->toBe(1);
    $this->get(route('library.books.show', $book))->assertInertia(fn (Assert $page) => $page->component('library/book')
        ->has('copies', 1)->where('copies.0.everLent', true)->has('history', 1)->where('history.0.outcome', 'lost'));
});

test('only a named librarian or an admin works in the library', function (): void {
    $staff = member($this->mine['tenant'], Tenant::ROLE_STAFF);
    addBook();
    openAs($staff, $this->mine['tenant']);
    $this->get(route('library.index'))->assertForbidden();
    $this->post(route('library.books.store'), ['title' => 'X'])->assertForbidden();
    $this->post(route('library.librarians.store'), ['user_id' => $staff->id])->assertForbidden();

    openAs($this->mine['owner'], $this->mine['tenant']);
    $this->post(route('library.librarians.store'), ['user_id' => $staff->id])->assertSessionHasNoErrors();
    $this->post(route('library.librarians.store'), ['user_id' => $staff->id])->assertSessionHasNoErrors();
    expect(LibraryLibrarian::count())->toBe(1);

    openAs($staff, $this->mine['tenant']);
    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page->where('canName', false)->has('librarians', 0)->has('staff', 0));
    lend('K-000001', ['student_id' => $this->student->id])->assertSessionHasNoErrors();
    $this->post(route('library.librarians.store'), ['user_id' => $staff->id])->assertForbidden();
    $this->delete(route('library.librarians.destroy', LibraryLibrarian::sole()))->assertForbidden();

    openAs($this->mine['accountant'], $this->mine['tenant']);
    $this->get(route('library.loans.index'))->assertForbidden();
    openAs($this->mine['owner'], $this->mine['tenant']);
    $this->delete(route('library.librarians.destroy', LibraryLibrarian::sole()))->assertSessionHasNoErrors();
    openAs($staff, $this->mine['tenant']);
    $this->get(route('library.index'))->assertForbidden();
});

test('a branch keeps its own books and borrowers', function (): void {
    $main = $this->mine['main']['branch']->id;
    $second = $this->mine['second']['branch']->id;
    addBook('Main book', 1, ['branch_id' => $main]);
    $theirs = addBook('Second book', 1, ['branch_id' => $second]);
    addBook('Shared book', 1);

    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page->where('rows.total', 1)->has('branches', 0));
    $this->get(route('library.books.show', $theirs))->assertForbidden();
    $this->put(route('library.books.update', $theirs), ['title' => 'Mine now'])->assertForbidden();
    lend('K-000002', ['student_id' => $this->student->id])->assertSessionHasErrors('number');
    lend('K-000001', ['student_id' => $this->mine['second']['student']->id])->assertSessionHasErrors('student_id');
    lend('K-000001', ['user_id' => $this->mine['second']['admin']->id])->assertSessionHasErrors('user_id');
    addBook('Added here', 1, ['branch_id' => $second]);
    expect(LibraryBook::where('title', 'Added here')->value('branch_id'))->toBe($main);
});

test('another madrasa cannot be reached', function (): void {
    $other = moneyMadrasa('Other');
    openAs($other['owner'], $other['tenant']);
    $theirs = addBook('Theirs', 2);
    lend('K-000001', ['student_id' => $other['main']['student']->id])->assertSessionHasNoErrors();
    $theirCopy = $theirs->copies()->orderByDesc('number')->first();
    $theirLoan = LibraryLoan::sole();

    openAs($this->mine['owner'], $this->mine['tenant']);
    $this->get(route('library.index'))->assertInertia(fn (Assert $page) => $page->where('rows.total', 0));
    $this->get(route('library.books.show', $theirs))->assertNotFound();
    $this->delete(route('library.books.destroy', $theirs))->assertNotFound();
    $this->put(route('library.copies.update', $theirCopy), ['status' => 'lost'])->assertNotFound();
    $this->post(route('library.loans.return', $theirLoan), ['returned_on' => '2026-12-20'])->assertNotFound();
    lend('K-000002', ['student_id' => $this->student->id])->assertSessionHasErrors('number');

    // Numbers are one series per madrasa.
    expect(addBook('Ours', 1)->copies()->value('number'))->toBe('K-000001');
    lend('K-000001', ['student_id' => $other['main']['student']->id])->assertSessionHasErrors('student_id');
    lend('K-000001', ['user_id' => $other['owner']->id])->assertSessionHasErrors('user_id');
    $this->post(route('library.librarians.store'), ['user_id' => $other['owner']->id])->assertSessionHasErrors('user_id');
    $this->post(route('library.books.store'), ['title' => 'X', 'branch_id' => $other['main']['branch']->id])->assertSessionHasErrors('branch_id');
});
