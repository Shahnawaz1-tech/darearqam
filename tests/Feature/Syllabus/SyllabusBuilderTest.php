<?php

use App\Models\Subject;
use App\Models\Syllabus;
use App\Models\SyllabusAssignment;
use App\Models\SyllabusAudit;
use App\Models\SyllabusItem;
use App\Models\SyllabusVersion;
use App\Models\TeachingEntry;
use App\Services\Syllabus\Outline;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->travelTo('2026-10-14 09:00:00');
    $this->a = academy();
    $this->class = classIn($this->a, 'Awwal');
    $this->fiqh = subjectIn($this->class, 'Fiqh');
});

/** @return array<string, mixed> */
function syllabusForm(array $a, array $change = []): array
{
    return [
        'title' => 'Noor ul Idah', 'description' => 'First part', 'program' => 'dars', 'academic_session_id' => $a['now']->id, 'department_id' => $a['department']->id,
        'branch_id' => null, 'starts_on' => '2026-09-01', 'target_on' => '2027-02-28', 'revision_counts' => false, 'is_template' => false, 'start_with' => 'empty', ...$change,
    ];
}

function outlineOf(Syllabus $syllabus): array
{
    return array_map(fn ($node): string => $node->number.' '.$node->item->title, (new Outline($syllabus->versions()->first()->items()->get()))->nodes);
}

test('the office creates a syllabus as a draft with its dates', function () {
    openAs($this->a['owner'], $this->a['tenant'])->post('/admin/miqdar/syllabi', syllabusForm($this->a))->assertSessionHasNoErrors()->assertRedirect();

    $syllabus = Syllabus::query()->sole();
    $version = $syllabus->versions()->sole();
    expect($syllabus->title)->toBe('Noor ul Idah')->and($syllabus->status)->toBe('draft')->and($syllabus->program)->toBe('dars')
        ->and($syllabus->department_id)->toBe($this->a['department']->id)
        ->and($version->number)->toBe(1)->and($version->status)->toBe('draft')
        ->and($version->starts_on->toDateString())->toBe('2026-09-01')->and($version->target_on->toDateString())->toBe('2027-02-28');
});

test('dates outside the session and a target before the start are refused', function () {
    $as = openAs($this->a['owner'], $this->a['tenant']);

    $as->post('/admin/miqdar/syllabi', syllabusForm($this->a, ['target_on' => '2029-01-01']))->assertSessionHasErrors('target_on');
    $as->post('/admin/miqdar/syllabi', syllabusForm($this->a, ['target_on' => '2026-08-01']))->assertSessionHasErrors('target_on');
    $as->post('/admin/miqdar/syllabi', syllabusForm($this->a, ['program' => 'nonsense']))->assertSessionHasErrors('program');
    expect(Syllabus::query()->count())->toBe(0);
});

test('units, topics and subtopics are added, ordered, taken out of use and deleted', function () {
    $as = openAs($this->a['owner'], $this->a['tenant']);
    $as->post('/admin/miqdar/syllabi', syllabusForm($this->a));
    $version = SyllabusVersion::query()->sole();
    $add = fn (string $title, ?int $parent = null, array $change = []) => $as->post("/admin/miqdar/versions/{$version->id}/items", ['title' => $title, 'parent_id' => $parent, 'measure' => 'lesson', 'quantity' => 1, ...$change]);

    $add('Taharah')->assertSessionHasNoErrors();
    $unit = SyllabusItem::query()->sole();
    $add('Wudu', $unit->id, ['objectives' => 'Fard and sunnah', 'periods' => 3]);
    $add('Ghusl', $unit->id, ['measure' => 'page', 'quantity' => 12, 'first_unit' => 21]);
    $add('Salah');
    $as->post("/admin/miqdar/versions/{$version->id}/items/many", ['title' => 'Lesson', 'first_number' => 1, 'count' => 3, 'parent_id' => SyllabusItem::query()->where('title', 'Salah')->value('id'), 'measure' => 'page', 'quantity' => 10, 'first_unit' => 1, 'running' => true])->assertSessionHasNoErrors();

    expect(outlineOf(Syllabus::query()->sole()))->toBe(['1 Taharah', '1.1 Wudu', '1.2 Ghusl', '2 Salah', '2.1 Lesson 1', '2.2 Lesson 2', '2.3 Lesson 3'])
        ->and(SyllabusItem::query()->where('title', 'Lesson 3')->value('first_unit'))->toBe(21);

    $ghusl = SyllabusItem::query()->where('title', 'Ghusl')->sole();
    $as->post("/admin/miqdar/items/{$ghusl->id}/move", ['direction' => 'up'])->assertSessionHasNoErrors();
    expect(outlineOf(Syllabus::query()->sole())[1])->toBe('1.1 Ghusl');

    $as->post("/admin/miqdar/items/{$ghusl->id}/toggle");
    expect($ghusl->fresh()->is_active)->toBeFalse();

    // Moved under another unit, then its old unit goes with what is left in it.
    $as->patch("/admin/miqdar/items/{$ghusl->id}", ['title' => 'Ghusl', 'parent_id' => SyllabusItem::query()->where('title', 'Salah')->value('id'), 'measure' => 'page', 'quantity' => 14])->assertSessionHasNoErrors();
    $as->delete("/admin/miqdar/items/{$unit->id}")->assertSessionHasNoErrors();
    expect(outlineOf(Syllabus::query()->sole()))->toBe(['1 Salah', '1.1 Lesson 1', '1.2 Lesson 2', '1.3 Lesson 3', '1.4 Ghusl'])
        ->and($ghusl->fresh()->quantity)->toBe(14.0);
});

test('a topic cannot go under itself, too deep, or into another syllabus', function () {
    $as = openAs($this->a['owner'], $this->a['tenant']);
    $as->post('/admin/miqdar/syllabi', syllabusForm($this->a));
    $as->post('/admin/miqdar/syllabi', syllabusForm($this->a, ['title' => 'Other']));
    [$version, $other] = SyllabusVersion::query()->orderBy('id')->get()->all();
    $add = fn (SyllabusVersion $to, string $title, ?int $parent) => $as->post("/admin/miqdar/versions/{$to->id}/items", ['title' => $title, 'parent_id' => $parent, 'measure' => 'lesson', 'quantity' => 1]);
    $id = fn (string $title): int => (int) SyllabusItem::query()->where('title', $title)->value('id');

    foreach (['A' => null, 'B' => 'A', 'C' => 'B', 'D' => 'C'] as $title => $parent) {
        $add($version, $title, $parent === null ? null : $id($parent))->assertSessionHasNoErrors();
    }
    $add($version, 'E', $id('D'))->assertSessionHasErrors('parent_id');
    $add($other, 'F', $id('A'))->assertSessionHasErrors('parent_id');
    $as->patch('/admin/miqdar/items/'.$id('A'), ['title' => 'A', 'parent_id' => $id('C'), 'measure' => 'lesson', 'quantity' => 1])->assertSessionHasErrors('parent_id');
});

test('ready outlines, copies and templates give a start that can be changed', function () {
    $as = openAs($this->a['owner'], $this->a['tenant']);
    $as->post('/admin/miqdar/syllabi', syllabusForm($this->a, ['title' => 'Hifz', 'program' => 'hifz', 'start_with' => 'starter']))->assertSessionHasNoErrors();
    $hifz = Syllabus::query()->sole();
    expect($hifz->versions()->first()->items()->count())->toBe(30)->and(outlineOf($hifz)[29])->toBe('30 Para 30');

    $as->post('/admin/miqdar/syllabi', syllabusForm($this->a, ['title' => 'My template', 'is_template' => true, 'academic_session_id' => null, 'start_with' => 'copy', 'copy_from' => $hifz->id]))->assertSessionHasNoErrors();
    $template = Syllabus::query()->where('is_template', true)->sole();
    expect($template->versions()->first()->items()->count())->toBe(30)
        // A copy is another syllabus: teaching of one never counts in the other.
        ->and(DB::table('syllabus_items')->distinct()->count('lineage'))->toBe(60);
    $as->post('/admin/miqdar/versions/'.$template->versions()->value('id').'/publish')->assertSessionHasErrors('message');
});

test('only a class, section and subject that belong together can follow a syllabus', function () {
    $as = openAs($this->a['owner'], $this->a['tenant']);
    $as->post('/admin/miqdar/syllabi', syllabusForm($this->a));
    $syllabus = Syllabus::query()->sole();
    $second = classIn($this->a, 'Sani');
    $nahw = subjectIn($second, 'Nahw');
    $nextYear = classIn($this->a, 'Awwal next', ['academic_session_id' => $this->a['next']->id]);
    $assign = fn (array $data) => $as->post("/admin/miqdar/syllabi/{$syllabus->id}/classes", $data);

    $assign(['class_id' => $this->class->id, 'subject_id' => $nahw->id])->assertSessionHasErrors('subject_id');
    $assign(['class_id' => $nextYear->id, 'subject_id' => subjectIn($nextYear, 'Fiqh')->id])->assertSessionHasErrors('class_id');
    $assign(['class_id' => $this->class->id, 'subject_id' => $this->fiqh->id, 'section_id' => sectionIn($second, 'A')->id])->assertSessionHasErrors('section_id');
    $assign(['class_id' => $this->class->id, 'subject_id' => $this->fiqh->id, 'by_section' => true])->assertSessionHasErrors('by_section');
    expect(SyllabusAssignment::query()->count())->toBe(0);

    $assign(['class_id' => $this->class->id, 'subject_id' => $this->fiqh->id])->assertSessionHasNoErrors();
    // A subject shared with a second class can use the same syllabus there.
    DB::table('class_subject')->insert(['tenant_id' => $this->a['tenant']->id, 'class_id' => $second->id, 'subject_id' => $this->fiqh->id, 'created_at' => now(), 'updated_at' => now()]);
    $assign(['class_id' => $second->id, 'subject_id' => $this->fiqh->id])->assertSessionHasNoErrors();
    expect(SyllabusAssignment::query()->count())->toBe(2);

    // One open syllabus for a class and subject.
    $assign(['class_id' => $this->class->id, 'subject_id' => $this->fiqh->id])->assertSessionHasErrors('subject_id');
});

test('publishing locks the outline and gives it to the classes', function () {
    $as = openAs($this->a['owner'], $this->a['tenant']);
    $as->post('/admin/miqdar/syllabi', syllabusForm($this->a));
    $syllabus = Syllabus::query()->sole();
    $version = $syllabus->versions()->sole();
    $as->post("/admin/miqdar/syllabi/{$syllabus->id}/classes", ['class_id' => $this->class->id, 'subject_id' => $this->fiqh->id]);
    expect(SyllabusAssignment::query()->sole()->version_id)->toBeNull();

    $as->post("/admin/miqdar/versions/{$version->id}/publish")->assertSessionHasErrors('message');
    $as->post("/admin/miqdar/versions/{$version->id}/items", ['title' => 'Wudu', 'parent_id' => null, 'measure' => 'lesson', 'quantity' => 1]);
    $as->post("/admin/miqdar/versions/{$version->id}/publish")->assertSessionHasNoErrors();
    $item = SyllabusItem::query()->sole();
    expect($syllabus->fresh()->status)->toBe('published')->and(SyllabusAssignment::query()->sole()->version_id)->toBe($version->id);

    $as->post("/admin/miqdar/versions/{$version->id}/items", ['title' => 'Late', 'parent_id' => null, 'measure' => 'lesson', 'quantity' => 1])->assertSessionHasErrors('message');
    $as->delete("/admin/miqdar/items/{$item->id}")->assertSessionHasErrors('message');
    // The targets may still move. The rest of the topic stays as published.
    $as->patch("/admin/miqdar/items/{$item->id}", ['title' => 'Changed', 'quantity' => 9, 'planned_from' => '2026-10-20', 'planned_to' => '2026-10-25', 'periods' => 4])->assertSessionHasNoErrors();
    expect($item->fresh()->title)->toBe('Wudu')->and($item->fresh()->quantity)->toBe(1.0)->and($item->fresh()->planned_to->toDateString())->toBe('2026-10-25')
        ->and(SyllabusAudit::query()->where('action', 'targets_moved')->sole()->new_values)->toMatchArray(['planned_to' => '2026-10-25', 'periods' => 4]);
});

test('a revision keeps what was taught and leaves the old version as it was', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu'], ['title' => 'Ghusl'], ['title' => 'Pages', 'measure' => 'lesson', 'quantity' => 1]]);
    $as = openAs($this->a['owner'], $this->a['tenant']);
    $wudu = topicOf($assignment, 'Wudu');
    $as->post('/admin/miqdar/entries', ['assignment_id' => $assignment->id, 'item_id' => $wudu->id, 'taught_on' => '2026-10-12', 'kind' => 'lesson', 'part' => 100])->assertSessionHasNoErrors();
    expect(progressOf($assignment)->done())->toBe(33.3);

    $as->post("/admin/miqdar/syllabi/{$assignment->syllabus_id}/revise", ['note' => 'Two topics more'])->assertSessionHasNoErrors();
    $draft = SyllabusVersion::query()->where('number', 2)->sole();
    // Until it is published the class goes on with version 1.
    expect($assignment->fresh()->version_id)->not->toBe($draft->id);
    foreach (['Tayammum', 'Masah'] as $title) {
        $as->post("/admin/miqdar/versions/{$draft->id}/items", ['title' => $title, 'parent_id' => null, 'measure' => 'lesson', 'quantity' => 1])->assertSessionHasNoErrors();
    }
    $copy = $draft->items()->where('title', 'Wudu')->sole();
    $as->patch("/admin/miqdar/items/{$copy->id}", ['title' => 'Wudu, complete', 'parent_id' => null, 'measure' => 'lesson', 'quantity' => 1])->assertSessionHasNoErrors();
    // A topic that was taught cannot vanish.
    $as->delete("/admin/miqdar/items/{$copy->id}")->assertSessionHasErrors('message');
    $as->post("/admin/miqdar/versions/{$draft->id}/publish")->assertSessionHasNoErrors();

    $entry = TeachingEntry::query()->sole();
    expect($assignment->fresh()->version_id)->toBe($draft->id)
        ->and(SyllabusVersion::query()->where('number', 1)->value('status'))->toBe('superseded')
        ->and(progressOf($assignment)->done())->toBe(20.0)
        // The entry still points to the topic as it was called that day.
        ->and($entry->item_id)->toBe($wudu->id)->and($entry->item->title)->toBe('Wudu')->and($entry->item->version->number)->toBe(1);
});

test('dates are spread over teaching days only', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, array_map(fn (int $i): array => ['title' => "T{$i}"], range(1, 6)), ['starts_on' => '2026-10-10', 'target_on' => '2026-10-22']);
    $as = openAs($this->a['owner'], $this->a['tenant']);
    $as->post('/admin/miqdar/holidays', ['name' => 'Break', 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-22'])->assertSessionHasNoErrors();
    $as->post("/admin/miqdar/versions/{$assignment->version_id}/spread")->assertSessionHasNoErrors();

    // 10 to 19 October without the Friday (16th) are nine teaching days for six topics.
    $dates = SyllabusItem::query()->orderBy('position')->get();
    expect($dates->first()->planned_from->toDateString())->toBe('2026-10-10')->and($dates->last()->planned_to->toDateString())->toBe('2026-10-19')
        ->and($dates->contains(fn (SyllabusItem $item): bool => $item->planned_from->isFriday() || $item->planned_to->isFriday()))->toBeFalse();
});

test('a syllabus that was taught from is archived, not deleted', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu'], ['title' => 'Ghusl']]);
    $as = openAs($this->a['owner'], $this->a['tenant']);
    $as->post('/admin/miqdar/entries', ['assignment_id' => $assignment->id, 'item_id' => topicOf($assignment, 'Wudu')->id, 'taught_on' => '2026-10-12', 'kind' => 'lesson']);

    $as->delete("/admin/miqdar/syllabi/{$assignment->syllabus_id}")->assertSessionHasErrors('message');
    $as->post("/admin/miqdar/syllabi/{$assignment->syllabus_id}/archive")->assertSessionHasErrors('message');
    $as->post("/admin/miqdar/assignments/{$assignment->id}/end")->assertSessionHasNoErrors();
    expect($assignment->fresh()->status)->toBe('ended')->and(TeachingEntry::query()->count())->toBe(1);
    $as->post("/admin/miqdar/syllabi/{$assignment->syllabus_id}/archive")->assertSessionHasNoErrors();
    $as->post("/admin/miqdar/syllabi/{$assignment->syllabus_id}/restore")->assertSessionHasNoErrors();
    $as->post("/admin/miqdar/assignments/{$assignment->id}/reopen")->assertSessionHasNoErrors();
    expect(progressOf($assignment)->done())->toBe(50.0);
});

test('classes, sections, subjects and sessions with a syllabus cannot be deleted', function () {
    $section = sectionIn($this->class, 'A');
    syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu']], ['section_id' => $section->id]);
    $as = openAs($this->a['owner'], $this->a['tenant'])->withHeader('X-Inertia', 'true');

    $as->delete("/admin/subjects/{$this->fiqh->id}")->assertSessionHasErrors('message');
    $as->delete("/admin/sections/{$section->id}")->assertSessionHasErrors('message');
    expect(Subject::query()->whereKey($this->fiqh->id)->exists())->toBeTrue()->and($section->fresh())->not->toBeNull();
});
