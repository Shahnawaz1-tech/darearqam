<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class TenantContext
{
    /**
     * @var Collection<int, Tenant>
     */
    private Collection $tenants;

    private ?Tenant $currentTenant = null;

    public function __construct(private readonly MadrasaDatabases $databases)
    {
        $this->tenants = new Collection;
        // A worker makes a new context for each job, and the last one may have ended early.
        $this->databases->use(null);
    }

    /**
     * @param  Collection<int, Tenant>  $tenants
     */
    public function initialize(Collection $tenants, ?Tenant $currentTenant): void
    {
        // First, so that a madrasa whose records cannot be opened never becomes the active one.
        $this->databases->use($currentTenant);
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

    /**
     * Work for every madrasa, one after the other. Trouble in one does not keep
     * the others from theirs; it is raised at the end, so the job counts as failed.
     *
     * @param  Closure(Tenant): void  $work
     */
    public function each(Closure $work): void
    {
        [$tenants, $current, $trouble] = [$this->tenants, $this->currentTenant, null];

        foreach (Tenant::query()->lazyById(100) as $madrasa) {
            if ($madrasa->waitsForDatabase()) {
                continue;
            }
            try {
                $this->initialize(new Collection([$madrasa]), $madrasa);
                $work($madrasa);
            } catch (Throwable $exception) {
                report($exception);
                $trouble ??= $exception;
            } finally {
                $this->initialize($tenants, $current);
            }
        }

        if ($trouble !== null) {
            throw $trouble;
        }
    }

    /** Today where the madrasa is. The server clock runs in UTC. */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->current()?->timezone ?: 'Asia/Karachi')->startOfDay();
    }
}
