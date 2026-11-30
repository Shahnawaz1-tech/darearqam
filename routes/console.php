<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('student-files:secure-uploads {--apply : Copy student documents and homework submissions to private storage, then remove public copies}', function () {
    $apply = (bool) $this->option('apply');
    $public = Storage::disk('public');
    $private = Storage::disk('local');
    $counts = ['planned' => 0, 'copied' => 0, 'already_private' => 0, 'missing' => 0, 'unsafe' => 0, 'failed' => 0];

    foreach (['student_documents', 'homework_submissions'] as $table) {
        if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
            continue;
        }

        DB::table($table)->whereNotNull('file_path')->orderBy('id')->chunkById(100, function ($rows) use ($table, $apply, $public, $private, &$counts): void {
            foreach ($rows as $row) {
                $path = (string) $row->file_path;
                $normalized = str_replace('\\', '/', $path);

                if ($normalized === '' || str_starts_with($normalized, '/') || preg_match('#(^|/)\.\.(/|$)#', $normalized)) {
                    $counts['unsafe']++;
                    $this->warn("Skipped unsafe path in {$table}:{$row->id}");
                    continue;
                }

                if (! $public->exists($path)) {
                    if ($private->exists($path)) {
                        $counts['already_private']++;
                    } else {
                        $counts['missing']++;
                        $this->warn("File missing in both disks: {$table}:{$row->id}");
                    }
                    continue;
                }

                if (! $apply) {
                    $counts['planned']++;
                    $this->line("Would move {$table}:{$row->id} to private storage");
                    continue;
                }

                $publicContents = $public->get($path);
                if (! $private->exists($path) && ! $private->put($path, $publicContents)) {
                    $counts['failed']++;
                    $this->error("Could not copy {$table}:{$row->id}");
                    continue;
                }

                if (! hash_equals(hash('sha256', $publicContents), hash('sha256', $private->get($path)))) {
                    $counts['failed']++;
                    $this->error("Checksum mismatch; public copy retained for {$table}:{$row->id}");
                    continue;
                }

                if (! $public->delete($path)) {
                    $counts['failed']++;
                    $this->error("Private copy verified but public copy could not be removed for {$table}:{$row->id}");
                    continue;
                }

                $counts['copied']++;
            }
        });
    }

    if (! $apply) {
        $this->comment('Dry run only. Review the listed files, then rerun with --apply to move them.');
    }

    $this->table(['Result', 'Count'], collect($counts)->map(fn ($count, $label) => [$label, $count])->values()->all());
})->purpose('Move existing student documents and homework submissions out of public storage');
