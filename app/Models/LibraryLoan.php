<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One lending of one copy, to a student or to a member of staff.
 * Days are plain Y-m-d text.
 *
 * @property int $id
 * @property int $copy_id
 * @property int|null $student_id
 * @property int|null $user_id
 * @property string $borrower_name
 * @property string $borrowed_on
 * @property string $due_on
 * @property string|null $returned_on
 * @property string|null $outcome
 * @property int|null $open_key
 * @property string|null $issued_by_name
 * @property string|null $closed_by_name
 */
class LibraryLoan extends TenantOwnedModel
{
    protected $fillable = [
        'copy_id', 'student_id', 'user_id', 'borrower_name', 'borrowed_on', 'due_on', 'returned_on',
        'outcome', 'open_key', 'issued_by_name', 'closed_by_name',
    ];

    protected function casts(): array
    {
        return ['copy_id' => 'integer', 'student_id' => 'integer', 'user_id' => 'integer'];
    }

    /**
     * Books still out.
     *
     * @param  Builder<LibraryLoan>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('returned_on');
    }

    /** @return BelongsTo<LibraryCopy, $this> */
    public function copy(): BelongsTo
    {
        return $this->belongsTo(LibraryCopy::class, 'copy_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
