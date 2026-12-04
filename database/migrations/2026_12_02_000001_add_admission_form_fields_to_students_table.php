<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->string('distinguishing_mark', 255)->nullable();
            $table->string('academic_qualification', 150)->nullable();
            $table->string('district', 80)->nullable();
            $table->decimal('monthly_fee', 10, 2)->nullable();
            $table->boolean('has_two_photos')->default(false);
            $table->boolean('has_b_form_copy')->default(false);
            $table->boolean('has_father_cnic_copy')->default(false);
            $table->boolean('has_previous_certificate')->default(false);
            $table->boolean('parent_declaration_accepted')->default(false);
            $table->string('parent_signature_name', 100)->nullable();
            $table->date('declaration_date')->nullable();
            $table->string('admission_approved_by', 100)->nullable();
            $table->boolean('madrasa_stamp_present')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn([
                'distinguishing_mark', 'academic_qualification', 'district', 'monthly_fee',
                'has_two_photos', 'has_b_form_copy', 'has_father_cnic_copy', 'has_previous_certificate',
                'parent_declaration_accepted', 'parent_signature_name', 'declaration_date',
                'admission_approved_by', 'madrasa_stamp_present',
            ]);
        });
    }
};
