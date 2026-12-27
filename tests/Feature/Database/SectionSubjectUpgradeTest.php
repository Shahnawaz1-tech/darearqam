<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('sections, the diary and exam papers keep their records through the upgrade and back', function () {
    config(['database.connections.upgrade' => [...config('database.connections.sqlite'), 'database' => ':memory:', 'foreign_key_constraints' => true]]);
    $usual = DB::getDefaultConnection();
    DB::setDefaultConnection('upgrade');
    try {
        Artisan::call('migrate', ['--force' => true]);
        $steps = count(array_filter([...glob(database_path('migrations/*.php')), ...glob(database_path('migrations/madrasa/*.php'))],
            fn (string $file): bool => basename($file, '.php') >= '2028_01_13_000001_add_section_subjects_and_exam_times'));
        $rollback = ['--step' => $steps, '--force' => true];
        Artisan::call('migrate:rollback', $rollback);
        expect(Schema::hasTable('section_subject'))->toBeFalse()->and(Schema::hasColumn('class_diary', 'classwork'))->toBeFalse()
            ->and(Schema::hasColumn('exam_subjects', 'ends_at'))->toBeFalse()->and(Schema::hasColumn('exam_subjects', 'section_ids'))->toBeFalse();

        // A madrasa that already works.
        $madrasa = Tenant::create(['name' => 'Old Madrasa']);
        $teacher = User::factory()->create();
        $times = ['tenant_id' => $madrasa->id, 'created_at' => now(), 'updated_at' => now()];
        $class = DB::table('classes')->insertGetId(['name' => 'Oola', 'session' => '2026', 'is_active' => true, ...$times]);
        $subject = DB::table('subjects')->insertGetId(['class_id' => $class, 'name' => 'Fiqh', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40, ...$times]);
        $diary = DB::table('class_diary')->insertGetId(['class_id' => $class, 'teacher_id' => $teacher->id, 'date' => '2026-12-01', 'topic' => 'Wudu', ...$times]);
        $exam = DB::table('exams')->insertGetId(['class_id' => $class, 'title' => 'Mid term', 'type' => 'midterm', ...$times]);
        $paper = DB::table('exam_subjects')->insertGetId(['exam_id' => $exam, 'subject_id' => $subject, 'subject' => 'Fiqh', 'total_marks' => 100, 'passing_marks' => 40, 'date' => '2026-12-10', 'time' => '09:00', ...$times]);
        $before = [(array) DB::table('class_diary')->find($diary), (array) DB::table('exam_subjects')->find($paper), DB::table('subjects')->count()];
        $same = function () use ($before, $diary, $paper): void {
            expect(array_intersect_key((array) DB::table('class_diary')->find($diary), $before[0]))->toEqual($before[0])
                ->and(array_intersect_key((array) DB::table('exam_subjects')->find($paper), $before[1]))->toEqual($before[1])
                ->and(DB::table('subjects')->count())->toBe($before[2]);
        };

        Artisan::call('migrate', ['--force' => true]);
        $same();
        expect(DB::table('section_subject')->count())->toBe(0)->and(DB::table('class_diary')->value('section_id'))->toBeNull()->and(DB::table('exam_subjects')->value('ends_at'))->toBeNull()
            ->and(Schema::hasColumn('exam_subjects', 'section_ids'))->toBeTrue()->and(DB::table('exam_subjects')->value('section_ids'))->toBeNull();

        Artisan::call('migrate:rollback', $rollback);
        $same();
        Artisan::call('migrate', ['--force' => true]);
        $same();

        // Two lessons on one day: the old rule cannot come back, but undoing still works and keeps both.
        DB::table('class_diary')->insert(['class_id' => $class, 'subject_id' => $subject, 'teacher_id' => $teacher->id, 'date' => '2026-12-01', 'topic' => 'Ghusl', ...$times]);
        Artisan::call('migrate:rollback', $rollback);
        $same();
        expect(DB::table('class_diary')->orderBy('id')->pluck('topic')->all())->toBe(['Wudu', 'Ghusl'])->and(Schema::hasTable('section_subject'))->toBeFalse();
        Artisan::call('migrate', ['--force' => true]);
        $same();
        expect(DB::table('class_diary')->count())->toBe(2)->and(Schema::hasTable('section_subject'))->toBeTrue()
            ->and(DB::select('PRAGMA foreign_key_check'))->toBe([]);
    } finally {
        DB::setDefaultConnection($usual);
        DB::purge('upgrade');
    }
});
