<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The file name of a person's photo. It holds the time of the upload, so of two
 * photos the newer one is known without opening the files or asking the disk.
 */
final class PhotoName
{
    public static function make(string $extension): string
    {
        return Str::uuid7(now()).'.'.$extension;
    }

    /** The upload in milliseconds. A photo from before the names held it counts as the oldest: 0. */
    public static function time(?string $path): int
    {
        $name = pathinfo((string) $path, PATHINFO_FILENAME);

        return Str::isUuid($name, 7) ? (int) hexdec(substr(str_replace('-', '', $name), 0, 12)) : 0;
    }
}
