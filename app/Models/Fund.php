<?php

namespace App\Models;

/**
 * A separate pot of money. Zakat and other funds never mix with the rest.
 *
 * @property int $id
 * @property string $kind
 * @property int $opening_cash
 * @property int $opening_bank
 */
class Fund extends TenantOwnedModel
{
    public const GENERAL = 'general';

    public const KINDS = ['general', 'zakat', 'wajib_sadaqat', 'nafl_sadaqat', 'atiyat'];

    /**
     * Nothing is paid out of these until the mufti's answers are in
     * docs/PROGRESS.md and the rules are built from them.
     */
    public const LOCKED = ['zakat', 'wajib_sadaqat'];

    protected $fillable = ['kind', 'opening_cash', 'opening_bank'];

    protected $attributes = ['opening_cash' => 0, 'opening_bank' => 0];

    protected function casts(): array
    {
        return ['opening_cash' => 'integer', 'opening_bank' => 'integer'];
    }

    public static function forKind(string $kind): self
    {
        return self::query()->firstOrCreate(['kind' => $kind]);
    }

    /** @return list<string> Funds that can pay for something. */
    public static function spendable(): array
    {
        return array_values(array_diff(self::KINDS, self::LOCKED));
    }

    public static function label(string $kind): string
    {
        return match ($kind) {
            'zakat' => __('Zakat'),
            'wajib_sadaqat' => __('Wajib sadaqat'),
            'nafl_sadaqat' => __('Nafl sadaqat'),
            'atiyat' => __('Donations (atiyat)'),
            default => __('General fund'),
        };
    }
}
