<?php

use App\Models\AttendanceQrCredential;
use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AttendanceQrCredentialService;
use App\Services\IdCards;
use App\Support\PhotoName;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The ID cards page of the administration, the list of it under Documents,
 * and the one card a student or teacher can open: their own.
 */

/** @return array{madrasa: Tenant, city: Branch, village: Branch, cityClass: MadrasaClass, ali: Student, bilal: Student, left: Student} */
function cardMadrasa(string $name = 'Card Madrasa'): array
{
    $madrasa = Tenant::create(['name' => $name]);
    $city = Branch::query()->create(['tenant_id' => $madrasa->id, 'name' => 'City']);
    $village = Branch::query()->create(['tenant_id' => $madrasa->id, 'name' => 'Village']);
    $class = fn (Branch $branch, string $name) => owned($madrasa, MadrasaClass::class, [
        'name' => $name, 'type' => 'general', 'session' => '2026', 'is_active' => true, 'branch_id' => $branch->id,
    ]);
    $cityClass = $class($city, 'City Hifz');
    $villageClass = $class($village, 'Village Hifz');
    $student = fn (string $name, Branch $branch, MadrasaClass $class, string $status = 'active') => owned($madrasa, Student::class, [
        'name' => $name, 'status' => $status, 'branch_id' => $branch->id, 'class_id' => $class->id, 'admission_number' => 'A-'.$name,
    ]);

    return [
        'madrasa' => $madrasa, 'city' => $city, 'village' => $village, 'cityClass' => $cityClass,
        'ali' => $student('Ali', $city, $cityClass),
        'bilal' => $student('Bilal', $village, $villageClass),
        'left' => $student('Left', $city, $cityClass, 'inactive'),
    ];
}

/** @param array<string, mixed> $query */
function cardNames(User $user, Tenant $madrasa, array $query = []): array
{
    return array_column(openAs($user, $madrasa)->get(route('admin.attendance.id-cards', $query))
        ->assertOk()->inertiaProps('people.data'), 'name');
}

test('only the administration opens the ID cards page', function (string $role, int $status) {
    ['madrasa' => $madrasa, 'city' => $city, 'ali' => $ali] = cardMadrasa();
    $user = member($madrasa, $role, $role === Tenant::ROLE_BRANCH_ADMIN ? $city : null);

    openAs($user, $madrasa)->get(route('admin.attendance.id-cards'))->assertStatus($status);
    openAs($user, $madrasa)->post(route('admin.attendance.id-cards.reissue', ['type' => 'student', 'subjectId' => $ali->id]))
        ->assertStatus($status === 200 ? 302 : $status);
})->with([
    [Tenant::ROLE_OWNER, 200], [Tenant::ROLE_ADMIN, 200], [Tenant::ROLE_BRANCH_ADMIN, 200],
    [Tenant::ROLE_ACCOUNTANT, 403], [Tenant::ROLE_COMPUTER_OPERATOR, 403], [Tenant::ROLE_STAFF, 403],
    [Tenant::ROLE_MEMBER, 403], [Tenant::ROLE_STUDENT, 403], [Tenant::ROLE_PARENT, 403],
]);

test('a guest is sent to the login page', function () {
    $this->get(route('admin.attendance.id-cards'))->assertRedirect(route('login'));
});

test('an administrator can look at one branch, and at its classes only', function () {
    ['madrasa' => $madrasa, 'city' => $city, 'village' => $village] = cardMadrasa();
    $owner = member($madrasa, Tenant::ROLE_OWNER);
    $teacher = member($madrasa, Tenant::ROLE_STAFF, $village);

    expect(cardNames($owner, $madrasa))->toBe(['Ali', 'Bilal'])
        ->and(cardNames($owner, $madrasa, ['branch_id' => $city->id]))->toBe(['Ali'])
        ->and(cardNames($owner, $madrasa, ['type' => 'staff', 'branch_id' => $village->id]))->toBe([$teacher->name])
        ->and(cardNames($owner, $madrasa, ['type' => 'staff', 'branch_id' => $city->id]))->toBe([]);

    openAs($owner, $madrasa)->get(route('admin.attendance.id-cards', ['branch_id' => $city->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('branches', 2)
            ->has('classes', 1)
            ->where('classes.0.name', 'City Hifz')
            ->where('filters.branch_id', $city->id)
            ->where('people.data.0.branch_name', 'City')
            ->where('people.data.0.class_name', 'City Hifz'));
});

test('a branch admin stays in their branch, whatever the address asks for', function () {
    ['madrasa' => $madrasa, 'city' => $city, 'village' => $village, 'ali' => $ali, 'bilal' => $bilal] = cardMadrasa();
    $admin = member($madrasa, Tenant::ROLE_BRANCH_ADMIN, $city);
    $elsewhere = member($madrasa, Tenant::ROLE_STAFF, $village);

    expect(cardNames($admin, $madrasa))->toBe(['Ali'])
        ->and(cardNames($admin, $madrasa, ['branch_id' => $village->id]))->toBe(['Ali'])
        ->and(cardNames($admin, $madrasa, ['person_id' => $bilal->id]))->toBe([])
        ->and(cardNames($admin, $madrasa, ['type' => 'staff', 'person_id' => $elsewhere->id]))->toBe([]);

    openAs($admin, $madrasa)->get(route('admin.attendance.id-cards', ['branch_id' => $village->id]))
        ->assertInertia(fn (Assert $page) => $page->has('branches', 0)->where('filters.branch_id', null));

    // The page drops the choice, and the service would not follow it either.
    expect(app(IdCards::class)->branchFor($admin, $village->id))->toBe($city->id);

    // No card was made for people the admin may not see.
    expect(AttendanceQrCredential::query()->pluck('subject_id')->all())->toBe([$ali->id]);

    openAs($admin, $madrasa)->post(route('admin.attendance.id-cards.reissue', ['type' => 'student', 'subjectId' => $bilal->id]))->assertForbidden();
    openAs($admin, $madrasa)->post(route('admin.attendance.id-cards.reissue', ['type' => 'staff', 'subjectId' => $elsewhere->id]))->assertForbidden();
});

test('a branch admin without a branch sees nobody', function () {
    ['madrasa' => $madrasa, 'city' => $city, 'ali' => $ali] = cardMadrasa();
    $admin = member($madrasa, Tenant::ROLE_BRANCH_ADMIN);

    expect(cardNames($admin, $madrasa))->toBe([])
        ->and(cardNames($admin, $madrasa, ['branch_id' => $city->id]))->toBe([])
        ->and(cardNames($admin, $madrasa, ['type' => 'staff']))->toBe([]);
    openAs($admin, $madrasa)->post(route('admin.attendance.id-cards.reissue', ['type' => 'student', 'subjectId' => $ali->id]))->assertForbidden();
});

test('a link to one person shows that card and no other', function () {
    ['madrasa' => $madrasa, 'bilal' => $bilal, 'left' => $left] = cardMadrasa();
    ['ali' => $foreign] = cardMadrasa('Another Madrasa');
    $owner = member($madrasa, Tenant::ROLE_OWNER);

    expect(cardNames($owner, $madrasa, ['person_id' => $bilal->id]))->toBe(['Bilal'])
        ->and(cardNames($owner, $madrasa, ['person_id' => $left->id]))->toBe([])
        ->and(cardNames($owner, $madrasa, ['person_id' => $foreign->id]))->toBe([]);

    openAs($owner, $madrasa)->post(route('admin.attendance.id-cards.reissue', ['type' => 'student', 'subjectId' => $foreign->id]))->assertNotFound();
});

test('a QR code is made once and stays until it is reissued', function () {
    ['madrasa' => $madrasa, 'ali' => $ali, 'bilal' => $bilal] = cardMadrasa();
    $owner = member($madrasa, Tenant::ROLE_OWNER);
    $hash = fn (Student $student) => AttendanceQrCredential::query()->where('subject_id', $student->id)->sole()->token_hash;

    cardNames($owner, $madrasa);
    [$alis, $bilals] = [$hash($ali), $hash($bilal)];
    cardNames($owner, $madrasa);
    expect([$hash($ali), $hash($bilal)])->toBe([$alis, $bilals]);

    openAs($owner, $madrasa)->post(route('admin.attendance.id-cards.reissue', ['type' => 'student', 'subjectId' => $ali->id]))->assertRedirect();
    expect($hash($ali))->not->toBe($alis)
        ->and($hash($bilal))->toBe($bilals);
});

test('a longer list does not ask the database more often', function () {
    ['madrasa' => $madrasa, 'cityClass' => $class] = cardMadrasa();
    $owner = member($madrasa, Tenant::ROLE_OWNER);
    $queries = function () use ($owner, $madrasa): int {
        cardNames($owner, $madrasa); // makes the codes that are missing
        DB::flushQueryLog();
        DB::enableQueryLog();
        cardNames($owner, $madrasa);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $few = $queries();
    foreach (range(1, 8) as $number) {
        owned($madrasa, Student::class, ['name' => "More {$number}", 'status' => 'active', 'class_id' => $class->id, 'branch_id' => $class->branch_id]);
    }

    expect($queries())->toBe($few);
});

test('Documents lists who can have a card and only tells what is true', function () {
    ['madrasa' => $madrasa, 'city' => $city, 'ali' => $ali] = cardMadrasa();
    $owner = member($madrasa, Tenant::ROLE_OWNER);
    $list = fn (User $user) => openAs($user, $madrasa)->get(route('admin.documents.index', ['section' => 'id-cards']))
        ->assertOk()->inertiaProps('students.data');

    // Reading the list makes no card, and someone who has left is not on it.
    $before = $list($owner);
    expect(array_column($before, 'name'))->toBe(['Ali', 'Bilal'])
        ->and(array_column($before, 'card_issued_at'))->toBe([null, null])
        ->and(AttendanceQrCredential::query()->count())->toBe(0);

    $card = app(AttendanceQrCredentialService::class)->issue($madrasa->id, 'student', $ali->id);
    expect(array_column($list($owner), 'card_issued_at'))->toBe([$card->issued_at->toIso8601String(), null]);

    expect(array_column($list(member($madrasa, Tenant::ROLE_BRANCH_ADMIN, $city)), 'name'))->toBe(['Ali']);

    // Other papers of a student who has left can still be printed.
    $papers = openAs($owner, $madrasa)->get(route('admin.documents.index', ['section' => 'result-cards']))->inertiaProps('students.data');
    expect(array_column($papers, 'name'))->toBe(['Ali', 'Bilal', 'Left']);
});

test('a person opens their own card, and an administrator none of these', function () {
    ['madrasa' => $madrasa, 'ali' => $ali] = cardMadrasa();
    $pupil = member($madrasa, Tenant::ROLE_STUDENT);
    $ali->forceFill(['user_id' => $pupil->id])->saveQuietly();
    $teacher = member($madrasa, Tenant::ROLE_STAFF);
    $owner = member($madrasa, Tenant::ROLE_OWNER);

    // The same card as the one the office prints, down to its QR code.
    expect(openAs($pupil, $madrasa)->get(route('student.id-card'))->assertOk()->inertiaProps('card'))
        ->toEqual(openAs($owner, $madrasa)->get(route('admin.attendance.id-cards', ['person_id' => $ali->id]))->assertOk()->inertiaProps('people.data.0'));
    openAs($teacher, $madrasa)->get('/staff/id-card')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('staff/id-card')
            ->where('card.name', $teacher->name)
            ->where('card.role', Tenant::ROLE_STAFF));
    expect(openAs($teacher, $madrasa)->get('/staff/id-card')->inertiaProps('card'))
        ->toEqual(openAs($owner, $madrasa)->get(route('admin.attendance.id-cards', ['type' => 'staff', 'person_id' => $teacher->id]))->assertOk()->inertiaProps('people.data.0'));

    openAs($owner, $madrasa)->get(route('student.id-card'))->assertForbidden();
    openAs($owner, $madrasa)->get('/staff/id-card')->assertForbidden();
    openAs($pupil, $madrasa)->get('/staff/id-card')->assertForbidden();
    openAs($teacher, $madrasa)->get(route('student.id-card'))->assertForbidden();
});

/** @return array<string, string|null> The photo of a student on every card and list that the card is checked against. */
function cardPhotos(User $owner, User $pupil, Tenant $madrasa, Student $student): array
{
    $desk = openAs($owner, $madrasa)->post(route('attendance.qr.manual'), ['type' => 'student', 'id' => $student->id])
        ->assertSessionHasNoErrors()->getSession()->get('scan');

    return [
        'own card' => openAs($pupil, $madrasa)->get(route('student.id-card'))->assertOk()->inertiaProps('card.photo'),
        'own profile' => openAs($pupil, $madrasa)->get(route('student.id-card'))->inertiaProps('student.photo'),
        'office card' => openAs($owner, $madrasa)->get(route('admin.attendance.id-cards', ['person_id' => $student->id]))->assertOk()->inertiaProps('people.data.0.photo'),
        'documents' => openAs($owner, $madrasa)->get(route('admin.documents.index', ['section' => 'id-cards', 'search' => $student->name]))->assertOk()->inertiaProps('students.data.0.photo'),
        'attendance desk' => $desk['photo'],
    ];
}

test('the newest photo is on the ID card, whether the student or the office put it up', function () {
    Storage::fake('public');
    Storage::fake('private');
    // A school day, while the attendance desk is open.
    $this->travelTo(CarbonImmutable::parse('2026-03-10 09:00', 'Asia/Karachi'));
    ['madrasa' => $madrasa, 'ali' => $ali] = cardMadrasa();
    $owner = member($madrasa, Tenant::ROLE_OWNER);
    $pupil = member($madrasa, Tenant::ROLE_STUDENT);
    $ali->forceFill(['user_id' => $pupil->id, 'gender' => 'male'])->saveQuietly();
    $photos = fn (): array => array_values(array_unique(cardPhotos($owner, $pupil, $madrasa, $ali)));
    $byStudent = fn () => openAs($pupil, $madrasa)
        ->post(route('student.profile.photo.store'), ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300)])->assertSessionHasNoErrors();
    $byOffice = fn () => openAs($owner, $madrasa)->patch(route('admin.students.update', $ali), [
        'name' => 'Ali', 'gender' => 'male', 'status' => 'active', 'class_id' => $ali->class_id, 'branch_id' => $ali->branch_id,
        'photo' => UploadedFile::fake()->image('office.jpg', 300, 300),
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($photos())->toBe([null]);

    $byStudent();
    expect($photos())->toBe([$pupil->fresh()->avatar]);

    $this->travel(1)->minutes();
    $byOffice();
    $office = $ali->fresh()->photoUrl();
    expect($office)->toStartWith(route('student-files.students.photo', $ali))
        ->and($photos())->toBe([$office])
        // The photo on the login is the student's: it stays.
        ->and($pupil->fresh()->avatar_path)->not->toBeNull();
    openAs($pupil, $madrasa)->get($office)->assertOk();

    // Another photo has another address, so an open page loads it.
    $this->travel(1)->minutes();
    $byOffice();
    expect($photos())->toBe([$ali->fresh()->photoUrl()])->not->toBe([$office]);

    $this->travel(1)->minutes();
    $byStudent();
    expect($photos())->toBe([$pupil->fresh()->avatar]);

    openAs($pupil, $madrasa)->delete(route('student.profile.photo.destroy'))->assertSessionHasNoErrors();
    expect($photos())->toBe([$ali->fresh()->photoUrl()]);
});

test('photos from before their names held the time: the student\'s own is shown, and any new one replaces it', function () {
    ['madrasa' => $madrasa, 'ali' => $ali] = cardMadrasa();
    $pupil = member($madrasa, Tenant::ROLE_STUDENT);
    $folder = "tenants/{$madrasa->id}/students/photos";
    $shown = function (string $own, string $office) use ($pupil, $ali): string {
        $pupil->forceFill(['avatar_path' => $own])->save();
        $ali->forceFill(['user_id' => $pupil->id, 'photo' => $office])->saveQuietly();

        return $ali->fresh()->photoUrl() === $pupil->fresh()->avatar ? 'own' : 'office';
    };
    $old = 'avatars/0b0f4d5e-1c2d-4e3f-8a9b-0c1d2e3f4a5b.jpg';

    expect($shown($old, "{$folder}/random-name.jpg"))->toBe('own')
        ->and($shown($old, "{$folder}/".PhotoName::make('jpg')))->toBe('office')
        ->and($shown('avatars/'.PhotoName::make('jpg'), "{$folder}/random-name.jpg"))->toBe('own');
});

test('a teacher\'s profile photo is on their card, there and in the office', function () {
    Storage::fake('public');
    ['madrasa' => $madrasa, 'city' => $city] = cardMadrasa();
    $owner = member($madrasa, Tenant::ROLE_OWNER);
    $teacher = member($madrasa, Tenant::ROLE_STAFF, $city);
    $photos = fn (): array => [
        openAs($teacher, $madrasa)->get(route('staff.id-card'))->assertOk()->inertiaProps('card.photo'),
        openAs($owner, $madrasa)->get(route('admin.attendance.id-cards', ['type' => 'staff', 'person_id' => $teacher->id]))->inertiaProps('people.data.0.photo'),
    ];
    expect($photos())->toBe([null, null]);

    openAs($teacher, $madrasa)->patch(route('profile.update'), [
        'name' => $teacher->name, 'email' => $teacher->email, 'avatar' => UploadedFile::fake()->image('me.jpg', 300, 300),
    ])->assertSessionHasNoErrors();
    $photo = $teacher->fresh()->avatar;

    expect($photo)->not->toBeNull()
        ->and($photos())->toBe([$photo, $photo])
        ->and(openAs($teacher, $madrasa)->get(route('staff.id-card'))->inertiaProps('card.branch_name'))->toBe('City');
});

test('a card carries the same logo as the rest of the office', function () {
    ['madrasa' => $madrasa] = cardMadrasa();
    $teacher = member($madrasa, Tenant::ROLE_STAFF);
    $logo = fn () => openAs($teacher, $madrasa)->get(route('staff.id-card'))->inertiaProps('school.logo');

    expect($logo())->toBe($madrasa->logoUrl());
    $madrasa->update(['logo_path' => 'tenants/logo.png']);
    expect($logo())->toBe($madrasa->fresh()->logoUrl())->toContain('logo.png');
});
