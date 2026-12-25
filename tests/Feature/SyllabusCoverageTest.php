<?php

use App\Models\AcademicSession;
use App\Models\MadrasaClass;
use App\Models\Subject;
use App\Models\SyllabusCoverage;
use App\Models\SyllabusTarget;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function syllabusContext(Tenant $tenant): void
{
    app(TenantContext::class)->initialize(new Collection([$tenant]), $tenant);
}

function syllabusFixture(User $admin, User $teacher, ?User $operator = null): array
{
    $tenant = Tenant::create(['name' => 'مدرسہ نور القرآن']);
    $tenant->users()->attach($admin->id, ['role' => Tenant::ROLE_OWNER]);
    $tenant->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);
    if ($operator !== null) {
        $tenant->users()->attach($operator->id, ['role' => Tenant::ROLE_COMPUTER_OPERATOR]);
    }
    syllabusContext($tenant);

    $year = AcademicSession::create(['name' => '۱۴۴۸-۱۴۴۹ / 2026-2027', 'code' => '1448-1449', 'is_active' => true, 'is_current' => true]);
    $class = MadrasaClass::create(['name' => 'درجہ اول', 'type' => 'hifz', 'session' => '1448-1449', 'academic_session_id' => $year->id, 'is_active' => true]);
    $subject = Subject::create([
        'class_id' => $class->id,
        'name' => 'قرآن مجید',
        'code' => 'QURAN-SYL',
        'teacher_id' => $teacher->id,
        'is_active' => true,
        'total_marks' => 100,
        'passing_marks' => 40,
        'unit_type' => 'para',
        'total_units' => 30,
    ]);
    DB::table('teacher_subject')->insert([
        'tenant_id' => $tenant->id,
        'teacher_id' => $teacher->id,
        'subject_id' => $subject->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $target = SyllabusTarget::create([
        'academic_year_id' => $year->id,
        'term' => 'quarterly',
        'class_id' => $class->id,
        'subject_id' => $subject->id,
        'from_unit' => '1',
        'to_unit' => '5',
        'description' => 'پارہ ۱ تا ۵',
        'created_by' => $admin->id,
    ]);

    return [$tenant, $year, $class, $subject, $target];
}

test('admin can define a syllabus target and cannot assign a subject to another class', function () {
    $admin = User::factory()->create();
    $teacher = User::factory()->create();
    [$tenant, $year, $class, $subject] = syllabusFixture($admin, $teacher);
    $otherClass = MadrasaClass::create(['name' => 'درجہ دوم', 'type' => 'general', 'session' => '1448-1449', 'is_active' => true]);

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.syllabus.targets.store'), [
            'academic_year_id' => $year->id,
            'term' => 'annual',
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'from_unit' => '6',
            'to_unit' => '12',
            'description' => 'پارہ ۶ تا ۱۲',
        ])->assertRedirect()->assertSessionHasNoErrors();

    expect(SyllabusTarget::where('term', 'annual')->exists())->toBeTrue();

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('admin.syllabus.targets.store'), [
            'academic_year_id' => $year->id,
            'term' => 'half_yearly',
            'class_id' => $otherClass->id,
            'subject_id' => $subject->id,
            'from_unit' => '1',
            'to_unit' => '5',
        ])->assertSessionHasErrors('subject_id');
});

test('teacher can submit only their assigned coverage and audit values are saved', function () {
    $admin = User::factory()->create();
    $teacher = User::factory()->create();
    $otherTeacher = User::factory()->create();
    [$tenant, , , , $target] = syllabusFixture($admin, $teacher);
    expect(SyllabusTarget::query()->count())->toBe(1)
        ->and($target->subject?->teacher_id)->toBe($teacher->id)
        ->and(DB::table('teacher_subject')->where('tenant_id', $tenant->id)->where('subject_id', $target->subject_id)->count())->toBe(1)
        ->and($teacher->tenants()->whereKey($tenant->id)->wherePivot('role', Tenant::ROLE_STAFF)->exists())->toBeTrue()
        ->and(app(\App\Services\SyllabusCoverageService::class)->assignedTeachers($target))->toHaveCount(1);
    $tenant->users()->attach($otherTeacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('teacher.syllabus.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('teacher/syllabus')->has('targets', 1));

    $payload = ['status' => 'partial', 'completed_from' => '1', 'completed_to' => '3', 'remarks' => 'پارہ ۴ اور ۵ باقی ہیں'];
    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('teacher.syllabus.coverage.store', $target), $payload)
        ->assertRedirect()->assertSessionHasNoErrors();

    $coverage = SyllabusCoverage::firstOrFail();
    expect($coverage->source)->toBe('teacher')
        ->and($coverage->teacher_id)->toBe($teacher->id)
        ->and($coverage->auditLogs()->count())->toBe(1)
        ->and($coverage->auditLogs()->first()->new_values['completed_to'])->toBe('3');

    $this->actingAs($otherTeacher)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('teacher.syllabus.coverage.store', $target), $payload)
        ->assertForbidden();

    $this->actingAs($teacher)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('teacher.syllabus.coverage.store', $target), array_merge($payload, ['completed_to' => '31']))
        ->assertSessionHasErrors('completed_to');
});

test('computer operator can enter coverage for an assigned teacher and locked targets block changes', function () {
    $admin = User::factory()->create();
    $teacher = User::factory()->create();
    $operator = User::factory()->create();
    [$tenant, , , , $target] = syllabusFixture($admin, $teacher, $operator);

    $this->actingAs($operator)->withSession(['current_tenant_id' => $tenant->id])
        ->get(route('operator.syllabus.index', ['teacher_id' => $teacher->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('teacher/syllabus')->where('operatorMode', true)->has('targets', 1));

    $payload = ['status' => 'partial', 'completed_from' => '1', 'completed_to' => '4', 'remarks' => 'استاد کی جانب سے درج'];
    $this->actingAs($operator)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('operator.syllabus.coverage.store', [$target, $teacher]), $payload)
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(SyllabusCoverage::firstOrFail()->source)->toBe('operator');

    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id])
        ->patch(route('admin.syllabus.targets.lock', $target))
        ->assertRedirect();

    $this->actingAs($operator)->withSession(['current_tenant_id' => $tenant->id])
        ->post(route('operator.syllabus.coverage.store', [$target, $teacher]), array_merge($payload, ['completed_to' => '5']))
        ->assertSessionHasErrors('status');
});

test('syllabus targets are isolated between tenants', function () {
    $admin = User::factory()->create();
    $teacher = User::factory()->create();
    [$tenant, , , , $target] = syllabusFixture($admin, $teacher);
    $foreignAdmin = User::factory()->create();
    $foreignTenant = Tenant::create(['name' => 'مدرسہ دیگر']);
    $foreignTenant->users()->attach($foreignAdmin->id, ['role' => Tenant::ROLE_OWNER]);

    $this->actingAs($foreignAdmin)->withSession(['current_tenant_id' => $foreignTenant->id])
        ->patch(route('admin.syllabus.targets.lock', $target->id))
        ->assertNotFound();
});

test('a target whose book has no teacher is shown, and nobody is waited for', function () {
    $admin = User::factory()->create();
    $teacher = User::factory()->create();
    [$tenant, $year, $class, , $target] = syllabusFixture($admin, $teacher);
    $book = Subject::create(['class_id' => $class->id, 'name' => 'نحو', 'code' => 'NAHW-SYL', 'is_active' => true, 'total_marks' => 100, 'passing_marks' => 40, 'unit_type' => 'chapter', 'total_units' => 10]);
    $alone = SyllabusTarget::create(['academic_year_id' => $year->id, 'term' => 'quarterly', 'class_id' => $class->id, 'subject_id' => $book->id, 'from_unit' => '1', 'to_unit' => '3', 'created_by' => $admin->id]);
    $this->actingAs($admin)->withSession(['current_tenant_id' => $tenant->id]);

    $rows = collect($this->get('/admin/syllabus')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/syllabus')
        ->has('targets.data', 2)
        ->where('summary.teachers', 1)
        ->where('summary.pending', 1))
        ->inertiaProps('targets.data'))->keyBy('id');
    expect($rows[$alone->id])->toMatchArray(['teacher_id' => null, 'teacher' => null, 'coverage' => null, 'to_unit' => '3'])
        ->and($rows[$target->id]['teacher_id'])->toBe($teacher->id);

    // Asking for a teacher or a status is asking for what a teacher did.
    $this->get('/admin/syllabus?teacher_id='.$teacher->id)->assertInertia(fn (Assert $page) => $page->has('targets.data', 1)->where('targets.data.0.id', $target->id));
    $this->get('/admin/syllabus?status=pending')->assertInertia(fn (Assert $page) => $page->has('targets.data', 1)->where('targets.data.0.id', $target->id));

    expect($this->get('/admin/syllabus/export')->assertOk()->streamedContent())->toContain('نحو', 'no teacher');
});
