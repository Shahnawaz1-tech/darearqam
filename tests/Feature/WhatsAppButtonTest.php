<?php

use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Support\WhatsApp;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    $this->student = $this->mine['main']['student'];
    openAs($this->mine['owner'], $this->mine['tenant']);
});

function guardianOf(Student $student, array $numbers): void
{
    StudentGuardian::create(['student_id' => $student->id, 'name' => 'Parent', 'relationship' => 'Father', 'is_primary' => true, ...$numbers]);
}

/** Save the morning roll call for one student of the madrasa. */
function rollCall(Student $student, ?string $status): void
{
    test()->post(route('admin.attendance.store'), [
        'date' => '2026-12-20', 'session' => 'morning',
        'attendance' => [['student_id' => $student->id, 'class_id' => $student->class_id, 'status' => $status]],
    ])->assertSessionHasNoErrors();
}

/** @return array<int, string|null> the number sent to the browser for each student */
function numbersOn(string $url, string $rows): array
{
    $sent = [];
    test()->get($url)->assertOk()->assertInertia(function (Assert $page) use ($rows, &$sent): void {
        foreach (data_get($page->toArray()['props'], $rows) as $row) {
            $sent[$row['id']] = $row['whatsapp'];
        }
    });

    return $sent;
}

test('a number is written the way WhatsApp wants it, or not offered at all', function (?string $typed, ?string $number): void {
    expect(WhatsApp::number($typed))->toBe($number);
})->with([
    'local mobile' => ['0300-1234567', '923001234567'],
    'with country code' => ['+92 300 1234567', '923001234567'],
    'with 0092' => ['0092 300 1234567', '923001234567'],
    'Urdu digits' => ['۰۳۰۰۱۲۳۴۵۶۷', '923001234567'],
    'abroad with plus' => ['+966 50 123 4567', '966501234567'],
    'abroad with 00' => ['00966501234567', '966501234567'],
    'landline' => ['091-1234567', null],
    'landline with country code' => ['+92 91 1234567', null],
    'two numbers in one box' => ['0300-1234567, 0333-7654321', null],
    'too short' => ['12345', null],
    'words' => ['ask the office', null],
    'empty' => ['', null],
    'nothing' => [null, null],
]);

test('a fee reminder goes to the parent, never to the student', function (): void {
    billFor($this->student, $this->mine['owner'], 1000, '2026-11', '2026-11-10');
    $list = fn (): ?string => numbersOn(route('admin.fees.defaulters.index'), 'rows.data')[$this->student->id];

    $this->student->forceFill(['phone' => '0311-1111111'])->save();
    expect($list())->toBeNull();

    guardianOf($this->student, ['phone' => '0322-2222222']);
    expect($list())->toBe('923222222222');

    $this->student->forceFill(['guardian_phone' => '0333-3333333'])->save();
    expect($list())->toBe('923333333333');

    // The number given for WhatsApp wins over the rest.
    StudentGuardian::query()->where('student_id', $this->student->id)->update(['whatsapp_number' => '0344-4444444']);
    expect($list())->toBe('923444444444');
});

test('only the absent, late and those on leave of a saved roll call carry a number', function (): void {
    guardianOf($this->student, ['phone' => '0322-2222222']);
    $roll = fn (): ?string => numbersOn(route('admin.attendance.index', ['date' => '2026-12-20', 'session' => 'morning']), 'students')[$this->student->id];

    expect($roll())->toBeNull();
    foreach (['present' => null, 'excused' => null, 'leave' => '923222222222', 'absent' => '923222222222', 'late' => '923222222222'] as $status => $number) {
        rollCall($this->student, $status);
        expect($roll())->toBe($number);
    }
});

test('a branch sees only its own parents, and another madrasa none of them', function (): void {
    $second = $this->mine['second']['student'];
    foreach ([$this->student, $second] as $student) {
        guardianOf($student, ['phone' => '0322-2222222']);
        billFor($student, $this->mine['owner'], 1000, '2026-11', '2026-11-10');
        rollCall($student, 'absent');
    }
    $screens = [
        [route('admin.fees.defaulters.index'), 'rows.data'],
        [route('admin.attendance.index', ['date' => '2026-12-20', 'session' => 'morning']), 'students'],
    ];

    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    foreach ($screens as [$url, $rows]) {
        expect(array_keys(numbersOn($url, $rows)))->toBe([$this->student->id]);
    }

    $theirs = moneyMadrasa('Theirs');
    openAs($theirs['owner'], $theirs['tenant']);
    foreach ($screens as [$url, $rows]) {
        expect(array_filter(numbersOn($url, $rows)))->toBe([]);
    }

    foreach ([Tenant::ROLE_STAFF, Tenant::ROLE_PARENT, Tenant::ROLE_STUDENT] as $role) {
        openAs(member($this->mine['tenant'], $role), $this->mine['tenant']);
        foreach ($screens as [$url]) {
            $this->get($url)->assertForbidden();
        }
    }
});
