<?php

namespace App\Support;

use App\Support\Homepage\PublicTenant;

/**
 * Server-rendered metadata for indexable public pages. Pages without it are
 * marked noindex by resources/views/app.blade.php.
 */
final class PublicSeo
{
    /** @return array{title: string, description: string, url: string, image: string|null} */
    public static function for(string $path, string $title, string $description): array
    {
        $base = rtrim((string) config('app.url'), '/');

        return [
            'title' => $title,
            'description' => $description,
            'url' => $base.'/'.ltrim($path, '/'),
            'image' => self::image($base),
        ];
    }

    /**
     * The picture in a shared link. On a madrasa's own website it is that
     * madrasa's logo or nothing, never another madrasa's seal.
     */
    private static function image(string $base): ?string
    {
        $madrasa = PublicTenant::base() === '/madrasa' ? null : PublicTenant::find();

        if ($madrasa === null) {
            return $base.'/pwa-icon-512.png';
        }

        return $madrasa->logo_path ? $base.$madrasa->logoUrl() : null;
    }
}
