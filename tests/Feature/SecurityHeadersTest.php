<?php

use App\Models\Tenant;
use App\Models\User;
use App\Support\ContentPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

afterEach(fn () => Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR));

/** The rules of a policy, by name. */
function policyOf(?string $header): array
{
    return collect(explode('; ', (string) $header))->mapWithKeys(fn (string $rule): array => [strtok($rule, ' ') => explode(' ', $rule)])->all();
}

/** Signs someone in who owns a madrasa of the shared address. */
function safeOwner(): User
{
    $owner = User::factory()->create();
    $owner->forceFill(['registration_status' => 'approved'])->save();
    Tenant::create(['name' => 'Safe'])->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);

    return $owner;
}

test('every answer tells the browser to be careful, also a page that does not exist and an API answer', function () {
    foreach ([$this->get('/login')->assertOk(), $this->get('/no-such-page')->assertNotFound(), $this->postJson('/api/offline/sync'), $this->get('/up')->assertOk()] as $answer) {
        $answer->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')->assertHeader('Permissions-Policy')
            ->assertHeaderMissing('Strict-Transport-Security');
    }
});

test('the header stays small enough for a web server', function () {
    $headers = $this->get('/login')->assertOk()->headers;

    // nginx takes 4 to 8 KB. All the files of a page named there were 19 KB, and it answered 502.
    expect(substr_count((string) $headers->get('Link'), 'rel='))->toBeLessThanOrEqual(10)
        ->and(strlen((string) $headers))->toBeLessThan(4096);
});

test('only scripts of this answer run, and other sites cannot show the page inside theirs', function () {
    $one = $this->get('/login');
    $two = $this->get('/login');
    $rules = policyOf($one->headers->get('Content-Security-Policy'));

    expect($rules['script-src'])->not->toContain("'unsafe-inline'")->not->toContain("'unsafe-eval'")
        ->and($rules['frame-ancestors'])->toBe(['frame-ancestors', "'self'"])->and($rules['object-src'])->toBe(['object-src', "'none'"])
        ->and($rules['form-action'])->toBe(['form-action', "'self'"])
        ->and($one->headers->get('Content-Security-Policy'))->not->toBe($two->headers->get('Content-Security-Policy'));

    // Every script written into the page carries the word the header asks for.
    preg_match("/'nonce-([^']+)'/", implode(' ', $rules['script-src']), $word);
    preg_match_all('/<script(?![^>]*application\/json)[^>]*>/', (string) $one->getContent(), $scripts);
    expect($scripts[0])->not->toBeEmpty()->each->toContain('nonce="'.$word[1].'"');
});

test('no page has a script on an element that the policy would refuse', function () {
    $found = collect(File::allFiles(resource_path('views')))
        ->flatMap(fn ($file) => preg_match_all('/\son[a-z]+="([^"]*)"/', $file->getContents(), $on) ? $on[1] : [])->unique()->values();
    $policy = ContentPolicy::for('word');

    expect($found)->not->toBeEmpty();
    $found->each(fn (string $code) => expect($policy)->toContain("'sha256-".base64_encode(hash('sha256', $code, true))."'"));

    // And no script stands in a page without the word.
    $bare = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => preg_match('/<script(?![^>]*nonce=)/', $file->getContents()) === 1)->map(fn ($file) => $file->getFilename());
    expect($bare->values()->all())->toBe([]);
});

test('an answer with a rule of its own keeps it, and a download gets no page policy', function () {
    Route::get('/__file', fn () => response('x', 200, ['Content-Type' => 'application/pdf']));
    Route::get('/__own', fn () => response('<p>x</p>', 200, ['Content-Type' => 'text/html', 'Content-Security-Policy' => 'sandbox', 'Referrer-Policy' => 'no-referrer']));

    $this->get('/__file')->assertHeaderMissing('Content-Security-Policy')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get('/__own')->assertHeader('Content-Security-Policy', 'sandbox')->assertHeader('Referrer-Policy', 'no-referrer');
});

test('the policy can be only watched, or switched off', function () {
    config(['security.content_policy' => 'report']);
    $this->get('/login')->assertHeaderMissing('Content-Security-Policy')->assertHeader('Content-Security-Policy-Report-Only');
    config(['security.content_policy' => 'off']);
    $this->get('/login')->assertHeaderMissing('Content-Security-Policy')->assertHeaderMissing('Content-Security-Policy-Report-Only')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
});

test('live updates are allowed only from the server that sends them', function () {
    config(['broadcasting.connections.reverb.key' => null]);
    expect(policyOf(ContentPolicy::for('w'))['connect-src'])->toBe(['connect-src', "'self'"]);
    config(['broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.options.host' => 'live.example.com', 'broadcasting.connections.reverb.options.port' => 443]);
    expect(policyOf(ContentPolicy::for('w'))['connect-src'])->toBe(['connect-src', "'self'", 'wss://live.example.com:443', 'ws://live.example.com:443']);
});

test('a browser is told to stay with https only after it came over https', function () {
    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age='.(60 * 60 * 24 * 180));
    config(['security.https_only_seconds' => 0]);
    $this->get('https://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
});

test('only the named proxy is believed about the visitor, and never about the host name', function () {
    Route::get('/__who', fn (Request $request) => [$request->ip(), $request->isSecure(), $request->getHost()]);
    $said = ['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'attacker.example'];
    $from = fn (string $address) => $this->withServerVariables(['REMOTE_ADDR' => $address])->getJson('http://madrasa.example/__who', $said)->json();

    expect($from('10.0.0.2'))->toBe(['10.0.0.2', false, 'madrasa.example']);

    config(['trustedproxy.proxies' => '10.0.0.2, 10.0.0.3']);
    expect($from('10.0.0.2'))->toBe(['203.0.113.9', true, 'madrasa.example'])
        ->and($from('198.51.100.7'))->toBe(['198.51.100.7', false, 'madrasa.example']);
});

test('a host name nobody registered gets no page and no email with a link to it', function () {
    Notification::fake();
    Mail::fake();
    config(['app.url' => 'https://madrasa.example', 'madrasa.domain' => null, 'security.known_hosts_only' => true]);
    $owner = safeOwner();

    $this->get('https://attacker.example/login')->assertNotFound();
    $this->post('https://attacker.example/forgot-password', ['email' => $owner->email])->assertNotFound();
    $this->postJson('https://attacker.example/api/offline/sync')->assertNotFound();
    Notification::assertNothingSent();

    $this->get('https://madrasa.example/login')->assertOk();
    $this->get('https://www.madrasa.example/login')->assertOk();
    $this->post('https://madrasa.example/forgot-password', ['email' => $owner->email])->assertRedirect();
    Notification::assertSentTimes(ResetPassword::class, 1);
});

test('a server whose address was never filled in still answers', function () {
    config(['app.url' => 'http://localhost', 'madrasa.domain' => null, 'security.known_hosts_only' => true]);
    $this->get('http://192.0.2.10/login')->assertOk();
});
