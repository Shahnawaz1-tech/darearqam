<?php

use App\Models\Exam;
use App\Models\Homework;
use App\Models\Result;
use App\Models\Student;
use App\Models\StudentExamSummary;
use App\Models\StudentFeeInvoice;
use App\Models\StudentGuardian;
use App\Models\StudentHifzEnrollment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StudentProfile;
use Inertia\Testing\AssertableInertia as Assert;

/** The profile page of a student, with one part open. */
function profile(User $user, Student $student, string $query = ''): Assert
{
    $page = null;
    openAs($user, Tenant::query()->findOrFail($student->tenant_id))
        ->get(route('admin.students.show', $student).($query === '' ? '' : "?{$query}"))->assertOk()
        ->assertInertia(function (Assert $found) use (&$page): Assert {
            return $page = $found->component('admin/student-profile')->etc();
        });

    return $page;
}

test('every part of the profile opens at its own address and brings only its own data', function () {
    $academy = academy();
    $class = classIn($academy, 'Hifz A');
    $student = studentIn($class, 'Ali', sectionIn($class, 'Blue'), ['roll_number' => '7', 'admission_date' => '2026-01-05']);
    $parts = array_diff(StudentProfile::TABS, ['logins']);

    foreach (StudentProfile::TABS as $tab) {
        $page = profile($academy['owner'], $student, "tab={$tab}")->where('tab', $tab)->where('tabs', StudentProfile::TABS)
            ->where('student.name', 'Ali')->where('student.class', 'Hifz A')->where('student.section', 'Blue')
            ->where('student.session', '2026-27')->where('student.roll_number', '7')->where('student.admission_date', '2026-01-05');

        foreach ($parts as $part) {
            $part === $tab ? $page->has($part) : $page->missing($part);
        }
    }

    // An address that does not exist shows the first part, and not an error.
    foreach (['', 'tab=nothing', 'tab[]=fees'] as $query) {
        profile($academy['owner'], $student, $query)->where('tab', 'overview')->has('overview');
    }
});

test('a new student shows zero and not a gap, and what the office still has to do', function () {
    $academy = academy();
    $student = studentIn(classIn($academy, 'Hifz A'), 'Ali');

    profile($academy['owner'], $student)
        ->where('overview.fees.owed', 0)->where('overview.fees.billed', 0)->where('overview.fees.late', 0)->where('overview.fees.next', null)
        ->where('overview.attendance.marked', 0)->where('overview.attendance.percentage', null)->where('overview.months', [])
        ->where('overview.exam', null)->where('overview.hifz.paras', 0)
        ->where('overview.attention', fn ($items): bool => collect($items)->pluck('key')->all() === ['phone', 'birth', 'photo', 'documents']);

    $student->update(['date_of_birth' => '2015-01-01', 'class_id' => null]);
    StudentGuardian::create(['student_id' => $student->id, 'name' => 'Father', 'relationship' => 'Father', 'phone' => '03001234567', 'is_primary' => true]);
    profile($academy['owner'], $student)
        ->where('overview.attention', fn ($items): bool => collect($items)->pluck('key')->all() === ['class', 'photo', 'documents']);

    // Someone who has left has nothing to put right.
    $student->update(['status' => 'withdrawn']);
    profile($academy['owner'], $student)->where('overview.attention', []);
});

test('attendance counts every record and opens the month that is asked for', function () {
    $madrasa = attendanceMadrasa();
    $student = $madrasa['students'][0];
    // More days than the old page read, most of them long ago.
    foreach (range(0, 119) as $day) {
        attended($student, now('Asia/Karachi')->subDays(150 - $day)->toDateString(), $day < 60 ? 'absent' : 'present');
    }
    attended($student, '2026-03-09', 'late', 'morning', ['note' => 'Rain']);
    attended($madrasa['students'][1], '2026-03-09', 'absent');

    profile($madrasa['owner'], $student, 'tab=attendance')
        ->where('attendance.month', '2026-03')->where('attendance.today', '2026-03-10')
        ->where('attendance.total.marked', 121)->where('attendance.total.absent', 60)->where('attendance.total.present', 60)->where('attendance.total.late', 1)
        ->has('attendance.records', 1)->where('attendance.records.0.date', '2026-03-09')
        ->where('attendance.records.0.status', 'late')->where('attendance.records.0.note', 'Rain')
        ->where('attendance.summary.late', 1);

    profile($madrasa['owner'], $student, 'tab=attendance&month=2025-11')
        ->where('attendance.month', '2025-11')->has('attendance.records', 30)
        ->where('attendance.records.0.date', '2025-11-30')->where('attendance.summary.marked', 30)->where('attendance.total.marked', 121);

    foreach (['month=2025-13', 'month=x', 'month[]=2025-11'] as $wrong) {
        profile($madrasa['owner'], $student, "tab=attendance&{$wrong}")->where('attendance.month', '2026-03');
    }
});

test('fees add up every bill and a payment moves the figures', function () {
    $madrasa = moneyMadrasa('Fees');
    $student = $madrasa['main']['student'];
    billFor($student, $madrasa['owner'], 1000, null, now()->subDays(5)->toDateString());
    $next = billFor($student, $madrasa['owner'], 500, null, now()->addDays(5)->toDateString());
    StudentFeeInvoice::query()->whereKey(billFor($student, $madrasa['owner'], 9000)->id)->update(['status' => 'cancelled', 'cancelled_at' => now()]);
    billFor($madrasa['second']['student'], $madrasa['owner'], 7000);

    profile($madrasa['owner'], $student, 'tab=fees')->where('can.fees', true)
        ->where('fees.totals.billed', 1500)->where('fees.totals.owed', 1500)->where('fees.totals.paid', 0)
        ->where('fees.totals.late', 1)->where('fees.totals.late_amount', 1000)->where('fees.totals.next.due', $next->due_date->toDateString())
        ->has('fees.bills', 3)->has('fees.payments', 0);

    openAs($madrasa['owner'], $madrasa['tenant'])->post(route('admin.fees.students.payments.store', $student), paymentForm(1200))->assertSessionHasNoErrors();

    profile($madrasa['owner'], $student, 'tab=fees')
        ->where('fees.totals.paid', 1200)->where('fees.totals.owed', 300)->where('fees.totals.late', 0)
        ->where('fees.totals.next.due', $next->due_date->toDateString())->where('fees.payments.0.method', 'cash');
});

test('a draft result is marked as not published and never counted', function () {
    $academy = academy();
    $class = classIn($academy, 'Hifz A');
    $student = studentIn($class, 'Ali');
    $subject = subjectIn($class, 'Fiqh');
    $exam = fn (string $title, bool $published, string $day): Exam => owned($academy['tenant'], Exam::class, [
        'title' => $title, 'type' => 'midterm', 'class_id' => $class->id, 'exam_date' => $day, 'is_published' => $published,
    ]);
    foreach ([[$exam('First term', true, '2026-02-01'), 80], [$exam('Second term', false, '2026-05-01'), 20]] as [$one, $marks]) {
        owned($academy['tenant'], Result::class, ['exam_id' => $one->id, 'student_id' => $student->id, 'subject_id' => $subject->id, 'marks_obtained' => $marks]);
        owned($academy['tenant'], StudentExamSummary::class, [
            'exam_id' => $one->id, 'student_id' => $student->id, 'total_marks' => 100, 'obtained_marks' => $marks, 'percentage' => $marks, 'passed' => $marks >= 40,
        ]);
    }

    profile($academy['owner'], $student)->where('overview.exam.title', 'First term')->where('overview.exam.obtained', 80);
    profile($academy['owner'], $student, 'tab=results')->has('results', 2)
        ->where('results.0.title', 'Second term')->where('results.0.published', false)->where('results.0.summary', null)->where('results.0.print', null)
        ->where('results.1.published', true)->where('results.1.summary.passed', true);
});

test('hifz counts the finished paras and offers the teachers of the own branch', function () {
    $academy = academy();
    $class = classIn($academy, 'Hifz A', ['branch_id' => $academy['north']->id]);
    $student = studentIn($class, 'Ali');
    $names = fn (Assert $page): array => collect($page->toArray()['props']['hifz']['teachers'])->pluck('id')->sort()->values()->all();

    profile($academy['owner'], $student, 'tab=hifz')->where('hifz.hifz', false)->where('hifz.teacher', null)->where('hifz.done_paras', []);

    StudentHifzEnrollment::create(['student_id' => $student->id, 'hifz_program' => true, 'nazra_program' => false, 'hifz_start_date' => '2026-01-10', 'assigned_hifz_teacher_id' => $academy['teacher']->id]);
    // Written down the way the "Add lesson" form of the page sends it, with the rare fields left empty.
    foreach ([[30, true], [29, true], [1, false]] as $index => [$para, $done]) {
        openAs($academy['owner'], $academy['tenant'])->post(route('admin.students.hifz.logs.store', $student), [
            'date' => now()->subDays($index)->toDateString(), 'type' => 'sabaq', 'status' => 'completed', 'para' => $para, 'para_completed' => $done,
            'grade' => 'good', 'mistakes' => '0', 'prompts' => '1', 'page_from' => '', 'page_to' => '', 'line_from' => '', 'line_to' => '', 'total_lines' => '',
            'not_done_reason' => '', 'memorization_quality' => '', 'surah' => '', 'ayat_from' => '', 'ayat_to' => '', 'sabaq_para' => '',
            'sabaq_revision' => '', 'from_ref' => '', 'to_ref' => '', 'remarks' => '',
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    $page = profile($academy['owner'], $student, 'tab=hifz')->where('hifz.hifz', true)->where('hifz.started', '2026-01-10')
        ->where('hifz.teacher.id', $academy['teacher']->id)->where('hifz.teacher.name', $academy['teacher']->name)
        ->where('hifz.done_paras', [29, 30])->has('hifz.logs', 3)->where('hifz.logs.0.para', 30)->where('hifz.logs.0.grade', 'good');
    expect($names($page))->toBe([$academy['teacher']->id, $academy['southTeacher']->id])
        ->and($names(profile($academy['northAdmin'], $student, 'tab=hifz')))->toBe([$academy['teacher']->id]);
});

test('homework of the class is listed, and what was not handed in is marked', function () {
    $academy = academy();
    $class = classIn($academy, 'Hifz A');
    [$blue, $green] = [sectionIn($class, 'Blue'), sectionIn($class, 'Green')];
    $student = studentIn($class, 'Ali', $blue);
    $work = fn (string $title, array $more = []): Homework => owned($academy['tenant'], Homework::class, [
        'class_id' => $class->id, 'created_by' => $academy['teacher']->id, 'title' => $title, 'due_at' => now()->addDays(3), ...$more,
    ]);
    $work('Late', ['due_at' => now()->subDays(3), 'subject_id' => subjectIn($class, 'Fiqh')->id]);
    $work('Open', ['section_id' => $blue->id]);
    $work('Of another section', ['section_id' => $green->id]);

    profile($academy['owner'], $student, 'tab=homework')->has('homework', 2)
        ->where('homework.0.title', 'Open')->where('homework.0.overdue', false)
        ->where('homework.1.title', 'Late')->where('homework.1.overdue', true)->where('homework.1.status', 'pending')->where('homework.1.subject', 'Fiqh');
});

test('the page holds no more of a guardian than it shows', function () {
    $academy = academy();
    $student = studentIn(classIn($academy, 'Hifz A'), 'Ali');
    $login = member($academy['tenant'], Tenant::ROLE_PARENT);
    StudentGuardian::create(['student_id' => $student->id, 'name' => 'Uncle', 'relationship' => 'Uncle', 'phone' => '03007654321']);
    StudentGuardian::create(['student_id' => $student->id, 'user_id' => $login->id, 'name' => 'Father', 'relationship' => 'Father', 'phone' => '03001234567', 'cnic' => '35202-1234567-1', 'is_primary' => true]);

    // The main contact comes first. The identity card number is on the details only.
    profile($academy['owner'], $student)->where('guardians.0.name', 'Father')->where('guardians.0.whatsapp', '923001234567')->where('guardians.1.name', 'Uncle')
        ->missing('guardians.0.cnic')->missing('guardians.0.user_id')->missing('guardians.0.tenant_id');
    profile($academy['owner'], $student, 'tab=details')->where('details.guardians.0.cnic', '35202-1234567-1')->missing('details.guardians.0.user_id');
});

test('someone who may only look gets no buttons, and another branch or role gets no page', function () {
    $academy = academy();
    $student = studentIn(classIn($academy, 'Hifz A', ['branch_id' => $academy['north']->id]), 'Ali');
    $elsewhere = studentIn(classIn($academy, 'Hifz B', ['branch_id' => $academy['south']->id]), 'Bilal');

    foreach (StudentProfile::TABS as $tab) {
        $url = route('admin.students.show', $elsewhere)."?tab={$tab}";
        openAs($academy['northAdmin'], $academy['tenant'])->get($url)->assertForbidden();
        openAs(member($academy['tenant'], Tenant::ROLE_PARENT), $academy['tenant'])->get($url)->assertForbidden();
    }
    profile($academy['northAdmin'], $student, 'tab=academic')->where('academic.move.branch_id', $academy['north']->id);

    // An accountant has a short page of their own, whatever part the address names.
    openAs(member($academy['tenant'], Tenant::ROLE_ACCOUNTANT), $academy['tenant'])->get(route('admin.students.show', $student).'?tab=documents')
        ->assertInertia(fn (Assert $page): Assert => $page->component('admin/student-readonly-profile')->missing('documents')->missing('logins'));
});

test('the login of one parent is stopped without touching the other', function () {
    $academy = academy();
    $student = studentIn(classIn($academy, 'Hifz A'), 'Ali');
    $other = studentIn(classIn($academy, 'Hifz B'), 'Bilal');
    $parent = function (Student $child, string $name) use ($academy): StudentGuardian {
        return StudentGuardian::create(['student_id' => $child->id, 'user_id' => member($academy['tenant'], Tenant::ROLE_PARENT)->id, 'name' => $name, 'relationship' => $name, 'phone' => '03001234567']);
    };
    [$father, $mother, $stranger] = [$parent($student, 'Father'), $parent($student, 'Mother'), $parent($other, 'Stranger')];
    $send = fn (StudentGuardian $guardian) => openAs($academy['owner'], $academy['tenant'])
        ->post(route('admin.students.account', $student), ['account' => 'parent', 'action' => 'disable', 'guardian_id' => $guardian->id]);

    $send($mother)->assertSessionHasNoErrors()->assertRedirect();
    expect($mother->user->fresh()->is_active)->toBeFalse()->and($father->user->fresh()->is_active)->toBeTrue();

    // A parent of another student is not reached through this one.
    $send($stranger)->assertNotFound();
    expect($stranger->user->fresh()->is_active)->toBeTrue();
});
