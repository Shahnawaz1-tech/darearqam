<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('students')->whereNotNull('user_id')->select('user_id')->groupBy('user_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new \RuntimeException('Duplicate student login links exist; resolve them before adding the unique student account constraint.');
        }

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }
            if (! Schema::hasColumn('users', 'must_change_password')) {
                $table->boolean('must_change_password')->default(false);
            }
        });

        Schema::table('student_guardians', function (Blueprint $table): void {
            if (! Schema::hasColumn('student_guardians', 'whatsapp_number')) {
                $table->string('whatsapp_number', 32)->nullable();
            }
            if (! Schema::hasColumn('student_guardians', 'cnic')) {
                $table->string('cnic', 32)->nullable();
            }
            if (! Schema::hasColumn('student_guardians', 'occupation')) {
                $table->string('occupation', 120)->nullable();
            }
            if (! Schema::hasColumn('student_guardians', 'emergency_contact')) {
                $table->string('emergency_contact', 32)->nullable();
            }
        });

        if (! Schema::hasIndex('students', 'students_user_id_unique')) {
            Schema::table('students', function (Blueprint $table): void {
                $table->unique('user_id', 'students_user_id_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::table('student_guardians', function (Blueprint $table): void {
            $table->dropColumn(['whatsapp_number', 'cnic', 'occupation', 'emergency_contact']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['is_active', 'must_change_password']);
        });
        Schema::table('students', function (Blueprint $table): void {
            $table->dropUnique('students_user_id_unique');
        });
    }
};
