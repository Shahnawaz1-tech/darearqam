<?php

namespace App\Support;

/**
 * Server-rendered metadata for indexable public pages. Pages without it are
 * marked noindex by resources/views/app.blade.php.
 */
final class PublicSeo
{
    /** @return array{title: string, description: string, url: string, image: string} */
    public static function for(string $path, string $title, string $description): array
    {
        $base = rtrim((string) config('app.url'), '/');

        return [
            'title' => $title,
            'description' => $description,
            'url' => $base.'/'.ltrim($path, '/'),
            'image' => $base.'/pwa-icon-512.png',
        ];
    }
}
