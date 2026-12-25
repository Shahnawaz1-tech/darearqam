<?php

use App\Models\Branch;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * A student's own profile: what the office has written down, the ID card, and
 * the login account with its photo.
 */

/** @return array{madrasa: Tenant, pupil: User, student: Student} */
function profileOf(string $madrasaName, string $name, string $status = 'active'): array
{
    $madrasa = Tenant::create(['name' => $madrasaName, 'contact_phone' => '0300 1112223']);
    $branch = Branch::query()->create(['tenant_id' => $madrasa->id, 'name' => "{$madrasaName} Branch"]);
    $class = owned($madrasa, MadrasaClass::class, [
        'name' => "{$madrasaName} Class", 'type' => 'general', 'session' => '2026', 'is_active' => true, 'branch_id' => $branch->id,
    ]);
    $pupil = member($madrasa, Tenant::ROLE_STUDENT);
    $student = owned($madrasa, Student::class, [
        'name' => $name, 'status' => $status, 'user_id' => $pupil->id, 'class_id' => $class->id, 'branch_id' => $branch->id,
        'father_name' => "{$name} Father", 'b_form' => '11111-1111111-1', 'mother_name' => "{$name} Mother",
    ]);
    owned($madrasa, StudentEnrollment::class, [
        'student_id' => $student->id, 'class_id' => $class->id, 'academic_year' => '2026', 'started_at' => '2026-04-01', 'status' => 'active',
    ]);
    owned($madrasa, StudentGuardian::class, [
        'student_id' => $student->id, 'name' => "{$name} Uncle", 'relationship' => 'Guardian', 'phone' => '0301 0000000',
        'cnic' => '22222-2222222-2', 'is_primary' => true,
    ]);

    return compact('madrasa', 'pupil', 'student');
}

/** A photo as a phone writes it: lying down, with a note to turn it and the place it was taken. */
function phonePhoto(int $orientation): UploadedFile
{
    $image = imagecreatetruecolor(400, 300);
    imagefilledrectangle($image, 0, 0, 199, 299, (int) imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, 200, 0, 399, 299, (int) imagecolorallocate($image, 0, 0, 255));
    ob_start();
    imagejpeg($image, null, 95);
    $jpeg = (string) ob_get_clean();

    $entry = fn (int $tag, int $type, int $count, string $value): string => pack('vvV', $tag, $type, $count).str_pad($value, 4, "\0");
    $tiff = "II*\0".pack('V', 8)
        .pack('v', 2).$entry(0x0112, 3, 1, pack('v', $orientation)).$entry(0x8825, 4, 1, pack('V', 38)).pack('V', 0)
        .pack('v', 1).$entry(0x001D, 2, 11, pack('V', 56)).pack('V', 0)
        ."2026:12:25\0";
    $exif = "Exif\0\0".$tiff;

    return UploadedFile::fake()->createWithContent(
        'IMG_0001.jpg',
        substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2),
    );
}

test('a student sees their own record and nobody else\'s', function () {
    profileOf('Other', 'Bilal');
    ['madrasa' => $madrasa, 'pupil' => $pupil] = profileOf('Mine', 'علی احمد');

    openAs($pupil, $madrasa)->get(route('student.profile'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/profile')
            ->where('view', 'details')
            ->where('student.name', 'علی احمد')
            ->where('student.className', 'Mine Class')
            ->where('student.branchName', 'Mine Branch')
            ->has('guardians', 1)
            ->where('guardians.0.name', 'علی احمد Uncle')
            ->where('guardians.0.isPrimary', true)
            ->has('classes', 1)
            ->where('classes.0.class', 'Mine Class')
            ->where('classes.0.from', '2026-04-01')
            ->where('school.phone', '0300 1112223')
            // The QR code is made only when the card is opened.
            ->where('card', null))
        ->assertDontSee('Bilal')
        // Identity card numbers stay with the office.
        ->assertDontSee('11111-1111111-1')
        ->assertDontSee('22222-2222222-2');

    $this->assertDatabaseCount('attendance_qr_credentials', 0);
});

test('an unknown view opens the details', function () {
    ['madrasa' => $madrasa, 'pupil' => $pupil] = profileOf('Mine', 'Ali');

    openAs($pupil, $madrasa)->get('/student/profile?view[]=account')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('view', 'details'));
});

test('only an active student has an ID card', function (string $status, bool $hasCard) {
    ['madrasa' => $madrasa, 'pupil' => $pupil] = profileOf('Mine', 'Ali', $status);

    $card = openAs($pupil, $madrasa)->get(route('student.id-card'))->assertOk()->inertiaProps('card');

    expect($card !== null)->toBe($hasCard);
    $this->assertDatabaseCount('attendance_qr_credentials', $hasCard ? 1 : 0);
})->with([['active', true], ['pending_admission', false], ['inactive', false], ['graduated', false]]);

test('a login without a student record opens the profile instead of a refusal', function () {
    $madrasa = Tenant::create(['name' => 'Mine']);
    $pupil = member($madrasa, Tenant::ROLE_STUDENT);

    openAs($pupil, $madrasa)->get(route('student.profile'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('student.status', 'pending_admission'));
});

test('an archived student is refused, and gets no second record', function () {
    ['madrasa' => $madrasa, 'pupil' => $pupil, 'student' => $student] = profileOf('Mine', 'Ali');
    $student->forceFill(['deleted_at' => now()])->saveQuietly();

    foreach (['student.dashboard', 'student.profile', 'student.id-card'] as $page) {
        openAs($pupil, $madrasa)->get(route($page))->assertForbidden();
    }
    expect(Student::withoutGlobalScopes()->where('user_id', $pupil->id)->count())->toBe(1);
});

test('no other role opens or changes a student profile', function (string $role) {
    ['madrasa' => $madrasa] = profileOf('Mine', 'Ali');
    $user = member($madrasa, $role);
    $photo = ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300)];

    openAs($user, $madrasa)->get(route('student.profile'))->assertForbidden();
    openAs($user, $madrasa)->patch(route('student.profile.update'), ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
    openAs($user, $madrasa)->post(route('student.profile.photo.store'), $photo)->assertForbidden();
    openAs($user, $madrasa)->delete(route('student.profile.photo.destroy'))->assertForbidden();
    expect($user->refresh()->avatar_path)->toBeNull();
})->with([Tenant::ROLE_OWNER, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_PARENT]);

test('a guest is sent to the login page', function () {
    $this->get(route('student.profile'))->assertRedirect(route('login'));
    $this->post(route('student.profile.photo.store'))->assertRedirect(route('login'));
});

test('a student changes the login account but never the student record', function () {
    ['madrasa' => $madrasa, 'pupil' => $pupil, 'student' => $student] = profileOf('Mine', 'Ali');

    openAs($pupil, $madrasa)->patch(route('student.profile.update'), [
        'name' => 'Ali K.', 'email' => $pupil->email, 'phone' => '0302 1234567',
        'status' => 'graduated', 'roll_number' => '1', 'class_id' => null, 'is_platform_admin' => true,
    ])->assertSessionHasNoErrors()->assertRedirect(route('student.profile', ['view' => 'account']));

    expect($pupil->refresh())->name->toBe('Ali K.')->phone->toBe('0302 1234567')->is_platform_admin->toBeFalse()
        ->and($student->refresh())->name->toBe('Ali')->status->toBe('active')->roll_number->toBeNull()
        ->and($student->class_id)->not->toBeNull();
});

test('a new email address must be confirmed, and its link is sent at once', function () {
    Notification::fake();
    ['madrasa' => $madrasa, 'pupil' => $pupil] = profileOf('Mine', 'Ali');

    openAs($pupil, $madrasa)->patch(route('student.profile.update'), ['name' => 'Ali', 'email' => 'new@example.com'])
        ->assertSessionHasNoErrors();

    Notification::assertSentToTimes($pupil, VerifyEmail::class, 1);
    openAs($pupil->refresh(), $madrasa)->get(route('student.profile'))->assertRedirect(route('verification.notice'));
});

test('an email address of someone else is refused', function () {
    ['pupil' => $other] = profileOf('Other', 'Bilal');
    ['madrasa' => $madrasa, 'pupil' => $pupil] = profileOf('Mine', 'Ali');

    openAs($pupil, $madrasa)->patch(route('student.profile.update'), ['name' => 'Ali', 'email' => $other->email])
        ->assertSessionHasErrors('email');
    expect($pupil->refresh()->email)->not->toBe($other->email);
});

test('a student puts up, replaces and removes a photo, and the ID card keeps the one of the office', function () {
    Storage::fake('public');
    Storage::fake('private');
    ['madrasa' => $madrasa, 'pupil' => $pupil, 'student' => $student] = profileOf('Mine', 'Ali');
    $student->forceFill(['photo' => "tenants/{$madrasa->id}/students/photos/office.jpg"])->saveQuietly();
    $send = fn (UploadedFile $photo) => openAs($pupil, $madrasa)->from(route('student.profile'))
        ->post(route('student.profile.photo.store'), ['photo' => $photo]);

    $send(UploadedFile::fake()->image('first.png', 300, 300))->assertSessionHasNoErrors()->assertRedirect(route('student.profile'));
    $first = $pupil->refresh()->avatar_path;
    Storage::disk('public')->assertExists($first);

    $send(UploadedFile::fake()->image('second.webp', 2000, 1500))->assertSessionHasNoErrors();
    $second = $pupil->refresh()->avatar_path;
    Storage::disk('public')->assertMissing($first)->assertExists($second);
    // Made small, whatever its size was.
    expect(array_slice((array) getimagesizefromstring((string) Storage::disk('public')->get($second)), 0, 3))->toBe([800, 600, IMAGETYPE_JPEG])
        ->and($student->refresh()->photo)->toEndWith('office.jpg');

    openAs($pupil, $madrasa)->delete(route('student.profile.photo.destroy'))->assertRedirect();
    expect($pupil->refresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($second);
});

test('a phone photo is stored upright, without the place it was taken', function (int $orientation, array $size, array $isRed) {
    Storage::fake('public');
    ['madrasa' => $madrasa, 'pupil' => $pupil] = profileOf('Mine', 'Ali');
    $photo = phonePhoto($orientation);
    expect(exif_read_data($photo->getPathname()))->toMatchArray(['Orientation' => $orientation, 'GPSDateStamp' => '2026:12:25']);

    openAs($pupil, $madrasa)->post(route('student.profile.photo.store'), ['photo' => $photo])->assertSessionHasNoErrors();

    $stored = (string) Storage::disk('public')->get($pupil->refresh()->avatar_path);
    $image = imagecreatefromstring($stored);
    $color = imagecolorsforindex($image, (int) imagecolorat($image, ...$isRed));
    expect([imagesx($image), imagesy($image)])->toBe($size)
        ->and($color['red'])->toBeGreaterThan(200)
        ->and($stored)->not->toContain('Exif')->not->toContain('2026:12:25');
})->with([
    'as it is' => [1, [400, 300], [50, 150]],
    'upside down' => [3, [400, 300], [350, 150]],
    'turned right' => [6, [300, 400], [150, 50]],
    'turned left' => [8, [300, 400], [150, 350]],
]);

test('a file that is no usable photo is refused and changes nothing', function (Closure $file) {
    Storage::fake('public');
    ['madrasa' => $madrasa, 'pupil' => $pupil] = profileOf('Mine', 'Ali');
    $pupil->forceFill(['avatar_path' => 'avatars/mine.jpg'])->save();
    Storage::disk('public')->put('avatars/mine.jpg', 'mine');

    openAs($pupil, $madrasa)->from(route('student.profile'))
        ->post(route('student.profile.photo.store'), ['photo' => $file()])
        ->assertRedirect(route('student.profile'))->assertSessionHasErrors('photo');

    expect($pupil->refresh()->avatar_path)->toBe('avatars/mine.jpg')
        ->and(Storage::disk('public')->allFiles('avatars'))->toBe(['avatars/mine.jpg']);
})->with([
    'nothing' => [fn () => null],
    'a PDF' => [fn () => UploadedFile::fake()->create('me.pdf', 20, 'application/pdf')],
    'a script named as a photo' => [fn () => UploadedFile::fake()->createWithContent('me.jpg', '<?php echo 1;')],
    'an SVG' => [fn () => UploadedFile::fake()->createWithContent('me.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300"/>')],
    'too heavy' => [fn () => UploadedFile::fake()->image('me.jpg', 300, 300)->size(2049)],
    'too small' => [fn () => UploadedFile::fake()->image('me.jpg', 199, 300)],
    'too many pixels' => [fn () => UploadedFile::fake()->image('me.png', 4001, 4000)],
    'broken' => [fn () => UploadedFile::fake()->createWithContent('me.png', substr((string) UploadedFile::fake()->image('me.png', 300, 300)->get(), 0, 40))],
]);
