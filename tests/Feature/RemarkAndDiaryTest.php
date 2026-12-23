<?php

use App\Models\Branch;
use App\Models\ClassDiary;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\StudentRemark;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // 1 am in Karachi: still the day before in UTC.
    $this->travelTo(CarbonImmutable::parse('2026-12-23 01:00', 'Asia/Karachi'));
    $this->madrasa = Tenant::create(['name' => 'Diary Madrasa']);
    $this->owner = member($this->madrasa, Tenant::ROLE_OWNER);
    [$this->teacher, $this->colleague] = [member($this->madrasa, Tenant::ROLE_STAFF), member($this->madrasa, Tenant::ROLE_STAFF)];
    [$this->parent, $this->studentUser] = [member($this->madrasa, Tenant::ROLE_PARENT), member($this->madrasa, Tenant::ROLE_STUDENT)];
    $class = fn (string $name): MadrasaClass => owned($this->madrasa, MadrasaClass::class, ['name' => $name, 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    [$this->class, $this->otherClass] = [$class('Ula'), $class('Sania')];
    foreach ([$this->teacher, $this->colleague] as $user) {
        DB::table('teacher_class')->insert(['tenant_id' => $this->madrasa->id, 'user_id' => $user->id, 'class_id' => $this->class->id]);
    }
    $this->student = owned($this->madrasa, Student::class, ['name' => 'Bilal', 'status' => 'active', 'class_id' => $this->class->id, 'user_id' => $this->studentUser->id]);
    $this->stranger = owned($this->madrasa, Student::class, ['name' => 'Hamza', 'status' => 'active', 'class_id' => $this->otherClass->id]);
    owned($this->madrasa, StudentGuardian::class, ['student_id' => $this->student->id, 'user_id' => $this->parent->id, 'name' => 'Father', 'relationship' => 'father']);
    $this->remark = ['category' => 'praise', 'body' => 'Learned well', 'date' => '2026-12-23'];
    $this->day = ['class_id' => $this->class->id, 'date' => '2026-12-23', 'topic' => 'Fil and faail', 'homework_note' => 'Repeat page 12'];
});

test('a remark reaches the student and parents, and its teacher can correct it', function () {
    openAs($this->teacher, $this->madrasa)->post('/teacher/remarks', [...$this->remark, 'student_id' => $this->student->id])->assertSessionHasNoErrors();
    $remark = StudentRemark::withoutGlobalScopes()->sole();
    $this->patch("/teacher/remarks/{$remark->id}", [...$this->remark, 'body' => 'Learned very well'])->assertSessionHasNoErrors();
    $this->get('/teacher/remarks')->assertInertia(fn (Assert $page) => $page->component('remarks/index')
        ->where('remarks.data.0.body', 'Learned very well')->where('remarks.data.0.canChange', true)->where('today', '2026-12-23'));

    openAs($this->studentUser, $this->madrasa)->get('/student/dashboard')->assertInertia(fn (Assert $page) => $page->where('remarks.0.category', 'praise'));
    openAs($this->parent, $this->madrasa)->get("/parent/children/{$this->student->id}")->assertInertia(fn (Assert $page) => $page
        ->where('remarks.0.body', 'Learned very well')->where('remarks.0.teacher', $this->teacher->name)->where('remarks.0.date', '2026-12-23'));

    openAs($this->colleague, $this->madrasa)->get('/teacher/remarks')->assertInertia(fn (Assert $page) => $page->where('remarks.data.0.canChange', false));
    $this->patch("/teacher/remarks/{$remark->id}", $this->remark)->assertForbidden();
    $this->delete("/teacher/remarks/{$remark->id}")->assertForbidden();
    openAs($this->owner, $this->madrasa)->delete("/admin/remarks/{$remark->id}")->assertSessionHas('success');
    expect(StudentRemark::withoutGlobalScopes()->count())->toBe(0);
});

test('a remark needs a known kind, a text and a day that has come', function () {
    openAs($this->teacher, $this->madrasa);
    foreach (['category' => 'rude', 'body' => '', 'date' => '2026-12-24'] as $field => $value) {
        $this->post('/teacher/remarks', [...$this->remark, 'student_id' => $this->student->id, $field => $value])->assertSessionHasErrors($field);
    }
    expect(StudentRemark::withoutGlobalScopes()->count())->toBe(0);
});

test('the class diary is written once a day and read by families', function () {
    openAs($this->teacher, $this->madrasa)->post('/teacher/class-diary', $this->day)->assertSessionHasNoErrors();
    $this->post('/teacher/class-diary', $this->day)->assertSessionHasErrors('date');
    $this->post('/teacher/class-diary', [...$this->day, 'date' => '2026-12-22', 'topic' => '', 'homework_note' => ''])->assertSessionHasErrors('topic');
    $this->post('/teacher/class-diary', [...$this->day, 'date' => '2026-12-24'])->assertSessionHasErrors('date');
    $entry = ClassDiary::withoutGlobalScopes()->sole();
    $this->patch("/teacher/class-diary/{$entry->id}", [...$this->day, 'topic' => 'Mubtada'])->assertSessionHasNoErrors();

    // Another teacher of the class writes their own entry for the same day.
    openAs($this->colleague, $this->madrasa)->post('/teacher/class-diary', $this->day)->assertSessionHasNoErrors();
    $this->patch("/teacher/class-diary/{$entry->id}", $this->day)->assertForbidden();
    $this->delete("/teacher/class-diary/{$entry->id}")->assertForbidden();

    openAs($this->studentUser, $this->madrasa)->get('/student/class-diary')->assertInertia(fn (Assert $page) => $page
        ->where('section', 'diary')->has('diary', 2)->where('diary.1.topic', 'Mubtada')->where('diary.1.date', '2026-12-23'));
    openAs($this->parent, $this->madrasa)->get("/parent/children/{$this->student->id}")->assertInertia(fn (Assert $page) => $page->has('diary', 2));
    openAs($this->owner, $this->madrasa)->get('/admin/class-diary?date=2026-12-23')->assertInertia(fn (Assert $page) => $page->has('entries.data', 2));
    $this->delete("/admin/class-diary/{$entry->id}")->assertSessionHas('success');
});

test('remarks and diary stay within the teacher\'s classes, the branch and the madrasa', function () {
    $other = Tenant::create(['name' => 'Other Madrasa']);
    $foreignClass = owned($other, MadrasaClass::class, ['name' => 'Secret', 'type' => 'dars_e_nizami', 'session' => '1448', 'is_active' => true]);
    $foreignStudent = owned($other, Student::class, ['name' => 'Secret', 'status' => 'active', 'class_id' => $foreignClass->id]);
    $foreignRemark = owned($other, StudentRemark::class, [...$this->remark, 'student_id' => $foreignStudent->id]);
    $foreignEntry = owned($other, ClassDiary::class, [...$this->day, 'class_id' => $foreignClass->id, 'teacher_id' => $this->owner->id]);
    $remark = owned($this->madrasa, StudentRemark::class, [...$this->remark, 'student_id' => $this->stranger->id, 'teacher_id' => $this->teacher->id]);
    $entry = owned($this->madrasa, ClassDiary::class, [...$this->day, 'class_id' => $this->otherClass->id, 'teacher_id' => $this->teacher->id]);

    // Even their own old writing, once the class is no longer theirs.
    openAs($this->teacher, $this->madrasa)->get('/teacher/remarks')->assertInertia(fn (Assert $page) => $page->has('remarks.data', 0));
    $this->patch("/teacher/remarks/{$remark->id}", $this->remark)->assertForbidden();
    $this->post('/teacher/remarks', [...$this->remark, 'student_id' => $this->stranger->id])->assertForbidden();
    $this->get('/teacher/class-diary')->assertInertia(fn (Assert $page) => $page->has('entries.data', 0));
    $this->patch("/teacher/class-diary/{$entry->id}", $this->day)->assertForbidden();
    $this->post('/teacher/class-diary', [...$this->day, 'class_id' => $this->otherClass->id])->assertForbidden();

    openAs($this->owner, $this->madrasa)->patch("/admin/remarks/{$foreignRemark->id}", $this->remark)->assertNotFound();
    $this->delete("/admin/class-diary/{$foreignEntry->id}")->assertNotFound();
    $this->post('/admin/remarks', [...$this->remark, 'student_id' => $foreignStudent->id])->assertForbidden();
    $this->post('/admin/class-diary', [...$this->day, 'class_id' => $foreignClass->id])->assertForbidden();

    $city = Branch::query()->create(['tenant_id' => $this->madrasa->id, 'name' => 'City']);
    openAs(member($this->madrasa, Tenant::ROLE_BRANCH_ADMIN, $city), $this->madrasa)->delete("/admin/remarks/{$remark->id}")->assertForbidden();
    $this->delete("/admin/class-diary/{$entry->id}")->assertForbidden();
    foreach ([Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_COMPUTER_OPERATOR] as $role) {
        openAs(member($this->madrasa, $role), $this->madrasa)->post('/teacher/remarks', $this->remark)->assertForbidden();
        $this->post('/admin/class-diary', $this->day)->assertForbidden();
    }
});

test('a teacher downloads the attendance of their own class only', function () {
    $url = '/teacher/export/attendance?class_id=';
    openAs($this->teacher, $this->madrasa)->get($url.$this->class->id)->assertOk()->assertDownload('attendance.csv');
    $this->get($url.$this->otherClass->id)->assertForbidden();
});
