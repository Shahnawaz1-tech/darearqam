<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Guards the Urdu and Arabic wording, so a new word cannot quietly stay English.
 */
function wordKeys(string $path): array
{
    return array_keys(json_decode((string) file_get_contents(base_path($path)), true, 512, JSON_THROW_ON_ERROR));
}

test('every screen word has Urdu and Arabic', function (string $locale) {
    $missing = array_diff(
        wordKeys('resources/js/i18n/locales/en.json'),
        wordKeys("resources/js/i18n/locales/{$locale}.json"),
    );

    expect(array_values($missing))->toBe([]);
})->with(['ur', 'ar']);

test('the server words are the same set in Urdu and Arabic', function () {
    $urdu = wordKeys('lang/ur.json');
    $arabic = wordKeys('lang/ar.json');

    expect(array_values(array_diff($urdu, $arabic)))->toBe([])
        ->and(array_values(array_diff($arabic, $urdu)))->toBe([]);
});

test('Arabic has every sign-in, password and paging message that Urdu has', function (string $file) {
    expect(array_keys(require base_path("lang/ar/{$file}.php")))
        ->toEqualCanonicalizing(array_keys(require base_path("lang/ur/{$file}.php")));
})->with(['auth', 'pagination', 'passwords']);

test('Arabic has every form error message that Urdu has', function () {
    $keys = fn (string $locale): array => array_keys(Arr::dot(require base_path("lang/{$locale}/validation.php")));

    expect(array_values(array_diff($keys('ur'), $keys('ar'))))->toBe([]);
});

test('the header search answers in Urdu and still finds an action by its English words', function () {
    $owner = User::factory()->create();
    $owner->forceFill(['locale' => 'ur'])->save();
    $tenant = Tenant::create(['name' => 'Words Tenant '.Str::random(6)]);
    $tenant->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);

    $titles = collect(
        $this->actingAs($owner)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->getJson(route('admin.search', ['q' => 'mark attendance', 'category' => 'actions']))
            ->assertOk()
            ->json('results.actions'),
    )->pluck('title');

    expect($titles->all())->toBe(['حاضری لگائیں']);
});
