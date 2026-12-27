<?php

namespace App\Services;

use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\User;
use App\Support\DomainName;
use App\Tenancy\MadrasaHost;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Own domains of madrasas: added, proved, chosen as the main address, removed. */
class MadrasaDomains
{
    public function __construct(private readonly DnsRecords $dns) {}

    /** Written down only. It opens nothing until check() has found the proof. */
    public function add(Tenant $madrasa, string $typed, User $actor): TenantDomain
    {
        $platform = MadrasaHost::domain();
        $host = DomainName::clean($typed);

        $this->unless($platform !== null, __('Own domains are switched off on this server.'));
        $this->unless(! in_array($madrasa->status, Tenant::NOT_OPEN, true), __('This madrasa is not open, so it cannot have a domain.'));
        $this->unless(DomainName::isValid($host), __('Enter a full domain, for example jamia-example.com.'));
        $this->unless(! DomainName::isWithin($host, $platform) && ! MadrasaHost::isMain($host), __('This address belongs to the platform itself. Enter a domain the madrasa owns.'));

        try {
            return DB::transaction(function () use ($madrasa, $host, $actor): TenantDomain {
                $domain = TenantDomain::query()->create([
                    'tenant_id' => $madrasa->id, 'host' => $host, 'token' => bin2hex(random_bytes(20)),
                    'added_by' => $actor->id, 'added_by_name' => $actor->name,
                ]);
                PlatformAuditLog::record($actor, 'domain_added', $host, [], $madrasa);

                return $domain;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['host' => __('This domain is already in the list.')]);
        }
    }

    /** Looks for the proof in DNS. Only the owner of a domain can put it there. */
    public function check(TenantDomain $domain, User $actor): void
    {
        if ($domain->verified_at !== null) {
            return;
        }

        $found = $this->dns->txt($domain->recordName());
        $domain->forceFill(['checked_at' => now()])->save();

        $this->unless($found !== null, __('DNS did not answer. Try again in a few minutes.'));
        $this->unless(in_array($domain->recordValue(), array_map(trim(...), $found), true), $found === []
            ? __('The record is not there yet. After it is added, it can take some hours until it is seen everywhere.')
            : __('There is a record, but not with the right value. Copy it again from the steps.'));

        DB::transaction(function () use ($domain, $actor): void {
            $locked = TenantDomain::query()->lockForUpdate()->findOrFail($domain->id);
            if ($locked->verified_at === null) {
                $locked->forceFill(['verified_at' => now()])->save();
                PlatformAuditLog::record($actor, 'domain_verified', $locked->host, [], $locked->madrasa);
            }
        });
    }

    /** The address people are sent to. A madrasa has one, or none and uses the platform's. */
    public function prefer(TenantDomain $domain, bool $main, User $actor): void
    {
        DB::transaction(function () use ($domain, $main, $actor): void {
            // Two choices at the same moment must not both win.
            $madrasa = Tenant::query()->lockForUpdate()->findOrFail($domain->tenant_id);
            $locked = TenantDomain::query()->findOrFail($domain->id);
            $this->unless($locked->verified_at !== null, __('Check the domain first.'));

            if ($locked->is_primary === $main) {
                return;
            }

            TenantDomain::query()->where('tenant_id', $madrasa->id)->where('is_primary', true)->update(['is_primary' => false]);
            $locked->forceFill(['is_primary' => $main])->save();
            PlatformAuditLog::record($actor, $main ? 'domain_main' : 'domain_not_main', $locked->host, [], $madrasa);
        });
    }

    public function remove(TenantDomain $domain, User $actor): void
    {
        DB::transaction(function () use ($domain, $actor): void {
            $domain->delete();
            PlatformAuditLog::record($actor, 'domain_removed', $domain->host, [], $domain->madrasa);
        });
    }

    /** @phpstan-assert true $ok */
    private function unless(bool $ok, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['host' => $message]);
        }
    }
}
