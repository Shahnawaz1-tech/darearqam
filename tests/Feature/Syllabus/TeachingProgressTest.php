<?php

use App\Models\SyllabusAudit;
use App\Models\TeachingEntry;
use App\Models\Tenant;
use App\Services\Syllabus\SyllabusCatalog;
use App\Services\Syllabus\SyllabusSettings;

beforeEach(function (): void {
    $this->travelTo('2026-10-14 09:00:00');
    $this->a = academy();
    $this->class = classIn($this->a, 'Awwal');
    $this->fiqh = subjectIn($this->class, 'Fiqh', $this->a['teacher']);
    $this->teach = fn ($assignment, string $topic, array $data = []) => openAs($this->a['teacher'], $this->a['tenant'])->post('/teacher/miqdar/entries', [
        'assignment_id' => $assignment->id, 'item_id' => topicOf($assignment, $topic)->id, 'taught_on' => '2026-10-14', 'kind' => 'lesson', ...$data,
    ]);
});

test('a teacher records a lesson and the numbers follow', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu'], ['title' => 'Ghusl'], ['title' => 'Tayammum'], ['title' => 'Masah']]);
    ($this->teach)($assignment, 'Wudu', ['part' => 100, 'periods' => 2, 'minutes' => 80, 'remarks' => 'Went well'])->assertSessionHasNoErrors()->assertRedirect();

    $entry = TeachingEntry::query()->sole();
    expect($entry->teacher_id)->toBe($this->a['teacher']->id)->and($entry->counts)->toBeTrue()->and($entry->remarks)->toBe('Went well')->and($entry->periods)->toBe(2);
    $progress = progressOf($assignment);
    expect($progress->done())->toBe(25.0)->and($progress->completedTopics())->toBe(1)->and($progress->totals[0])->toMatchArray(['planned' => 4.0, 'done' => 1.0, 'remaining' => 3.0])
        ->and($progress->lastCompleted->node->item->title)->toBe('Wudu')->and($progress->current)->toBeNull()->and($progress->next->node->item->title)->toBe('Ghusl')
        ->and($progress->periods)->toBe(2)->and($progress->minutes)->toBe(80);
});

test('half a lesson counts as half and is the current topic until it is finished', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu'], ['title' => 'Ghusl']]);
    ($this->teach)($assignment, 'Wudu', ['part' => 50, 'taught_on' => '2026-10-13'])->assertSessionHasNoErrors();
    $half = progressOf($assignment);
    expect($half->done())->toBe(25.0)->and($half->current->node->item->title)->toBe('Wudu')->and($half->next->node->item->title)->toBe('Ghusl')->and($half->completedTopics())->toBe(0);

    // Less than is already recorded says nothing new.
    ($this->teach)($assignment, 'Wudu', ['part' => 40])->assertSessionHasErrors('part');
    ($this->teach)($assignment, 'Wudu', ['part' => 100])->assertSessionHasNoErrors();
    $done = progressOf($assignment);
    expect($done->done())->toBe(50.0)->and($done->current)->toBeNull()->and($done->topics[0]->completedOn->toDateString())->toBe('2026-10-14');
});

test('pages are recorded from and to, never outside the topic and never twice', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Chapter 2', 'measure' => 'page', 'quantity' => 20, 'first_unit' => 21], ['title' => 'Chapter 3', 'measure' => 'page', 'quantity' => 20, 'first_unit' => 41]]);

    ($this->teach)($assignment, 'Chapter 2', ['from' => 15, 'to' => 25])->assertSessionHasErrors('from');
    ($this->teach)($assignment, 'Chapter 2', ['from' => 21, 'to' => 41])->assertSessionHasErrors('to');
    ($this->teach)($assignment, 'Chapter 2', ['from' => 25, 'to' => 22])->assertSessionHasErrors('to');
    ($this->teach)($assignment, 'Chapter 2')->assertSessionHasErrors('from');
    ($this->teach)($assignment, 'Chapter 2', ['from' => 21, 'to' => 25, 'taught_on' => '2026-10-12'])->assertSessionHasNoErrors();
    ($this->teach)($assignment, 'Chapter 2', ['from' => 25, 'to' => 30, 'taught_on' => '2026-10-13'])->assertSessionHasErrors('from');
    ($this->teach)($assignment, 'Chapter 2', ['from' => 26, 'to' => 30, 'taught_on' => '2026-10-13'])->assertSessionHasNoErrors();

    $progress = progressOf($assignment);
    expect(TeachingEntry::query()->count())->toBe(2)->and($progress->done())->toBe(25.0)
        ->and($progress->totals[0])->toMatchArray(['measure' => 'page', 'planned' => 40.0, 'done' => 10.0, 'remaining' => 30.0])
        ->and($progress->topics[0]->remaining())->toBe(10.0)->and($progress->topics[0]->nextFrom())->toBe(10.0);
});

test('the same topic is recorded once a day, and a repeated save makes one entry', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Chapter', 'measure' => 'page', 'quantity' => 30]]);
    $key = (string) Str::uuid();

    ($this->teach)($assignment, 'Chapter', ['from' => 1, 'to' => 5, 'request_key' => $key])->assertSessionHasNoErrors();
    ($this->teach)($assignment, 'Chapter', ['from' => 1, 'to' => 5, 'request_key' => $key])->assertSessionHasNoErrors();
    ($this->teach)($assignment, 'Chapter', ['from' => 6, 'to' => 9])->assertSessionHasErrors('item_id');
    expect(TeachingEntry::query()->count())->toBe(1);
});

test('revision adds nothing unless the syllabus counts it', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu'], ['title' => 'Ghusl']]);
    ($this->teach)($assignment, 'Wudu', ['taught_on' => '2026-10-10'])->assertSessionHasNoErrors();
    foreach (['2026-10-11', '2026-10-12', '2026-10-13'] as $day) {
        ($this->teach)($assignment, 'Wudu', ['kind' => 'revision', 'taught_on' => $day])->assertSessionHasNoErrors();
    }
    ($this->teach)($assignment, 'Ghusl', ['kind' => 'revision'])->assertSessionHasNoErrors();
    expect(progressOf($assignment)->done())->toBe(50.0)->and(progressOf($assignment)->lessons)->toBe(5);

    $counted = syllabusIn($this->a, $this->class, subjectIn($this->class, 'Dohrai', $this->a['teacher']), [['title' => 'One'], ['title' => 'Two']], ['revision_counts' => true]);
    ($this->teach)($counted, 'One', ['kind' => 'revision', 'taught_on' => '2026-10-12'])->assertSessionHasNoErrors();
    ($this->teach)($counted, 'One', ['kind' => 'revision', 'taught_on' => '2026-10-13'])->assertSessionHasNoErrors();
    // Twice the same revision is still one topic of two.
    expect(progressOf($counted)->done())->toBe(50.0);
});

test('a complete syllabus is exactly 100 and nothing goes beyond', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'A', 'measure' => 'page', 'quantity' => 3], ['title' => 'B', 'measure' => 'ayat', 'quantity' => 7]]);
    ($this->teach)($assignment, 'A', ['from' => 1, 'to' => 3])->assertSessionHasNoErrors();
    // Pages and ayat cannot be added up: each topic is half of the whole.
    expect(progressOf($assignment)->done())->toBe(50.0)->and(progressOf($assignment)->totals)->toHaveCount(2);
    ($this->teach)($assignment, 'B', ['from' => 1, 'to' => 7])->assertSessionHasNoErrors();
    ($this->teach)($assignment, 'B', ['from' => 1, 'to' => 1, 'taught_on' => '2026-10-13'])->assertSessionHasErrors('from');

    $progress = progressOf($assignment);
    expect($progress->done())->toBe(100.0)->and($progress->status)->toBe('completed')->and($progress->next)->toBeNull()->and($progress->current)->toBeNull();
});

test('a teacher cannot record tomorrow, long ago or outside the session', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu']]);

    ($this->teach)($assignment, 'Wudu', ['taught_on' => '2026-10-15'])->assertSessionHasErrors('taught_on');
    ($this->teach)($assignment, 'Wudu', ['taught_on' => '2026-10-01'])->assertSessionHasErrors('taught_on');
    // The office may enter an older day, within the session.
    $office = openAs($this->a['owner'], $this->a['tenant']);
    $data = ['assignment_id' => $assignment->id, 'item_id' => topicOf($assignment, 'Wudu')->id, 'kind' => 'lesson'];
    $office->post('/admin/miqdar/entries', [...$data, 'taught_on' => '2025-10-01'])->assertSessionHasErrors('taught_on');
    $office->post('/admin/miqdar/entries', [...$data, 'taught_on' => '2026-10-01'])->assertSessionHasNoErrors();
    expect(TeachingEntry::query()->sole()->teacher_id)->toBe($this->a['teacher']->id);
});

test('a correction keeps what stood there before and cannot overlap other lessons', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Chapter', 'measure' => 'page', 'quantity' => 30]]);
    ($this->teach)($assignment, 'Chapter', ['from' => 1, 'to' => 5, 'taught_on' => '2026-10-12']);
    ($this->teach)($assignment, 'Chapter', ['from' => 6, 'to' => 10, 'taught_on' => '2026-10-13']);
    $entry = TeachingEntry::query()->orderBy('id')->first();
    $as = openAs($this->a['teacher'], $this->a['tenant']);
    $change = ['taught_on' => '2026-10-12', 'kind' => 'lesson', 'from' => 1, 'to' => 4];

    $as->patch("/teacher/miqdar/entries/{$entry->id}", $change)->assertSessionHasErrors('reason');
    $as->patch("/teacher/miqdar/entries/{$entry->id}", [...$change, 'to' => 7, 'reason' => 'Typed wrong'])->assertSessionHasErrors('from');
    $as->patch("/teacher/miqdar/entries/{$entry->id}", [...$change, 'reason' => 'Typed wrong'])->assertSessionHasNoErrors();

    $audit = SyllabusAudit::query()->where('record_type', 'entry')->sole();
    expect($entry->fresh()->to_quantity)->toBe(4.0)->and(progressOf($assignment)->totals[0]['done'])->toBe(9.0)
        ->and($audit->action)->toBe('corrected')->and($audit->reason)->toBe('Typed wrong')->and($audit->user_id)->toBe($this->a['teacher']->id)
        ->and((float) $audit->old_values['to_quantity'])->toBe(5.0)->and((float) $audit->new_values['to_quantity'])->toBe(4.0);
});

test('a cancelled entry stops counting but stays in the records', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu'], ['title' => 'Ghusl']]);
    ($this->teach)($assignment, 'Wudu');
    $entry = TeachingEntry::query()->sole();
    openAs($this->a['teacher'], $this->a['tenant'])->post("/teacher/miqdar/entries/{$entry->id}/cancel", ['reason' => 'Wrong class'])->assertSessionHasNoErrors();

    expect(progressOf($assignment)->done())->toBe(0.0)->and($entry->fresh()->void_reason)->toBe('Wrong class')->and(TeachingEntry::query()->count())->toBe(1);
    // The day is free again for the right entry.
    ($this->teach)($assignment, 'Wudu')->assertSessionHasNoErrors();
});

test('a teacher can no longer change an entry once the days for it are over', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu']]);
    ($this->teach)($assignment, 'Wudu');
    $entry = TeachingEntry::query()->sole();
    $this->travelTo('2026-10-30 09:00:00');

    openAs($this->a['teacher'], $this->a['tenant'])->post("/teacher/miqdar/entries/{$entry->id}/cancel", ['reason' => 'Too late'])->assertSessionHasErrors('message');
    openAs($this->a['owner'], $this->a['tenant'])->post("/admin/miqdar/entries/{$entry->id}/cancel", ['reason' => 'Checked by the office'])->assertSessionHasNoErrors();
});

test('a closed session takes no more lessons', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu']]);
    $this->a['now']->forceFill(['closed_at' => now()])->save();

    ($this->teach)($assignment, 'Wudu')->assertSessionHasErrors('item_id');
});

test('Hifz is measured by para and ayat with sabaq, sabqi and manzil', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [
        ['title' => 'Para 1', 'measure' => 'para', 'children' => [['title' => 'Al-Fatihah', 'measure' => 'ayat', 'quantity' => 7], ['title' => 'Al-Baqarah 1-141', 'measure' => 'ayat', 'quantity' => 141]]],
    ], ['program' => 'hifz']);

    ($this->teach)($assignment, 'Al-Fatihah', ['from' => 1, 'to' => 7])->assertSessionHasErrors('kind');
    ($this->teach)($assignment, 'Al-Fatihah', ['kind' => 'sabaq', 'from' => 1, 'to' => 7, 'quality' => 'excellent', 'reference' => '1:1-7'])->assertSessionHasNoErrors();
    ($this->teach)($assignment, 'Al-Baqarah 1-141', ['kind' => 'sabaq', 'from' => 1, 'to' => 30, 'quality' => 'good'])->assertSessionHasNoErrors();
    ($this->teach)($assignment, 'Al-Fatihah', ['kind' => 'sabqi', 'from' => 1, 'to' => 7])->assertSessionHasNoErrors();
    ($this->teach)($assignment, 'Al-Baqarah 1-141', ['kind' => 'manzil', 'from' => 1, 'to' => 20, 'quality' => 'weak'])->assertSessionHasNoErrors();

    $progress = progressOf($assignment);
    // 37 of 148 ayat. The para is a heading and the revision adds nothing.
    expect($progress->totals)->toHaveCount(1)->and($progress->totals[0])->toMatchArray(['measure' => 'ayat', 'planned' => 148.0, 'done' => 37.0, 'remaining' => 111.0])
        ->and($progress->done())->toBe(25.0)->and($progress->current->node->item->title)->toBe('Al-Baqarah 1-141')->and($progress->lessons)->toBe(4);
});

test('Nazra has its own reading lessons with quality, and other units of the madrasa work too', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Para 30', 'measure' => 'surah', 'quantity' => 37, 'first_unit' => 78], ['title' => 'Qaida', 'measure' => 'custom', 'unit_label' => 'Takhti', 'quantity' => 17]], ['program' => 'nazra']);

    ($this->teach)($assignment, 'Para 30', ['kind' => 'sabaq', 'from' => 78, 'to' => 80])->assertSessionHasErrors('kind');
    ($this->teach)($assignment, 'Para 30', ['kind' => 'lesson', 'from' => 78, 'to' => 80, 'quality' => 'needs_work'])->assertSessionHasNoErrors();
    ($this->teach)($assignment, 'Qaida', ['kind' => 'lesson', 'from' => 1, 'to' => 17])->assertSessionHasNoErrors();

    $progress = progressOf($assignment);
    expect($progress->totals[0])->toMatchArray(['measure' => 'surah', 'done' => 3.0, 'remaining' => 34.0])
        ->and($progress->totals[1])->toMatchArray(['measure' => 'custom', 'unit_label' => 'Takhti', 'remaining' => 0.0])
        ->and(TeachingEntry::query()->where('quality', 'needs_work')->count())->toBe(1)
        ->and(SyllabusCatalog::unit('custom', 'Takhti'))->toBe('Takhti');
});

test('sections share a syllabus and keep their own progress', function () {
    [$one, $two] = [sectionIn($this->class, 'A'), sectionIn($this->class, 'B')];
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu'], ['title' => 'Ghusl']], ['by_section' => true]);

    ($this->teach)($assignment, 'Wudu')->assertNotFound();
    ($this->teach)($assignment, 'Wudu', ['section_id' => $one->id])->assertSessionHasNoErrors();
    expect(progressOf($assignment, $one->id)->done())->toBe(50.0)->and(progressOf($assignment, $two->id)->done())->toBe(0.0);
});

test('the working rules of the madrasa are read from its settings', function () {
    $as = openAs($this->a['owner'], $this->a['tenant']);
    $settings = ['working_days' => [0, 1, 2], 'tolerance' => 10, 'backdate_days' => 2, 'near_days' => 5, 'send_hour' => 18, 'operators_view' => true, 'channel' => null, 'alerts' => array_fill_keys(SyllabusSettings::ALERTS, false)];
    $as->patch('/admin/miqdar/settings', $settings)->assertSessionHasNoErrors();
    $as->patch('/admin/miqdar/settings', [...$settings, 'working_days' => [9]])->assertSessionHasErrors('working_days.0');
    // Nothing is switched on that the server cannot send.
    $as->patch('/admin/miqdar/settings', [...$settings, 'channel' => 'whatsapp'])->assertSessionHasErrors('channel');

    expect(Tenant::query()->find($this->a['tenant']->id)->syllabus_settings)->toMatchArray(['working_days' => [0, 1, 2], 'backdate_days' => 2, 'operators_view' => true]);
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Wudu']]);
    ($this->teach)($assignment, 'Wudu', ['taught_on' => '2026-10-11'])->assertSessionHasErrors('taught_on');
});
