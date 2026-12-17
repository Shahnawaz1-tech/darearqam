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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RefreshHifzMonthlySummaries implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly ?string $month = null) {}

    public function handle(TenantContext $context): void
    {
        $month = $this->month ?? now()->subMonthNoOverflow()->format('Y-m');
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();
        $originalTenant = $context->current();
        $originalTenants = $context->tenants();

        try {
            Tenant::query()->orderBy('id')->each(function (Tenant $tenant) use ($context, $month, $start, $end): void {
                $context->initialize(new Collection([$tenant]), $tenant);
                $rows = DB::table('hifz_logs')
                    ->where('tenant_id', $tenant->id)
                    ->where('status', 'completed')
                    ->whereBetween('date', [$start, $end])
                    ->groupBy('student_id')
                    ->selectRaw('student_id')
                    ->selectRaw("SUM(CASE WHEN type = 'sabaq' THEN 1 ELSE 0 END) as sabaq_count")
                    ->selectRaw("SUM(CASE WHEN type = 'sabqi' THEN 1 ELSE 0 END) as sabqi_count")
                    ->selectRaw("SUM(CASE WHEN type = 'manzil' THEN 1 ELSE 0 END) as manzil_count")
                    ->selectRaw("SUM(CASE WHEN grade = 'excellent' THEN 1 ELSE 0 END) as excellent_count")
                    ->selectRaw("SUM(CASE WHEN grade = 'good' THEN 1 ELSE 0 END) as good_count")
                    ->selectRaw("SUM(CASE WHEN grade = 'needs_work' THEN 1 ELSE 0 END) as needs_work_count")
                    ->selectRaw('COUNT(DISTINCT CASE WHEN para_completed = 1 AND para IS NOT NULL THEN para END) as completed_paras')
                    ->get();

                $studentIds = $rows->pluck('student_id')->all();
                $staleSummaries = DB::table('student_hifz_monthly_summaries')
                    ->where('tenant_id', $tenant->id)
                    ->where('month', $month);
                if ($studentIds === []) {
                    $staleSummaries->delete();
                } else {
                    $staleSummaries->whereNotIn('student_id', $studentIds)->delete();
                }

                foreach ($rows as $row) {
                    $key = [
                        'tenant_id' => $tenant->id,
                        'student_id' => $row->student_id,
                        'month' => $month,
                    ];
                    $values = [
                        'sabaq_count' => (int) $row->sabaq_count,
                        'sabqi_count' => (int) $row->sabqi_count,
                        'manzil_count' => (int) $row->manzil_count,
                        'excellent_count' => (int) $row->excellent_count,
                        'good_count' => (int) $row->good_count,
                        'needs_work_count' => (int) $row->needs_work_count,
                        'completed_paras' => (int) $row->completed_paras,
                    ];
                    $summary = DB::table('student_hifz_monthly_summaries')->where($key)->first();
                    if ($summary === null) {
                        DB::table('student_hifz_monthly_summaries')->insert($key + $values + [
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        continue;
                    }

                    $changed = collect($values)->contains(fn (int $value, string $column): bool => (int) $summary->{$column} !== $value);
                    if ($changed) {
                        DB::table('student_hifz_monthly_summaries')->where($key)->update($values + ['updated_at' => now()]);
                    }
                }
            });
        } finally {
            $context->initialize($originalTenants, $originalTenant);
        }
    }
}
