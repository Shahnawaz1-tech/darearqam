<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\LibraryLoan;
use App\Support\OwnStudents;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The books a student or a member of staff borrowed. */
class MyLibraryController extends Controller
{
    use ActsInMadrasa;

    public function index(Request $request, OwnStudents $own): Response
    {
        $today = $this->today()->toDateString();

        return Inertia::render('my-library', [
            'rows' => $own->loans($this->user($request))->with(['copy:id,number,book_id', 'copy.book:id,title,author'])
                // Books still out first.
                ->orderByRaw('case when returned_on is null then 0 else 1 end')->latest('borrowed_on')->latest('id')
                ->paginate(25)->through(fn (LibraryLoan $loan): array => [
                    'id' => $loan->id,
                    'title' => (string) $loan->copy?->book?->title,
                    'author' => $loan->copy?->book?->author,
                    'number' => (string) $loan->copy?->number,
                    'borrowedOn' => substr($loan->borrowed_on, 0, 10),
                    'dueOn' => substr($loan->due_on, 0, 10),
                    'returnedOn' => $loan->returned_on === null ? null : substr($loan->returned_on, 0, 10),
                    'outcome' => $loan->outcome,
                    'late' => $loan->returned_on === null && substr($loan->due_on, 0, 10) < $today,
                ]),
        ]);
    }
}
