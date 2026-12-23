<?php

use App\Models\HifzLog;
use App\Models\Homework;
use App\Models\HomeworkSubmission;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentHifzEnrollment;
use App\Models\Tenant;
use App\Models\Thread;
use App\Models\ThreadMessage;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

it('renders each student section at its own URL', function (string $route, string $section) {
    $user = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Student Sections Madrasa']);
    $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_STUDENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $class = MadrasaClass::create([
        'name' => 'Student Sections Class',
        'type' => 'nazra',
        'session' => '2026',
        'is_active' => true,
    ]);
    Student::create([
        'class_id' => $class->id,
        'user_id' => $user->id,
        'name' => 'Section Student',
        'roll_number' => 'S-001',
        'status' => 'active',
    ]);

    $this->actingAs($user)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/section')
            ->where('section', $section)
            ->where('student.name', 'Section Student')
        );
})->with([
    'courses' => ['student.courses', 'courses'],
    'timetable' => ['student.timetable', 'timetable'],
    'attendance' => ['student.attendance', 'attendance'],
    'homework' => ['student.homework', 'homework'],
    'results' => ['student.results', 'results'],
    'fees' => ['student.fees', 'fees'],
    'notices' => ['student.notices', 'notices'],
]);

it('keeps the complete student learning overview on the dashboard', function () {
    $user = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Student Dashboard Madrasa']);
    $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_STUDENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $class = MadrasaClass::create([
        'name' => 'Student Dashboard Class',
        'type' => 'nazra',
        'session' => '2026',
        'is_active' => true,
    ]);
    Student::create([
        'class_id' => $class->id,
        'user_id' => $user->id,
        'name' => 'Dashboard Student',
        'status' => 'active',
    ]);

    $this->actingAs($user)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/dashboard')
            // Hidden until staff can enter real data for them.
            ->missing('courses')
            ->missing('points')
            ->missing('resources')
            ->has('timetable')
            ->has('attendance')
            ->has('homework')
            ->has('resultsHistory')
            ->has('fees')
            ->has('notices')
        );
});

it('redirects guests away from a student section', function () {
    $this->get(route('student.courses'))
        ->assertRedirect(route('login'));
});

it('denies non-students access to a student section', function () {
    $user = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Staff Student Sections Madrasa']);
    $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($user)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.courses'))
        ->assertForbidden();
});

it('stores homework submissions privately and allows only the owning student to download them', function () {
    Storage::fake('private');
    Storage::fake('public');

    $studentUser = User::factory()->create();
    $otherUser = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Private Submission Tenant']);
    $tenant->users()->attach($studentUser->id, ['role' => Tenant::ROLE_STUDENT]);
    $tenant->users()->attach($otherUser->id, ['role' => Tenant::ROLE_STUDENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $class = MadrasaClass::create([
        'name' => 'Private Submission Class',
        'type' => 'general',
        'session' => '2026',
        'is_active' => true,
    ]);
    $student = Student::create([
        'class_id' => $class->id,
        'user_id' => $studentUser->id,
        'name' => 'Private Submission Student',
        'gender' => 'male',
        'status' => 'active',
    ]);
    Student::create([
        'class_id' => $class->id,
        'user_id' => $otherUser->id,
        'name' => 'Other Submission Student',
        'gender' => 'female',
        'status' => 'active',
    ]);
    $homework = Homework::create([
        'class_id' => $class->id,
        'title' => 'Private assignment',
        'description' => 'Upload the completed work.',
    ]);
    $attachmentPath = "tenants/{$tenant->id}/homework/assignment.pdf";
    Storage::disk('private')->put($attachmentPath, 'assignment');
    $homework->update(['attachment_path' => $attachmentPath]);

    $this->actingAs($studentUser)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('student.homework.submit', $homework), [
            'file' => UploadedFile::fake()->create('answer.pdf', 50, 'application/pdf'),
        ])
        ->assertSessionHasNoErrors();

    $submission = HomeworkSubmission::query()->where('student_id', $student->id)->firstOrFail();
    expect($submission->original_filename)->toBe('answer.pdf');
    Storage::disk('private')->assertExists($submission->file_path);
    Storage::disk('public')->assertMissing($submission->file_path);

    $this->actingAs($otherUser)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.homework-submissions.download', $submission))
        ->assertNotFound();

    $this->actingAs($studentUser)
        ->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.homework-submissions.download', $submission))
        ->assertOk();

    $this->actingAs($studentUser)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.homework.attachment', $homework))
        ->assertOk();

    $originalSubmissionPath = $submission->file_path;
    $this->post(route('student.homework.submit', $homework), [
        'file' => UploadedFile::fake()->create('payload.php', 20, 'application/x-php'),
    ])->assertSessionHasErrors('file');
    $this->post(route('student.homework.submit', $homework), [
        'file' => UploadedFile::fake()->create('oversized.pdf', 5121, 'application/pdf'),
    ])->assertSessionHasErrors('file');
    expect($submission->fresh()->file_path)->toBe($originalSubmissionPath);
    Storage::disk('private')->assertExists($originalSubmissionPath);

    Storage::disk('private')->put('.env', 'PRIVATE_CONFIG_SECRET');
    $homework->update(['attachment_path' => '../../.env']);
    $this->get(route('student.homework.attachment', $homework))->assertNotFound();
    $homework->update(['attachment_path' => $attachmentPath]);

    $teacher = User::factory()->create();
    $unassignedTeacher = User::factory()->create();
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    $tenant->users()->attach($unassignedTeacher->id, ['role' => Tenant::ROLE_STAFF]);
    DB::table('teacher_class')->insert([
        'tenant_id' => $tenant->id,
        'user_id' => $teacher->id,
        'class_id' => $class->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('teacher.homework-submissions.download', $submission))
        ->assertOk();

    $this->actingAs($unassignedTeacher)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('teacher.homework-submissions.download', $submission))
        ->assertForbidden();
});

it('limits student discussion replies to the current tenant and class', function () {
    $studentUser = User::factory()->create();
    $parentUser = User::factory()->create(['is_parent_account' => true]);
    $tenant = Tenant::create(['name' => 'Thread Authorization Tenant']);
    $tenant->users()->attach($studentUser->id, ['role' => Tenant::ROLE_STUDENT]);
    $tenant->users()->attach($parentUser->id, ['role' => Tenant::ROLE_PARENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $class = MadrasaClass::create(['name' => 'Current Thread Class', 'type' => 'general', 'session' => '2026']);
    $otherClass = MadrasaClass::create(['name' => 'Other Thread Class', 'type' => 'general', 'session' => '2026']);
    $student = Student::create([
        'class_id' => $class->id, 'user_id' => $studentUser->id,
        'name' => 'Thread Student', 'gender' => 'male', 'status' => 'active',
    ]);
    $ownClassThread = Thread::create([
        'class_id' => $class->id, 'title' => 'Class discussion', 'author_id' => $studentUser->id,
    ]);
    $otherClassThread = Thread::create([
        'class_id' => $otherClass->id, 'title' => 'Other class discussion', 'author_id' => $studentUser->id,
    ]);

    $this->actingAs($studentUser)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('student.thread.reply', $ownClassThread), ['body' => 'A class-visible reply'])
        ->assertRedirect();
    $this->post(route('student.thread.reply', $otherClassThread), ['body' => 'Unauthorized reply'])
        ->assertNotFound();
    $this->actingAs($parentUser)->post(route('student.thread.reply', $ownClassThread), ['body' => 'Parent route attempt'])
        ->assertForbidden();
    $this->actingAs($studentUser);

    $otherTenant = Tenant::create(['name' => 'Foreign Thread Tenant']);
    app(TenantContext::class)->initialize(new Collection([$otherTenant]), $otherTenant);
    $foreignClass = MadrasaClass::create(['name' => 'Foreign Thread Class', 'type' => 'general', 'session' => '2026']);
    $foreignThread = Thread::create([
        'class_id' => $foreignClass->id, 'title' => 'Foreign tenant thread', 'author_id' => $studentUser->id,
    ]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);

    $this->post(route('student.thread.reply', $foreignThread), ['body' => 'Cross-tenant reply'])
        ->assertNotFound();

    expect(ThreadMessage::where('thread_id', $ownClassThread->id)->count())->toBe(1)
        ->and(ThreadMessage::where('thread_id', $otherClassThread->id)->count())->toBe(0)
        ->and(ThreadMessage::where('thread_id', $foreignThread->id)->count())->toBe(0)
        ->and($student->fresh()->id)->toBe($student->id);
});

it('student dashboard Hifz history contains only the authenticated students records', function () {
    $studentUser = User::factory()->create();
    $otherUser = User::factory()->create();
    $tenant = Tenant::create(['name' => 'Student Hifz Privacy Tenant']);
    $tenant->users()->attach($studentUser->id, ['role' => Tenant::ROLE_STUDENT]);
    $tenant->users()->attach($otherUser->id, ['role' => Tenant::ROLE_STUDENT]);
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
    $class = MadrasaClass::create(['name' => 'Student Hifz Class', 'type' => 'hifz', 'session' => '2026']);
    $student = Student::create(['class_id' => $class->id, 'user_id' => $studentUser->id, 'name' => 'Dashboard Hifz Student', 'gender' => 'male', 'status' => 'active']);
    $otherStudent = Student::create(['class_id' => $class->id, 'user_id' => $otherUser->id, 'name' => 'Other Hifz Student', 'gender' => 'female', 'status' => 'active']);
    StudentHifzEnrollment::create(['student_id' => $student->id, 'hifz_program' => true]);
    StudentHifzEnrollment::create(['student_id' => $otherStudent->id, 'hifz_program' => true]);
    HifzLog::create(['student_id' => $student->id, 'date' => today(), 'type' => 'sabaq', 'from_ref' => 'p1', 'to_ref' => 'p2', 'status' => 'completed', 'remarks' => 'OWN_HIFZ_RECORD']);
    HifzLog::create(['student_id' => $otherStudent->id, 'date' => today(), 'type' => 'sabaq', 'from_ref' => 'p3', 'to_ref' => 'p4', 'status' => 'completed', 'remarks' => 'OTHER_HIFZ_SECRET']);

    $this->actingAs($studentUser)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('hifz.recent.0.remarks', 'OWN_HIFZ_RECORD')
            ->missing('hifz.recent.1'));
});
