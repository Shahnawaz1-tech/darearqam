<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Validation\Rule;

/** The part of the web address that belongs to one madrasa, as in /m/jamia-arqam. */
final class MadrasaAddress
{
    /** Kept free: they are names of this software's own pages, or usual names of servers. */
    public const RESERVED = [
        'admin', 'api', 'app', 'assets', 'auth', 'billing', 'blog', 'cdn', 'dashboard', 'demo', 'dev', 'docs', 'ftp', 'help',
        'login', 'mail', 'platform', 'public', 'register', 'root', 'smtp', 'software', 'staging', 'static',
        'status', 'storage', 'support', 'system', 'test', 'webmail', 'www',
    ];

    public static function clean(mixed $value): string
    {
        return is_string($value) ? mb_strtolower(trim($value)) : '';
    }

    /**
     * @param  Tenant|null  $madrasa  The one it is for. It may keep the address it has.
     * @return list<mixed>
     */
    public static function rules(?Tenant $madrasa = null): array
    {
        $unique = Rule::unique(Tenant::class, 'slug');

        return [
            'string', 'min:3', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
            Rule::notIn(array_diff(self::RESERVED, [$madrasa?->slug])),
            $madrasa === null ? $unique : $unique->ignore($madrasa->id),
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'slug.regex' => __('Use small English letters, numbers and single hyphens only.'),
            'slug.unique' => __('Another madrasa already uses this name.'),
            'slug.not_in' => __('This name is kept for the software itself. Choose another one.'),
        ];
    }
}
