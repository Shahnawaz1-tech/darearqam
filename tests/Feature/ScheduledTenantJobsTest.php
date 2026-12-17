<?php

use App\Jobs\MarkOverdueFeeInvoices;
use App\Jobs\PruneExpiredTenantData;
use App\Jobs\RefreshHifzMonthlySummaries;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function scheduledTenant(string $name): Tenant
{
    return Tenant::create(['name' => $name]);
}

function scheduledStudent(Tenant $tenant, string $name): Student
{
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    return Student::create(['name' => $name]);
}

test('overdue invoice job is idempotent and scopes its updates to each tenant', function () {
    $first = scheduledTenant('Scheduler One');
    $second = scheduledTenant('Scheduler Two');
    $studentOne = scheduledStudent($first, 'One');
    $studentTwo = scheduledStudent($second, 'Two');
    $now = now()->toImmutable();
    $invoiceOne = DB::table('student_fee_invoices')->insertGetId([
        'tenant_id' => $first->id, 'student_id' => $studentOne->id,
        'invoice_number' => 'SCHED-1', 'title' => 'Past due', 'subtotal' => 100,
        'discount_amount' => 0, 'late_fee' => 0, 'total' => 100,
        'due_date' => $now->subDay()->toDateString(), 'status' => 'pending',
        'created_at' => $now, 'updated_at' => $now,
    ]);
    $invoiceTwo = DB::table('student_fee_invoices')->insertGetId([
        'tenant_id' => $second->id, 'student_id' => $studentTwo->id,
        'invoice_number' => 'SCHED-2', 'title' => 'Not due', 'subtotal' => 100,
        'discount_amount' => 0, 'late_fee' => 0, 'total' => 100,
        'due_date' => $now->subDays(2)->toDateString(), 'status' => 'pending',
        'overdue_at' => $now->subDay(),
        'created_at' => $now, 'updated_at' => $now,
    ]);

    app(TenantContext::class)->initialize(new Collection([$first]), $first);
    (new MarkOverdueFeeInvoices)->handle(app(TenantContext::class));
    $markedAt = DB::table('student_fee_invoices')->where('id', $invoiceOne)->value('overdue_at');
    (new MarkOverdueFeeInvoices)->handle(app(TenantContext::class));

    expect($markedAt)->not->toBeNull()
        ->and(DB::table('student_fee_invoices')->where('id', $invoiceOne)->value('overdue_at'))->toBe($markedAt)
        ->and(DB::table('student_fee_invoices')->where('id', $invoiceTwo)->value('overdue_at'))->toBe($now->subDay()->toDateTimeString());
});

test('monthly Hifz summary job is idempotent and does not mix tenant records', function () {
    $first = scheduledTenant('Hifz One');
    $second = scheduledTenant('Hifz Two');
    $studentOne = scheduledStudent($first, 'Hifz Student One');
    $studentTwo = scheduledStudent($second, 'Hifz Student Two');
    $month = now()->subMonthNoOverflow()->format('Y-m');
    $logDate = $month.'-10';
    foreach ([[$first, $studentOne, 'excellent'], [$second, $studentTwo, 'needs_work']] as [$tenant, $student, $grade]) {
        DB::table('hifz_logs')->insert([
            'tenant_id' => $tenant->id, 'student_id' => $student->id,
            'date' => $logDate, 'type' => 'sabaq', 'from_ref' => '1:1', 'to_ref' => '1:5',
            'rating' => $grade, 'grade' => $grade, 'status' => 'completed',
            'para' => 1, 'para_completed' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $context = app(TenantContext::class);
    $context->initialize(new Collection([$first]), $first);
    $job = new RefreshHifzMonthlySummaries($month);
    $job->handle($context);
    $job->handle($context);

    expect(DB::table('student_hifz_monthly_summaries')->where('tenant_id', $first->id)->where('student_id', $studentOne->id)->where('month', $month)->value('excellent_count'))->toBe(1)
        ->and(DB::table('student_hifz_monthly_summaries')->where('tenant_id', $first->id)->where('student_id', $studentTwo->id)->exists())->toBeFalse()
        ->and(DB::table('student_hifz_monthly_summaries')->where('tenant_id', $second->id)->where('student_id', $studentTwo->id)->value('needs_work_count'))->toBe(1);
});

test('pruning job is idempotent and respects tenant and configured alert-log retention', function () {
    $first = scheduledTenant('Prune One');
    $second = scheduledTenant('Prune Two');
    $studentOne = scheduledStudent($first, 'Prune Student One');
    $studentTwo = scheduledStudent($second, 'Prune Student Two');
    $user = User::factory()->create();
    config(['scheduled_tasks.attendance_alert_log_retention_days' => 30]);
    $old = now()->subDays(31);
    $recent = now()->subDays(5);
    foreach ([[$first, $studentOne, $old], [$second, $studentTwo, $recent]] as [$tenant, $student, $createdAt]) {
        DB::table('attendance_alert_logs')->insert([
            'tenant_id' => $tenant->id, 'student_id' => $student->id,
            'alert_type' => 'absent', 'alert_date' => $createdAt->toDateString(),
            'session' => 'morning', 'occurrences' => 2, 'status' => 'sent',
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
    }
    $expiredDeviceId = DB::table('offline_access_devices')->insertGetId([
        'tenant_id' => $first->id, 'user_id' => $user->id, 'device_uuid' => (string) Str::uuid(),
        'secret_hash' => hash('sha256', 'expired-secret'), 'class_ids' => json_encode([]),
        'expires_at' => now()->subMinute(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $activeDeviceId = DB::table('offline_access_devices')->insertGetId([
        'tenant_id' => $first->id, 'user_id' => $user->id, 'device_uuid' => (string) Str::uuid(),
        'secret_hash' => hash('sha256', 'active-secret'), 'class_ids' => json_encode([]),
        'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $context = app(TenantContext::class);
    $context->initialize(new Collection([$first]), $first);
    $job = new PruneExpiredTenantData;
    $job->handle($context);
    $job->handle($context);

    expect(DB::table('attendance_alert_logs')->where('tenant_id', $first->id)->exists())->toBeFalse()
        ->and(DB::table('attendance_alert_logs')->where('tenant_id', $second->id)->exists())->toBeTrue()
        ->and(DB::table('offline_access_devices')->where('id', $expiredDeviceId)->exists())->toBeFalse()
        ->and(DB::table('offline_access_devices')->where('id', $activeDeviceId)->exists())->toBeTrue();
});
