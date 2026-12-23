<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Money rows are never deleted. A wrong one is cancelled or reversed with a
 * reason, so the books always show what happened. Demo rows may go.
 */
trait KeepsMoneyRecords
{
    protected static function bootKeepsMoneyRecords(): void
    {
        static::deleting(function (Model $model): void {
            if (! $model->getAttribute('is_demo')) {
                throw new LogicException('Financial records are cancelled with a reason, never deleted.');
            }
        });
    }
}
