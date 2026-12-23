<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

class TenantContext
{
    /**
     * @var Collection<int, Tenant>
     */
    private Collection $tenants;

    private ?Tenant $currentTenant = null;

    public function __construct()
    {
        $this->tenants = new Collection;
    }

    /**
     * @param  Collection<int, Tenant>  $tenants
     */
    public function initialize(Collection $tenants, ?Tenant $currentTenant): void
    {
        $this->tenants = $tenants;
        $this->currentTenant = $currentTenant;
    }

    /**
     * @return Collection<int, Tenant>
     */
    public function tenants(): Collection
    {
        return $this->tenants;
    }

    public function current(): ?Tenant
    {
        return $this->currentTenant;
    }

    /** Today where the madrasa is. The server clock runs in UTC. */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->current()?->timezone ?: 'Asia/Karachi')->startOfDay();
    }
}
