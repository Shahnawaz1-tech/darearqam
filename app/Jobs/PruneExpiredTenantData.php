<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class PruneExpiredTenantData implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(TenantContext $context): void
    {
        $retentionDays = max(1, (int) config('scheduled_tasks.attendance_alert_log_retention_days', 180));
        $cutoff = now()->subDays($retentionDays);
        $originalTenant = $context->current();
        $originalTenants = $context->tenants();

        try {
            Tenant::query()->orderBy('id')->each(function (Tenant $tenant) use ($context, $cutoff): void {
                $context->initialize(new Collection([$tenant]), $tenant);
                DB::table('offline_access_devices')
                    ->where('tenant_id', $tenant->id)
                    ->where('expires_at', '<=', now())
                    ->delete();
                DB::table('attendance_alert_logs')
                    ->where('tenant_id', $tenant->id)
                    ->where('created_at', '<', $cutoff)
                    ->delete();
            });
        } finally {
            $context->initialize($originalTenants, $originalTenant);
        }
    }
}
