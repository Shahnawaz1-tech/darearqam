<?php

namespace App\Models\Concerns;

/** A number people can read and search for, made from the id: "P-000012". Needs a PREFIX. */
trait NumberedById
{
    public function number(): string
    {
        return self::PREFIX.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** The id behind such a number, or null for any other text. */
    public static function idFromNumber(string $text): ?int
    {
        return preg_match('/^'.preg_quote(self::PREFIX, '/').'(\d{1,12})$/i', $text, $found) === 1 ? (int) $found[1] : null;
    }
}
