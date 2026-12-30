<?php

namespace App\Support;

/**
 * What the browser may load on a page, and where a form on it may go. Should text of
 * somebody ever end up in a page as code, the browser refuses to run it.
 */
final class ContentPolicy
{
    /** The only scripts that stand on an element: the print button, and a picture that is missing. */
    private const ON_ELEMENTS = ['window.print()', 'this.remove()', "this.style.visibility='hidden'"];

    /** The maps a madrasa can put on its website; see HomepageSettings. */
    private const MAPS = 'https://www.google.com https://maps.google.com https://www.openstreetmap.org';

    /**
     * @param  string  $nonce  The word of this one answer. A script without it does not run.
     * @param  string|null  $formTo  An address outside this site that a form on this page is sent to.
     */
    public static function for(string $nonce, ?string $formTo = null): string
    {
        $here = self::origin((string) config('app.url'));
        $hashes = array_map(fn (string $code): string => "'sha256-".base64_encode(hash('sha256', $code, true))."'", self::ON_ELEMENTS);

        $rules = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", "'unsafe-hashes'", ...$hashes],
            // Windows, menus and messages place themselves with styles on the element.
            'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'],
            'font-src' => ["'self'", 'data:', 'https://fonts.gstatic.com'],
            // The main address too: a madrasa's own address can show pictures from it.
            'img-src' => ["'self'", 'data:', 'blob:', $here],
            'media-src' => ["'self'", 'blob:'],
            'connect-src' => ["'self'", ...self::liveUpdates()],
            'frame-src' => ["'self'", self::MAPS],
            'worker-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            // A payment page may send the visitor on to another page of its own.
            'form-action' => ["'self'", ...($formTo === null ? [] : ['https:', self::origin($formTo)])],
            'frame-ancestors' => ["'self'"],
        ];

        return implode('; ', array_map(
            fn (string $name, array $from): string => $name.' '.implode(' ', array_filter($from)), array_keys($rules), $rules,
        ));
    }

    /** @return list<string> The server that tells open pages about news at once, when there is one. */
    private static function liveUpdates(): array
    {
        if (! config('broadcasting.connections.reverb.key')) {
            return [];
        }

        $host = config('broadcasting.connections.reverb.options.host') ?: request()->getHost();
        $port = (int) config('broadcasting.connections.reverb.options.port');

        return ["wss://{$host}:{$port}", "ws://{$host}:{$port}"];
    }

    private static function origin(string $address): ?string
    {
        $parts = parse_url($address);

        return isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ":{$parts['port']}" : '')
            : null;
    }
}
