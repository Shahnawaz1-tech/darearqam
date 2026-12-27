<?php

use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionDocumentType;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Madrasa;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentFeeInvoice;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\SyllabusAssignment;
use App\Models\SyllabusItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\TeacherAssignments;
use App\Services\AdmissionCatalogDefaults;
use App\Services\Admissions\AdmissionOptions;
use App\Services\Finance\FeeLedger;
use App\Services\Syllabus\Coverage;
use App\Services\Syllabus\Progress;
use App\Services\Syllabus\SyllabusBuilder;
use App\Services\Syllabus\Tracks;
use App\Support\BranchMembership;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Assign a branch on the membership the user already has in the branch's madrasa. */
function giveBranch(User $user, Branch $branch): void
{
    $madrasa = Tenant::query()->findOrFail($branch->tenant_id);

    expect($madrasa->users()->whereKey($user->getKey())->exists())->toBeTrue('The user must join the madrasa first.');

    app(BranchMembership::class)->assign($madrasa, $user, $branch);
}

/** Add someone to a madrasa, optionally in one of its branches. */
function member(Tenant $madrasa, string $role, ?Branch $branch = null): User
{
    $user = User::factory()->create();
    $madrasa->users()->attach($user, ['role' => $role, 'branch_id' => $branch?->id]);

    return $user->fresh();
}

/**
 * A row that belongs to a madrasa, written without a signed-in user.
 *
 * @template TModel of Model
 *
 * @param  class-string<TModel>  $model
 * @param  array<string, mixed>  $attributes
 * @return TModel
 */
function owned(Tenant $madrasa, string $model, array $attributes): Model
{
    $row = new $model;
    $row->forceFill(['tenant_id' => $madrasa->id, ...$attributes]);
    $model::withoutEvents(fn () => $row->save());

    return $row;
}

/** Use the app as this person, inside this madrasa. */
function openAs(User $user, Tenant $madrasa): TestCase
{
    return test()->actingAs($user)->withSession(['current_tenant_id' => $madrasa->id]);
}

/**
 * A madrasa for money tests: an owner, an accountant, two branches with a
 * branch admin each, and one student in each branch. It becomes the open one.
 *
 * @return array{tenant: Tenant, owner: User, accountant: User, main: array{branch: Branch, admin: User, class: MadrasaClass, student: Student}, second: array{branch: Branch, admin: User, class: MadrasaClass, student: Student}}
 */
function moneyMadrasa(string $name): array
{
    $tenant = Tenant::create(['name' => $name]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $parent = Madrasa::create(['name' => $name, 'slug' => str($name)->slug()]);
    $data = ['tenant' => $tenant, 'owner' => member($tenant, Tenant::ROLE_OWNER), 'accountant' => member($tenant, Tenant::ROLE_ACCOUNTANT)];

    foreach (['main', 'second'] as $key) {
        $branch = Branch::factory()->create(['madrasa_id' => $parent->id, 'tenant_id' => $tenant->id, 'name' => "{$name} {$key}"]);
        $class = MadrasaClass::create(['name' => "{$name} {$key} class", 'branch_id' => $branch->id, 'is_active' => true]);
        $data[$key] = [
            'branch' => $branch,
            'admin' => member($tenant, Tenant::ROLE_BRANCH_ADMIN, $branch),
            'class' => $class,
            'student' => Student::create([
                'name' => "{$name} {$key} student", 'father_name' => 'Father', 'status' => 'active',
                'branch_id' => $branch->id, 'class_id' => $class->id, 'admission_date' => '2026-01-05',
            ]),
        ];
    }

    return $data;
}

/** One unpaid bill, made the way the office makes it. */
function billFor(Student $student, User $by, int $amount = 1000, ?string $month = null, ?string $due = null): StudentFeeInvoice
{
    return app(FeeLedger::class)->open($student, ['title' => 'Fee', 'amount' => $amount, 'month' => $month, 'due_date' => $due], $by);
}

/**
 * What the payment form sends.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function paymentForm(int $amount, array $changes = []): array
{
    return ['amount' => $amount, 'paid_at' => app(TenantContext::class)->today()->toDateString(), 'method' => 'cash', 'request_key' => (string) Str::uuid(), ...$changes];
}

/** A madrasa whose website and online admission are open, with the standard admission lists. */
function admissionMadrasa(string $name): Tenant
{
    $tenant = Tenant::create(['name' => $name]);
    $tenant->forceFill(['website_enabled' => true, 'admissions_open' => true])->save();
    app(AdmissionCatalogDefaults::class)->seed($tenant);

    return $tenant;
}

/**
 * The current session with an open class.
 *
 * @return array{session: int, class: int}
 */
function admissionClass(Tenant $tenant, ?Branch $branch = null): array
{
    $times = ['created_at' => now(), 'updated_at' => now()];
    $session = DB::table('academic_sessions')->where('tenant_id', $tenant->id)->value('id')
        ?? DB::table('academic_sessions')->insertGetId(['tenant_id' => $tenant->id, 'name' => '2026-27', 'code' => '2026', 'is_active' => true, 'is_current' => true, 'starts_at' => now()->subMonth()->toDateString(), 'ends_at' => now()->addMonths(10)->toDateString(), ...$times]);

    return ['session' => (int) $session, 'class' => (int) DB::table('classes')->insertGetId([
        'tenant_id' => $tenant->id, 'name' => 'Hifz '.Str::random(4), 'session' => '2026-27', 'academic_session_id' => $session, 'branch_id' => $branch?->id, 'is_active' => true, ...$times,
    ])];
}

/** Change one section of the madrasa's admission settings, as the settings page does. */
function admissionOptions(Tenant $tenant, string $section, array $values): void
{
    PublicTenant::run($tenant, function () use ($section, $values): void {
        $options = app(AdmissionOptions::class);
        $options->save($section, [...$options->all()[$section], ...$values]);
    });
}

/**
 * What the admission form sends to give an accepted child a class.
 *
 * @param  array{session: int, class: int}  $place
 * @return array<string, mixed>
 */
function finishForm(Student $student, array $place, array $change = []): array
{
    return [
        'admission_mode' => 1, 'name' => $student->name, 'father_name' => $student->father_name, 'guardian_name' => 'Karim Khan', 'guardian_phone' => '03001234567',
        'emergency_contact' => '03001234567', 'class_id' => $place['class'], 'phone' => $student->phone ?? '', 'gender' => 'male', 'date_of_birth' => '2015-04-02',
        'address' => 'Street 1, Lahore', 'admission_date' => now()->toDateString(), 'academic_session_id' => $place['session'],
        'email' => '', 'create_student_account' => '0', 'parent_declaration_accepted' => '1', 'status' => 'pending_admission',
        ...$change,
    ];
}

function branchOf(Tenant $tenant, string $name): Branch
{
    return owned($tenant, Branch::class, ['name' => $name, 'is_active' => true]);
}

/** One question of an admission form as the page receives it. */
function question(iterable $sections, string $key): ?array
{
    return collect($sections)->pluck('fields')->flatten(1)->firstWhere('key', $key);
}

/** @return array<string, mixed> */
function familyForm(Tenant $tenant, array $change = []): array
{
    return [
        'student_name' => 'Ali Khan', 'father_name' => 'Karim Khan', 'date_of_birth' => '2015-04-02', 'gender' => 'male',
        'department_id' => PublicTenant::run($tenant, fn () => AdmissionDepartment::query()->where('code', 'HIFZ')->value('id')),
        'father_mobile' => '+92 300-1234567', 'current_address' => 'Street 1, Lahore', 'hifz_status' => 'in_progress', 'current_para' => 3,
        ...$change,
    ];
}

function documentType(Tenant $tenant, string $code): int
{
    return (int) PublicTenant::run($tenant, fn () => AdmissionDocumentType::query()->where('code', $code)->value('id'));
}

function application(Tenant $tenant, array $change = []): AdmissionApplication
{
    test()->post("/m/{$tenant->slug}/apply", familyForm($tenant, $change))->assertSessionHasNoErrors();
    test()->flushSession();

    return AdmissionApplication::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
}

/**
 * An upload with real bytes. A fake one tells its kind by its name, so it cannot
 * show that a file is judged by what is inside.
 */
function realUpload(string $name, string $content): UploadedFile
{
    $path = (string) tempnam(sys_get_temp_dir(), 'adm');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, 'application/pdf', null, true);
}

/**
 * A madrasa with a session that runs and the next one, a department, two
 * branches and the people who work there. It becomes the open one.
 *
 * @return array{tenant: Tenant, owner: User, teacher: User, north: Branch, south: Branch, northAdmin: User, southTeacher: User, now: AcademicSession, next: AcademicSession, department: AdmissionDepartment}
 */
function academy(string $name = 'Academy'): array
{
    $tenant = Tenant::create(['name' => $name]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $north = branchOf($tenant, "{$name} North");
    $south = branchOf($tenant, "{$name} South");

    return [
        'tenant' => $tenant,
        'owner' => member($tenant, Tenant::ROLE_OWNER),
        'teacher' => member($tenant, Tenant::ROLE_STAFF),
        'north' => $north,
        'south' => $south,
        'northAdmin' => member($tenant, Tenant::ROLE_BRANCH_ADMIN, $north),
        'southTeacher' => member($tenant, Tenant::ROLE_STAFF, $south),
        'now' => AcademicSession::create(['name' => '2026-27', 'code' => '2026', 'starts_at' => now()->subMonths(6)->toDateString(), 'ends_at' => now()->addMonths(6)->toDateString(), 'is_active' => true, 'is_current' => true]),
        'next' => AcademicSession::create(['name' => '2027-28', 'code' => '2027', 'starts_at' => now()->addMonths(7)->toDateString(), 'ends_at' => now()->addMonths(18)->toDateString(), 'is_active' => true, 'is_current' => false]),
        'department' => AdmissionDepartment::create(['name' => 'Hifz', 'code' => 'HIFZ', 'is_active' => true]),
    ];
}

/** Makes this madrasa the open one again, after another was made. */
function reopen(array $academy): void
{
    app(TenantContext::class)->initialize(new Collection([$academy['tenant']]), $academy['tenant']);
}

/**
 * @param  array<string, mixed>  $academy
 * @param  array<string, mixed>  $change
 */
function classIn(array $academy, string $name, array $change = []): MadrasaClass
{
    return MadrasaClass::create([
        'name' => $name, 'type' => 'hifz', 'department_id' => $academy['department']->id, 'academic_session_id' => $academy['now']->id,
        'session' => $academy['now']->name, 'is_active' => true, ...$change,
    ]);
}

/** @param array<string, mixed> $change */
function sectionIn(MadrasaClass $class, string $name, array $change = []): StudentSection
{
    return StudentSection::create(['class_id' => $class->id, 'branch_id' => $class->branch_id, 'name' => $name, 'is_active' => true, ...$change]);
}

/** A student with a place in a class, and in one of its sections. */
function studentIn(MadrasaClass $class, string $name, ?StudentSection $section = null, array $change = []): Student
{
    $session = AcademicSession::query()->findOrFail($class->academic_session_id);
    $student = Student::create([
        'name' => $name, 'father_name' => 'Father', 'gender' => 'male', 'status' => 'active', 'branch_id' => $class->branch_id, 'class_id' => $class->id,
        'section_id' => $section?->id, 'academic_session_id' => $session->id, 'academic_year' => $session->name, 'session' => $session->name, ...$change,
    ]);
    StudentEnrollment::create([
        'student_id' => $student->id, 'class_id' => $class->id, 'section_id' => $section?->id, 'branch_id' => $class->branch_id,
        'academic_session_id' => $session->id, 'academic_year' => $session->name, 'started_at' => now()->subMonths(3)->toDateString(), 'status' => 'active',
    ]);

    return $student;
}

/**
 * A published syllabus that a class follows for a subject.
 *
 * @param  array<string, mixed>  $academy
 * @param  list<array<string, mixed>>  $topics  Each with a title; the rest has defaults. "children" go under it.
 * @param  array<string, mixed>  $change  program, starts_on, target_on, revision_counts, by_section, section_id
 */
function syllabusIn(array $academy, MadrasaClass $class, Subject $subject, array $topics, array $change = []): SyllabusAssignment
{
    $builder = app(SyllabusBuilder::class);
    $syllabus = $builder->create([
        'title' => 'Syllabus of '.$subject->name, 'program' => 'general', 'academic_session_id' => $academy['now']->id, ...$change,
    ], null, false, $academy['owner']);
    $version = $builder->newest($syllabus);
    $add = function (array $topics, ?int $parentId) use (&$add, $builder, $version, $academy): void {
        foreach ($topics as $topic) {
            $item = $builder->addItem($version, ['measure' => 'lesson', 'quantity' => 1, 'first_unit' => 1, ...array_diff_key($topic, ['children' => 1]), 'parent_id' => $parentId], $academy['owner']);
            $add($topic['children'] ?? [], $item->id);
        }
    };
    $add($topics, null);
    openAs($academy['owner'], $academy['tenant']);
    $builder->publish($version->fresh(), $academy['owner']);

    return $builder->assign($syllabus->fresh(), ['class_id' => $class->id, 'subject_id' => $subject->id, 'section_id' => $change['section_id'] ?? null, 'by_section' => $change['by_section'] ?? false], $academy['owner']);
}

/** A subject taught in a class. */
function subjectIn(MadrasaClass $class, string $name, ?User $teacher = null): Subject
{
    $subject = Subject::create(['class_id' => $class->id, 'name' => $name, 'teacher_id' => $teacher?->id, 'is_active' => true]);
    app(TeacherAssignments::class)->sync($class->fresh(), null);

    return $subject;
}

/** A topic of the syllabus an assignment follows now. */
function topicOf(SyllabusAssignment $assignment, string $title): SyllabusItem
{
    return SyllabusItem::query()->where('version_id', $assignment->fresh()->version_id)->where('title', $title)->firstOrFail();
}

/** How far a class is, on a day. */
function progressOf(SyllabusAssignment $assignment, ?int $sectionId = null, ?string $day = null): Progress
{
    $track = app(Tracks::class)->all()->get($assignment->id.':'.($sectionId ?? 0));

    return app(Coverage::class)->one($track, $day === null ? null : CarbonImmutable::parse($day));
}

/**
 * A madrasa on Tuesday 10 March 2026, 08:10 in Karachi: two classes, one teacher
 * who has only the first class, and three students. It becomes the open one.
 *
 * @param  array<string, mixed>  $settings  Attendance settings that differ from the usual ones.
 * @return array{tenant: Tenant, owner: User, teacher: User, class: MadrasaClass, other: MadrasaClass, students: list<Student>, stranger: Student}
 */
function attendanceMadrasa(string $name = 'Attendance Madrasa', array $settings = []): array
{
    test()->travelTo(CarbonImmutable::parse('2026-03-10 08:10', 'Asia/Karachi'));
    $tenant = Tenant::create(['name' => $name, 'timezone' => 'Asia/Karachi']);
    $tenant->forceFill(['attendance_settings' => $settings === [] ? null : $settings])->save();
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $class = fn (string $title): MadrasaClass => owned($tenant, MadrasaClass::class, ['name' => $title, 'type' => 'general', 'session' => '2026', 'is_active' => true]);
    $student = fn (string $title, MadrasaClass $in, string $roll): Student => owned($tenant, Student::class, ['name' => $title, 'class_id' => $in->id, 'roll_number' => $roll, 'admission_number' => "{$name}-{$roll}", 'status' => 'active']);
    [$first, $second] = [$class('Ula'), $class('Sania')];
    $teacher = member($tenant, Tenant::ROLE_STAFF);
    DB::table('teacher_class')->insert(['tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $first->id]);

    return [
        'tenant' => $tenant, 'owner' => member($tenant, Tenant::ROLE_OWNER), 'teacher' => $teacher, 'class' => $first, 'other' => $second,
        'students' => [$student('Ahmad', $first, '1'), $student('Bilal', $first, '2'), $student('Umar', $first, '3')],
        'stranger' => $student('Zaid', $second, '9'),
    ];
}

/** What the register sends for these students. */
function marks(array $statuses, array $more = []): array
{
    return ['date' => '2026-03-10', 'session' => 'morning', 'attendance' => array_map(
        fn (array $mark): array => ['student_id' => $mark[0]->id, 'class_id' => $mark[0]->class_id, 'status' => $mark[1], ...($mark[2] ?? [])], $statuses,
    ), ...$more];
}

/** A session with hours, as the attendance settings keep it. */
function daySession(string $key, ?string $starts = null, ?string $ends = null, array $classes = [], string $name = ''): array
{
    return ['key' => $key, 'name' => $name, 'starts' => $starts, 'ends' => $ends, 'is_active' => true, 'class_ids' => $classes];
}

/** One saved attendance record, without the rules of the register. */
function attended(Student $student, string $date, string $status, string $session = 'morning', array $more = []): Attendance
{
    return owned(Tenant::query()->findOrFail($student->tenant_id), Attendance::class, [
        'student_id' => $student->id, 'class_id' => $student->class_id, 'date' => $date, 'session' => $session, 'status' => $status, ...$more,
    ]);
}
