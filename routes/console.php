<?php

use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Only from the server's own command line: no screen can hand out this power.
Artisan::command('platform:owner {email : The email of an existing account} {--remove : Take the platform area away again}', function () {
    $user = User::query()->where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();
    if ($user === null) {
        $this->error('No account has this email. Create the account first.');

        return 1;
    }

    $owner = ! $this->option('remove');
    if ($user->isPlatformAdmin() === $owner) {
        $this->info('Nothing to change.');

        return 0;
    }

    DB::transaction(function () use ($user, $owner): void {
        // An owner has no other role, so taking this one away closes the platform.
        $user->forceFill(['is_platform_admin' => $owner, 'platform_role' => null])->save();
        PlatformAuditLog::query()->create(['action' => $owner ? 'owner_added' : 'owner_removed', 'note' => "Account {$user->id}, from the command line"]);
    });
    $this->info($owner ? 'This account can now open /platform.' : 'This account can no longer open /platform.');

    return 0;
})->purpose('Let an existing account manage all madrasas at /platform, or stop it');

// The way back for someone who lost both the phone and the recovery codes.
Artisan::command('two-factor:off {email : The email of the account}', function (DisableTwoFactorAuthentication $disable) {
    $email = $this->argument('email');
    $user = is_string($email) ? User::query()->where('email', mb_strtolower(trim($email)))->first() : null;
    if ($user === null || ! $user->hasEnabledTwoFactorAuthentication()) {
        $this->error($user === null ? 'No account has this email.' : 'Two-factor sign-in is not on for this account.');

        return 1;
    }
    if (! $this->confirm("Are you sure this person is really the holder of {$user->email}?")) {
        return 1;
    }

    $disable($user);
    $this->info('This account can sign in with its password alone again. Ask the person to set up two-factor sign-in anew.');

    return 0;
})->purpose('Switch off two-factor sign-in for an account whose holder lost the phone and the codes');

Artisan::command('student-files:secure-uploads {--apply : Back up, copy, verify, and remove eligible public student files} {--backup-dir= : Relative directory on private storage for the backup and manifest}', function () {
    if (Tenant::query()->get()->contains(fn (Tenant $madrasa): bool => $madrasa->hasOwnDatabase())) {
        $this->error('Not possible any more: a madrasa has its own database, and this only knows the records in the shared one.');

        return 1;
    }

    $apply = (bool) $this->option('apply');
    $public = Storage::disk('public');
    $private = Storage::disk('private');
    $backupDir = trim((string) $this->option('backup-dir')) ?: 'student-file-backups/'.now()->format('Ymd-His');
    $backupDir = trim(str_replace('\\', '/', $backupDir), '/');
    if ($backupDir === '' || preg_match('#(^|/)\.\.(/|$)#', $backupDir) || str_contains($backupDir, "\0")) {
        $this->error('The backup directory must be a safe relative path.');
        return 1;
    }

    $manifestPath = "{$backupDir}/manifest.json";
    $manifest = $private->exists($manifestPath) ? json_decode((string) $private->get($manifestPath), true) : [];
    if (! is_array($manifest)) {
        $this->error('The existing backup manifest is invalid. Choose another --backup-dir.');
        return 1;
    }

    $counts = ['planned' => 0, 'backed_up' => 0, 'copied' => 0, 'already_private' => 0, 'missing' => 0, 'unclassified' => 0, 'unsafe' => 0, 'failed' => 0];
    $fileHash = static function ($disk, string $path): ?array {
        $stream = $disk->readStream($path);
        if (! is_resource($stream)) {
            return null;
        }
        $context = hash_init('sha256');
        $bytes = hash_update_stream($context, $stream);
        fclose($stream);

        return $bytes === false ? null : ['sha256' => hash_final($context), 'size' => $bytes];
    };
    $copyStream = static function ($source, $destination, string $sourcePath, string $destinationPath): bool {
        $stream = $source->readStream($sourcePath);
        if (! is_resource($stream)) {
            return false;
        }
        try {
            return $destination->writeStream($destinationPath, $stream) === true;
        } finally {
            fclose($stream);
        }
    };
    $externalReferencesExist = static function (string $path): bool {
        foreach ([
            ['resources', 'file_path'],
            ['courses', 'cover_path'],
            ['tenants', 'logo_path'],
            ['users', 'avatar_path'],
            ['position_holders', 'photo_path'],
            ['gallery_images', 'path'],
        ] as [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)
                && DB::table($table)->where($column, $path)->exists()) {
                return true;
            }
        }

        return false;
    };
    $targets = [
        ['table' => 'student_documents', 'column' => 'file_path'],
        ['table' => 'homework_submissions', 'column' => 'file_path'],
        ['table' => 'homework', 'column' => 'attachment_path'],
        ['table' => 'students', 'column' => 'photo'],
    ];

    foreach ($targets as $target) {
        $table = $target['table'];
        $column = $target['column'];
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            continue;
        }

        DB::table($table)->whereNotNull($column)->orderBy('id')->chunkById(100, function ($rows) use ($table, $column, $apply, $backupDir, $manifestPath, &$manifest, $public, $private, $fileHash, $copyStream, &$counts): void {
            foreach ($rows as $row) {
                $path = (string) $row->{$column};
                $normalized = str_replace('\\', '/', $path);

                if ($normalized === '' || str_starts_with($normalized, '/') || preg_match('#^[A-Za-z]:#', $normalized) || str_contains($normalized, "\0") || preg_match('#(^|/)\.\.(/|$)#', $normalized)) {
                    $counts['unsafe']++;
                    $this->warn("Skipped unsafe path in {$table}:{$row->id}");
                    continue;
                }

                $tenantId = (int) ($row->tenant_id ?? 0);
                $studentId = (int) ($row->student_id ?? $row->id);
                $isScopedStudentPath = str_starts_with($normalized, "tenants/{$tenantId}/students/{$studentId}/")
                    || ($table === 'students' && str_starts_with($normalized, "tenants/{$tenantId}/students/photos/"))
                    || ($table === 'homework' && (str_starts_with($normalized, "tenants/{$tenantId}/homework/") || str_starts_with($normalized, "tenants/{$tenantId}/homeworks/")));
                $isLegacySubmissionPath = $table === 'homework_submissions' && str_starts_with($normalized, 'student/homework/');
                if (! $isScopedStudentPath && ! $isLegacySubmissionPath) {
                    $counts['unclassified']++;
                    $this->warn("Needs manual path review: {$table}:{$row->id} ({$path})");
                    continue;
                }

                $privatePath = $isLegacySubmissionPath
                    ? "tenants/{$tenantId}/students/{$studentId}/submissions/migrated-{$row->id}-".basename($normalized)
                    : $normalized;

                $manifestKey = "{$table}:{$row->id}";
                $previousManifest = $manifest[$manifestKey] ?? null;
                if (! $public->exists($path) && $private->exists($privatePath)) {
                    $counts['already_private']++;
                    if (is_array($previousManifest)
                        && ($previousManifest['public_removal_safe'] ?? false)
                        && ($previousManifest['public_path'] ?? null) !== $path
                        && $public->exists((string) $previousManifest['public_path'])) {
                        $oldPublicPath = (string) $previousManifest['public_path'];
                        $oldPublicMeta = $fileHash($public, $oldPublicPath);
                        $privateMeta = $fileHash($private, $privatePath);
                        if ($oldPublicMeta !== null && $privateMeta !== null
                            && hash_equals($oldPublicMeta['sha256'], $privateMeta['sha256'])
                            && $oldPublicMeta['size'] === $privateMeta['size']) {
                            $public->delete($oldPublicPath);
                        }
                    }
                    continue;
                }

                if (! $public->exists($path)) {
                    if ($private->exists($privatePath)) {
                        $counts['already_private']++;
                    } else {
                        $counts['missing']++;
                        $this->warn("File missing in both disks: {$table}:{$row->id}");
                    }
                    continue;
                }

                if (! $apply) {
                    $counts['planned']++;
                    $this->line("Would back up and move {$table}:{$row->id} ({$public->size($path)} bytes) from {$path} to private storage as {$privatePath}");
                    continue;
                }

                $sourceMeta = $fileHash($public, $path);
                if ($sourceMeta === null) {
                    $counts['failed']++;
                    $this->error("Could not read {$table}:{$row->id}");
                    continue;
                }
                $sourceHash = $sourceMeta['sha256'];
                $backupPath = "{$backupDir}/objects/{$table}/{$row->id}-{$sourceHash}";

                if (! $private->exists($backupPath)) {
                    if (! $copyStream($public, $private, $path, $backupPath)) {
                        $counts['failed']++;
                        $this->error("Could not back up {$table}:{$row->id}; public source retained");
                        continue;
                    }
                    $counts['backed_up']++;
                }

                $backupMeta = $fileHash($private, $backupPath);
                if ($backupMeta === null || ! hash_equals($sourceHash, $backupMeta['sha256']) || $backupMeta['size'] !== $sourceMeta['size']) {
                    $counts['failed']++;
                    $this->error("Backup verification failed for {$table}:{$row->id}; public source retained");
                    continue;
                }

                if ($private->exists($privatePath)) {
                    $targetMeta = $fileHash($private, $privatePath);
                    if ($targetMeta === null || ! hash_equals($sourceHash, $targetMeta['sha256']) || $targetMeta['size'] !== $sourceMeta['size']) {
                        $counts['failed']++;
                        $this->error("Private destination differs for {$table}:{$row->id}; no overwrite performed");
                        continue;
                    }
                } elseif (! $copyStream($public, $private, $path, $privatePath)) {
                    $counts['failed']++;
                    $this->error("Could not copy {$table}:{$row->id}; public source retained");
                    continue;
                }

                $targetMeta = $fileHash($private, $privatePath);
                if ($targetMeta === null || ! hash_equals($sourceHash, $targetMeta['sha256']) || $targetMeta['size'] !== $sourceMeta['size']) {
                    $counts['failed']++;
                    $this->error("Checksum mismatch; public copy retained for {$table}:{$row->id}");
                    continue;
                }

                $manifest[$manifestKey] = [
                    'table' => $table,
                    'column' => $column,
                    'id' => (int) $row->id,
                    'public_path' => $path,
                    'private_path' => $privatePath,
                    'backup_path' => $backupPath,
                    'size' => $sourceMeta['size'],
                    'sha256' => $sourceHash,
                    'public_removal_safe' => false,
                ];
                if (! $private->put($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR))) {
                    $counts['failed']++;
                    $this->error("Could not persist rollback manifest; public source retained for {$table}:{$row->id}");
                    continue;
                }

                if ($privatePath !== $path) {
                    $updated = DB::table($table)->where('id', $row->id)->where($column, $path)->update([$column => $privatePath]);
                    if ($updated !== 1) {
                        $counts['failed']++;
                        $this->error("Could not update path reference for {$table}:{$row->id}; public source retained");
                        continue;
                    }
                }

                $referencedElsewhere = false;
                if ($privatePath !== $path) {
                    foreach ($targets as $sensitiveTarget) {
                        $otherTable = $sensitiveTarget['table'];
                        $otherColumn = $sensitiveTarget['column'];
                        if (! Schema::hasTable($otherTable) || ! Schema::hasColumn($otherTable, $otherColumn)) {
                            continue;
                        }
                        $references = DB::table($otherTable)->where($otherColumn, $path);
                        if ($otherTable === $table) {
                            $references->where('id', '<>', $row->id);
                        }
                        if ($references->exists()) {
                            $referencedElsewhere = true;
                            break;
                        }
                    }
                }
                $referencedElsewhere = $referencedElsewhere || $externalReferencesExist($path);
                if ($referencedElsewhere) {
                    $this->warn("Copied and backed up {$table}:{$row->id}, but retained public file because another module references it");
                    $counts['failed']++;
                    continue;
                }

                $manifest[$manifestKey]['public_removal_safe'] = true;
                if (! $private->put($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR))) {
                    $counts['failed']++;
                    $this->error("Could not persist file-removal status; public source retained for {$table}:{$row->id}");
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

    if ($apply) {
        foreach ($manifest as $manifestKey => $entry) {
            if (! is_array($entry) || ($entry['public_removal_safe'] ?? false)) {
                continue;
            }

            $publicPath = $entry['public_path'] ?? null;
            $privatePath = $entry['private_path'] ?? null;
            $backupPath = $entry['backup_path'] ?? null;
            $hash = $entry['sha256'] ?? null;
            if (! is_string($publicPath) || ! is_string($privatePath) || ! is_string($backupPath) || ! is_string($hash)
                || $publicPath === '' || $privatePath === '' || $backupPath === '' || ! $private->exists($privatePath)
                || ! $public->exists($publicPath) || $externalReferencesExist($publicPath)) {
                continue;
            }

            if ($publicPath !== $privatePath) {
                $stillReferenced = false;
                foreach ($targets as $sensitiveTarget) {
                    $table = $sensitiveTarget['table'];
                    $column = $sensitiveTarget['column'];
                    if (Schema::hasTable($table) && Schema::hasColumn($table, $column)
                        && DB::table($table)->where($column, $publicPath)->exists()) {
                        $stillReferenced = true;
                        break;
                    }
                }
                if ($stillReferenced) {
                    continue;
                }
            }

            $publicMeta = $fileHash($public, $publicPath);
            $privateMeta = $fileHash($private, $privatePath);
            $backupMeta = $fileHash($private, $backupPath);
            if ($publicMeta === null || $privateMeta === null || $backupMeta === null
                || ! hash_equals($hash, $publicMeta['sha256'])
                || ! hash_equals($hash, $privateMeta['sha256'])
                || ! hash_equals($hash, $backupMeta['sha256'])
                || $publicMeta['size'] !== ($entry['size'] ?? null)
                || $privateMeta['size'] !== ($entry['size'] ?? null)
                || $backupMeta['size'] !== ($entry['size'] ?? null)) {
                continue;
            }

            if ($public->delete($publicPath)) {
                $manifest[$manifestKey]['public_removal_safe'] = true;
                $private->put($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
                $counts['copied']++;
            }
        }
    }

    if (! $apply) {
        $this->comment("Dry run only. Review file paths and sizes, back up your storage volume, then rerun with --apply --backup-dir={$backupDir}.");
    } else {
        $this->comment("Verified backups and rollback manifest are under private storage: {$backupDir}");
    }

    $this->table(['Result', 'Count'], collect($counts)->map(fn ($count, $label) => [$label, $count])->values()->all());
})->purpose('Back up, verify, and move sensitive student files out of public storage');

Artisan::command('student-files:restore-public {backup-dir : Backup directory created by student-files:secure-uploads}', function () {
    if (Tenant::query()->get()->contains(fn (Tenant $madrasa): bool => $madrasa->hasOwnDatabase())) {
        $this->error('Not possible any more: a madrasa has its own database, and this only knows the records in the shared one.');

        return 1;
    }

    $backupDir = trim(str_replace('\\', '/', (string) $this->argument('backup-dir')), '/');
    if ($backupDir === '' || preg_match('#(^|/)\.\.(/|$)#', $backupDir) || str_contains($backupDir, "\0")) {
        $this->error('The backup directory must be a safe relative path.');
        return 1;
    }

    $private = Storage::disk('private');
    $public = Storage::disk('public');
    $fileHash = static function ($disk, string $path): ?array {
        $stream = $disk->readStream($path);
        if (! is_resource($stream)) {
            return null;
        }
        $context = hash_init('sha256');
        $bytes = hash_update_stream($context, $stream);
        fclose($stream);

        return $bytes === false ? null : ['sha256' => hash_final($context), 'size' => $bytes];
    };
    $copyStream = static function ($source, $destination, string $sourcePath, string $destinationPath): bool {
        $stream = $source->readStream($sourcePath);
        if (! is_resource($stream)) {
            return false;
        }
        try {
            return $destination->writeStream($destinationPath, $stream) === true;
        } finally {
            fclose($stream);
        }
    };
    $manifestPath = "{$backupDir}/manifest.json";
    abort_unless($private->exists($manifestPath), 404, 'Rollback manifest not found.');
    $manifest = json_decode((string) $private->get($manifestPath), true);
    abort_unless(is_array($manifest), 422, 'Rollback manifest is invalid.');
    $restored = 0;

    foreach ($manifest as $entry) {
        abort_unless(is_array($entry), 422, 'Rollback manifest entry is invalid.');
        $backup = $entry['backup_path'] ?? '';
        $publicPath = $entry['public_path'] ?? '';
        $hash = $entry['sha256'] ?? '';
        $table = $entry['table'] ?? '';
        $column = $entry['column'] ?? '';
        $privatePath = $entry['private_path'] ?? '';
        $allowed = [
            'student_documents' => 'file_path',
            'homework_submissions' => 'file_path',
            'homework' => 'attachment_path',
            'students' => 'photo',
        ];
        abort_unless(is_string($table) && is_string($column) && isset($allowed[$table]) && $allowed[$table] === $column, 422, 'Rollback manifest contains an unexpected database target.');
        abort_unless(
            is_string($backup) && $backup !== ''
                && is_string($publicPath) && $publicPath !== ''
                && is_string($hash) && preg_match('/^[a-f0-9]{64}$/', $hash) === 1
                && is_string($privatePath) && $privatePath !== ''
                && is_numeric($entry['id'] ?? null)
                && ! str_starts_with($publicPath, '/')
                && ! preg_match('#^[A-Za-z]:#', $publicPath)
                && ! str_contains($publicPath, "\0")
                && ! str_contains($publicPath, '\\')
                && preg_match('#(^|/)\.\.(/|$)#', $publicPath) !== 1
                && str_starts_with($backup, "{$backupDir}/objects/")
                && str_starts_with($privatePath, 'tenants/')
                && ! str_starts_with($privatePath, '/')
                && ! str_contains($privatePath, "\0")
                && ! str_contains($privatePath, '\\')
                && preg_match('#(^|/)\.\.(/|$)#', $privatePath) !== 1
                && $private->exists($backup),
            422,
            'A backup path is unsafe or a required backup file is missing.',
        );
        $backupMeta = $fileHash($private, $backup);
        abort_unless($backupMeta !== null && hash_equals($hash, $backupMeta['sha256']) && $backupMeta['size'] === ($entry['size'] ?? null), 422, 'A backup file failed integrity verification.');

        if ($public->exists($publicPath)) {
            $currentPublic = $fileHash($public, $publicPath);
            abort_unless($currentPublic !== null && hash_equals($hash, $currentPublic['sha256']) && $currentPublic['size'] === $backupMeta['size'], 409, 'A different public file already exists; refusing to overwrite it.');
        } else {
            abort_unless($copyStream($private, $public, $backup, $publicPath), 500, 'Could not restore a public file.');
            $restoredPublic = $fileHash($public, $publicPath);
            abort_unless($restoredPublic !== null && hash_equals($hash, $restoredPublic['sha256']) && $restoredPublic['size'] === $backupMeta['size'], 500, 'Restored public file failed integrity verification.');
        }

        if ($privatePath !== $publicPath) {
            DB::table($table)->where('id', $entry['id'])->where($column, $privatePath)->update([$column => $publicPath]);
        }
        $restored++;
    }

    $this->info("Restored {$restored} verified public files. Private copies were retained.");
})->purpose('Restore public copies from a verified student-file backup manifest');
