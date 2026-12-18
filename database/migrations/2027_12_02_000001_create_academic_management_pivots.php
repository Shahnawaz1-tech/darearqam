<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('academic_sessions')) {
            Schema::create('academic_sessions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->string('name', 30);
                $table->string('code', 30);
                $table->date('starts_at')->nullable();
                $table->date('ends_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_current')->default(false);
                $table->timestamps();
                $table->unique(['tenant_id', 'code']);
            });
        }

        Schema::create('class_academic_session', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'class_id', 'academic_session_id'], 'class_session_unique');
        });

        Schema::create('class_subject', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'class_id', 'subject_id'], 'class_subject_unique');
        });

        Schema::create('teacher_subject', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'teacher_id', 'subject_id'], 'teacher_subject_unique');
        });

        Schema::table('classes', function (Blueprint $table): void {
            $table->foreignId('academic_session_id')->nullable()->after('session')->constrained('academic_sessions')->nullOnDelete();
        });
        Schema::table('students', function (Blueprint $table): void {
            $table->foreignId('academic_session_id')->nullable()->after('academic_year')->constrained('academic_sessions')->nullOnDelete();
        });
        Schema::table('student_enrollments', function (Blueprint $table): void {
            $table->foreignId('academic_session_id')->nullable()->after('academic_year')->constrained('academic_sessions')->nullOnDelete();
        });

        $now = Carbon::now();
        $tenantIds = DB::table('tenants')->pluck('id');

        foreach ($tenantIds as $tenantId) {
            $values = collect();
            $values = $values->merge(DB::table('classes')->where('tenant_id', $tenantId)->pluck('session'));
            $values = $values->merge(DB::table('students')->where('tenant_id', $tenantId)->pluck('academic_year'));
            $values = $values->merge(DB::table('students')->where('tenant_id', $tenantId)->pluck('session'));
            $values = $values->merge(DB::table('student_enrollments')->where('tenant_id', $tenantId)->pluck('academic_year'));

            $names = $values->filter(fn ($value) => filled($value))->map(fn ($value) => trim((string) $value))->unique()->values();
            $firstId = null;

            foreach ($names as $name) {
                $sessionId = DB::table('academic_sessions')->insertGetId([
                    'tenant_id' => $tenantId,
                    'name' => $name,
                    'code' => $name,
                    'is_active' => true,
                    'is_current' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $firstId ??= $sessionId;

                DB::table('classes')
                    ->where('tenant_id', $tenantId)
                    ->where('session', $name)
                    ->update(['academic_session_id' => $sessionId]);
                DB::table('students')
                    ->where('tenant_id', $tenantId)
                    ->where(fn ($query) => $query
                        ->where('academic_year', $name)
                        ->orWhere('session', $name))
                    ->update(['academic_session_id' => $sessionId]);
                DB::table('student_enrollments')
                    ->where('tenant_id', $tenantId)
                    ->where('academic_year', $name)
                    ->update(['academic_session_id' => $sessionId]);
            }

            if ($firstId !== null) {
                DB::table('academic_sessions')
                    ->where('tenant_id', $tenantId)
                    ->where('id', $firstId)
                    ->update(['is_current' => true]);
            }

            DB::table('classes')->where('tenant_id', $tenantId)->orderBy('id')->get(['id', 'academic_session_id'])->each(
                function (object $class) use ($tenantId, $now): void {
                    if ($class->academic_session_id !== null) {
                        DB::table('class_academic_session')->insertOrIgnore([
                            'tenant_id' => $tenantId,
                            'class_id' => $class->id,
                            'academic_session_id' => $class->academic_session_id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                },
            );

            DB::table('subjects')->where('tenant_id', $tenantId)->orderBy('id')->get(['id', 'class_id', 'teacher_id'])->each(
                function (object $subject) use ($tenantId, $now): void {
                    DB::table('class_subject')->insertOrIgnore([
                        'tenant_id' => $tenantId,
                        'class_id' => $subject->class_id,
                        'subject_id' => $subject->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    if ($subject->teacher_id !== null) {
                        DB::table('teacher_subject')->insertOrIgnore([
                            'tenant_id' => $tenantId,
                            'teacher_id' => $subject->teacher_id,
                            'subject_id' => $subject->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                },
            );
        }
    }

    public function down(): void
    {
        Schema::table('student_enrollments', fn (Blueprint $table) => $table->dropConstrainedForeignId('academic_session_id'));
        Schema::table('students', fn (Blueprint $table) => $table->dropConstrainedForeignId('academic_session_id'));
        Schema::table('classes', fn (Blueprint $table) => $table->dropConstrainedForeignId('academic_session_id'));
        Schema::dropIfExists('teacher_subject');
        Schema::dropIfExists('class_subject');
        Schema::dropIfExists('class_academic_session');
    }
};
