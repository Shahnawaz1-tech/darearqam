<?php

use App\Jobs\GiveMadrasaItsDatabase;
use App\Jobs\MarkOverdueFeeInvoices;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\OfflineAccessDevice;
use App\Models\PaymentGateway;
use App\Models\PlanCheckout;
use App\Models\PlanInvoice;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\StudentGuardian;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Providers\MadrasaDatabaseServiceProvider;
use App\Services\Attendance\ParentReports;
use App\Services\AttendanceQrCredentialService;
use App\Services\BranchService;
use App\Services\MadrasaCounts;
use App\Services\MadrasaDatabaseBuilder;
use App\Services\MadrasaMove;
use App\Services\PlanLimits;
use App\Services\TenantInvitations;
use App\Support\BranchMembership;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\MadrasaDatabaseUnavailable;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // On MySQL every madrasa would get a real database on the server the tests run on.
    if (DB::getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Separate databases are tested with SQLite files.');
    }
    config(['tenancy.own_databases' => true]);
    (new MadrasaDatabaseServiceProvider(app()))->boot();
    $this->north = Tenant::create(['name' => 'North']);
    $this->south = Tenant::create(['name' => 'South']);
});

// A page leaves its madrasa active, and the test's own cleaning up is for the shared database.
afterEach(fn () => app(TenantContext::class)->initialize(new Collection, null));

/** Gives a madrasa its own database, as the command does. */
function ownDatabase(Tenant $madrasa): Connection
{
    app(MadrasaMove::class)->run($madrasa, fn (string $step) => null);

    return app(MadrasaDatabases::class)->connection($madrasa->refresh());
}

function databasePerson(string $role, Tenant ...$madrasas): User
{
    $person = User::factory()->create();
    $person->forceFill(['registration_status' => 'approved'])->save();
    foreach ($madrasas as $madrasa) {
        $madrasa->users()->attach($person->id, ['role' => $role]);
    }

    return $person;
}

/** @param array<string, mixed> $data */
function databaseStudent(Tenant $madrasa, array $data = []): Student
{
    return PublicTenant::run($madrasa, fn () => Student::create(['name' => "Student of {$madrasa->name}", 'status' => 'active', ...$data]));
}

/** The website is closed, without touching the file that closes the real one. */
function closeWebsite(): void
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

test('every table is either the platform’s or a madrasa’s', function () {
    $own = app(MadrasaDatabaseBuilder::class)->tables();
    $without = array_values(array_filter($own, fn (string $table): bool => ! Schema::hasColumn($table, 'tenant_id')));

    // A new table that is the platform's belongs on the list in MadrasaDatabaseBuilder.
    expect($without)->toBe(['madrasa_rule_items'])
        ->and(array_filter(MadrasaDatabaseBuilder::PLATFORM_TABLES, fn (string $table): bool => ! Schema::hasTable($table)))->toBe([])
        ->and($own)->toContain('students', 'student_fee_payments', 'branches')->not->toContain('users', 'tenants', 'subscriptions');
});

test('switched off, no madrasa can be sent to another database, and old rows are not shown instead', function () {
    config(['tenancy.own_databases' => false]);
    PublicTenant::run($this->north, fn () => expect(DB::getDefaultConnection())->toBe('sqlite'));
    $admin = User::factory()->create();
    $admin->forceFill(['is_platform_admin' => true])->save();
    $this->actingAs($admin)->get(route('platform.madrasas.show', $this->north))->assertInertia(fn (Assert $page) => $page->where('records', null));
    $this->post(route('platform.madrasas.database', $this->north))->assertNotFound();

    $this->north->forceFill(['database_state' => 'own', 'database_name' => 'elsewhere'])->save();
    expect(fn () => PublicTenant::run($this->north, fn () => Student::count()))->toThrow(MadrasaDatabaseUnavailable::class)
        ->and(app(TenantContext::class)->current())->toBeNull();
});

test('a madrasa is copied whole, and its rows in the shared database stay as they were', function () {
    $owner = databasePerson(Tenant::ROLE_OWNER, $this->north);
    $branch = PublicTenant::run($this->north, fn () => Branch::create(['name' => 'Main', 'tenant_id' => $this->north->id]));
    $class = PublicTenant::run($this->north, fn () => MadrasaClass::create(['name' => 'Oola', 'session' => '2026', 'is_active' => true]));
    $mine = databaseStudent($this->north, ['class_id' => $class->id, 'branch_id' => $branch->id, 'user_id' => $owner->id]);
    $theirs = databaseStudent($this->south);
    $before = DB::table('students')->orderBy('id')->get()->all();

    $own = ownDatabase($this->north);

    expect($own->getName())->toBe("madrasa_{$this->north->id}")
        ->and($own->table('students')->pluck('id')->all())->toBe([$mine->id])
        ->and($own->table('classes')->value('name'))->toBe('Oola')
        ->and($own->table('tenants')->pluck('name')->all())->toBe(['North'])
        ->and($own->table('users')->pluck('email')->all())->toBe([$owner->email])
        ->and($own->getSchemaBuilder()->getColumnListing('users'))->not->toContain('password')
        ->and($own->getSchemaBuilder()->hasTable('tenant_user'))->toBeFalse()
        ->and(DB::table('students')->orderBy('id')->get()->all())->toEqual($before);

    PublicTenant::run($this->north, function () use ($mine, $theirs) {
        Student::query()->findOrFail($mine->id)->update(['name' => 'Changed after the move']);
        expect(Student::query()->find($theirs->id))->toBeNull();
        Student::create(['name' => 'New', 'status' => 'active']);
    });
    expect($own->table('students')->orderBy('id')->pluck('name')->all())->toBe(['Changed after the move', 'New'])
        ->and(DB::table('students')->orderBy('id')->get()->all())->toEqual($before);
    PublicTenant::run($this->south, fn () => expect(Student::pluck('name')->all())->toBe(['Student of South'])->and(DB::getDefaultConnection())->toBe('sqlite'));
});

test('two madrasas can have a student with the same number, and neither sees the other’s', function () {
    ownDatabase($this->north);
    ownDatabase($this->south);
    $north = databaseStudent($this->north, ['admission_number' => 'N-1']);
    $south = databaseStudent($this->south, ['admission_number' => 'S-1']);
    expect($north->id)->toBe($south->id);

    $owner = databasePerson(Tenant::ROLE_OWNER, $this->north);
    $this->actingAs($owner)->get(route('admin.students.index'))->assertOk()->assertSee('N-1')->assertDontSee('S-1');
    $this->get(route('admin.students.show', $north->id))->assertOk()->assertSee('Student of North')->assertDontSee('Student of South');

    // The one who belongs to both sees one at a time, also after changing over.
    $both = databasePerson(Tenant::ROLE_OWNER, $this->north, $this->south);
    $this->actingAs($both)->withSession(['current_tenant_id' => $this->south->id])->get(route('admin.students.show', $south->id))
        ->assertOk()->assertSee('Student of South')->assertDontSee('Student of North');
    $this->withSession(['current_tenant_id' => $this->north->id])->get(route('admin.students.index'))->assertSee('N-1')->assertDontSee('S-1');

    // A record keeps to its own database, whatever is active.
    PublicTenant::run($this->south, function () use ($north) {
        expect(fn () => $north->update(['name' => 'Taken']))->toThrow(LogicException::class);
    });
    expect(PlatformDatabase::table('students')->count())->toBe(0);
});

test('one login works in a shared madrasa and in one with its own database', function () {
    ownDatabase($this->north);
    databaseStudent($this->north, ['admission_number' => 'N-1']);
    databaseStudent($this->south, ['admission_number' => 'S-1']);
    $both = databasePerson(Tenant::ROLE_OWNER, $this->north, $this->south);

    $this->actingAs($both)->withSession(['current_tenant_id' => $this->north->id])->get(route('admin.students.index'))->assertOk()->assertSee('N-1')->assertDontSee('S-1');
    $this->withSession(['current_tenant_id' => $this->south->id])->get(route('admin.students.index'))->assertOk()->assertSee('S-1')->assertDontSee('N-1');
});

test('the list of people follows the accounts', function () {
    $own = ownDatabase($this->north);
    $teacher = databasePerson(Tenant::ROLE_STAFF, $this->north);
    $names = fn (): array => $own->table('users')->orderBy('id')->pluck('name')->all();
    expect($names())->toBe([$teacher->name]);

    $teacher->update(['name' => 'Maulana Yusuf']);
    expect($names())->toBe(['Maulana Yusuf']);

    PublicTenant::run($this->north, fn () => Subject::create([
        'class_id' => MadrasaClass::create(['name' => 'Oola', 'session' => '2026', 'is_active' => true])->id,
        'name' => 'Fiqh', 'teacher_id' => $teacher->id, 'is_active' => true,
    ]));
    databasePerson(Tenant::ROLE_STAFF, $this->south);
    expect($names())->toBe(['Maulana Yusuf']);

    // The subject stays, without a teacher, as in the shared database.
    $teacher->delete();
    expect($names())->toBe([])->and($own->table('subjects')->first(['name', 'teacher_id']))->toEqual((object) ['name' => 'Fiqh', 'teacher_id' => null]);
});

test('someone can be given a branch that exists only in the madrasa’s own database', function () {
    PublicTenant::run($this->south, fn () => Branch::create(['name' => 'Theirs', 'tenant_id' => $this->south->id]));
    ownDatabase($this->north);
    $branch = PublicTenant::run($this->north, fn () => Branch::create(['name' => 'Second', 'tenant_id' => $this->north->id]));
    [$owner, $admin] = [databasePerson(Tenant::ROLE_OWNER, $this->north), databasePerson(Tenant::ROLE_BRANCH_ADMIN, $this->north)];
    $other = databasePerson(Tenant::ROLE_STAFF, $this->south);
    $theirs = fn (User $person): mixed => PlatformDatabase::table('tenant_user')->where('user_id', $person->id)->value('branch_id');

    // Any number, also one that no shared branch has.
    PublicTenant::run($this->north, function () use (&$branch) {
        DB::table('branches')->where('id', $branch->id)->update(['id' => 900]);
        $branch = Branch::query()->findOrFail(900);
        Student::create(['name' => 'Of this branch', 'status' => 'active', 'branch_id' => 900]);
        Student::create(['name' => 'Of no branch', 'status' => 'active']);
    });
    app(BranchMembership::class)->assign($this->north, $admin, $branch);
    PlatformDatabase::table('tenant_user')->where('user_id', $other->id)->update(['branch_id' => 900]);

    $this->actingAs($admin)->get(route('admin.students.index'))->assertOk()->assertSee('Of this branch')->assertDontSee('Of no branch');
    $this->actingAs($owner)->get(route('admin.branches.index'))->assertOk()->assertSee('Second')->assertDontSee('Theirs');
    PublicTenant::run($this->north, function () use ($branch, $admin) {
        expect(app(BranchService::class)->isUsed($branch))->toBeTrue();
        Student::query()->update(['branch_id' => null]);
        expect($branch->users()->pluck('users.id')->all())->toBe([$admin->id])
            // Without a branch this person would see the whole madrasa.
            ->and(fn () => $branch->delete())->toThrow(LogicException::class, 'People still belong');
        app(BranchMembership::class)->assign($this->north, $admin, null);
        // The same number in another madrasa is another branch, and its people do not count.
        expect(app(BranchService::class)->isUsed($branch))->toBeFalse();
        $branch->delete();
    });
    expect($theirs($other))->toBe(900);
    $this->artisan('madrasa:check')->assertSuccessful();
    PlatformDatabase::table('tenant_user')->where('user_id', $admin->id)->update(['branch_id' => 900]);
    $this->artisan('madrasa:check')->expectsOutputToContain('1 people belong to a branch that is not of this madrasa')->assertFailed();
});

test('an error undoes the account and the record together', function () {
    $own = ownDatabase($this->north);
    $make = fn (bool $fail) => PublicTenant::run($this->north, fn () => DB::transaction(function () use ($fail) {
        $parent = User::factory()->create(['email' => 'parent@example.test']);
        $this->north->users()->attach($parent->id, ['role' => Tenant::ROLE_PARENT]);
        // One inside the other, as services call each other.
        DB::transaction(fn () => Student::create(['name' => 'Half done', 'status' => 'active', 'user_id' => $parent->id]));
        throw_if($fail, RuntimeException::class, 'Stopped');
    }));

    $depth = PlatformDatabase::connection()->transactionLevel();
    expect(fn () => $make(true))->toThrow(RuntimeException::class, 'Stopped')
        ->and(User::query()->where('email', 'parent@example.test')->exists())->toBeFalse()
        ->and($own->table('students')->count())->toBe(0)->and($own->table('users')->count())->toBe(0)
        ->and(PlatformDatabase::connection()->transactionLevel())->toBe($depth);

    $make(false);
    expect(User::query()->where('email', 'parent@example.test')->exists())->toBeTrue()
        ->and($own->table('students')->count())->toBe(1)
        ->and(PlatformDatabase::connection()->transactionLevel())->toBe($depth);
});

test('an inner part that fails and is dealt with leaves the rest in place, on both sides', function () {
    $own = ownDatabase($this->north);
    PublicTenant::run($this->north, fn () => DB::transaction(function () {
        Student::create(['name' => 'Kept', 'status' => 'active']);
        try {
            DB::transaction(function () {
                User::factory()->create(['email' => 'lost@example.test']);
                Student::create(['name' => 'Lost', 'status' => 'active']);
                throw new RuntimeException('Stopped');
            });
        } catch (RuntimeException) {
            User::factory()->create(['email' => 'kept@example.test']);
        }
    }));

    expect($own->table('students')->pluck('name')->all())->toBe(['Kept'])
        ->and(User::query()->whereIn('email', ['lost@example.test', 'kept@example.test'])->pluck('email')->all())->toBe(['kept@example.test']);
});

test('printed codes, devices and report links from before and after the move open the right madrasa', function () {
    $student = databaseStudent($this->north);
    $paper = fn (Student $student, string $number, string $token) => PublicTenant::run($this->north, fn () => StudentCertificate::create([
        'student_id' => $student->id, 'certificate_number' => $number, 'type' => 'character', 'title' => 'Character', 'content' => 'Text',
        'verification_token' => $token, 'issue_date' => '2026-12-01',
    ]));
    $card = fn (int $id): string => PublicTenant::run($this->north, fn () => app(AttendanceQrCredentialService::class)
        ->token(app(AttendanceQrCredentialService::class)->issue($this->north->id, 'student', $id)));
    $paper($student, 'C-1', $old = str_repeat('a', 64));
    $oldCard = $card($student->id);
    // As links were made before they named the madrasa.
    $oldLink = URL::temporarySignedRoute('attendance.shared-report', now()->addDay(), ['student' => $student->id, 'kind' => 'week', 'from' => '2026-12-21'], absolute: false);

    ownDatabase($this->north);
    ownDatabase($this->south);
    // The same number in the other madrasa, so a wrong search would be seen.
    databaseStudent($this->south, ['name' => 'Somebody Else']);
    $new = databaseStudent($this->north, ['name' => 'Came Later']);
    $paper($new, 'C-2', $later = str_repeat('b', 64));

    $this->get(route('documents.verify-certificate', $old))->assertOk()->assertSee('Student of North')->assertSee('North');
    $this->get(route('documents.verify-certificate', $later))->assertOk()->assertSee('Came Later');
    $this->get(route('documents.verify-certificate', str_repeat('c', 64)))->assertNotFound();
    $this->get(route('documents.verify-id-card', $oldCard))->assertOk()->assertSee('Student of North')->assertDontSee('Somebody Else');
    $this->get(route('documents.verify-id-card', $card($new->id)))->assertOk()->assertSee('Came Later');

    $this->get($oldLink)->assertOk()->assertSee('Student of North');
    $link = PublicTenant::run($this->north, fn () => app(ParentReports::class)->link($new, 'week', '2026-12-21'));
    $this->get($link)->assertOk()->assertSee('Came Later');
    // The madrasa in the link is signed with the rest.
    $this->get(str_replace('madrasa='.$this->north->id, 'madrasa='.$this->south->id, $link))->assertForbidden();
});

test('a device without a connection sends its records to its own madrasa', function () {
    $own = ownDatabase($this->north);
    $teacher = databasePerson(Tenant::ROLE_OWNER, $this->north);
    $secret = str_repeat('d', 64);
    PublicTenant::run($this->north, fn () => OfflineAccessDevice::create([
        'tenant_id' => $this->north->id, 'user_id' => $teacher->id, 'device_uuid' => (string) Str::uuid(),
        'secret_hash' => hash('sha256', $secret), 'class_ids' => [], 'expires_at' => now()->addDay(),
    ]));
    $send = fn (string $token) => $this->postJson(route('offline.sync'), ['device_token' => $token, 'operations' => [[
        'operation_id' => (string) Str::uuid(), 'student_id' => 1, 'class_id' => 1, 'date' => '2026-12-26', 'session' => 'morning', 'status' => 'present',
    ]]]);

    $answer = $send($secret);
    expect($answer->status())->not->toBe(401)->and($own->table('offline_access_devices')->count())->toBe(1)
        ->and(DB::table('offline_access_devices')->count())->toBe(0);
    $send(str_repeat('e', 64))->assertUnauthorized();
});

test('an invitation is accepted in the madrasa that sent it, whichever one is open', function () {
    $own = ownDatabase($this->north);
    $parent = databasePerson(Tenant::ROLE_PARENT, $this->south);
    $parent->forceFill(['is_parent_account' => true])->save();
    $child = databaseStudent($this->north);
    PublicTenant::run($this->north, fn () => StudentGuardian::create(['student_id' => $child->id, 'name' => 'Father', 'relationship' => 'father', 'email' => $parent->email]));
    $invitation = app(TenantInvitations::class)->invite($this->north, $parent, Tenant::ROLE_PARENT, User::factory()->create());

    PublicTenant::run($this->south, fn () => app(TenantInvitations::class)->accept($invitation, $parent));

    expect($own->table('student_guardians')->value('user_id'))->toBe($parent->id)
        ->and($own->table('users')->where('id', $parent->id)->exists())->toBeTrue()
        ->and($this->north->users()->whereKey($parent->id)->exists())->toBeTrue();
    PublicTenant::run($this->north, fn () => expect(StudentGuardian::query()->withAccount()->count())->toBe(1));
});

test('the platform counts both kinds of madrasa, once', function () {
    databaseStudent($this->north);
    databaseStudent($this->south);
    databaseStudent($this->south);
    ownDatabase($this->north);
    databaseStudent($this->north);
    databaseStudent($this->north);
    PublicTenant::run($this->north, fn () => Student::query()->firstOrFail()->update(['status' => 'inactive']));
    PublicTenant::run($this->north, fn () => Branch::create(['name' => 'Main', 'tenant_id' => $this->north->id]));

    $counts = app(MadrasaCounts::class);
    expect($counts->students()->all())->toEqual([$this->south->id => 2, $this->north->id => 2])
        ->and($counts->branches()->all())->toEqual([$this->north->id => 1])
        ->and(app(PlanLimits::class)->used($this->north->id, PlanLimits::STUDENT))->toBe(2);
    databaseStudent($this->north);

    $admin = User::factory()->create();
    $admin->forceFill(['is_platform_admin' => true])->save();
    $this->actingAs($admin)->get(route('platform.home'))->assertInertia(fn (Assert $page) => $page->where('counts.students', 5)->where('counts.branches', 1));
    $this->get(route('platform.madrasas.index', ['sort' => 'students', 'direction' => 'desc']))->assertInertia(fn (Assert $page) => $page
        ->where('madrasas.data.0.name', 'North')->where('madrasas.data.0.students', 3)->where('madrasas.data.1.students', 2));

    // While its database is being made, a madrasa's records are still in the shared one.
    $this->south->forceFill(['database_state' => 'preparing'])->save();
    databaseStudent($this->north, ['status' => 'inactive']);
    PublicTenant::run($this->north, fn () => Student::query()->where('status', 'active')->limit(2)->get()->each->update(['status' => 'inactive']));
    expect($counts->students()->all())->toEqual([$this->south->id => 2, $this->north->id => 1])
        ->and($counts->now($this->south->id, 'students'))->toBe(2);
    $this->get(route('platform.madrasas.index', ['sort' => 'students', 'direction' => 'desc']))->assertInertia(fn (Assert $page) => $page
        ->where('madrasas.data.0.name', 'South')->where('madrasas.data.0.students', 2)->where('madrasas.data.1.students', 1));
});

test('someone who joins while the database is being made is on its list too', function (string $during) {
    databaseStudent($this->north);
    $this->north->forceFill(['database_state' => 'preparing'])->save();
    $late = User::factory()->create();

    app(MadrasaMove::class)->run($this->north, function (string $step) use ($during, $late): void {
        if ($step === $during) {
            $this->north->users()->attach($late, ['role' => 'staff']);
        }
    });

    expect($this->north->refresh()->hasOwnDatabase())->toBeTrue()
        ->and(app(MadrasaDatabases::class)->connection($this->north)->table('users')->pluck('id')->all())->toContain($late->id);
})->with(['tables', 'records', 'compare']);

test('the student limit of the plan holds in a madrasa’s own database', function () {
    ownDatabase($this->north);
    $this->north->forceFill(['student_limit_override' => 1])->save();
    databaseStudent($this->north);

    expect(fn () => databaseStudent($this->north))->toThrow(ValidationException::class);
});

test('an online payment is written to the platform’s books, wherever the madrasa works', function (string $way) {
    $owner = databasePerson(Tenant::ROLE_OWNER, $this->north);
    $own = ownDatabase($this->north);
    PaymentGateway::query()->create([
        'name' => 'jazzcash', 'live' => true, 'enabled' => true, 'credentials' => ['merchant_id' => 'M', 'password' => 'p', 'integrity_salt' => 's'],
        'keys_saved_at' => now(), 'tested_at' => now(),
    ]);
    $invoice = PlanInvoice::query()->create([
        'tenant_id' => $this->north->id, 'title' => 'Basic', 'amount' => 5000, 'issued_on' => '2026-12-01', 'due_on' => '2026-12-31', 'request_key' => (string) Str::uuid(),
    ]);
    Http::fake(['*' => Http::response(['pp_ResponseCode' => '000', 'pp_Status' => 'Completed'])]);

    $this->actingAs($owner)->post(route('admin.plan.online.store', $invoice), ['gateway' => 'jazzcash'])->assertSessionHasNoErrors();
    $checkout = PlanCheckout::query()->sole();
    $way === 'page'
        ? $this->post(route('admin.plan.online.check', $checkout->reference))->assertRedirect()
        : $this->post(route('gateways.back', ['jazzcash', $checkout->reference]))->assertStatus(303);

    expect($checkout->refresh()->state)->toBe('paid')
        ->and(PlatformDatabase::table('plan_payments')->where('invoice_id', $invoice->id)->value('state'))->toBe('verified')
        ->and($own->getSchemaBuilder()->hasTable('plan_checkouts'))->toBeFalse();
})->with(['page', 'return']);

test('nightly work reaches every madrasa', function () {
    ownDatabase($this->north);
    $invoice = fn (Tenant $madrasa) => PublicTenant::run($madrasa, function () use ($madrasa) {
        $student = Student::create(['name' => 'Pupil', 'status' => 'active']);

        return DB::table('student_fee_invoices')->insertGetId([
            'tenant_id' => $madrasa->id, 'student_id' => $student->id, 'invoice_number' => 'F-1', 'title' => 'Fee', 'subtotal' => 500,
            'discount_amount' => 0, 'late_fee' => 0, 'total' => 500, 'due_date' => '2026-01-10', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    });
    [$here, $there] = [$invoice($this->north), $invoice($this->south)];
    // One is not ready, and the database of another is gone.
    $waiting = Tenant::create(['name' => 'Another']);
    $waiting->forceFill(['database_state' => 'preparing'])->save();
    $lost = Tenant::create(['name' => 'Broken']);
    $lost->forceFill(['database_state' => 'own', 'database_name' => 'lost'])->save();
    $last = $invoice(Tenant::create(['name' => 'Last']));

    // The others get their work done, and the job still says that something is wrong.
    expect(fn () => app()->call([new MarkOverdueFeeInvoices, 'handle']))->toThrow(QueryException::class, 'no such table');

    expect(app(MadrasaDatabases::class)->connection($this->north)->table('student_fee_invoices')->where('id', $here)->value('overdue_at'))->not->toBeNull()
        ->and(DB::table('student_fee_invoices')->whereIn('id', [$there, $last])->whereNotNull('overdue_at')->count())->toBe(2)
        ->and(DB::getDefaultConnection())->toBe('sqlite');
});

test('a row that points at another madrasa stops the move before anything is made', function () {
    $foreign = PublicTenant::run($this->south, fn () => MadrasaClass::create(['name' => 'Theirs', 'session' => '2026', 'is_active' => true]));
    $student = databaseStudent($this->north);
    DB::table('students')->where('id', $student->id)->update(['class_id' => $foreign->id]);

    $this->artisan('madrasa:own-database', ['madrasa' => $this->north->id])
        ->expectsOutputToContain('students.class_id: 1 rows point at a row in classes')->assertFailed();
    expect($this->north->refresh()->hasOwnDatabase())->toBeFalse();
});

test('the command copies and compares first, and switches only while the website is closed', function () {
    databaseStudent($this->north);

    $this->artisan('madrasa:own-database', ['madrasa' => 'north'])->expectsOutputToContain('Every row, every amount and every link is the same.')->assertSuccessful();
    expect($this->north->refresh()->database_state)->toBeNull();
    // What was made is not overwritten without being told so.
    expect(fn () => $this->artisan('madrasa:own-database', ['madrasa' => 'north'])->run())->toThrow(RuntimeException::class, 'already has tables');

    $this->artisan('madrasa:own-database', ['madrasa' => 'north', '--again' => true, '--switch' => true])->expectsOutputToContain('Close the website first')->assertFailed();
    expect($this->north->refresh()->database_state)->toBeNull();
    closeWebsite();
    $this->artisan('madrasa:own-database', ['madrasa' => 'north', '--again' => true, '--switch' => true])->expectsOutputToContain('now uses madrasa_t')->assertSuccessful();
    expect($this->north->refresh()->hasOwnDatabase())->toBeTrue();
    expect(fn () => app(MadrasaDatabaseBuilder::class)->clear($this->north, $this->north->database_name))->toThrow(RuntimeException::class, 'in use');

    $this->artisan('madrasa:check')->expectsOutputToContain('1 databases, 0 with problems.')->assertSuccessful();
});

test('a copy that is not the same is never switched to', function () {
    databaseStudent($this->north);
    $move = app(MadrasaMove::class);
    $move->copy($this->north, fn (string $step) => null);
    $own = app(MadrasaDatabases::class)->open($this->north, app(MadrasaDatabaseBuilder::class)->nameFor($this->north));
    expect($move->differences($this->north, $own))->toBe([]);

    $own->table('students')->update(['name' => 'Different']);
    expect($move->differences($this->north, $own))->toBe(['students: the same number of rows, but other values']);
    $own->table('students')->delete();
    expect($move->differences($this->north, $own))->toBe(['students: 1 rows in the shared database, 0 in its own']);
    $own->getSchemaBuilder()->table('exams', fn ($table) => $table->string('extra')->nullable());
    expect($move->differences($this->north, $own))->toContain('exams: other structure');
});

test('the way back is open until the first change', function () {
    databaseStudent($this->north);
    ownDatabase($this->north);
    closeWebsite();
    $this->artisan('madrasa:shared-database', ['madrasa' => 'north'])->assertSuccessful();
    expect($this->north->refresh()->database_state)->toBeNull()->and(DB::table('madrasa_codes')->count())->toBe(0);
    PublicTenant::run($this->north, fn () => expect(Student::count())->toBe(1)->and(DB::getDefaultConnection())->toBe('sqlite'));

    ownDatabase($this->north);
    databaseStudent($this->north);
    $this->artisan('madrasa:shared-database', ['madrasa' => 'north'])->expectsOutputToContain('students: 1 rows in the shared database, 2 in its own')->assertFailed();
    expect($this->north->refresh()->hasOwnDatabase())->toBeTrue();
});

test('a change to the tables reaches every madrasa, also when one of them fails', function () {
    $folder = sys_get_temp_dir().'/madrasa-changes-'.Str::random(8);
    mkdir("{$folder}/migrations/madrasa", recursive: true);
    $change = fn (string $name, string $column) => file_put_contents("{$folder}/migrations/madrasa/{$name}.php", "<?php
        return new class extends Illuminate\\Database\\Migrations\\Migration {
            public function up(): void { Schema::table('exams', fn (\$table) => \$table->string('{$column}')->nullable()); }
        };");
    $everywhere = function (): void {
        $this->artisan('migrate', ['--path' => database_path('migrations/madrasa'), '--realpath' => true])->assertSuccessful();
    };

    try {
        app()->useDatabasePath($folder);
        $change('2030_01_01_000001_first', 'first_new');
        $everywhere();
        $north = ownDatabase($this->north);
        $south = ownDatabase($this->south);

        // What the copy already contains is not done a second time.
        $change('2030_01_01_000002_second', 'second_new');
        $everywhere();
        $this->artisan('madrasa:check')->expectsOutputToContain('exams: other structure')->assertFailed();
        $this->artisan('madrasa:migrate')->expectsOutputToContain('2 databases, 0 failed.')->assertSuccessful();
        expect($north->getSchemaBuilder()->hasColumns('exams', ['first_new', 'second_new']))->toBeTrue()
            ->and($south->getSchemaBuilder()->hasColumns('exams', ['first_new', 'second_new']))->toBeTrue()
            ->and(DB::getDefaultConnection())->toBe('sqlite');

        $change('2030_01_01_000003_third', 'third_new');
        $everywhere();
        $north->getSchemaBuilder()->table('exams', fn ($table) => $table->string('third_new')->nullable());
        $this->artisan('madrasa:migrate')->expectsOutputToContain('2 databases, 1 failed.')->assertFailed();
        expect($south->getSchemaBuilder()->hasColumn('exams', 'third_new'))->toBeTrue();
    } finally {
        app()->useDatabasePath(base_path('database'));
        array_map(unlink(...), glob("{$folder}/migrations/madrasa/*.php"));
        rmdir("{$folder}/migrations/madrasa") && rmdir("{$folder}/migrations") && rmdir($folder);
    }
});

test('a new madrasa stays closed until its own database is ready', function () {
    Queue::fake();
    $admin = User::factory()->create();
    $admin->forceFill(['is_platform_admin' => true])->save();
    $this->actingAs($admin)->post(route('platform.madrasas.store'), [
        'name' => 'East', 'open' => true, 'plan' => 'trial', 'access_ends_on' => now()->addMonth()->toDateString(),
        'admin_name' => 'Owner East', 'admin_email' => 'east@example.test', 'admin_login' => 'link',
    ])->assertSessionHasNoErrors();
    $east = Tenant::query()->where('name', 'East')->firstOrFail();
    $owner = User::query()->where('email', 'east@example.test')->firstOrFail();
    $owner->forceFill(['must_change_password' => false])->save();

    expect($east->database_state)->toBe('preparing');
    Queue::assertPushed(GiveMadrasaItsDatabase::class, 1);
    $this->get(route('platform.madrasas.show', $east))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('madrasa.database', 'preparing')->where('records.state', 'preparing')->where('records.can_retry', false));
    $this->actingAs($owner)->get(route('admin.students.index'))->assertForbidden();
    // Not the form to open a madrasa: this person has one.
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->component('dashboard')->where('preparing', ['East']));
    expect(fn () => PublicTenant::run($east, fn () => 1))->toThrow(MadrasaDatabaseUnavailable::class);

    app()->call([new GiveMadrasaItsDatabase($east->id), 'handle']);
    $east->refresh();
    expect($east->hasOwnDatabase())->toBeTrue()->and($east->database_note)->toBeNull();
    $this->get(route('admin.students.index'))->assertOk();
    // The lists that every madrasa starts with came along.
    PublicTenant::run($east, fn () => expect(DB::table('admission_departments')->count())->toBeGreaterThan(0)->and(DB::getDefaultConnection())->toBe("madrasa_{$east->id}"));
});

test('a database that could not be made is reported, and can be tried again', function () {
    Queue::fake();
    app(MadrasaMove::class)->begin($this->north);
    $foreign = PublicTenant::run($this->south, fn () => MadrasaClass::create(['name' => 'Theirs', 'session' => '2026', 'is_active' => true]));
    $student = DB::table('students')->insertGetId(['tenant_id' => $this->north->id, 'name' => 'Pupil', 'status' => 'active', 'class_id' => $foreign->id, 'created_at' => now(), 'updated_at' => now()]);

    app()->call([new GiveMadrasaItsDatabase($this->north->id), 'handle']);
    expect($this->north->refresh()->database_state)->toBe('failed')->and($this->north->database_note)->toBe('compare')
        ->and($this->north->waitsForDatabase())->toBeTrue();

    [$owner, $billing] = User::factory()->count(2)->create()->all();
    $owner->forceFill(['is_platform_admin' => true])->save();
    $billing->forceFill(['platform_role' => 'billing'])->save();
    $again = route('platform.madrasas.database', $this->north);
    $this->actingAs(databasePerson(Tenant::ROLE_OWNER, $this->north))->post($again)->assertForbidden();
    $this->actingAs($billing)->post($again)->assertForbidden();
    expect($this->north->refresh()->database_state)->toBe('failed');

    $this->actingAs($owner)->get(route('platform.madrasas.show', $this->north))->assertInertia(fn (Assert $page) => $page
        ->where('records.state', 'failed')->where('records.step', 'compare')->where('records.can_retry', true)
        // Only the log has the message, which can contain people's details.
        ->missing('records.error')->where('history.0.action', 'database_failed')->where('history.0.note', null));
    $this->get(route('platform.madrasas.index'))->assertInertia(fn (Assert $page) => $page->where('madrasas.data.0.database', 'failed'));
    Queue::fake();
    $this->post($again)->assertSessionHasNoErrors()->assertRedirect();
    expect($this->north->refresh()->database_state)->toBe('preparing');
    // A second click while it is being made starts nothing.
    $this->post($again)->assertRedirect();
    Queue::assertPushed(GiveMadrasaItsDatabase::class, 1);
    // One that never finished can be started again.
    $this->north->forceFill(['database_since' => now()->subMinutes(20)])->save();
    $this->get(route('platform.madrasas.show', $this->north))->assertInertia(fn (Assert $page) => $page->where('records.can_retry', true));

    DB::table('students')->where('id', $student)->update(['class_id' => null]);
    app()->call([new GiveMadrasaItsDatabase($this->north->id), 'handle']);
    expect($this->north->refresh()->hasOwnDatabase())->toBeTrue();
    $this->post($again)->assertNotFound();
    $this->get(route('platform.madrasas.show', $this->north))->assertInertia(fn (Assert $page) => $page
        ->where('records.state', 'own')->where('records.step', null)->where('madrasa.database', null)->where('history.0.action', 'database_own'));
});
