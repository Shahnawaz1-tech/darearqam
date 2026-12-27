<?php

namespace App\Models;

use App\Models\Concerns\OnPlatform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An account madrasas pay the platform owner into: a bank, or a wallet such as
 * JazzCash. Not to be mixed up with PaymentAccount, where parents pay fees.
 *
 * @property int $id
 * @property string $name
 * @property string $account_title
 * @property string|null $account_number
 * @property string|null $iban
 * @property string|null $updated_by_name
 * @property Carbon|null $updated_at
 */
class PlatformAccount extends Model
{
    use OnPlatform;

    public const DETAILS = ['name', 'account_title', 'account_number', 'iban'];

    protected $fillable = [...self::DETAILS, 'updated_by_name'];

    /** @return list<array<string, mixed>> what a madrasa is shown when it wants to pay */
    public static function forPayer(): array
    {
        return array_values(self::query()->orderBy('id')->get()
            ->map(fn (self $account): array => $account->only(['id', ...self::DETAILS]))->all());
    }
}
