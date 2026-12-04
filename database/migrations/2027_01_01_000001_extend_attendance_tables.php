<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── 1. student attendances: add half_day to status enum, add section_id ──
        if (Schema::hasTable('attendances')) {
            // MySQL: alter the enum to include half_day and leave (already in validation but not DB)
            // We use a raw ALTER so we don't risk data loss via column change helpers
            if (DB::getDriverName() !== 'sqlite') {
                DB::statement("ALTER TABLE attendances MODIFY COLUMN status ENUM('present','absent','late','half_day','leave','excused') NOT NULL DEFAULT 'present'");
            }

            Schema::table('attendances', function (Blueprint $table) {
                if (! Schema::hasColumn('attendances', 'section_id')) {
                    $table->unsignedBigInteger('section_id')->nullable()->after('class_id');
                    $table->foreign('section_id')->references('id')->on('student_sections')->nullOnDelete();
                }
                if (! Schema::hasColumn('attendances', 'marked_at')) {
                    $table->timestamp('marked_at')->nullable()->after('marked_by');
                }
            });
        }

        // ── 2. staff_attendances: add note, half_day status, check_in/check_out ──
        if (Schema::hasTable('staff_attendances')) {
            if (DB::getDriverName() !== 'sqlite') {
                DB::statement("ALTER TABLE staff_attendances MODIFY COLUMN status ENUM('present','absent','late','half_day','leave','excused') NOT NULL DEFAULT 'present'");
            }

            Schema::table('staff_attendances', function (Blueprint $table) {
                if (! Schema::hasColumn('staff_attendances', 'note')) {
                    $table->string('note', 200)->nullable()->after('status');
                }
                if (! Schema::hasColumn('staff_attendances', 'check_in')) {
                    $table->time('check_in')->nullable()->after('note');
                }
                if (! Schema::hasColumn('staff_attendances', 'check_out')) {
                    $table->time('check_out')->nullable()->after('check_in');
                }
                if (! Schema::hasColumn('staff_attendances', 'role_snapshot')) {
                    // Snapshot the pivot role at time of attendance mark so reports
                    // can distinguish teachers from admin staff without joining pivot.
                    $table->string('role_snapshot', 30)->nullable()->after('check_out');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('staff_attendances')) {
            Schema::table('staff_attendances', function (Blueprint $table) {
                foreach (['note', 'check_in', 'check_out', 'role_snapshot'] as $col) {
                    if (Schema::hasColumn('staff_attendances', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
            if (DB::getDriverName() !== 'sqlite') {
                DB::statement("ALTER TABLE staff_attendances MODIFY COLUMN status ENUM('present','absent','late','excused') NOT NULL DEFAULT 'present'");
            }
        }

        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                foreach (['section_id', 'marked_at'] as $col) {
                    if (Schema::hasColumn('attendances', $col)) {
                        if ($col === 'section_id') {
                            $table->dropForeign(['section_id']);
                        }
                        $table->dropColumn($col);
                    }
                }
            });
            if (DB::getDriverName() !== 'sqlite') {
                DB::statement("ALTER TABLE attendances MODIFY COLUMN status ENUM('present','absent','late','excused') NOT NULL DEFAULT 'present'");
            }
        }
    }
};
