<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class MarkOverdueFeeInvoices implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(TenantContext $context): void
    {
        $context->each(function (Tenant $tenant): void {
            $now = now();
            DB::table('student_fee_invoices')
                ->where('tenant_id', $tenant->id)
                ->whereIn('status', ['pending', 'partial'])
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', $now->toDateString())
                ->whereNull('overdue_at')
                ->update(['overdue_at' => $now, 'updated_at' => $now]);
        });
    }
}
