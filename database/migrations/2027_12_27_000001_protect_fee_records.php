<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Makes student_fee_invoices the one source for fees and protects every money
 * row: it can no longer be deleted with a student or a madrasa, it keeps the
 * name of the person who made it, and the database refuses a second bill for
 * the same month or a second copy of the same payment. The old fees table is
 * left as it is.
 */
return new class extends Migration
{
    /** Foreign keys that deleted money rows with their parent. */
    private const PROTECT = [
        'student_fee_invoices' => ['tenant_id' => 'tenants', 'student_id' => 'students'],
        'student_fee_payments' => ['tenant_id' => 'tenants', 'student_id' => 'students', 'invoice_id' => 'student_fee_invoices'],
        'student_fee_payment_reversals' => ['tenant_id' => 'tenants', 'payment_id' => 'student_fee_payments'],
        'student_fee_discounts' => ['tenant_id' => 'tenants', 'student_id' => 'students', 'invoice_id' => 'student_fee_invoices'],
    ];

    public function up(): void
    {
        Schema::create('finance_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'kind']);
        });

        Schema::create('finance_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name')->nullable();
            $table->string('action', 60);
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedInteger('amount')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'subject_type', 'subject_id'], 'finance_audit_subject_index');
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->json('finance_settings')->nullable();
        });

        Schema::table('student_fee_invoices', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->char('billing_month', 7)->nullable();
            // One bill per student for each key, such as "m:2026-12". Emptied
            // when the bill is cancelled, so a correct one can be made.
            $table->string('charge_key', 60)->nullable();
            $table->unsignedInteger('paid_amount')->default(0);
            $table->string('created_by_name')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancelled_by_name')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->unique(['tenant_id', 'student_id', 'charge_key'], 'fee_invoices_one_per_charge');
            $table->index(['tenant_id', 'billing_month']);
            $table->index(['tenant_id', 'status', 'due_date']);
        });

        Schema::table('student_fee_payments', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('recorded_by_name')->nullable();
            // Sent by the form. The same form sent twice is one payment.
            $table->string('request_key', 80)->nullable();
            // Bills settled together share one printed receipt.
            $table->uuid('batch')->nullable()->index();
            $table->boolean('is_demo')->default(false);
            $table->unique(['tenant_id', 'request_key'], 'fee_payments_one_per_request');
            $table->index(['tenant_id', 'paid_at']);
        });

        Schema::table('student_fee_payment_reversals', function (Blueprint $table): void {
            $table->string('reversed_by_name')->nullable();
            $table->date('reversed_on')->nullable();
            $table->string('request_key', 80)->nullable();
            $table->unique(['tenant_id', 'request_key'], 'fee_reversals_one_per_request');
            $table->index(['tenant_id', 'reversed_on']);
        });

        Schema::table('student_fee_discounts', function (Blueprint $table): void {
            $table->string('authorized_by_name')->nullable();
            $table->string('request_key', 80)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by_name')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->unique(['tenant_id', 'request_key'], 'fee_discounts_one_per_request');
        });

        $this->protect(restrict: true);
        $this->carryOverOldFees();
        $this->fillNewColumns();
    }

    public function down(): void
    {
        $this->protect(restrict: false);

        Schema::table('student_fee_discounts', function (Blueprint $table): void {
            $table->dropUnique('fee_discounts_one_per_request');
            $table->dropColumn(['authorized_by_name', 'request_key', 'cancelled_at', 'cancelled_by_name', 'cancel_reason']);
        });
        Schema::table('student_fee_payment_reversals', function (Blueprint $table): void {
            $table->dropUnique('fee_reversals_one_per_request');
            $table->dropIndex(['tenant_id', 'reversed_on']);
            $table->dropColumn(['reversed_by_name', 'reversed_on', 'request_key']);
        });
        Schema::table('student_fee_payments', function (Blueprint $table): void {
            $table->dropUnique('fee_payments_one_per_request');
            $table->dropIndex(['tenant_id', 'paid_at']);
            $table->dropIndex(['batch']);
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn(['recorded_by_name', 'request_key', 'batch', 'is_demo']);
        });
        Schema::table('student_fee_invoices', function (Blueprint $table): void {
            $table->dropUnique('fee_invoices_one_per_charge');
            $table->dropIndex(['tenant_id', 'billing_month']);
            $table->dropIndex(['tenant_id', 'status', 'due_date']);
            $table->dropConstrainedForeignId('branch_id');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['billing_month', 'charge_key', 'paid_amount', 'created_by_name', 'cancelled_at', 'cancelled_by_name', 'cancel_reason', 'is_demo']);
        });
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('finance_settings'));
        Schema::dropIfExists('finance_audit_logs');
        Schema::dropIfExists('finance_sequences');
    }

    private function protect(bool $restrict): void
    {
        foreach (self::PROTECT as $name => $keys) {
            Schema::table($name, function (Blueprint $table) use ($keys, $restrict): void {
                foreach ($keys as $column => $parent) {
                    $table->dropForeign([$column]);
                    $key = $table->foreign($column)->references('id')->on($parent);
                    $restrict ? $key->restrictOnDelete() : $key->cascadeOnDelete();
                }
            });
        }
    }

    /** Old fee rows without a bill get one, so nothing is lost from the lists. */
    private function carryOverOldFees(): void
    {
        DB::table('fees')->whereNotExists(fn ($query) => $query->from('student_fee_invoices')->whereColumn('student_fee_invoices.fee_id', 'fees.id'))
            ->orderBy('id')->chunkById(500, function ($fees): void {
                foreach ($fees as $fee) {
                    $number = $fee->tenant_id.'-'.str_pad((string) $fee->id, 6, '0', STR_PAD_LEFT);
                    $invoiceId = DB::table('student_fee_invoices')->insertGetId([
                        'tenant_id' => $fee->tenant_id, 'student_id' => $fee->student_id, 'fee_id' => $fee->id,
                        'invoice_number' => 'INV-'.$number, 'title' => $fee->title,
                        'subtotal' => $fee->amount, 'total' => $fee->amount, 'due_date' => $fee->due_date,
                        'status' => $fee->status, 'note' => $fee->note, 'is_demo' => $fee->is_demo ?? false,
                        'created_at' => $fee->created_at, 'updated_at' => $fee->updated_at,
                    ]);
                    if ((int) $fee->paid_amount > 0) {
                        DB::table('student_fee_payments')->insert([
                            'tenant_id' => $fee->tenant_id, 'student_id' => $fee->student_id, 'invoice_id' => $invoiceId,
                            'receipt_number' => 'RCP-'.$number, 'amount' => $fee->paid_amount,
                            'paid_at' => $fee->paid_date ?? substr((string) $fee->updated_at, 0, 10), 'method' => 'cash',
                            'is_demo' => $fee->is_demo ?? false,
                            'created_at' => $fee->created_at, 'updated_at' => $fee->updated_at,
                        ]);
                    }
                }
            });
    }

    private function fillNewColumns(): void
    {
        DB::table('student_fee_invoices')->update([
            'branch_id' => DB::raw('(select branch_id from students where students.id = student_fee_invoices.student_id)'),
            'created_by_name' => DB::raw('(select name from users where users.id = student_fee_invoices.created_by)'),
        ]);
        DB::table('student_fee_payments')->update([
            'branch_id' => DB::raw('(select branch_id from students where students.id = student_fee_payments.student_id)'),
            'recorded_by_name' => DB::raw('(select name from users where users.id = student_fee_payments.recorded_by)'),
        ]);
        DB::table('student_fee_payment_reversals')->update([
            'reversed_by_name' => DB::raw('(select name from users where users.id = student_fee_payment_reversals.reversed_by)'),
            'reversed_on' => DB::raw('date(created_at)'),
        ]);
        DB::table('student_fee_discounts')->update([
            'authorized_by_name' => DB::raw('(select name from users where users.id = student_fee_discounts.authorized_by)'),
        ]);

        $keyed = [];
        DB::table('student_fee_invoices')->leftJoin('fees', 'fees.id', '=', 'student_fee_invoices.fee_id')
            ->select('student_fee_invoices.id', 'student_fee_invoices.tenant_id', 'student_fee_invoices.student_id', 'fees.month')
            ->orderBy('student_fee_invoices.id')
            ->chunkById(500, function ($invoices) use (&$keyed): void {
                foreach ($invoices as $invoice) {
                    $payments = DB::table('student_fee_payments')->where('invoice_id', $invoice->id);
                    $reversed = DB::table('student_fee_payment_reversals')->whereIn('payment_id', (clone $payments)->select('id'))->sum('amount');
                    $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $invoice->month) === 1 ? $invoice->month : null;
                    // The first bill of a month holds the key. An older double
                    // stays without one and is listed for the office.
                    $key = $month === null ? null : "{$invoice->tenant_id}:{$invoice->student_id}:{$month}";
                    $first = $key !== null && ! isset($keyed[$key]);
                    if ($first) {
                        $keyed[$key] = true;
                    }
                    DB::table('student_fee_invoices')->where('id', $invoice->id)->update([
                        'paid_amount' => max(0, (int) $payments->sum('amount') - (int) $reversed),
                        'billing_month' => $month,
                        'charge_key' => $first ? "m:{$month}" : null,
                    ]);
                }
            }, 'student_fee_invoices.id', 'id');
    }
};
