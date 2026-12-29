<?php

use App\Services\StudentRollNumberGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_roll_number_backups', function (Blueprint $table): void {
            $table->unsignedBigInteger('student_id')->primary();
            $table->unsignedBigInteger('tenant_id');
            $table->string('old_number', 30);
            $table->string('new_number', 30);
        });

        $sequences = [];
        DB::table('students as s')->join('classes as c', 'c.id', '=', 's.class_id')
            ->whereColumn('c.tenant_id', 's.tenant_id')
            ->whereNotNull('s.roll_number')->select('s.id', 's.tenant_id', 's.roll_number', 'c.name')
            ->orderBy('s.id')->chunk(500, function ($students) use (&$sequences): void {
                foreach ($students as $student) {
                    // Leave manually assigned and already converted numbers untouched.
                    if (! preg_match('/^R-.+-\d{4,}$/', $student->roll_number)) {
                        continue;
                    }
                    $prefix = substr(StudentRollNumberGenerator::forClass($student->name, 1), 0, 1);
                    $key = $student->tenant_id.'-'.$prefix;
                    do {
                        $number = StudentRollNumberGenerator::forClass($student->name, $sequences[$key] = ($sequences[$key] ?? 0) + 1);
                    } while (DB::table('students')->where('tenant_id', $student->tenant_id)->where('roll_number', $number)->exists());

                    DB::table('student_roll_number_backups')->insert([
                        'student_id' => $student->id, 'tenant_id' => $student->tenant_id,
                        'old_number' => $student->roll_number, 'new_number' => $number,
                    ]);
                    DB::table('students')->where('id', $student->id)->where('tenant_id', $student->tenant_id)
                        ->update(['roll_number' => $number]);
                }
            });
    }

    public function down(): void
    {
        foreach (DB::table('student_roll_number_backups')->get() as $backup) {
            $occupied = DB::table('students')->where('tenant_id', $backup->tenant_id)
                ->where('roll_number', $backup->old_number)->where('id', '!=', $backup->student_id)->exists();
            if ($occupied) {
                throw new RuntimeException('An original roll number is already in use. Resolve the conflict before rollback.');
            }
            DB::table('students')->where('id', $backup->student_id)->where('tenant_id', $backup->tenant_id)
                ->where('roll_number', $backup->new_number)->update(['roll_number' => $backup->old_number]);
        }
        Schema::dropIfExists('student_roll_number_backups');
    }
};
