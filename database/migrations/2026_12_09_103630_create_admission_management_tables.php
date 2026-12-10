<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_departments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('name_ur', 150)->nullable();
            $table->string('code', 40);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active', 'sort_order']);
        });

        Schema::create('admission_tajweed_levels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('name_ur', 150)->nullable();
            $table->string('code', 40);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active', 'sort_order']);
        });

        Schema::create('admission_blood_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 10);
            $table->string('name_ur', 150)->nullable();
            $table->string('code', 10);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active', 'sort_order']);
        });

        Schema::create('admission_provinces', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('name_ur', 150)->nullable();
            $table->string('code', 20);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active', 'sort_order']);
        });

        Schema::create('admission_districts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('province_id')->constrained('admission_provinces')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('name_ur', 150)->nullable();
            $table->string('code', 40);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'province_id', 'code']);
            $table->index(['tenant_id', 'province_id', 'is_active', 'sort_order'], 'admission_districts_tenant_active_sort_idx');
        });

        Schema::create('admission_cities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('district_id')->constrained('admission_districts')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('name_ur', 150)->nullable();
            $table->string('code', 40);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'district_id', 'code']);
            $table->index(['tenant_id', 'district_id', 'is_active', 'sort_order'], 'admission_cities_tenant_active_sort_idx');
        });

        Schema::create('admission_document_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('name_ur', 150)->nullable();
            $table->string('code', 50);
            $table->json('allowed_mimes');
            $table->unsignedInteger('max_size_kb')->default(5120);
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active', 'sort_order']);
        });

        Schema::table('classes', function (Blueprint $table): void {
            $table->foreignId('department_id')
                ->nullable()
                ->constrained('admission_departments')
                ->nullOnDelete();
        });

        Schema::create('admission_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->string('admission_number', 40)->nullable();
            $table->string('status', 30)->default('draft');

            $table->string('student_name', 120)->nullable();
            $table->string('student_name_ur', 180)->nullable();
            $table->string('father_name', 120)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 20)->nullable();
            $table->text('b_form')->nullable();
            $table->char('b_form_hash', 64)->nullable();
            $table->foreignId('blood_group_id')->nullable()->constrained('admission_blood_groups')->nullOnDelete();
            $table->string('nationality', 80)->default('Pakistani');
            $table->string('religion', 80)->default('Islam');

            $table->text('father_cnic')->nullable();
            $table->char('father_cnic_hash', 64)->nullable();
            $table->string('father_occupation', 120)->nullable();
            $table->string('father_mobile', 32)->nullable();
            $table->string('guardian_name', 120)->nullable();
            $table->string('guardian_relationship', 60)->nullable();
            $table->string('guardian_whatsapp', 32)->nullable();
            $table->string('emergency_contact', 32)->nullable();

            $table->string('country', 100)->default('Pakistan');
            $table->foreignId('province_id')->nullable()->constrained('admission_provinces')->nullOnDelete();
            $table->foreignId('district_id')->nullable()->constrained('admission_districts')->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained('admission_cities')->nullOnDelete();
            $table->text('permanent_address')->nullable();
            $table->text('current_address')->nullable();
            $table->boolean('current_address_same')->default(false);

            $table->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('admission_departments')->nullOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->string('previous_school', 180)->nullable();
            $table->string('previous_madrasa', 180)->nullable();
            $table->string('previous_class', 100)->nullable();
            $table->text('previous_education')->nullable();
            $table->string('hifz_status', 30)->default('not_started');
            $table->unsignedTinyInteger('current_para')->nullable();
            $table->foreignId('tajweed_level_id')->nullable()->constrained('admission_tajweed_levels')->nullOnDelete();
            $table->text('previous_result')->nullable();

            $table->date('admission_date')->nullable();
            $table->decimal('admission_fee', 10, 2)->nullable();
            $table->decimal('monthly_fee', 10, 2)->nullable();
            $table->string('discount_type', 20)->nullable();
            $table->decimal('discount_value', 10, 2)->nullable();
            $table->text('office_remarks')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'admission_number']);
            $table->unique(['tenant_id', 'b_form_hash']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'department_id', 'class_id']);
            $table->index(['tenant_id', 'academic_session_id']);
        });

        Schema::create('admission_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_type_id')->nullable()->constrained('admission_document_types')->nullOnDelete();
            $table->foreignId('uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 40)->default('local');
            $table->string('path', 500);
            $table->string('original_filename', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->timestamps();
            $table->index(['tenant_id', 'admission_application_id']);
        });

        Schema::create('admission_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 50);
            $table->string('previous_status', 30)->nullable();
            $table->string('new_status', 30)->nullable();
            $table->json('changed_fields')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'admission_application_id', 'created_at'], 'admission_audit_timeline_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_audit_logs');
        Schema::dropIfExists('admission_documents');
        Schema::dropIfExists('admission_applications');

        Schema::table('classes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('department_id');
        });

        Schema::dropIfExists('admission_document_types');
        Schema::dropIfExists('admission_cities');
        Schema::dropIfExists('admission_districts');
        Schema::dropIfExists('admission_provinces');
        Schema::dropIfExists('admission_blood_groups');
        Schema::dropIfExists('admission_tajweed_levels');
        Schema::dropIfExists('admission_departments');
    }
};
