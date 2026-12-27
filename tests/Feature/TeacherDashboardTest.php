<?php

use App\Models\Branch;
use App\Models\Exam;
use App\Models\HifzLog;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentHifzEnrollment;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('admin can assign a teacher to classes', function () {
    $admin = User::factory()->create();
    $teacher = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Assignment Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $class = MadrasaClass::create([
        'tenant_id' => $tenant->id,
        'name' => 'Nazra A',
        'type' => 'nazra',
        'session' => '2026',
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.staff.update', $teacher), [
            'name' => $teacher->name,
            'email' => $teacher->email,
            'role' => 'staff',
            'class_ids' => [$class->id],
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('teacher_class', [
        'tenant_id' => $tenant->id,
        'user_id' => $teacher->id,
        'class_id' => $class->id,
    ]);
});

test('teacher cannot mark attendance for another teacher class', function () {
    $teacherA = User::factory()->create();
    $teacherB = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Isolation Madrasa']);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $tenant->users()->attach($teacherA->id, ['role' => Tenant::ROLE_STAFF]);
    $tenant->users()->attach($teacherB->id, ['role' => Tenant::ROLE_STAFF]);

    $classA = MadrasaClass::create([
        'tenant_id' => $tenant->id,
        'name' => 'Class A',
        'type' => 'nazra',
        'session' => '2026',
        'is_active' => true,
    ]);
    $classB = MadrasaClass::create([
        'tenant_id' => $tenant->id,
        'name' => 'Class B',
        'type' => 'nazra',
        'session' => '2026',
        'is_active' => true,
    ]);
    DB::table('teacher_class')->insert([
        'tenant_id' => $tenant->id,
        'user_id' => $teacherA->id,
        'class_id' => $classA->id,
        'course_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $student = Student::create([
        'tenant_id' => $tenant->id,
        'class_id' => $classB->id,
        'name' => 'Other Student',
        'roll_number' => 'B-001',
        'status' => 'active',
    ]);

    $this->actingAs($teacherA)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('teacher.attendance.store'), [
            'class_id' => $classB->id,
            'date' => now()->toDateString(),
            'session' => 'morning',
            'entries' => [['student_id' => $student->id, 'status' => 'present']],
        ])
        ->assertForbidden();
});

test('teacher message replies require the message class assignment and tenant', function () {
    $teacher = User::factory()->create();
    $parent = User::factory()->create(['is_parent_account' => true]);
    $tenant = Tenant::create(['name' => 'Teacher Message Tenant']);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $tenant->users()->attach($parent->id, ['role' => Tenant::ROLE_PARENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $assignedClass = MadrasaClass::create(['name' => 'Assigned Message Class', 'type' => 'general', 'session' => '2026']);
    $unassignedClass = MadrasaClass::create(['name' => 'Unassigned Message Class', 'type' => 'general', 'session' => '2026']);
    DB::table('teacher_class')->insert([
        'tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $assignedClass->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $student = Student::create(['class_id' => $unassignedClass->id, 'name' => 'Message Student', 'status' => 'active']);
    $messageId = DB::table('parent_messages')->insertGetId([
        'tenant_id' => $tenant->id, 'class_id' => $unassignedClass->id, 'student_id' => $student->id,
        'guardian_name' => 'Guardian', 'channel' => 'message', 'subject' => 'Question',
        'body' => 'Private family message', 'direction' => 'in', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('teacher.messages.reply', $messageId), ['body' => 'Unauthorized reply'])
        ->assertForbidden();
    expect(DB::table('parent_messages')->where('replied_to_id', $messageId)->count())->toBe(0);

    $otherTenant = Tenant::create(['name' => 'Foreign Teacher Message Tenant']);
    app(TenantContext::class)->initialize(new Collection([$otherTenant]), $otherTenant);
    $foreignClass = MadrasaClass::create(['name' => 'Foreign Message Class', 'type' => 'general', 'session' => '2026']);
    $foreignStudent = Student::create(['class_id' => $foreignClass->id, 'name' => 'Foreign Message Student', 'status' => 'active']);
    $foreignMessageId = DB::table('parent_messages')->insertGetId([
        'tenant_id' => $otherTenant->id, 'class_id' => $foreignClass->id, 'student_id' => $foreignStudent->id,
        'guardian_name' => 'Foreign Guardian', 'channel' => 'message', 'subject' => 'Foreign question',
        'body' => 'Foreign tenant private message', 'direction' => 'in', 'created_at' => now(), 'updated_at' => now(),
    ]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $this->post(route('teacher.messages.reply', $foreignMessageId), ['body' => 'Cross-tenant reply'])
        ->assertForbidden();
    $this->actingAs($parent)->post(route('teacher.messages.reply', $messageId), ['body' => 'Parent attempt'])
        ->assertForbidden();
    expect(DB::table('parent_messages')->whereIn('replied_to_id', [$messageId, $foreignMessageId])->count())->toBe(0);
});

test('teacher Hifz writes require an authorized student and class', function () {
    $teacher = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Teacher Hifz Authorization Tenant']);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $assignedClass = MadrasaClass::create(['name' => 'Hifz Assigned Class', 'type' => 'hifz', 'session' => '2026']);
    $unassignedClass = MadrasaClass::create(['name' => 'Hifz Unassigned Class', 'type' => 'hifz', 'session' => '2026']);
    DB::table('teacher_class')->insert([
        'tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $assignedClass->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $assignedStudent = Student::create(['class_id' => $assignedClass->id, 'name' => 'Assigned Hifz Student', 'status' => 'active']);
    $unassignedStudent = Student::create(['class_id' => $unassignedClass->id, 'name' => 'Unassigned Hifz Student', 'status' => 'active']);
    StudentHifzEnrollment::create(['student_id' => $assignedStudent->id, 'hifz_program' => true]);
    StudentHifzEnrollment::create(['student_id' => $unassignedStudent->id, 'hifz_program' => true]);
    $payload = ['date' => '2026-12-10', 'type' => 'sabaq', 'para' => 1, 'page_from' => 1, 'page_to' => 2];

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('teacher.hifz.store'), ['student_id' => $assignedStudent->id, ...$payload])
        ->assertRedirect();
    $this->post(route('teacher.hifz.store'), ['student_id' => $unassignedStudent->id, ...$payload])
        ->assertForbidden();

    expect(HifzLog::where('student_id', $assignedStudent->id)->count())->toBe(1)
        ->and(HifzLog::where('student_id', $unassignedStudent->id)->count())->toBe(0);
});

test('teacher can record morning and evening attendance separately and admin can review both', function () {
    $admin = User::factory()->create();
    $teacher = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Two Session Attendance Madrasa']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $class = MadrasaClass::create([
        'tenant_id' => $tenant->id,
        'name' => 'Morning and Evening Class',
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);
    DB::table('teacher_class')->insert([
        'tenant_id' => $tenant->id,
        'user_id' => $teacher->id,
        'class_id' => $class->id,
        'course_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $student = Student::create([
        'tenant_id' => $tenant->id,
        'class_id' => $class->id,
        'name' => 'Two Session Student',
        'roll_number' => 'TS-01',
        'status' => 'active',
    ]);
    $date = now()->toDateString();

    foreach ([['morning', 'present'], ['evening', 'late']] as [$session, $status]) {
        $this->actingAs($teacher)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->post(route('teacher.attendance.store'), [
                'class_id' => $class->id,
                'date' => $date,
                'session' => $session,
                'entries' => [['student_id' => $student->id, 'status' => $status]],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('attendances', [
            'tenant_id' => $tenant->id,
            'student_id' => $student->id,
            'class_id' => $class->id,
            'date' => $date,
            'session' => $session,
            'status' => $status,
            'marked_by' => $teacher->id,
        ]);
    }

    expect(DB::table('attendances')->where('tenant_id', $tenant->id)->where('student_id', $student->id)->whereDate('date', $date)->count())->toBe(2);

    foreach ([['morning', 'present'], ['evening', 'late']] as [$session, $status]) {
        app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
        $this->actingAs($admin)
            ->withSession(['current_tenant_id' => $tenant->id])
            ->get(route('admin.attendance.index', ['date' => $date, 'session' => $session, 'class_id' => $class->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('students.0.name', 'Two Session Student')
                ->where('students.0.status', $status));
    }
});

test('teacher dashboard survives a reload and shows attendance as soon as it is saved', function () {
    // The database store serialises what it keeps; the default test store does not.
    config(['cache.default' => 'database']);
    $teacher = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Reload Madrasa']);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $class = MadrasaClass::create(['name' => 'Reload Class', 'type' => 'general', 'session' => '2026', 'is_active' => true]);
    DB::table('teacher_class')->insert(['tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $class->id]);
    $student = Student::create(['class_id' => $class->id, 'name' => 'Reload Student', 'status' => 'active']);
    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id]);

    $this->get(route('staff.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('attendanceWeek.classes.0.name', 'Reload Class')
        ->where('attendanceWeek.classes.0.today.0.key', 'morning')
        ->where('attendanceWeek.classes.0.today.0.marked', 0));

    $this->post(route('teacher.attendance.store'), [
        'class_id' => $class->id,
        'date' => now($tenant->timezone ?: 'Asia/Karachi')->toDateString(),
        'session' => 'morning',
        'entries' => [['student_id' => $student->id, 'status' => 'present']],
    ])->assertRedirect();

    $this->get(route('staff.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('attendanceWeek.classes.0.name', 'Reload Class')
        ->where('attendanceWeek.classes.0.today.0.marked', 1)
        ->where('kpis.attendanceToday', 100));
    $this->get(route('teacher.attendance.index', ['class_id' => $class->id, 'session' => 'morning']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('students.0.name', 'Reload Student')->where('students.0.status', 'present'));
});

test('archived students are left off the teacher roster so attendance can be saved', function () {
    $teacher = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Archived Roster Madrasa']);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $class = MadrasaClass::create(['name' => 'Roster Class', 'type' => 'general', 'session' => '2026', 'is_active' => true]);
    DB::table('teacher_class')->insert(['tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $class->id]);
    $present = Student::create(['class_id' => $class->id, 'name' => 'Present Student', 'status' => 'active']);
    $archived = Student::create(['class_id' => $class->id, 'name' => 'Archived Student', 'status' => 'active']);
    foreach ([$present, $archived] as $student) {
        StudentHifzEnrollment::create(['student_id' => $student->id, 'hifz_program' => true]);
    }
    $archived->delete();

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('staff.dashboard'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('kpis.totalStudents', 1)
            ->where('attendanceWeek.classes.0.studentCount', 1)
            ->has('hifzPending', 1)
            ->where('hifzPending.0.name', 'Present Student'));
    $this->get(route('teacher.attendance.index', ['class_id' => $class->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('students', 1)->where('students.0.name', 'Present Student'));
});

test('a refused Hifz entry tells the teacher why', function () {
    $teacher = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Teacher Hifz Refusal Tenant']);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $class = MadrasaClass::create(['name' => 'Hifz Refusal Class', 'type' => 'hifz', 'session' => '2026']);
    DB::table('teacher_class')->insert([
        'tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $class->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $student = Student::create(['class_id' => $class->id, 'name' => 'Refused Hifz Student', 'status' => 'active']);
    StudentHifzEnrollment::create(['student_id' => $student->id, 'hifz_program' => true]);
    $save = fn (array $entry) => $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('teacher.hifz.store'), [
            'student_id' => $student->id, 'date' => '2026-12-10', 'type' => 'sabaq', ...$entry,
        ]);

    $save(['status' => 'not_done'])
        ->assertSessionHasErrors(['not_done_reason' => 'Write why the lesson was not done.']);
    $save(['page_from' => 5, 'page_to' => 2])
        ->assertSessionHasErrors(['page_to' => 'The last page cannot be before the first page.']);
    $save(['line_from' => 1, 'line_to' => 16])
        ->assertRedirect()
        ->assertSessionHasErrors(['line_to' => 'A page in this madrasa has only 15 lines.'])
        ->assertSessionDoesntHaveErrors('line_from');

    expect(HifzLog::count())->toBe(0);
});

test('the teacher dashboard lists exams of assigned classes only, coming ones before those waiting for results', function () {
    $this->travelTo(now()->setDate(2026, 12, 23)->setTime(8, 0));
    $tenant = Tenant::create(['name' => 'Exam Dashboard Madrasa']);
    $teacher = member($tenant, Tenant::ROLE_STAFF);
    $mine = owned($tenant, MadrasaClass::class, ['name' => 'Mine', 'type' => 'general', 'session' => '2026', 'is_active' => true]);
    $notMine = owned($tenant, MadrasaClass::class, ['name' => 'Not mine', 'type' => 'general', 'session' => '2026', 'is_active' => true]);
    DB::table('teacher_class')->insert(['tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $mine->id]);
    $exam = fn (string $title, ?string $date, array $changes = []) => owned($tenant, Exam::class, ['class_id' => $mine->id, 'title' => $title, 'type' => 'test', 'exam_date' => $date, 'is_published' => false, ...$changes]);
    $exam('No date yet', null);
    $exam('Held', '2026-12-20');
    $exam('Later', '2027-01-10');
    $next = $exam('Today', '2026-12-23');
    $exam('Published', '2026-12-19', ['is_published' => true]);
    $exam('Cancelled', '2026-12-28', ['cancelled_at' => now()]);
    $exam('Another class', '2026-12-24', ['class_id' => $notMine->id]);

    $elsewhere = Tenant::create(['name' => 'Foreign Exam Madrasa']);
    $foreign = owned($elsewhere, MadrasaClass::class, ['name' => 'Foreign', 'type' => 'general', 'session' => '2026', 'is_active' => true]);
    owned($elsewhere, Exam::class, ['class_id' => $foreign->id, 'title' => 'Foreign', 'type' => 'test', 'exam_date' => '2026-12-24', 'is_published' => false]);

    openAs($teacher, $tenant)->get(route('staff.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('exams', fn ($exams) => collect($exams)->pluck('title')->all() === ['Today', 'Later', 'No date yet', 'Held']
            && collect($exams)->pluck('held')->all() === [false, false, false, true]));
    // What the dashboard links to must open.
    $this->get("/teacher/exams/{$next->id}")->assertOk();
});

test('a teacher with a branch still sees an assigned class that has no students yet', function () {
    $tenant = Tenant::create(['name' => 'Empty Class Madrasa']);
    [$own, $other] = [
        owned($tenant, Branch::class, ['name' => 'Own', 'is_active' => true]),
        owned($tenant, Branch::class, ['name' => 'Other', 'is_active' => true]),
    ];
    $teacher = member($tenant, Tenant::ROLE_STAFF, $own);
    foreach ([[$own, 'Empty class'], [$other, 'Class of the other branch']] as [$branch, $name]) {
        $class = owned($tenant, MadrasaClass::class, ['name' => $name, 'type' => 'general', 'session' => '2026', 'is_active' => true, 'branch_id' => $branch->id]);
        DB::table('teacher_class')->insert(['tenant_id' => $tenant->id, 'user_id' => $teacher->id, 'class_id' => $class->id]);
    }

    openAs($teacher, $tenant)->get(route('staff.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('attendanceWeek.classes', 1)
        ->where('attendanceWeek.classes.0.name', 'Empty class')
        ->where('attendanceWeek.classes.0.studentCount', 0));
});
