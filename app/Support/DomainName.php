<?php

namespace App\Support;

/** A domain as people type or paste it, brought into the one form that is saved. */
final class DomainName
{
    /** "https://Example.com/page" becomes "example.com". An Urdu or Arabic name becomes its xn-- form. */
    public static function clean(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $host = preg_replace(['#^[a-z][a-z0-9+.-]*://#', '#[/?\#].*$#s', '#:\d+$#'], '', mb_strtolower(trim($value))) ?? '';
        $host = rtrim($host, '.');

        if (preg_match('/[^\x00-\x7F]/', $host) === 1 && function_exists('idn_to_ascii')) {
            $host = idn_to_ascii($host) ?: $host;
        }

        return $host;
    }

    /** A full name such as "example.com": not one word, not a number address. */
    public static function isValid(string $host): bool
    {
        return strlen($host) <= 253
            && preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/D', $host) === 1;
    }

    /** Whether it is that domain or a name under it. */
    public static function isWithin(string $host, string $domain): bool
    {
        return $host === $domain || str_ends_with($host, ".{$domain}");
    }
}
