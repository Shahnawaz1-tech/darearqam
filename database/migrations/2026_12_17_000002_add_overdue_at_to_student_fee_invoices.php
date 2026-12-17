<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_fee_invoices', function (Blueprint $table): void {
            $table->timestamp('overdue_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('student_fee_invoices', function (Blueprint $table): void {
            $table->dropIndex(['overdue_at']);
            $table->dropColumn('overdue_at');
        });
    }
};
