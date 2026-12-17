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

class MarkOverdueFeeInvoices implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(TenantContext $context): void
    {
        $originalTenant = $context->current();
        $originalTenants = $context->tenants();

        try {
            Tenant::query()->orderBy('id')->each(function (Tenant $tenant) use ($context): void {
                $context->initialize(new Collection([$tenant]), $tenant);
                $now = now();
                DB::table('student_fee_invoices')
                    ->where('tenant_id', $tenant->id)
                    ->whereIn('status', ['pending', 'partial'])
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', $now->toDateString())
                    ->whereNull('overdue_at')
                    ->update(['overdue_at' => $now, 'updated_at' => $now]);
            });
        } finally {
            $context->initialize($originalTenants, $originalTenant);
        }
    }
}
