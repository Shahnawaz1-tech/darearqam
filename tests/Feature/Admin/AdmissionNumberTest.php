<?php

use App\Actions\Students\GenerateAdmissionNumber;
use App\Models\AcademicSession;
use App\Models\Student;
use App\Services\Admissions\AdmissionOptions;

/** DEA-1448-001: short name, year of the session, and a number that starts again with every session. */
function numberIn(array $academy, ?string $session): string
{
    return app(GenerateAdmissionNumber::class)->handle($academy['tenant'], $session);
}

test('the number carries the year in which the session ends', function (?string $session, string $year) {
    expect(GenerateAdmissionNumber::year($session))->toBe($year);
})->with([
    ['1447-1448 AH', '1448'], ['1447 - 1448', '1448'], ['1447/1448', '1448'], ['1447–1448 (2026)', '1448'], ['1448 AH', '1448'],
    ['۱۴۴۷-۱۴۴۸', '1448'], ['2026-27', '2027'], ['1999-00', '2000'], ['Hifz 2026', '2026'],
    ['Spring', fn () => now()->format('Y')], [null, fn () => now()->format('Y')],
]);

test('every session counts from 001, and no number is given twice', function () {
    $academy = academy();
    app(AdmissionOptions::class)->save('numbers', ['student_prefix' => 'NOR']);
    $class = classIn($academy, 'Qaida');
    $give = fn (string $number): Student => studentIn($class, "Student {$number}", null, ['admission_number' => $number]);

    expect(numberIn($academy, '1447-1448 AH'))->toBe('NOR-1448-001');
    $give('NOR-1448-001');
    $give('NOR-1448-002')->delete();
    // Numbers of the earlier kind, and one typed by hand, are not counted on from.
    $give('NOR-1-1447-0009');
    $give('NOR-1448-50-B');

    expect(numberIn($academy, '1447-1448 AH'))->toBe('NOR-1448-003')->and(numberIn($academy, '1448-1449 AH'))->toBe('NOR-1449-001');

    // More students than three digits, and more digits chosen later.
    $give('NOR-1448-999');
    expect(numberIn($academy, '1447-1448 AH'))->toBe('NOR-1448-1000');
    app(AdmissionOptions::class)->save('numbers', ['student_prefix' => 'NOR', 'student_digits' => 5]);
    expect(numberIn($academy, '1447-1448 AH'))->toBe('NOR-1448-01000')->and(numberIn($academy, '1449'))->toBe('NOR-1449-00001');
});

test('the numbers of another madrasa are not counted', function () {
    $other = academy('Other');
    studentIn(classIn($other, 'Qaida'), 'Bilal', null, ['admission_number' => 'ADM-1448-001']);

    expect(numberIn(academy(), '1447-1448 AH'))->toBe('ADM-1448-001');
});

test('the form shows the number the student then gets, for each session', function () {
    $academy = academy();
    $class = classIn($academy, 'Qaida');
    $now = AcademicSession::query()->findOrFail($class->academic_session_id);
    $now->update(['name' => '1447-1448 AH', 'is_current' => true, 'is_active' => true]);
    $next = AcademicSession::create(['name' => '1448-1449 AH', 'code' => '1449', 'is_active' => true, 'is_current' => false]);
    $form = fn () => openAs($academy['owner'], $academy['tenant'])->get(route('admin.admission.create'))->assertOk();
    $shown = fn (string $first, string $second) => $form()->assertInertia(fn ($page) => $page->where("nextAdmissionNumbers.{$now->id}", $first)->where("nextAdmissionNumbers.{$next->id}", $second));

    $shown('ADM-1448-001', 'ADM-1449-001');
    // Looking at the form takes no number.
    $shown('ADM-1448-001', 'ADM-1449-001');

    $this->post(route('admin.students.store'), [
        'admission_mode' => '1', 'name' => 'Ali Khan', 'father_name' => 'Karim Khan', 'gender' => 'male', 'status' => 'active', 'date_of_birth' => '2016-05-01', 'address' => 'Mingora',
        'admission_date' => now()->toDateString(), 'academic_session_id' => $now->id, 'class_id' => $class->id, 'admission_number' => 'ADM-1448-777',
    ])->assertSessionHasNoErrors();
    expect(Student::query()->sole()->admission_number)->toBe('ADM-1448-001');
    $shown('ADM-1448-002', 'ADM-1449-001');

    // The list of students has no form with a number on it.
    $this->get(route('admin.students.index'))->assertInertia(fn ($page) => $page->where('nextAdmissionNumbers', null));
});
