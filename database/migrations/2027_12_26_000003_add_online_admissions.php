<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            // Off until the madrasa's own owner turns it on.
            $table->boolean('admissions_open')->default(false);
        });

        Schema::table('admission_applications', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            // What the family reads when they check their application.
            $table->text('family_message')->nullable();
            $table->index(['tenant_id', 'father_mobile']);
        });
    }

    public function down(): void
    {
        Schema::table('admission_applications', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'father_mobile']);
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn('family_message');
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('admissions_open');
        });
    }
};
