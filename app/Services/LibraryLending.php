<?php

namespace App\Services;

use App\Models\LibraryCopy;
use App\Models\LibraryLoan;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lending a copy and closing the loan. A loan is never removed. No fines.
 * Days are Y-m-d text.
 */
class LibraryLending
{
    /** @param array{student_id: int|null, user_id: int|null, name: string} $borrower */
    public function issue(LibraryCopy $copy, array $borrower, string $borrowedOn, string $dueOn, User $by): LibraryLoan
    {
        try {
            return DB::transaction(function () use ($copy, $borrower, $borrowedOn, $dueOn, $by): LibraryLoan {
                $copy = LibraryCopy::query()->whereKey($copy->id)->lockForUpdate()->firstOrFail();
                if ($copy->status !== 'available') {
                    $this->fail('number', __('This copy is marked lost or withdrawn.'));
                }
                if ($copy->openLoan()->exists()) {
                    $this->fail('number', __('This copy is already lent out.'));
                }

                return LibraryLoan::create([
                    'copy_id' => $copy->id,
                    'student_id' => $borrower['student_id'],
                    'user_id' => $borrower['user_id'],
                    'borrower_name' => $borrower['name'],
                    'borrowed_on' => $borrowedOn,
                    'due_on' => $dueOn,
                    'open_key' => $copy->id,
                    'issued_by_name' => $by->name,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            $this->fail('number', __('This copy is already lent out.'));
        }
    }

    /** The book came back, or it is lost. */
    public function close(LibraryLoan $loan, string $outcome, string $day, User $by): void
    {
        DB::transaction(function () use ($loan, $outcome, $day, $by): void {
            $loan = LibraryLoan::query()->whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if ($loan->returned_on !== null) {
                $this->fail('message', __('This loan is already closed.'));
            }
            if ($day < substr($loan->borrowed_on, 0, 10)) {
                $this->fail('returned_on', __('This day is before the book was lent.'));
            }
            $loan->update(['returned_on' => $day, 'outcome' => $outcome, 'open_key' => null, 'closed_by_name' => $by->name]);
            if ($outcome === 'lost') {
                LibraryCopy::query()->whereKey($loan->copy_id)->firstOrFail()->update(['status' => 'lost']);
            }
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
