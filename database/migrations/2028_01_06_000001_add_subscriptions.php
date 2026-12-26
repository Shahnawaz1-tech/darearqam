<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every period a madrasa had on the platform, with what was agreed for it. What
 * the software enforces stays in the columns of "tenants".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->decimal('yearly_price', 10, 2)->nullable();
            // Null means no limit, as for students.
            $table->unsignedInteger('staff_limit')->nullable();
            $table->unsignedInteger('branch_limit')->nullable();
        });

        Schema::table('tenants', function (Blueprint $table): void {
            // Null means "use the plan".
            $table->unsignedInteger('staff_limit_override')->nullable();
            $table->unsignedInteger('branch_limit_override')->nullable();
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            // The name is kept too, so the history can still be read without the plan.
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('plan_name', 100)->nullable();
            $table->boolean('is_trial')->default(false);
            $table->string('billing', 10)->nullable();
            // What was agreed for one month or one year of it.
            $table->decimal('price', 10, 2)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('state', 10)->default('running');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by_name')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            // One form is one renewal, however often it is sent.
            $table->uuid('request_key')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'starts_on']);
        });

        $this->writeDownTheCurrentPeriods();
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn(['staff_limit_override', 'branch_limit_override']);
        });

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn(['yearly_price', 'staff_limit', 'branch_limit']);
        });
    }

    /**
     * One row for each madrasa that was ever opened, from what is known today.
     * An earlier plan or trial is not known here; the platform's log has it.
     */
    private function writeDownTheCurrentPeriods(): void
    {
        $opened = ['active', 'suspended'];

        DB::table('tenants')->leftJoin('plans', 'plans.id', '=', 'tenants.plan_id')
            ->where(fn ($query) => $query->whereIn('tenants.status', $opened)->orWhereIn('tenants.status_before_deletion', $opened))
            ->select('tenants.id', 'tenants.plan_id', 'tenants.is_trial', 'tenants.access_ends_on', 'tenants.approved_at', 'tenants.created_at', 'plans.name as plan_name', 'plans.monthly_price')
            ->orderBy('tenants.id')
            ->each(function (object $madrasa): void {
                $endsOn = $madrasa->access_ends_on === null ? null : substr((string) $madrasa->access_ends_on, 0, 10);
                $opened = CarbonImmutable::parse($madrasa->approved_at ?? $madrasa->created_at ?? 'now', (string) config('app.timezone'))
                    ->setTimezone('Asia/Karachi')->toDateString();

                DB::table('subscriptions')->insert([
                    'tenant_id' => $madrasa->id,
                    'plan_id' => $madrasa->plan_id,
                    'plan_name' => $madrasa->plan_name,
                    'is_trial' => (bool) $madrasa->is_trial,
                    // Until now a plan had a price per month only.
                    'billing' => $madrasa->plan_id === null ? null : 'monthly',
                    'price' => $madrasa->monthly_price,
                    'starts_on' => $endsOn === null ? $opened : min($opened, $endsOn),
                    'ends_on' => $endsOn,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }
};
