<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The full admission file: office entry, more of the family's details, checked papers and the last steps. */
return new class extends Migration
{
    private const CATALOGS = [
        'admission_departments', 'admission_tajweed_levels', 'admission_blood_groups', 'admission_provinces',
        'admission_districts', 'admission_cities', 'admission_document_types',
    ];

    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->json('admission_settings')->nullable();
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->string('name_ur', 180)->nullable();
        });

        foreach (self::CATALOGS as $catalog) {
            Schema::table($catalog, function (Blueprint $table): void {
                $table->string('name_ar', 150)->nullable();
            });
        }

        // Every save of the form keeps the one before it, so an old answer can
        // always be read beside the question that was asked.
        Schema::create('admission_form_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('definition');
            $table->foreignId('published_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'version']);
        });

        // Nobody's nationality is guessed: empty when the family was not asked.
        Schema::table('admission_applications', function (Blueprint $table): void {
            $table->string('nationality', 80)->nullable()->default(null)->change();
        });
        Schema::table('admission_applications', function (Blueprint $table): void {
            // online: sent by the family. office: written by the office from paper or a visit.
            $table->string('channel', 10)->default('online');
            $table->string('source', 40)->nullable();
            $table->string('locale', 5)->nullable();
            $table->foreignId('section_id')->nullable()->constrained('student_sections')->nullOnDelete();
            $table->string('father_email', 150)->nullable();
            $table->string('guardian_mobile', 32)->nullable();
            $table->text('guardian_cnic')->nullable();
            $table->string('guardian_email', 150)->nullable();
            $table->text('guardian_address')->nullable();
            // Empty: the family was not asked.
            $table->boolean('wants_attendance_alerts')->nullable();
            $table->boolean('wants_fee_alerts')->nullable();
            $table->string('city_name', 100)->nullable();
            $table->string('district_name', 100)->nullable();
            $table->text('special_requirements')->nullable();
            $table->text('family_remarks')->nullable();
            $table->json('custom_fields')->nullable();
            $table->foreignId('form_version_id')->nullable()->constrained('admission_form_versions')->nullOnDelete();
            $table->timestamp('declared_at')->nullable();
            $table->foreignId('contact_inquiry_id')->nullable()->constrained('contact_inquiries')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['tenant_id', 'branch_id', 'status'], 'admission_applications_branch_status_idx');
            $table->index(['tenant_id', 'submitted_at'], 'admission_applications_submitted_idx');
        });

        Schema::table('admission_documents', function (Blueprint $table): void {
            $table->string('status', 24)->default('submitted');
            $table->foreignId('checked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->text('remarks')->nullable();
            // Replaced by a newer file. The old one stays for the record.
            $table->timestamp('superseded_at')->nullable();
            // A file asked for by a question on the madrasa's own form.
            $table->string('field_key', 60)->nullable();
        });

        Schema::table('admission_audit_logs', function (Blueprint $table): void {
            $table->json('details')->nullable();
        });

        // Accepting and refusing were the last thing written in reviewed_at. Families see this day.
        DB::table('admission_applications')->whereIn('status', ['approved', 'rejected'])->update(['decided_at' => DB::raw('reviewed_at')]);

        // Until now "approved" also meant finished. Name those that already study here.
        DB::table('admission_applications')->where('status', 'approved')->whereNotNull('student_id')->orderBy('id')
            ->each(function (object $application): void {
                $student = DB::table('students')->where('id', $application->student_id)->first(['status']);
                if ($student === null || $student->status === 'pending_admission') {
                    return;
                }
                $since = DB::table('student_status_histories')->where('student_id', $application->student_id)
                    ->where('previous_status', 'pending_admission')->orderBy('id')->value('created_at');
                if ($since !== null) {
                    DB::table('admission_applications')->where('id', $application->id)->update(['status' => 'enrolled', 'enrolled_at' => $since]);
                }
            });
    }

    public function down(): void
    {
        // The older code knows no other statuses.
        DB::table('admission_applications')->where('status', 'enrolled')->update(['status' => 'approved']);
        DB::table('admission_applications')->where('status', 'documents_incomplete')->update(['status' => 'correction_requested']);
        DB::table('admission_applications')
            ->whereIn('status', ['assessment_scheduled', 'assessment_completed', 'interview_scheduled', 'interview_completed'])
            ->update(['status' => 'under_review']);
        DB::table('admission_applications')->whereNull('nationality')->update(['nationality' => 'Pakistani']);
        Schema::table('admission_applications', function (Blueprint $table): void {
            $table->string('nationality', 80)->default('Pakistani')->change();
        });

        Schema::table('admission_audit_logs', function (Blueprint $table): void {
            $table->dropColumn('details');
        });
        Schema::table('admission_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('checked_by_id');
            $table->dropColumn(['status', 'checked_at', 'remarks', 'superseded_at', 'field_key']);
        });
        Schema::table('admission_applications', function (Blueprint $table): void {
            $table->dropIndex('admission_applications_branch_status_idx');
            $table->dropIndex('admission_applications_submitted_idx');
            foreach (['section_id', 'form_version_id', 'contact_inquiry_id', 'confirmed_by_id'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn([
                'channel', 'source', 'locale', 'father_email', 'guardian_mobile', 'guardian_cnic', 'guardian_email', 'guardian_address',
                'wants_attendance_alerts', 'wants_fee_alerts', 'city_name', 'district_name', 'special_requirements', 'family_remarks',
                'custom_fields', 'declared_at', 'decided_at', 'enrolled_at', 'confirmed_at',
            ]);
        });
        Schema::dropIfExists('admission_form_versions');
        foreach (self::CATALOGS as $catalog) {
            Schema::table($catalog, fn (Blueprint $table) => $table->dropColumn('name_ar'));
        }
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('name_ur'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('admission_settings'));
    }
};
