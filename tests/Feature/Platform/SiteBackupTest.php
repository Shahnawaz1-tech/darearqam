<?php

use App\Jobs\MakeSiteBackup;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BackupPlace;
use App\Services\DatabaseCopy;
use App\Services\DatabaseCopyFailed;
use App\Services\ServerCheck;
use App\Services\SiteBackup;
use App\Tenancy\MadrasaDatabases;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('private');
    Storage::fake('public');
    $this->folder = str_replace('\\', '/', sys_get_temp_dir()).'/site-backup-'.bin2hex(random_bytes(6));
    mkdir($this->folder);
    config(['backup.second_place' => null, 'backup.test_database' => null]);
});

afterEach(function () {
    DB::setDefaultConnection(config('backup-test.default', DB::getDefaultConnection()));
    foreach (['site', 'backup_try', 'backup_own'] as $name) {
        DB::purge($name);
    }
    File::deleteDirectory($this->folder);
});

/** The site on a database in a file, because one in the memory cannot be copied inside a test. */
function siteOnFile(): User
{
    if (DB::getDriverName() !== 'sqlite') {
        test()->markTestSkipped('On MySQL the backup itself is run, see .github/workflows/tests.yml.');
    }
    $structure = DB::table('sqlite_master')->whereNotNull('sql')->where('name', 'not like', 'sqlite_%')->orderByRaw("type = 'table' desc")->pluck('sql');
    touch($file = test()->folder.'/site.sqlite');
    config(['backup-test.default' => DB::getDefaultConnection(), 'database.connections.site' => [...config('database.connections.sqlite'), 'database' => $file]]);
    DB::setDefaultConnection('site');
    DB::transaction(fn () => $structure->each(fn (string $sql) => DB::statement($sql)));
    $owner = User::factory()->create(['email' => 'owner@madrasa.test', 'locale' => 'ur']);
    $owner->forceFill(['is_platform_admin' => true, 'registration_status' => 'approved'])->save();

    return $owner;
}

/** Closed for visitors, without the file that closes the real one. */
function siteClosed(): void
{
    app()->instance(MaintenanceMode::class, new class implements MaintenanceMode
    {
        public function activate(array $payload): void {}

        public function deactivate(): void {}

        public function active(): bool
        {
            return true;
        }

        public function data(): array
        {
            return [];
        }
    });
}

/** What the page Server says about backups, and what server:watch goes by. */
function backupPoint(): string
{
    return app(ServerCheck::class)->all(null, ['backup'])[0]['state'];
}

/** @return array{int, string} */
function backupCommand(string $command, array $with = []): array
{
    return [Artisan::call($command, [...$with, '--no-interaction' => true]), Artisan::output()];
}

test('a backup holds every record and every file, and keeps a file only once', function () {
    siteOnFile();
    Storage::disk('private')->put('students/1/paper.pdf', 'birth certificate');
    Storage::disk('private')->put('students/2/same.pdf', 'birth certificate');
    Storage::disk('private')->put('backups/by-hand.sql', 'old');
    Storage::disk('public')->put('logos/a.png', 'logo');

    [$code, $said] = backupCommand('backup:run');
    $place = app(SiteBackup::class)->place();
    [$name] = $place->names();
    $list = $place->contents($name);

    expect($code)->toBe(0)->and($said)->toContain($name, 'BACKUP_SECOND_PLACE')
        ->and($list['databases'])->toHaveCount(1)->and($list['databases'][0]['tables'])->toBeGreaterThan(100)
        ->and($list['files']['count'])->toBe(4)
        ->and(collect($place->files($name))->map(fn (array $file) => "{$file['disk']}/{$file['path']}")->sort()->values()->all())
        ->toBe(['private/backups/by-hand.sql', 'private/students/1/paper.pdf', 'private/students/2/same.pdf', 'public/logos/a.png'])
        ->and(glob(dirname($place->pathOf($name)).'/files/*/*'))->toHaveCount(3);
    $place->verify($name);

    // The next night: what did not change is taken over, and the backups are not backed up.
    $this->travel(1)->days();
    Storage::disk('public')->put('logos/a.png', 'a new logo');
    backupCommand('backup:run');
    [$second, $first] = $place->names();
    expect($first)->toBe($name)->and($place->contents($second)['files']['count'])->toBe(4)
        ->and(glob(dirname($place->pathOf($name)).'/files/*/*'))->toHaveCount(4);
    $place->verify($first);
    $place->verify($second);
});

test('old backups go, one of each week stays longer, and the newest is never removed', function () {
    $place = new BackupPlace($this->folder.'/place');
    $start = now()->startOfDay()->addHours(2);
    file_put_contents($this->folder.'/file', 'x');
    for ($day = 100; $day >= 0; $day--) {
        $this->travelTo($start->copy()->subDays($day));
        $place->begin($name = now()->format('Ymd-His'));
        file_put_contents($this->folder.'/file', "file of day {$day}");
        $file = ['disk' => 'public', 'path' => 'file', 'changed' => 0, ...$place->keep($this->folder.'/file')];
        $place->finish($name, ['databases' => [], 'files' => $place->listFiles($name, [$file])]);
    }
    // Work that was cut off: an old one, and one that may be going on.
    $place->begin('20200101-020000');
    $place->begin(now()->addSecond()->format('Ymd-His'));

    $place->tidy(14, 8);
    $names = $place->names();
    $days = array_map(fn (string $name) => (int) round($place->madeAt($name)->diffInDays(now())), $names);

    expect(array_slice($days, 0, 15))->toBe(range(0, 14))
        ->and(count($names))->toBeGreaterThanOrEqual(20)->toBeLessThanOrEqual(23)
        ->and(max($days))->toBeGreaterThan(48)->toBeLessThanOrEqual(56)
        ->and(glob($this->folder.'/place/files/*/*'))->toHaveCount(count($names))
        ->and(is_dir($this->folder.'/place/20200101-020000'))->toBeFalse()
        ->and(is_dir($place->pathOf(now()->addSecond()->format('Ymd-His'))))->toBeTrue();
    foreach ($names as $name) {
        $place->verify($name);
    }

    // The nightly work stood still for a year.
    $this->travel(400)->days();
    $place->tidy(14, 8);
    expect($place->names())->toBe([$names[0]]);
    $place->verify($names[0]);
});

test('damage is noticed, never removes good files, and is repaired by the next backup', function () {
    siteOnFile();
    Storage::disk('public')->put('a.png', 'logo');
    $backups = app(SiteBackup::class);
    $name = $backups->run();
    $place = $backups->place();

    $kept = $place->pathOfFile(hash('sha256', 'logo'));
    file_put_contents($kept, 'lgoo');
    expect(fn () => $place->verify($name))->toThrow(RuntimeException::class, 'a file is missing or damaged');
    $this->travel(1)->minutes();
    $backups->run();
    expect(file_get_contents($kept))->toBe('logo');
    $place->verify($name);

    // A list that breaks off must not make files look unneeded.
    file_put_contents($list = $place->pathOf($name, 'files.jsonl.gz'), substr(file_get_contents($list), 0, 30));
    expect(fn () => $place->tidy(14, 8))->toThrow(RuntimeException::class)->and(is_file($kept))->toBeTrue();
    $this->travel(1)->minutes();
    $newest = $backups->run();
    $place->verify($newest);

    $copy = $place->pathOf($newest, $place->contents($newest)['databases'][0]['file']);
    file_put_contents($copy, 'x', FILE_APPEND);
    expect(fn () => $place->verify($newest))->toThrow(RuntimeException::class, 'the copy of the database site is missing or damaged');
});

test('a copy of MySQL that breaks off is refused, and only notation is overlooked', function () {
    $write = function (string $text): string {
        file_put_contents($file = $this->folder.'/x.sql.gz', gzencode($text));

        return $file;
    };
    $copy = app(DatabaseCopy::class);
    $table = fn (string $column): string => "-- MySQL dump\nCREATE TABLE `a` (\n  `name` varchar(30){$column}\n);\nINSERT INTO `a` VALUES ('x');\n";
    $end = "\n-- Dump completed\n";

    $one = $copy->content($write($table(' COLLATE utf8mb4_unicode_ci NOT NULL').$end));
    expect($one['tables'])->toBe(1)
        ->and($copy->content($write($table(' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL').$end)))->toBe($one)
        ->and($copy->content($write($table(' COLLATE utf8mb4_bin NOT NULL').$end)))->not->toBe($one)
        ->and($copy->content($write(str_replace("'x'", "'y'", $table(' COLLATE utf8mb4_unicode_ci NOT NULL')).$end)))->not->toBe($one)
        ->and(fn () => $copy->content($write($table(''))))->toThrow(RuntimeException::class, 'a part of it is missing');
});

test('trying a backup uses only an empty database of its own', function () {
    siteOnFile();
    $name = app(SiteBackup::class)->run();
    $place = app(SiteBackup::class)->place();
    expect(backupCommand('backup:try'))->sequence(fn ($code) => $code->toBe(1), fn ($said) => $said->toContain('BACKUP_TEST_DATABASE'));
    // Nothing is broken, it was only not set up.
    expect($place->notes($name))->not->toHaveKey('tried_at');

    foreach (['site', 'SITE', '../site'] as $wrong) {
        config(['backup.test_database' => $wrong]);
        expect(backupCommand('backup:try')[0])->toBe(1);
    }
    expect(User::query()->count())->toBe(1);

    config(['backup.test_database' => 'other']);
    $other = app(DatabaseCopy::class)->beside(DB::connection(), 'other', 'backup_try');
    $other->statement('create table somebody (id integer)');
    expect(backupCommand('backup:try'))->sequence(fn ($code) => $code->toBe(1), fn ($said) => $said->toContain('is not empty'))
        ->and(DB::connection('backup_try')->getSchemaBuilder()->hasTable('somebody'))->toBeTrue()
        // The page Server reads this, and server:watch tells the owners.
        ->and($place->notes($name)['tried_well'])->toBeFalse();

    config(['backup.test_database' => 'empty']);
    expect(backupCommand('backup:try'))->sequence(fn ($code) => $code->toBe(0), fn ($said) => $said->toContain($name, 'complete'))
        ->and($place->notes($name)['tried_well'])->toBeTrue()
        ->and(DB::connection('backup_try')->getSchemaBuilder()->getTableListing())->toBe([]);
});

test('the site comes back as it was, and what was there is saved first', function () {
    siteOnFile();
    Storage::disk('private')->put('papers/a.pdf', 'first');
    Storage::disk('public')->put('logo.png', 'logo');
    $name = app(SiteBackup::class)->run();
    $this->travel(1)->hours();
    User::factory()->create(['email' => 'later@madrasa.test']);
    User::query()->where('email', 'owner@madrasa.test')->delete();
    Storage::disk('private')->put('papers/a.pdf', 'changed');
    Storage::disk('private')->put('papers/later.pdf', 'later');
    Storage::disk('public')->delete('logo.png');

    expect(backupCommand('backup:bring-back', ['backup' => $name, '--replace' => 'x'])[1])->toContain('php artisan down');
    siteClosed();
    expect(backupCommand('backup:bring-back', ['backup' => $name])[1])->toContain('nothing was changed')
        ->and(backupCommand('backup:bring-back', ['backup' => '20200101-000000', '--replace' => DB::getDatabaseName()])[1])->toContain('There is no backup')
        ->and(User::query()->pluck('email')->all())->toBe(['later@madrasa.test']);

    $this->travel(1)->minutes();
    [$code, $said] = backupCommand('backup:bring-back', ['backup' => $name, '--replace' => DB::getDatabaseName()]);
    [$before] = app(SiteBackup::class)->place()->names();

    expect($code)->toBe(0)->and($said)->toContain('Files put back: 2', $before, 'php artisan migrate --force')
        ->and($before)->not->toBe($name)
        ->and(User::query()->pluck('email')->all())->toBe(['owner@madrasa.test'])
        ->and(PlatformAuditLog::query()->pluck('note', 'action')->all())->toBe(['site_brought_back' => $name])
        ->and(Storage::disk('private')->get('papers/a.pdf'))->toBe('first')
        ->and(Storage::disk('private')->get('papers/later.pdf'))->toBe('later')
        ->and(Storage::disk('public')->get('logo.png'))->toBe('logo');

    // And back again: nothing that was entered later is lost.
    $this->travel(1)->minutes();
    expect(backupCommand('backup:bring-back', ['backup' => $before, '--replace' => DB::getDatabaseName()])[0])->toBe(0)
        ->and(User::query()->pluck('email')->all())->toBe(['later@madrasa.test'])
        ->and(Storage::disk('private')->get('papers/a.pdf'))->toBe('changed');
});

test('the database of a madrasa with one of its own is in the backup and comes back', function () {
    siteOnFile();
    config(['tenancy.own_databases' => true]);
    $north = Tenant::create(['name' => 'North']);
    $own = app(DatabaseCopy::class)->beside(DB::connection(), $called = sprintf('site_t%06d', $north->id), 'backup_own');
    $own->statement('create table students (name text)');
    $own->table('students')->insert(['name' => 'Bilal']);
    $north->forceFill(['database_state' => MadrasaDatabases::OWN, 'database_name' => $called])->save();

    $name = app(SiteBackup::class)->run();
    expect(array_column(app(SiteBackup::class)->place()->contents($name)['databases'], 'name'))->toBe([$called, 'site']);

    DB::connection('backup_own')->table('students')->update(['name' => 'Changed']);
    siteClosed();
    $this->travel(1)->minutes();
    config(['tenancy.own_databases' => false]);
    expect(backupCommand('backup:bring-back', ['backup' => $name, '--replace' => DB::getDatabaseName()])[1])->toContain('MADRASA_OWN_DATABASES=true');
    config(['tenancy.own_databases' => true]);
    expect(backupCommand('backup:bring-back', ['backup' => $name, '--replace' => DB::getDatabaseName()])[0])->toBe(0)
        ->and(app(DatabaseCopy::class)->beside(DB::connection(), $called, 'backup_own')->table('students')->pluck('name')->all())->toBe(['Bilal']);
});

test('a backup goes to the second place, and a missing one is noticed', function () {
    siteOnFile();
    Storage::disk('public')->put('logo.png', 'logo');
    mkdir($second = $this->folder.'/second');
    config(['backup.second_place' => $second]);

    expect(backupCommand('backup:run')[0])->toBe(0);
    [$name] = app(SiteBackup::class)->place()->names();
    (new BackupPlace($second))->verify($name);
    expect(app(SiteBackup::class)->place()->notes($name))->toHaveKey('copied_at')->and(backupPoint())->toBe('look');

    // The disk is not connected: no folder is made in its place, and the backup here is kept.
    config(['backup.second_place' => $gone = $this->folder.'/gone']);
    $this->travel(1)->days();
    expect(backupCommand('backup:run'))->sequence(fn ($code) => $code->toBe(1), fn ($said) => $said->toContain('second place'))
        ->and(is_dir($gone))->toBeFalse()->and(app(SiteBackup::class)->place()->names())->toHaveCount(2);
    expect(backupPoint())->toBe('bad');
});

test('a backup that fails leaves nothing behind and says so without a word of the records', function () {
    siteOnFile();
    app(SiteBackup::class)->run();
    expect(backupPoint())->toBe('look');
    $this->travel(1)->hours();
    [$good] = app(SiteBackup::class)->place()->names();
    $this->mock(DatabaseCopy::class, function ($mock) {
        $mock->shouldReceive('ending')->andReturn('sql.gz');
        $mock->shouldReceive('write')->andThrow(new DatabaseCopyFailed('mysqldump stopped: name of a child'));
    });

    [$code, $said] = backupCommand('backup:run');
    expect($code)->toBe(1)->and($said)->toContain('in the log')->not->toContain('child')
        ->and(app(SiteBackup::class)->place()->names())->toBe([$good])
        ->and(glob(app(SiteBackup::class)->place()->pathOfOwn('2*')))->toHaveCount(1)
        // Noticed at once, not only when the last good one is too old.
        ->and(backupPoint())->toBe('bad');

    app()->forgetInstance(DatabaseCopy::class);
    $this->travel(1)->hours();
    app(SiteBackup::class)->run();
    expect(backupPoint())->toBe('look');
});

test('two backups at once are refused', function () {
    siteOnFile();
    $lock = app(SiteBackup::class)->place()->lock();
    expect(app(SiteBackup::class)->busy())->toBeTrue()
        ->and(fn () => app(SiteBackup::class)->run())->toThrow(RuntimeException::class, 'at this moment')
        ->and(app(SiteBackup::class)->place()->failedAt())->toBeNull();
    fclose($lock);
    expect(app(SiteBackup::class)->busy())->toBeFalse();
});

test('the owner sees the backups and asks for one, once', function () {
    $owner = siteOnFile();
    $this->actingAs($owner)->get(route('platform.server'))
        ->assertInertia(fn (Assert $page) => $page->where('backups.list', [])->where('backups.running', false)->where('backups.second', false));
    expect(app(SiteBackup::class)->place()->busy())->toBeFalse()->and(Storage::disk('private')->directories())->toBe([]);

    Queue::fake();
    // Without a worker nothing would ever happen, so the button is off and says so.
    config(['queue.default' => 'database']);
    $this->get(route('platform.server'))->assertInertia(fn (Assert $page) => $page->where('backups.possible', false));
    $this->post(route('platform.server.backup'))->assertSessionHasErrors('message');
    Queue::assertNothingPushed();
    ServerCheck::beat(ServerCheck::WORKER);
    $this->get(route('platform.server'))->assertInertia(fn (Assert $page) => $page->where('backups.possible', true));

    $this->post(route('platform.server.backup'))->assertRedirect()->assertSessionHas('success');
    $this->post(route('platform.server.backup'))->assertRedirect();
    Queue::assertPushed(MakeSiteBackup::class, 1);
    expect(PlatformAuditLog::query()->where('action', 'backup_asked')->count())->toBe(1);
    $this->get(route('platform.server'))->assertInertia(fn (Assert $page) => $page->where('backups.running', true));

    app()->call([new MakeSiteBackup, 'handle']);
    [$name] = app(SiteBackup::class)->place()->names();
    expect(Cache::has(MakeSiteBackup::ASKED))->toBeFalse();
    $this->get(route('platform.server'))->assertInertia(fn (Assert $page) => $page->where('backups.running', false)
        ->has('backups.list', 1, fn (Assert $item) => $item->where('name', $name)->where('copied', false)->where('tried', null)->hasAll(['date', 'database', 'files', 'bytes'])));

    // One whose list is damaged does not close the page.
    file_put_contents(app(SiteBackup::class)->place()->pathOf($name, 'backup.json'), '{');
    $this->get(route('platform.server'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('backups.list', []));
});

test('nobody but the owner may ask for a backup', function () {
    Queue::fake();
    $this->post(route('platform.server.backup'))->assertRedirect(route('login'));
    foreach ([null, 'billing', 'support'] as $role) {
        $person = User::factory()->create();
        $person->forceFill(['platform_role' => $role])->save();
        $this->actingAs($person)->post(route('platform.server.backup'))->assertForbidden();
    }
    Queue::assertNothingPushed();
});

test('the page Server says how far the backups can be relied on', function () {
    siteOnFile();
    $point = function (): array {
        $item = collect(app(ServerCheck::class)->all())->firstWhere('key', 'backup');

        return [$item['state'], $item['text']];
    };
    expect($point())->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('php artisan backup:run'));

    $backups = app(SiteBackup::class);
    $name = $backups->run();
    expect($point())->sequence(fn ($state) => $state->toBe('look'), fn ($text) => $text->toContain('BACKUP_SECOND_PLACE'));
    config(['backup.second_place' => $this->folder]);
    expect($point())->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('second place'));
    $backups->place()->note($name, ['copied_at' => now()->toIso8601String()]);
    expect($point())->sequence(fn ($state) => $state->toBe('look'), fn ($text) => $text->toContain('BACKUP_TEST_DATABASE'));
    $backups->place()->note($name, ['tried_at' => now()->toIso8601String(), 'tried_well' => true]);
    expect($point()[0])->toBe('good');
    $backups->place()->note($name, ['tried_well' => false]);
    expect($point())->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('do not rely'));
    $this->travel(31)->hours();
    expect($point())->sequence(fn ($state) => $state->toBe('bad'), fn ($text) => $text->toContain('last night'));
});

test('it runs by itself: every night, and as a test every week when there is a place for it', function () {
    Artisan::call('schedule:list');
    $events = collect(app(Schedule::class)->events())->keyBy(fn ($event) => str($event->command)->after('artisan')->trim(" '\"")->toString());
    expect($events['backup:run']->expression)->toBe('30 2 * * *')->and($events['backup:run']->timezone)->toBe('Asia/Karachi')
        ->and($events['backup:try']->expression)->toBe('0 4 * * 5')
        ->and($events['backup:try']->filtersPass(app()))->toBeFalse();
    config(['backup.test_database' => 'x']);
    expect($events['backup:try']->filtersPass(app()))->toBeTrue();
});
