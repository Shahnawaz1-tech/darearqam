<?php

use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\User;
use App\Services\DnsRecords;
use App\Support\DomainName;
use App\Tenancy\MadrasaHost;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['app.url' => 'https://platform.test', 'madrasa.domain' => 'platform.test', 'madrasa.public_tenant_id' => null]);
    app()->instance(DnsRecords::class, new FakeDnsRecords);
    // The pages are opened at the main address, not at the test server's own name.
    URL::useOrigin('https://platform.test');
    $this->madrasa = Tenant::create(['name' => 'North']);
    $this->boss = User::factory()->create();
    $this->boss->forceFill(['is_platform_admin' => true])->save();
    $this->actingAs($this->boss);
});

/** A DNS reader that asks nobody. The controller keeps it for the whole test, so its answer changes, not the reader. */
class FakeDnsRecords extends DnsRecords
{
    /** @var list<string> */
    public array $asked = [];

    /** @var list<string>|null */
    public ?array $records = [];

    public function txt(string $name): ?array
    {
        $this->asked[] = $name;

        return $this->records;
    }
}

/** What DNS answers from now on. Null: it does not answer. */
function dnsSays(?array $records): void
{
    app(DnsRecords::class)->records = $records;
}

function addDomain(string $host = 'jamia.example'): TenantDomain
{
    test()->post(route('platform.domains.store'), ['tenant_id' => test()->madrasa->id, 'host' => $host])->assertRedirect()->assertSessionHasNoErrors();

    return TenantDomain::query()->latest('id')->firstOrFail();
}

test('a domain is written down, proved, made the main address and removed', function () {
    $domain = addDomain(' https://Jamia.Example/page?x=1 ');
    expect($domain->host)->toBe('jamia.example')->and($domain->verified_at)->toBeNull()
        ->and($domain->token)->toMatch('/^[0-9a-f]{40}$/')->and($domain->token)->not->toBe(addDomain('second.example')->token);
    $this->get('https://jamia.example/login')->assertNotFound();

    dnsSays([]);
    $check = fn () => $this->post(route('platform.domains.check', $domain));
    $check()->assertSessionHasErrors(['host' => 'The record is not there yet. After it is added, it can take some hours until it is seen everywhere.']);
    expect(app(DnsRecords::class)->asked)->toBe(['_madrasa-verify.jamia.example'])->and($domain->fresh()->checked_at)->not->toBeNull();
    dnsSays(['v=spf1 -all', 'madrasa-verify=somethingelse']);
    $check()->assertSessionHasErrors(['host' => 'There is a record, but not with the right value. Copy it again from the steps.']);
    dnsSays(null);
    $check()->assertSessionHasErrors(['host' => 'DNS did not answer. Try again in a few minutes.']);
    $this->patch(route('platform.domains.update', $domain), ['main' => true])->assertSessionHasErrors('host');
    expect($domain->fresh()->verified_at)->toBeNull()->and($domain->fresh()->is_primary)->toBeFalse();
    $this->get('https://jamia.example/login')->assertNotFound();

    dnsSays(['v=spf1 -all', "madrasa-verify={$domain->token}"]);
    $check()->assertSessionHasNoErrors();
    $check()->assertSessionHasNoErrors();
    $this->patch(route('platform.domains.update', $domain), ['main' => true])->assertSessionHasNoErrors();
    expect(MadrasaHost::of($this->madrasa))->toBe('jamia.example');

    $this->delete(route('platform.domains.destroy', $domain))->assertSessionHasNoErrors();
    expect(MadrasaHost::of($this->madrasa))->toBe('north.platform.test')->and(MadrasaHost::find('jamia.example'))->toBeNull();

    // Once each, with the name of the domain and of the madrasa.
    $log = PlatformAuditLog::query()->where('note', 'jamia.example')->orderBy('id')->get();
    expect($log->pluck('action')->all())->toBe(['domain_added', 'domain_verified', 'domain_main', 'domain_removed'])
        ->and($log->pluck('tenant_id')->unique()->all())->toBe([$this->madrasa->id])
        ->and($log->pluck('actor_id')->unique()->all())->toBe([$this->boss->id])
        ->and(array_diff($log->pluck('action')->all(), PlatformAuditLog::GROUPS['website']))->toBe([]);
});

test('a madrasa has one main address at a time', function () {
    [$first, $second] = [addDomain('one.example'), addDomain('two.example')];
    TenantDomain::query()->update(['verified_at' => now()]);
    foreach ([$first, $second, $second] as $domain) {
        $this->patch(route('platform.domains.update', $domain), ['main' => true])->assertSessionHasNoErrors();
    }
    expect(TenantDomain::query()->where('is_primary', true)->pluck('host')->all())->toBe(['two.example'])
        ->and(PlatformAuditLog::query()->where('action', 'domain_main')->count())->toBe(2);

    $this->patch(route('platform.domains.update', $second), ['main' => false])->assertSessionHasNoErrors();
    expect(MadrasaHost::of($this->madrasa))->toBe('north.platform.test');
});

test('a name that cannot be a domain of a madrasa is refused', function (string $host) {
    $this->post(route('platform.domains.store'), ['tenant_id' => $this->madrasa->id, 'host' => $host])->assertSessionHasErrors('host');
    expect(TenantDomain::query()->count())->toBe(0);
})->with([
    'empty' => '', 'one word' => 'jamia', 'localhost' => 'localhost', 'number address' => '192.168.1.5', 'short number address' => '127.1',
    'underscore' => 'a_b.example', 'hyphen first' => '-a.example', 'spaces' => 'jamia example.com', 'two dots' => 'jamia..example', 'star' => '*.example.com',
    'the platform' => 'platform.test', 'the platform with www' => 'www.platform.test', 'under the platform' => 'south.platform.test', 'too long' => str_repeat('a', 64).'.example',
]);

test('one domain belongs to one madrasa, and only to an open one', function () {
    addDomain();
    $other = Tenant::create(['name' => 'South']);
    $this->post(route('platform.domains.store'), ['tenant_id' => $other->id, 'host' => 'JAMIA.example'])->assertSessionHasErrors(['host' => 'This domain is already in the list.']);
    $other->forceFill(['status' => Tenant::STATUS_DELETED])->save();
    $this->post(route('platform.domains.store'), ['tenant_id' => $other->id, 'host' => 'south.example'])->assertSessionHasErrors('host');
    expect(TenantDomain::query()->count())->toBe(1);
});

test('the page shows every address and what is still needed', function () {
    $domain = addDomain();
    Tenant::create(['name' => 'Waiting'])->forceFill(['status' => Tenant::STATUS_PENDING])->save();

    $this->get(route('platform.domains.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('platform/domains')
        ->where('domain', 'platform.test')->has('domains', 1)->where('domains.0.verified', false)
        ->where('domains.0.record.name', '_madrasa-verify.jamia.example')->where('domains.0.record.value', "madrasa-verify={$domain->token}")
        ->has('madrasas.data', 1)->where('madrasas.data.0.address', 'https://north.platform.test/')->has('choices', 1));
    $this->get(route('platform.domains.index', ['search' => '%']))->assertInertia(fn (Assert $page) => $page->has('madrasas.data', 0));
    $this->get(route('platform.madrasas.show', $this->madrasa))->assertInertia(fn (Assert $page) => $page
        ->where('madrasa.web_address', 'https://north.platform.test/')->where('madrasa.own_address', true)->where('madrasa.website_open', false));
});

test('without a platform domain the page says so and nothing can be added', function () {
    config(['madrasa.domain' => null]);

    $this->get(route('platform.domains.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('domain', null)->has('choices', 0)
        ->where('madrasas.data.0.address', url('m/north')));
    $this->post(route('platform.domains.store'), ['tenant_id' => $this->madrasa->id, 'host' => 'jamia.example'])->assertSessionHasErrors('host');
});

test('only the owner of the platform reaches it', function (string $who) {
    $domain = addDomain();
    $person = User::factory()->create();
    if (in_array($who, ['billing', 'support'], true)) {
        $person->forceFill(['platform_role' => $who, 'two_factor_secret' => encrypt('SECRETSECRET2345'), 'two_factor_confirmed_at' => now()])->save();
    } else {
        $this->madrasa->users()->attach($person->id, ['role' => $who]);
    }
    $this->actingAs($person);

    $this->get(route('platform.domains.index'))->assertForbidden();
    $this->post(route('platform.domains.store'), ['tenant_id' => $this->madrasa->id, 'host' => 'x.example'])->assertForbidden();
    $this->post(route('platform.domains.check', $domain))->assertForbidden();
    $this->patch(route('platform.domains.update', $domain), ['main' => true])->assertForbidden();
    $this->delete(route('platform.domains.destroy', $domain))->assertForbidden();
    expect(TenantDomain::query()->count())->toBe(1);
})->with(['billing', 'support', Tenant::ROLE_OWNER, Tenant::ROLE_STUDENT]);

test('a typed domain is brought into one form', function () {
    expect(DomainName::clean('HTTPS://Example.COM:8443/a/b?c#d'))->toBe('example.com')
        ->and(DomainName::clean('example.com.'))->toBe('example.com')
        ->and(DomainName::clean(null))->toBe('')->and(DomainName::clean(['x']))->toBe('')
        ->and(DomainName::isValid('xn--mgbai9azgqp6j.com'))->toBeTrue()
        ->and(DomainName::isValid("example.com\n"))->toBeFalse();
});

test('the table is not undone while a madrasa has a domain', function () {
    $migration = require database_path('migrations/2028_01_09_000001_add_tenant_domains.php');
    $domain = addDomain();
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    $domain->delete();
    $migration->down();
    $migration->up();
    expect(TenantDomain::query()->count())->toBe(0);
});
