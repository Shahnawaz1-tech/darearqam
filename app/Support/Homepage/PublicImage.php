<?php

namespace App\Support\Homepage;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class PublicImage
{
    private const MAX_WIDTH = 1920;

    /** @return list<string> */
    public static function rules(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'];
    }

    /**
     * Store an upload as a resized WebP. Re-encoding also drops metadata such
     * as GPS position. Keeps the original file when GD cannot read it.
     */
    public static function store(UploadedFile $file, int $tenantId): string
    {
        $directory = "tenants/{$tenantId}/website";
        $source = function_exists('imagewebp') ? @imagecreatefromstring((string) $file->get()) : false;

        if ($source !== false) {
            if (imagesx($source) > self::MAX_WIDTH) {
                $source = imagescale($source, self::MAX_WIDTH) ?: $source;
            }
            imagepalettetotruecolor($source);
            imagesavealpha($source, true);
            ob_start();
            imagewebp($source, null, 82);
            $path = $directory.'/'.Str::uuid().'.webp';

            if (Storage::disk('public')->put($path, (string) ob_get_clean())) {
                return $path;
            }
        }

        $path = $file->store($directory, 'public');

        if (! is_string($path)) {
            throw new RuntimeException('The image could not be stored.');
        }

        return $path;
    }

    public static function url(?string $path): ?string
    {
        return $path ? '/storage/'.ltrim($path, '/') : null;
    }
}
