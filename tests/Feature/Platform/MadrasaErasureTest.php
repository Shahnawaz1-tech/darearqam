<?php

use App\Enums\PlatformRole;
use App\Jobs\EraseMadrasa;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\PlatformAuditLog;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\User;
use App\Providers\MadrasaDatabaseServiceProvider;
use App\Services\MadrasaBackup;
use App\Services\MadrasaDatabaseBuilder;
use App\Services\MadrasaEraser;
use App\Services\MadrasaMove;
use App\Services\MadrasaReturn;
use App\Services\MadrasaRows;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\TenantContext;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-12-26 08:00:00');
    Storage::fake('private');
    Storage::fake('public');
    $this->boss = User::factory()->create(['name' => 'Boss']);
    $this->boss->forceFill(['is_platform_admin' => true])->save();
    $this->north = Tenant::create(['name' => 'North', 'contact_email' => 'office@north.test', 'contact_phone' => '0300', 'address' => 'Street 1']);
    $this->south = Tenant::create(['name' => 'South']);
});

afterEach(fn () => app(TenantContext::class)->initialize(new Collection, null));

function memberWithPhoto(string $role, Tenant ...$madrasas): User
{
    $person = User::factory()->create();
    $person->forceFill(['registration_status' => 'approved', 'avatar_path' => 'avatars/'.Str::uuid().'.jpg'])->save();
    Storage::disk('public')->put($person->avatar_path, "Photo of {$person->id}");
    foreach ($madrasas as $madrasa) {
        $madrasa->users()->attach($person->id, ['role' => $role]);
    }

    return $person;
}

/** Records of several kinds, so that links between tables, files and the platform's own books are all there. */
function fillMadrasa(Tenant $madrasa, User $teacher, User $pupil): Student
{
    $student = PublicTenant::run($madrasa, function () use ($madrasa, $teacher, $pupil): Student {
        $branch = Branch::create(['name' => 'Main', 'tenant_id' => $madrasa->id]);
        $class = MadrasaClass::create(['name' => 'Oola', 'session' => '2026', 'is_active' => true, 'branch_id' => $branch->id]);
        Subject::create(['class_id' => $class->id, 'name' => 'نحو', 'total_marks' => 100, 'passing_marks' => 40, 'teacher_id' => $teacher->id]);
        $student = Student::create(['name' => "Student of {$madrasa->name}", 'status' => 'active', 'class_id' => $class->id, 'branch_id' => $branch->id, 'user_id' => $pupil->id]);
        StudentCertificate::create(['student_id' => $student->id, 'type' => 'character', 'title' => 'Character', 'content' => 'نیک چلن', 'certificate_number' => "C-{$madrasa->id}", 'verification_token' => Str::random(64), 'issue_date' => '2026-06-01', 'issued_by' => $teacher->id]);

        return $student;
    });
    Storage::disk('private')->put("tenants/{$madrasa->id}/students/{$student->id}/documents/form.pdf", "Form of {$madrasa->name}");
    Storage::disk('private')->put("tenants/{$madrasa->id}/plan-payments/slip.jpg", 'Slip');
    Storage::disk('public')->put("tenants/{$madrasa->id}/branding/logo.png", "Logo of {$madrasa->name}");
    DB::table('plan_payments')->insert(['tenant_id' => $madrasa->id, 'amount' => 2000, 'paid_on' => '2026-06-01', 'method' => 'cash', 'recorded_by_name' => 'Boss', 'proof_path' => "tenants/{$madrasa->id}/plan-payments/slip.jpg", 'request_key' => Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);

    return $student;
}

function deletedLongAgo(Tenant $madrasa, int $days = 90): Tenant
{
    $madrasa->forceFill(['status' => Tenant::STATUS_DELETED, 'status_before_deletion' => 'active', 'deleted_at' => now()->subDays($days)])->save();

    return $madrasa;
}

/** @return array<string, array<int, stdClass>> every row that is not of this madrasa */
function rowsOfOthers(Tenant $madrasa): array
{
    [$rows, $which] = [[], app(MadrasaRows::class)];
    foreach (app(MadrasaDatabaseBuilder::class)->tables() as $table) {
        $rows[$table] = DB::table($table)->whereNotIn('id', $which->shared($table, $madrasa)->select("{$table}.id"))->orderBy('id')->get()->all();
    }

    return $rows;
}

/** @return array<string, array<int, stdClass>> every row of this madrasa */
function rowsOf(Tenant $madrasa, ?Connection $own = null): array
{
    [$rows, $which] = [[], app(MadrasaRows::class)];
    foreach (app(MadrasaDatabaseBuilder::class)->tables() as $table) {
        $found = $which->in($own ?? DB::connection(), $table, $madrasa)->get();
        if ($found->isNotEmpty()) {
            $rows[$table] = $found->sortBy('id')->values()->all();
        }
    }

    return $rows;
}

function useOwnDatabases(): void
{
    // On MySQL every madrasa would get a real database on the server the tests run on.
    if (DB::getDriverName() !== 'sqlite') {
        test()->markTestSkipped('Separate databases are tested with SQLite files.');
    }
    config(['tenancy.own_databases' => true]);
    (new MadrasaDatabaseServiceProvider(app()))->boot();
}

/** @return array<string, string> */
function eraseForm(array $change = []): array
{
    return ['name' => 'North', 'reason' => 'They asked for it', 'password' => 'password', ...$change];
}

test('every platform table that names a madrasa is erased or kept on purpose', function () {
    $kept = ['subscriptions', 'plan_payments', 'plan_invoices', 'plan_refunds', 'plan_checkouts', 'platform_audit_logs'];
    $named = array_values(array_filter(MadrasaDatabaseBuilder::PLATFORM_TABLES, fn (string $table): bool => Schema::hasColumn($table, 'tenant_id')));

    expect($named)->toEqualCanonicalizing([...$kept, ...MadrasaBackup::PLATFORM_ROWS]);
});

test('nobody else, nothing too early and no wrong name or password erases anything', function () {
    Queue::fake();
    $url = route('platform.madrasas.erase', $this->north);
    deletedLongAgo($this->north);

    $this->post($url, eraseForm())->assertRedirect(route('login'));
    $this->actingAs(memberWithPhoto(Tenant::ROLE_OWNER, $this->north))->post($url, eraseForm())->assertForbidden();
    foreach ([PlatformRole::Billing, PlatformRole::Support] as $role) {
        $worker = User::factory()->create();
        $worker->forceFill(['platform_role' => $role->value, 'two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($worker)->post($url, eraseForm())->assertForbidden();
        $this->post(route('platform.madrasas.erase.again', $this->north))->assertForbidden();
        $this->get(route('platform.madrasas.show', $this->north))->assertInertia(fn (Assert $page) => $page->where('erasure', null));
    }

    $this->actingAs($this->boss);
    $this->post($url, eraseForm(['name' => 'South']))->assertSessionHasErrors('name');
    $this->post($url, eraseForm(['password' => 'wrong']))->assertSessionHasErrors('password');
    $this->post($url, eraseForm(['reason' => '']))->assertSessionHasErrors('reason');
    $this->post(route('platform.madrasas.erase.again', $this->north))->assertSessionHasErrors('action');

    deletedLongAgo($this->north, 89);
    $this->post($url, eraseForm())->assertSessionHasErrors('action');
    $this->get(route('platform.madrasas.show', $this->north))->assertInertia(fn (Assert $page) => $page->where('erasure.state', 'waiting'));

    $this->north->forceFill(['status' => 'suspended'])->save();
    $this->post($url, eraseForm())->assertSessionHasErrors('action');

    deletedLongAgo($this->north);
    config(['madrasa.public_tenant_id' => $this->north->id]);
    $this->post($url, eraseForm())->assertSessionHasErrors('action');

    Queue::assertNothingPushed();
    expect($this->north->refresh()->status)->toBe('deleted')
        ->and(PlatformAuditLog::query()->where('action', 'erase_started')->exists())->toBeFalse();
});

test('everything of the madrasa goes, and nothing of anybody else', function () {
    $teacher = memberWithPhoto(Tenant::ROLE_STAFF, $this->north);
    $pupil = memberWithPhoto(Tenant::ROLE_STUDENT, $this->north);
    $both = memberWithPhoto(Tenant::ROLE_PARENT, $this->north, $this->south);
    $neighbour = memberWithPhoto(Tenant::ROLE_OWNER, $this->south);
    // Taught here, and is still named in the other madrasa's records without being a member there.
    $named = memberWithPhoto(Tenant::ROLE_STAFF, $this->north);
    $this->north->users()->attach($this->boss->id, ['role' => Tenant::ROLE_ADMIN]);
    fillMadrasa($this->north, $teacher, $pupil);
    $theirs = fillMadrasa($this->south, $named, $neighbour);
    TenantDomain::query()->forceCreate(['tenant_id' => $this->north->id, 'host' => 'north.example.org', 'token' => Str::random(40)]);
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $teacher->id, 'payload' => '', 'last_activity' => 1]);
    DB::table('password_reset_tokens')->insert(['email' => $teacher->email, 'token' => 'x']);
    deletedLongAgo($this->north);
    $before = rowsOfOthers($this->north);

    $this->actingAs($this->boss)->get(route('platform.madrasas.show', $this->north))
        ->assertInertia(fn (Assert $page) => $page->where('erasure.state', 'possible')->where('erasure.failed', false));
    $this->post(route('platform.madrasas.erase', $this->north), eraseForm())->assertSessionHasNoErrors();

    expect($this->north->refresh()->status)->toBe('erased')
        ->and(rowsOf($this->north))->toBe([])
        ->and(rowsOfOthers($this->north))->toEqual($before)
        ->and(User::query()->whereKey([$teacher->id, $pupil->id])->exists())->toBeFalse()
        ->and(User::query()->whereKey([$both->id, $neighbour->id, $named->id, $this->boss->id])->count())->toBe(4)
        ->and(DB::table('tenant_user')->where('tenant_id', $this->north->id)->exists())->toBeFalse()
        ->and($both->tenants()->pluck('tenants.name')->all())->toBe(['South'])
        ->and(DB::table('sessions')->where('id', 'abc')->exists())->toBeFalse()
        ->and(DB::table('password_reset_tokens')->exists())->toBeFalse()
        ->and(DB::table('tenant_domains')->exists())->toBeFalse();

    Storage::disk('private')->assertMissing("tenants/{$this->north->id}/students")->assertExists("tenants/{$this->north->id}/plan-payments/slip.jpg")
        ->assertExists("tenants/{$this->south->id}/students/{$theirs->id}/documents/form.pdf");
    Storage::disk('public')->assertMissing("tenants/{$this->north->id}")->assertExists("tenants/{$this->south->id}/branding/logo.png")
        ->assertMissing($teacher->avatar_path)->assertExists($both->avatar_path)->assertExists($named->avatar_path);

    // Only its name and what its payments need is left, also of columns that are added later.
    $left = array_filter((array) DB::table('tenants')->find($this->north->id), fn (mixed $value): bool => $value !== null && $value != 0);
    expect(array_keys($left))->toEqualCanonicalizing(['id', 'name', 'timezone', 'prayer_method', 'status', 'deleted_at', 'created_at', 'updated_at'])
        ->and(DB::table('plan_payments')->where('tenant_id', $this->north->id)->value('amount'))->toEqual(2000)
        ->and(PlatformAuditLog::query()->where('tenant_id', $this->north->id)->orderBy('id')->pluck('action')->all())->toBe(['erase_started', 'records_erased', 'erased']);

    $folder = PlatformAuditLog::query()->where('action', 'records_erased')->value('note');
    app(MadrasaBackup::class)->verify($folder);
    $this->get(route('platform.madrasas.show', $this->north))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('erasure', ['state' => 'erased', 'failed' => false, 'backup' => $folder])->where('records', null)->where('usage.students', 0)->where('paid', 2000));
    $this->get(route('platform.madrasas.index'))->assertInertia(fn (Assert $page) => $page->has('madrasas.data', 1)->where('counts.erased', 1));
    $this->get(route('platform.madrasas.index', ['status' => 'erased']))->assertInertia(fn (Assert $page) => $page->has('madrasas.data', 1));
    $this->get(route('platform.madrasas.edit', $this->north))->assertRedirect(route('platform.madrasas.show', $this->north));
    $this->post(route('platform.madrasas.restore', $this->north))->assertSessionHasErrors('action');
    $this->post(route('platform.madrasas.erase', $this->north), eraseForm())->assertSessionHasErrors('action');
});

test('a problem before the records are erased leaves everything as it was', function (Closure $trouble, string $cause) {
    Exceptions::fake();
    fillMadrasa($this->north, memberWithPhoto(Tenant::ROLE_STAFF, $this->north), memberWithPhoto(Tenant::ROLE_STUDENT, $this->north));
    $theirs = fillMadrasa($this->south, memberWithPhoto(Tenant::ROLE_STAFF, $this->south), memberWithPhoto(Tenant::ROLE_STUDENT, $this->south));
    deletedLongAgo($this->north);
    $trouble($this->north, $theirs);
    $before = [rowsOf($this->north), rowsOfOthers($this->north), User::query()->count(), Storage::disk('private')->allFiles('tenants'), Storage::disk('public')->allFiles()];

    $this->actingAs($this->boss)->post(route('platform.madrasas.erase', $this->north), eraseForm())->assertSessionHasNoErrors();

    Exceptions::assertReported(fn (RuntimeException $exception): bool => str_contains($exception->getMessage(), $cause));
    app()->forgetInstance(MadrasaBackup::class);
    expect([rowsOf($this->north), rowsOfOthers($this->north), User::query()->count(), Storage::disk('private')->allFiles('tenants'), Storage::disk('public')->allFiles()])->toEqual($before)
        ->and($this->north->refresh()->status)->toBe('deleted')
        // A copy of people's data that nobody needs is not left lying around.
        ->and(Storage::disk('private')->allFiles('backups'))->toBe([]);
    $this->get(route('platform.madrasas.show', $this->north))->assertInertia(fn (Assert $page) => $page->where('erasure', ['state' => 'possible', 'failed' => true, 'backup' => null]));
    $this->post(route('platform.madrasas.restore', $this->north))->assertSessionHasNoErrors();
    expect($this->north->refresh()->status)->toBe('active');
})->with([
    'a row of the neighbour hangs on this madrasa' => [function (Tenant $north, Student $theirs) {
        $class = DB::table('classes')->where('tenant_id', $north->id)->value('id');
        DB::table('students')->where('id', $theirs->id)->update(['class_id' => $class]);
    }, 'students.class_id: 1 rows point at classes'],
    'the backup cannot be read back' => [fn () => app()->instance(MadrasaBackup::class, new class(app(MadrasaDatabaseBuilder::class), app(MadrasaRows::class)) extends MadrasaBackup
    {
        public function verify(string $folder): void
        {
            $file = Storage::disk('private')->path("{$folder}/rows/students.jsonl.gz");
            file_put_contents($file, substr((string) file_get_contents($file), 0, 40));
            parent::verify($folder);
        }
    }), 'the rows of students are damaged'],
    'a record is added after the backup' => [fn (Tenant $north) => app()->instance(MadrasaBackup::class, new class(app(MadrasaDatabaseBuilder::class), app(MadrasaRows::class)) extends MadrasaBackup
    {
        public function make(Tenant $madrasa, Connection $records): string
        {
            $folder = parent::make($madrasa, $records);
            DB::table('classes')->insert(['tenant_id' => $madrasa->id, 'name' => 'Late', 'session' => '2026']);

            return $folder;
        }

        public function remove(string $folder): void
        {
            // So that both sides of the comparison below are the same.
            DB::table('classes')->where('name', 'Late')->delete();
            parent::remove($folder);
        }
    }), 'classes: changed since the backup'],
]);

test('what stopped after the records were erased is finished later, from the same backup', function () {
    $student = fillMadrasa($this->north, memberWithPhoto(Tenant::ROLE_STAFF, $this->north), memberWithPhoto(Tenant::ROLE_STUDENT, $this->north));
    deletedLongAgo($this->north);
    app()->instance(MadrasaBackup::class, new class(app(MadrasaDatabaseBuilder::class), app(MadrasaRows::class)) extends MadrasaBackup
    {
        public function make(Tenant $madrasa, Connection $records): string
        {
            $folder = parent::make($madrasa, $records);
            Storage::disk('private')->put("tenants/{$madrasa->id}/late.pdf", 'Not in the backup');

            return $folder;
        }
    });

    $this->actingAs($this->boss)->post(route('platform.madrasas.erase', $this->north), eraseForm());
    app()->forgetInstance(MadrasaBackup::class);
    $folder = PlatformAuditLog::query()->where('action', 'records_erased')->value('note');
    expect($this->north->refresh()->status)->toBe('erasing')->and(rowsOf($this->north))->toBe([]);
    Storage::disk('private')->assertExists("tenants/{$this->north->id}/students/{$student->id}/documents/form.pdf");
    $this->get(route('platform.madrasas.show', $this->north))->assertInertia(fn (Assert $page) => $page->where('erasure', ['state' => 'stopped', 'failed' => false, 'backup' => $folder]));
    $this->post(route('platform.madrasas.restore', $this->north))->assertSessionHasErrors('action');

    Storage::disk('private')->delete("tenants/{$this->north->id}/late.pdf");
    $this->post(route('platform.madrasas.erase.again', $this->north))->assertSessionHasNoErrors();
    expect($this->north->refresh()->status)->toBe('erased')
        ->and(PlatformAuditLog::query()->where('action', 'records_erased')->count())->toBe(1);
    Storage::disk('private')->assertMissing("tenants/{$this->north->id}/students");
});

test('a damaged backup stops the files from being erased', function () {
    fillMadrasa($this->north, memberWithPhoto(Tenant::ROLE_STAFF, $this->north), memberWithPhoto(Tenant::ROLE_STUDENT, $this->north));
    deletedLongAgo($this->north)->forceFill(['status' => 'erasing'])->save();
    $folder = app(MadrasaBackup::class)->make($this->north, DB::connection());
    PlatformAuditLog::record($this->boss, 'erase_started', null, [], $this->north);
    PlatformAuditLog::record(null, 'records_erased', $folder, [], $this->north);
    Storage::disk('private')->put("{$folder}/files/public/tenants/{$this->north->id}/branding/logo.png", 'other');

    expect(fn () => app(MadrasaEraser::class)->run($this->north))->toThrow(RuntimeException::class);
    Storage::disk('public')->assertExists("tenants/{$this->north->id}/branding/logo.png");
});

test('restored before the work begins, or given to a second worker, nothing goes wrong', function () {
    Queue::fake();
    fillMadrasa($this->north, memberWithPhoto(Tenant::ROLE_STAFF, $this->north), memberWithPhoto(Tenant::ROLE_STUDENT, $this->north));
    deletedLongAgo($this->north);
    $this->actingAs($this->boss)->post(route('platform.madrasas.erase', $this->north), eraseForm())->assertSessionHasNoErrors();
    Queue::assertPushed(EraseMadrasa::class, 1);
    $this->get(route('platform.madrasas.show', $this->north))->assertInertia(fn (Assert $page) => $page->where('erasure.state', 'working'));
    $this->post(route('platform.madrasas.restore', $this->north))->assertSessionHasErrors('action');

    // While it works: neither a second press nor a second worker disturbs it.
    $this->post(route('platform.madrasas.erase.again', $this->north));
    Queue::assertPushed(EraseMadrasa::class, 1);
    (new EraseMadrasa($this->north->id))->failed(new MaxAttemptsExceededException);
    expect($this->north->refresh()->status)->toBe('erasing');

    // Nobody works on it any more.
    $this->travel(31)->minutes();
    $this->get(route('platform.madrasas.show', $this->north))->assertInertia(fn (Assert $page) => $page->where('erasure', ['state' => 'stopped', 'failed' => false, 'backup' => null]));
    (new EraseMadrasa($this->north->id))->failed(new MaxAttemptsExceededException);
    expect($this->north->refresh()->status)->toBe('deleted');

    $this->post(route('platform.madrasas.restore', $this->north))->assertSessionHasNoErrors();
    app()->call([new EraseMadrasa($this->north->id), 'handle']);
    expect($this->north->refresh()->status)->toBe('active')->and(rowsOf($this->north))->toHaveKeys(['students', 'classes', 'student_certificates']);
});

test('with a database of its own, that database and the old shared rows go too', function () {
    useOwnDatabases();
    $guest = memberWithPhoto(Tenant::ROLE_STAFF, $this->north);
    fillMadrasa($this->north, memberWithPhoto(Tenant::ROLE_STAFF, $this->north), memberWithPhoto(Tenant::ROLE_STUDENT, $this->north));
    fillMadrasa($this->south, $guest, memberWithPhoto(Tenant::ROLE_STUDENT, $this->south));
    foreach ([$this->north, $this->south] as $madrasa) {
        app(MadrasaMove::class)->run($madrasa, fn () => null);
    }
    // Named only in the neighbour's own database.
    DB::table('subjects')->where('tenant_id', $this->south->id)->update(['teacher_id' => null]);
    DB::table('student_certificates')->where('tenant_id', $this->south->id)->update(['issued_by' => null]);
    PublicTenant::run($this->north->refresh(), fn () => Student::create(['name' => 'After the move', 'status' => 'active']));
    $neighbour = rowsOf($this->south, app(MadrasaDatabases::class)->connection($this->south->refresh()));
    $shared = rowsOfOthers($this->north);
    deletedLongAgo($this->north);

    $this->actingAs($this->boss)->post(route('platform.madrasas.erase', $this->north), eraseForm())->assertSessionHasNoErrors();

    $folder = PlatformAuditLog::query()->where('action', 'records_erased')->value('note');
    expect($this->north->refresh()->status)->toBe('erased')
        ->and($this->north->getAttribute('database_state'))->toBeNull()
        ->and(config("database.connections.madrasa_{$this->north->id}"))->toBeNull()
        ->and(rowsOf($this->north))->toBe([])
        ->and(DB::table('madrasa_codes')->where('tenant_id', $this->north->id)->exists())->toBeFalse()
        ->and(rowsOfOthers($this->north))->toEqual($shared)
        ->and(rowsOf($this->south, app(MadrasaDatabases::class)->connection($this->south)))->toEqual($neighbour)
        ->and(User::query()->whereKey($guest->id)->exists())->toBeTrue()
        ->and(array_column(iterator_to_array(app(MadrasaBackup::class)->rows($folder, 'students')), 'name'))->toContain('After the move');
});

test('the last backup brings a madrasa back as it was', function (bool $own) {
    if ($own) {
        useOwnDatabases();
    }
    [$teacher, $pupil] = [memberWithPhoto(Tenant::ROLE_STAFF, $this->north), memberWithPhoto(Tenant::ROLE_STUDENT, $this->north)];
    $student = fillMadrasa($this->north, $teacher, $pupil);
    TenantDomain::query()->forceCreate(['tenant_id' => $this->north->id, 'host' => 'north.example.org', 'token' => Str::random(40)]);
    if ($own) {
        app(MadrasaMove::class)->run($this->north, fn () => null);
        PublicTenant::run($this->north->refresh(), fn () => Student::create(['name' => 'After the move', 'status' => 'active']));
    }
    deletedLongAgo($this->north);
    $place = fn (): ?Connection => $own ? app(MadrasaDatabases::class)->connection($this->north->refresh()) : null;
    $before = [rowsOf($this->north, $place()), DB::table('tenant_user')->orderBy('user_id')->get()->all(), DB::table('tenant_domains')->get()->all(), (array) DB::table('users')->find($teacher->id)];
    $details = array_diff_key((array) DB::table('tenants')->find($this->north->id), array_flip(['updated_at', 'database_since']));
    $this->actingAs($this->boss)->post(route('platform.madrasas.erase', $this->north), eraseForm());
    $folder = PlatformAuditLog::query()->where('action', 'records_erased')->value('note');
    // Someone has registered with the pupil's email since.
    $newer = User::factory()->create(['email' => $pupil->email]);

    $this->artisan('madrasa:bring-back', ['folder' => $folder])->expectsConfirmation("Bring back everything in {$folder}?", 'yes')
        ->expectsOutputToContain("Account {$pupil->id}: its email belongs to a newer account")->assertSuccessful();

    expect([rowsOf($this->north, $place()), DB::table('tenant_user')->orderBy('user_id')->get()->all(), DB::table('tenant_domains')->get()->all(), (array) DB::table('users')->find($teacher->id)])->toEqual($before)
        ->and(array_diff_key((array) DB::table('tenants')->find($this->north->id), array_flip(['updated_at', 'database_since'])))->toEqual($details)
        ->and($newer->refresh()->email)->toBe($pupil->email);
    Storage::disk('private')->assertExists("tenants/{$this->north->id}/students/{$student->id}/documents/form.pdf");
    Storage::disk('public')->assertExists([$teacher->avatar_path, "tenants/{$this->north->id}/branding/logo.png"]);

    $this->artisan('madrasa:bring-back', ['folder' => $folder])->expectsConfirmation("Bring back everything in {$folder}?", 'yes')->assertFailed();
    $this->post(route('platform.madrasas.restore', $this->north))->assertSessionHasNoErrors();
    expect($this->north->refresh()->status)->toBe('active');
})->with(['in the shared database' => [false], 'in its own database' => [true]]);

test('a backup is only read from the folder of backups, and never thrown away by mistake', function () {
    Storage::disk('private')->put('tenants/1/keep.pdf', 'x');
    expect(fn () => app(MadrasaBackup::class)->remove('tenants/1'))->toThrow(RuntimeException::class)
        ->and(fn () => app(MadrasaReturn::class)->run('backups/madrasa-000001-20260101-000000'))->toThrow(Exception::class);
    Storage::disk('private')->assertExists('tenants/1/keep.pdf');
});

test('only the madrasa’s own database can be removed', function () {
    useOwnDatabases();
    app(MadrasaMove::class)->run($this->north, fn () => null);
    $builder = app(MadrasaDatabaseBuilder::class);

    expect(fn () => $builder->drop($this->north))->toThrow(RuntimeException::class, 'may belong to something else');
    $this->north->refresh()->forceFill(['status' => 'erasing', 'database_name' => $builder->nameFor($this->south)])->save();
    expect(fn () => $builder->drop($this->north))->toThrow(RuntimeException::class, 'may belong to something else');
    $this->north->forceFill(['database_name' => $builder->nameFor($this->north)])->save();
    app(MadrasaDatabases::class)->connection($this->north)->table('tenants')->insert(['id' => $this->south->id, 'name' => 'South']);
    expect(fn () => $builder->drop($this->north))->toThrow(RuntimeException::class, 'another madrasa');
});
