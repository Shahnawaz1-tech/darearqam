<?php

/** @return array<string, string> */
function screenTexts(string $locale): array
{
    $texts = json_decode((string) file_get_contents(__DIR__."/../../resources/js/i18n/locales/{$locale}.json"), true, flags: JSON_THROW_ON_ERROR);
    $flat = [];
    array_walk_recursive_keys($texts, '', $flat);

    return $flat;
}

/**
 * @param  array<string, mixed>  $texts
 * @param  array<string, string>  $flat
 */
function array_walk_recursive_keys(array $texts, string $prefix, array &$flat): void
{
    foreach ($texts as $key => $text) {
        is_array($text) ? array_walk_recursive_keys($text, "{$prefix}{$key}.", $flat) : $flat[$prefix.$key] = (string) $text;
    }
}

test('screen texts fill their placeholders in every language', function (string $locale) {
    $placeholders = function (string $text): array {
        preg_match_all('/\{(\w+)\}/', $text, $found);
        $names = array_values(array_unique($found[1]));
        sort($names);

        return $names;
    };
    $english = screenTexts('en');
    foreach (screenTexts($locale) as $key => $text) {
        // resources/js/i18n/index.ts fills {name}; {{name}} would show as written.
        expect($text)->not->toContain('{{', "{$locale}: {$key}");
        if (isset($english[$key])) {
            expect($placeholders($text))->toBe($placeholders($english[$key]), "{$locale}: {$key}");
        }
    }
})->with(['en', 'ur', 'ar']);
