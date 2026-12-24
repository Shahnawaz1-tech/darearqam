<?php

use App\Models\LessonPlan;
use App\Models\Syllabus;
use App\Models\SyllabusItem;
use App\Models\TeachingEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\TeacherAssignments;
use App\Services\Syllabus\SyllabusSettings;
use App\Tenancy\TenantContext;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-10-14 09:00:00');
    $this->a = academy();
    $this->north = classIn($this->a, 'North class', ['branch_id' => $this->a['north']->id]);
    $this->south = classIn($this->a, 'South class', ['branch_id' => $this->a['south']->id]);
    $this->northFiqh = syllabusIn($this->a, $this->north, subjectIn($this->north, 'Fiqh', $this->a['teacher']), [['title' => 'Wudu'], ['title' => 'Ghusl']]);
    $this->southNahw = syllabusIn($this->a, $this->south, subjectIn($this->south, 'Nahw', $this->a['southTeacher']), [['title' => 'Kalima'], ['title' => 'Kalam']]);
    $this->as = fn (User $user) => openAs($user, $this->a['tenant']);
});

/** @return list<string> The classes a progress page lists. */
function classesSeen($response): array
{
    $names = [];
    $response->assertOk()->assertInertia(function (Assert $page) use (&$names): void {
        $names = array_column($page->toArray()['props']['classes'], 'class');
    });
    sort($names);

    return $names;
}

test('teachers see and record only their own classes and subjects', function () {
    expect(classesSeen(($this->as)($this->a['teacher'])->get('/teacher/miqdar/classes')))->toBe(['North class'])
        ->and(classesSeen(($this->as)($this->a['southTeacher'])->get('/teacher/miqdar/classes')))->toBe(['South class']);

    $as = ($this->as)($this->a['teacher']);
    $entry = fn ($assignment, string $topic): array => ['assignment_id' => $assignment->id, 'item_id' => topicOf($assignment, $topic)->id, 'taught_on' => '2026-10-14', 'kind' => 'lesson'];
    $as->post('/teacher/miqdar/entries', $entry($this->southNahw, 'Kalima'))->assertNotFound();
    // A topic of another syllabus is refused, even with the own class.
    $as->post('/teacher/miqdar/entries', [...$entry($this->northFiqh, 'Wudu'), 'item_id' => topicOf($this->southNahw, 'Kalima')->id])->assertSessionHasErrors('item_id');
    $as->get("/teacher/miqdar/progress/{$this->southNahw->id}")->assertNotFound();
    $as->post('/teacher/miqdar/plans', ['assignment_id' => $this->southNahw->id, 'item_id' => topicOf($this->southNahw, 'Kalima')->id, 'planned_on' => '2026-10-15'])->assertNotFound();
    expect(TeachingEntry::query()->count())->toBe(0)->and(LessonPlan::query()->count())->toBe(0);
});

test('a teacher cannot say that someone else taught the lesson', function () {
    ($this->as)($this->a['teacher'])->post('/teacher/miqdar/entries', [
        'assignment_id' => $this->northFiqh->id, 'item_id' => topicOf($this->northFiqh, 'Wudu')->id, 'taught_on' => '2026-10-14', 'kind' => 'lesson',
        'teacher_id' => $this->a['southTeacher']->id, 'tenant_id' => 999, 'branch_id' => 999, 'class_id' => $this->south->id,
    ])->assertSessionHasNoErrors();

    $entry = TeachingEntry::query()->sole();
    expect($entry->teacher_id)->toBe($this->a['teacher']->id)->and($entry->tenant_id)->toBe($this->a['tenant']->id)->and($entry->assignment->class_id)->toBe($this->north->id);
});

test('a class teacher reads all subjects of the class but records only what they teach', function () {
    $lead = member($this->a['tenant'], Tenant::ROLE_STAFF, $this->a['north']);
    openAs($this->a['owner'], $this->a['tenant']);
    $this->north->update(['class_teacher_id' => $lead->id]);
    app(TeacherAssignments::class)->sync($this->north->fresh(), null);
    $as = ($this->as)($lead);

    expect(classesSeen($as->get('/teacher/miqdar/classes')))->toBe(['North class']);
    $as->get("/teacher/miqdar/progress/{$this->northFiqh->id}")->assertInertia(fn (Assert $page) => $page->component('miqdar/progress')->where('canRecord', false));
    $as->post('/teacher/miqdar/entries', ['assignment_id' => $this->northFiqh->id, 'item_id' => topicOf($this->northFiqh, 'Wudu')->id, 'taught_on' => '2026-10-14', 'kind' => 'lesson'])->assertForbidden();
});

test('a teacher changes only entries of their own', function () {
    ($this->as)($this->a['owner'])->post('/admin/miqdar/entries', ['assignment_id' => $this->southNahw->id, 'item_id' => topicOf($this->southNahw, 'Kalima')->id, 'taught_on' => '2026-10-14', 'kind' => 'lesson'])->assertSessionHasNoErrors();
    $entry = TeachingEntry::query()->sole();

    ($this->as)($this->a['teacher'])->post("/teacher/miqdar/entries/{$entry->id}/cancel", ['reason' => 'Not mine'])->assertNotFound();
    ($this->as)($this->a['teacher'])->patch("/teacher/miqdar/entries/{$entry->id}", ['taught_on' => '2026-10-13', 'kind' => 'lesson', 'part' => 10, 'reason' => 'Not mine'])->assertNotFound();
    expect($entry->fresh()->voided_at)->toBeNull();
});

test('a branch admin stays in the own branch', function () {
    $as = ($this->as)($this->a['northAdmin']);

    expect(classesSeen($as->get('/admin/miqdar/classes')))->toBe(['North class'])
        // The branch in the address does not open another one.
        ->and(classesSeen($as->get('/admin/miqdar/classes?branch='.$this->a['south']->id)))->toBe([]);
    $as->get("/admin/miqdar/progress/{$this->southNahw->id}")->assertNotFound();
    $as->post('/admin/miqdar/entries', ['assignment_id' => $this->southNahw->id, 'item_id' => topicOf($this->southNahw, 'Kalima')->id, 'taught_on' => '2026-10-14', 'kind' => 'lesson'])->assertNotFound();
    foreach (['completion', 'daily', 'remaining'] as $report) {
        expect($as->get("/admin/miqdar/reports/export?report={$report}")->assertOk()->streamedContent())->not->toContain('South class');
    }
});

test('a branch admin changes only syllabi of the own branch', function () {
    // The syllabi of the owner are shared by all branches: readable, not changeable.
    $as = ($this->as)($this->a['northAdmin']);
    $as->get("/admin/miqdar/syllabi/{$this->northFiqh->syllabus_id}")->assertOk();
    $as->post("/admin/miqdar/syllabi/{$this->northFiqh->syllabus_id}/revise")->assertForbidden();
    $as->patch('/admin/miqdar/items/'.topicOf($this->northFiqh, 'Wudu')->id, ['title' => 'X'])->assertForbidden();
    $as->post("/admin/miqdar/syllabi/{$this->southNahw->syllabus_id}/archive")->assertForbidden();

    $form = ['title' => 'Own', 'program' => 'general', 'academic_session_id' => $this->a['now']->id, 'branch_id' => $this->a['south']->id, 'start_with' => 'empty'];
    $as->post('/admin/miqdar/syllabi', $form);
    $own = Syllabus::query()->where('title', 'Own')->first();
    expect($own?->branch_id)->toBe($this->a['north']->id);
    $as->post("/admin/miqdar/syllabi/{$own->id}/classes", ['class_id' => $this->south->id, 'subject_id' => $this->southNahw->subject_id])->assertSessionHasErrors('class_id');
    // The other branch does not see it.
    $southAdmin = member($this->a['tenant'], Tenant::ROLE_BRANCH_ADMIN, $this->a['south']);
    ($this->as)($southAdmin)->get("/admin/miqdar/syllabi/{$own->id}")->assertForbidden();
});

test('a branch admin without a branch sees nothing', function () {
    $lost = member($this->a['tenant'], Tenant::ROLE_BRANCH_ADMIN);
    expect(classesSeen(($this->as)($lost)->get('/admin/miqdar/classes')))->toBe([]);
});

test('another madrasa reaches nothing, whatever the address says', function () {
    $other = academy('Other');
    $as = openAs($other['owner'], $other['tenant']);
    $wudu = SyllabusItem::withoutGlobalScopes()->where('title', 'Wudu')->sole();
    $syllabusId = $this->northFiqh->syllabus_id;

    expect(classesSeen($as->get('/admin/miqdar/classes?session='.$this->a['now']->id)))->toBe([]);
    foreach (["syllabi/{$syllabusId}", "syllabi/{$syllabusId}/edit", "progress/{$this->northFiqh->id}"] as $page) {
        $as->get("/admin/miqdar/{$page}")->assertNotFound();
    }
    $as->delete("/admin/miqdar/syllabi/{$syllabusId}")->assertNotFound();
    $as->post("/admin/miqdar/versions/{$this->northFiqh->version_id}/publish")->assertNotFound();
    $as->post("/admin/miqdar/versions/{$this->northFiqh->version_id}/items", ['title' => 'X', 'measure' => 'lesson', 'quantity' => 1])->assertNotFound();
    $as->patch("/admin/miqdar/items/{$wudu->id}", ['title' => 'X'])->assertNotFound();
    $as->post("/admin/miqdar/assignments/{$this->northFiqh->id}/end")->assertNotFound();
    $as->post('/admin/miqdar/entries', ['assignment_id' => $this->northFiqh->id, 'item_id' => $wudu->id, 'taught_on' => '2026-10-14', 'kind' => 'lesson'])->assertNotFound();
    // Its records cannot be used as a start either.
    $as->post('/admin/miqdar/syllabi', ['title' => 'Copy', 'program' => 'general', 'academic_session_id' => $other['now']->id, 'start_with' => 'copy', 'copy_from' => $syllabusId])->assertSessionHasErrors('copy_from');
    expect($wudu->fresh()->title)->toBe('Wudu');
});

test('students, parents and accountants have no way in', function () {
    foreach ([Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT] as $role) {
        $as = ($this->as)(member($this->a['tenant'], $role, $this->a['north']));
        foreach (['/admin/miqdar/dashboard', '/teacher/miqdar/teach', '/operator/miqdar/dashboard'] as $page) {
            expect($as->get($page)->status())->not->toBe(200);
        }
    }
    $as = ($this->as)($this->a['teacher']);
    foreach (['/admin/miqdar/dashboard', '/admin/miqdar/syllabi', '/admin/miqdar/settings'] as $page) {
        expect($as->get($page)->status())->not->toBe(200);
    }
    expect($as->post('/admin/miqdar/syllabi', ['title' => 'X'])->status())->not->toBe(200)->and(Syllabus::query()->count())->toBe(2);
});

test('operators read only when the madrasa allows it, and never write', function () {
    $operator = member($this->a['tenant'], Tenant::ROLE_COMPUTER_OPERATOR, $this->a['north']);
    ($this->as)($operator)->get('/operator/miqdar/dashboard')->assertForbidden();

    ($this->as)($this->a['owner']);
    app(SyllabusSettings::class)->save(app(TenantContext::class)->current(), [...app(SyllabusSettings::class)->all(), 'operators_view' => true]);
    $as = ($this->as)($operator);
    expect(classesSeen($as->get('/operator/miqdar/classes')))->toBe(['North class']);
    $as->get('/operator/miqdar/history')->assertOk();
    $as->post('/operator/miqdar/entries', [])->assertNotFound();
    $as->post('/teacher/miqdar/entries', ['assignment_id' => $this->northFiqh->id, 'item_id' => topicOf($this->northFiqh, 'Wudu')->id, 'taught_on' => '2026-10-14', 'kind' => 'lesson']);
    expect(TeachingEntry::query()->count())->toBe(0);
});
