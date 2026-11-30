<?php

namespace App\Support;

class SafeCsv
{
    /**
     * @param  array<int, mixed>  $row
     * @return array<int, mixed>
     */
    public static function row(array $row): array
    {
        return array_map(static function (mixed $value): mixed {
            if (! is_string($value)) {
                return $value;
            }

            return preg_match('/^(?:[\x00-\x20]|\xEF\xBB\xBF)*[=+\-@]/u', $value) === 1
                ? "'".$value
                : $value;
        }, $row);
    }
}
