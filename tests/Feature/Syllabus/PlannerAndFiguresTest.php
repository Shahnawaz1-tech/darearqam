<?php

use App\Jobs\SendSyllabusAlerts;
use App\Models\LessonPlan;
use App\Models\SyllabusAlert;
use App\Models\SyllabusAudit;
use App\Models\TeachingEntry;
use App\Models\TimetableSlot;
use App\Services\Syllabus\SyllabusAlerts;
use App\Services\Syllabus\SyllabusReports;
use App\Services\Syllabus\SyllabusSettings;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    // A Wednesday. The madrasa works every day but Friday.
    $this->travelTo('2026-10-14 09:00:00');
    $this->a = academy();
    $this->class = classIn($this->a, 'Awwal');
    $this->fiqh = subjectIn($this->class, 'Fiqh', $this->a['teacher']);
    $this->as = fn (string $who = 'owner') => openAs($this->a[$who], $this->a['tenant']);
    $this->taught = function ($assignment, string $topic, string $day, array $data = []): void {
        ($this->as)()->post('/admin/miqdar/entries', ['assignment_id' => $assignment->id, 'item_id' => topicOf($assignment, $topic)->id, 'taught_on' => $day, 'kind' => 'lesson', ...$data])->assertSessionHasNoErrors();
    };
    $this->ten = array_map(fn (int $i): array => ['title' => "Lesson {$i}"], range(1, 10));
});

/** @return array<string, mixed> The props of a page. */
function propsOf($response): array
{
    $props = [];
    $response->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    return $props;
}

test('the plan is compared with what was taught, on any day', function () {
    // Ten lessons on the ten teaching days from Saturday 3 to Wednesday 14 October... without the Friday.
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten, ['starts_on' => '2026-10-03', 'target_on' => '2026-10-14']);
    foreach (['2026-10-03', '2026-10-04', '2026-10-05', '2026-10-06'] as $i => $day) {
        ($this->taught)($assignment, 'Lesson '.($i + 1), $day);
    }

    $then = progressOf($assignment, null, '2026-10-06');
    expect($then->done())->toBe(40.0)->and($then->planned())->toBeGreaterThan(30.0)->toBeLessThan(41.0)->and($then->status)->toBeIn(['on_track', 'ahead']);
    $now = progressOf($assignment);
    expect($now->done())->toBe(40.0)->and($now->planned())->toBe(100.0)->and($now->difference())->toBe(-60.0)->and($now->status)->toBe('behind')->and($now->late())->toHaveCount(6);
});

test('a class without dates is not called late, and one ahead of its plan is ahead', function () {
    $free = syllabusIn($this->a, $this->class, subjectIn($this->class, 'Free'), $this->ten);
    expect(progressOf($free)->status)->toBe('no_dates')->and(progressOf($free)->planned())->toBeNull()->and(progressOf($free)->difference())->toBeNull();

    $ahead = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten, ['starts_on' => '2026-10-10', 'target_on' => '2026-12-31']);
    foreach (range(1, 5) as $i) {
        ($this->taught)($ahead, "Lesson {$i}", '2026-10-1'.min(4, $i - 1));
    }
    expect(progressOf($ahead)->status)->toBe('ahead');
});

test('holidays move the plan', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten, ['starts_on' => '2026-10-03', 'target_on' => '2026-10-31']);
    $before = progressOf($assignment)->planned();
    ($this->as)()->post('/admin/miqdar/holidays', ['name' => 'Rain', 'starts_on' => '2026-10-10', 'ends_on' => '2026-10-14'])->assertSessionHasNoErrors();

    expect(progressOf($assignment)->planned())->toBeLessThan($before);
});

test('the finish is estimated from the recent pace, and only with enough lessons', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten, ['starts_on' => '2026-10-03', 'target_on' => '2026-11-30']);
    ($this->taught)($assignment, 'Lesson 1', '2026-10-11');
    ($this->taught)($assignment, 'Lesson 2', '2026-10-12');
    expect(progressOf($assignment)->estimatedOn)->toBeNull();
    ($this->taught)($assignment, 'Lesson 3', '2026-10-13');

    $estimate = progressOf($assignment)->estimatedOn;
    expect($estimate)->not->toBeNull()->and($estimate->greaterThan(now()))->toBeTrue();
});

test('a planned lesson is taught only when it is recorded', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten);
    $as = ($this->as)('teacher');
    $plan = fn (string $topic, string $day) => $as->post('/teacher/miqdar/plans', ['assignment_id' => $assignment->id, 'item_id' => topicOf($assignment, $topic)->id, 'planned_on' => $day]);
    $plan('Lesson 1', '2026-10-14')->assertSessionHasNoErrors();
    $plan('Lesson 1', '2026-10-14')->assertSessionHasErrors('planned_on');
    $plan('Lesson 2', '2026-10-13')->assertSessionHasErrors('planned_on');
    $plan('Lesson 2', '2026-10-15')->assertSessionHasNoErrors();

    $this->travelTo('2026-10-16 09:00:00');
    [$first, $second] = LessonPlan::query()->orderBy('id')->get()->all();
    // The day has gone by. Nothing happened by itself.
    expect($first->status)->toBe('planned')->and(progressOf($assignment)->done())->toBe(0.0);

    $as->post('/teacher/miqdar/entries', ['assignment_id' => $assignment->id, 'item_id' => $first->item_id, 'taught_on' => '2026-10-14', 'kind' => 'lesson', 'plan_id' => $first->id])->assertSessionHasNoErrors();
    expect($first->fresh()->status)->toBe('taught')->and(progressOf($assignment)->done())->toBe(10.0)->and($second->fresh()->status)->toBe('planned');

    $as->post('/teacher/miqdar/entries/'.TeachingEntry::query()->value('id').'/cancel', ['reason' => 'Mistake'])->assertSessionHasNoErrors();
    expect($first->fresh()->status)->toBe('planned');
});

test('a lesson that was not held keeps its reason and can get a new day', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten);
    $as = ($this->as)('teacher');
    $as->post('/teacher/miqdar/plans', ['assignment_id' => $assignment->id, 'item_id' => topicOf($assignment, 'Lesson 1')->id, 'planned_on' => '2026-10-14']);
    $as->post('/teacher/miqdar/plans', ['assignment_id' => $assignment->id, 'item_id' => topicOf($assignment, 'Lesson 2')->id, 'planned_on' => '2026-10-17']);
    [$today, $later] = LessonPlan::query()->orderBy('id')->get()->all();

    $as->post("/teacher/miqdar/plans/{$later->id}/missed", ['reason' => 'exam'])->assertSessionHasErrors('reason');
    $as->post("/teacher/miqdar/plans/{$today->id}/missed", ['reason' => 'other'])->assertSessionHasErrors('note');
    $as->post("/teacher/miqdar/plans/{$today->id}/missed", ['reason' => 'teacher_absent', 'move_to' => '2026-10-15'])->assertSessionHasNoErrors();
    expect($today->fresh()->status)->toBe('missed')->and($today->fresh()->missed_reason)->toBe('teacher_absent')
        ->and(LessonPlan::query()->where('status', 'planned')->whereDate('planned_on', '2026-10-15')->sole()->first_planned_on->toDateString())->toBe('2026-10-14');

    $as->patch("/teacher/miqdar/plans/{$later->id}", ['planned_on' => '2026-10-18'])->assertSessionHasNoErrors();
    expect($later->fresh()->planned_on->toDateString())->toBe('2026-10-18')->and(SyllabusAudit::query()->where('action', 'moved')->sole()->old_values)->toBe(['planned_on' => '2026-10-17']);
});

test('the week is filled with the next topics on teaching days that are free', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten);
    ($this->taught)($assignment, 'Lesson 1', '2026-10-13');
    ($this->as)()->post('/admin/miqdar/holidays', ['name' => 'Day off', 'starts_on' => '2026-10-15', 'ends_on' => '2026-10-15']);
    $fill = fn (string $week) => ($this->as)('teacher')->withHeader('X-Inertia', 'true')->post('/teacher/miqdar/plans/fill', ['week' => $week, 'tracks' => ["{$assignment->id}:0"]]);

    // Saturday 10 to Friday 16: only Wednesday 14 is left of it.
    $fill('2026-10-10')->assertSessionHasNoErrors();
    $fill('2026-10-10')->assertSessionHasErrors('message');
    $fill('2026-10-17')->assertSessionHasNoErrors();
    expect(LessonPlan::query()->with('item')->orderBy('planned_on')->get()->map(fn (LessonPlan $plan): string => $plan->planned_on->toDateString().' '.$plan->item->title)->all())->toBe([
        '2026-10-14 Lesson 2', '2026-10-17 Lesson 3', '2026-10-18 Lesson 4', '2026-10-19 Lesson 5', '2026-10-20 Lesson 6', '2026-10-21 Lesson 7', '2026-10-22 Lesson 8',
    ])->and(progressOf($assignment)->done())->toBe(10.0);
});

test('with a timetable, only its days are teaching days', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten);
    foreach ([0, 2] as $weekday) {
        owned($this->a['tenant'], TimetableSlot::class, ['starts_at' => '08:00', 'ends_at' => '08:40', 'class_id' => $this->class->id, 'subject_id' => $this->fiqh->id, 'teacher_id' => $this->a['teacher']->id, 'weekday' => $weekday]);
    }
    ($this->as)('teacher')->post('/teacher/miqdar/plans/fill', ['week' => '2026-10-17', 'tracks' => ["{$assignment->id}:0"]])->assertSessionHasNoErrors();

    expect(LessonPlan::query()->orderBy('planned_on')->get()->map(fn (LessonPlan $plan): string => $plan->planned_on->toDateString())->all())->toBe(['2026-10-18', '2026-10-20']);
});

test('the dashboard, class and subject views show the same real numbers', function () {
    $second = classIn($this->a, 'Sani');
    $nahw = subjectIn($this->class, 'Nahw', $this->a['teacher']);
    $first = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'A'], ['title' => 'B'], ['title' => 'C'], ['title' => 'D']]);
    syllabusIn($this->a, $this->class, $nahw, [['title' => 'N1'], ['title' => 'N2']]);
    $other = syllabusIn($this->a, $second, subjectIn($second, 'fiqh ', $this->a['southTeacher']), [['title' => 'X'], ['title' => 'Y']]);
    ($this->taught)($first, 'A', '2026-10-13');
    ($this->taught)($first, 'B', '2026-10-14');
    ($this->taught)($other, 'X', '2026-10-14');
    ($this->taught)($other, 'Y', '2026-10-14');

    $page = propsOf(($this->as)()->get('/admin/miqdar/dashboard'));
    // 50, 0 and 100 percent: the average of three syllabi.
    expect($page['summary']['percent'])->toBe(50)->and($page['summary']['topics'])->toBe(['total' => 8, 'completed' => 4, 'remaining' => 4, 'late' => 0])
        ->and($page['units'])->toHaveCount(1)->and((float) $page['units'][0]['done'])->toBe(4.0)
        ->and($page['recent'])->toHaveCount(4)->and($page['summary']['statuses']['completed'])->toBe(1);

    $classes = collect(propsOf(($this->as)()->get('/admin/miqdar/classes'))['classes'])->keyBy('class');
    expect((float) $classes['Awwal']['percent'])->toBe(25.0)->and($classes['Awwal']['subjects'])->toBe(2)->and((float) $classes['Sani']['percent'])->toBe(100.0);
    $rows = collect(propsOf(($this->as)()->get('/admin/miqdar/classes?class='.$this->class->id))['subjects'])->keyBy('subject');
    expect($rows)->toHaveCount(2)->and($rows['Fiqh']['next']['title'])->toBe('C')->and($rows['Fiqh']['last_completed']['title'])->toBe('B')->and($rows['Nahw']['next']['title'])->toBe('N1');

    // Two classes keep their own "Fiqh": one line, opened with either.
    $subjects = collect(propsOf(($this->as)()->get('/admin/miqdar/subjects'))['subjects'])->keyBy(fn (array $row): string => mb_strtolower(trim($row['subject'])));
    expect($subjects)->toHaveCount(2)->and($subjects['fiqh']['classes'])->toBe(2)->and((float) $subjects['fiqh']['percent'])->toBe(75.0);
    $studying = propsOf(($this->as)()->get('/admin/miqdar/subjects?subject='.$this->fiqh->id))['classes'];
    expect(array_column($studying, 'class'))->toEqualCanonicalizing(['Awwal', 'Sani']);
});

test('the dashboard filters by status, teacher and period', function () {
    $first = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'A'], ['title' => 'B']], ['starts_on' => '2026-09-01', 'target_on' => '2026-10-10']);
    $nahw = syllabusIn($this->a, $this->class, subjectIn($this->class, 'Nahw', $this->a['southTeacher']), [['title' => 'N1']]);
    ($this->taught)($nahw, 'N1', '2026-10-01');
    $summary = fn (string $query): array => propsOf(($this->as)()->get('/admin/miqdar/dashboard?'.$query));

    expect($summary('status=behind')['summary']['keys'])->toBe(["{$first->id}:0"])
        ->and($summary('teacher='.$this->a['southTeacher']->id)['summary']['keys'])->toBe(["{$nahw->id}:0"])
        ->and($summary('from=2026-10-10&to=2026-10-14')['recent'])->toBe([])
        ->and($summary('from=2026-10-01&to=2026-10-05')['recent'])->toHaveCount(1)
        // As it was at the end of September.
        ->and((float) $summary('to=2026-09-30')['summary']['percent'])->toBe(0.0)
        // Nonsense in the address is left out, not an error.
        ->and($summary('from=x&to=2026-99-99&status=zzz&class=abc')['summary']['keys'])->toHaveCount(2);
});

test('the detail page and the analytics tell the same story over time', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten, ['starts_on' => '2026-10-03', 'target_on' => '2026-11-14']);
    ($this->taught)($assignment, 'Lesson 1', '2026-10-05', ['part' => 100]);
    ($this->taught)($assignment, 'Lesson 2', '2026-10-12', ['part' => 50]);

    $detail = propsOf(($this->as)('teacher')->get("/teacher/miqdar/progress/{$assignment->id}"));
    expect((float) $detail['track']['percent'])->toBe(15.0)->and($detail['track']['current']['title'])->toBe('Lesson 2')->and($detail['outline'])->toHaveCount(10)
        ->and($detail['outline'][0]['state']['status'])->toBe('completed')->and($detail['entries']['data'])->toHaveCount(2)->and($detail['canRecord'])->toBeTrue();

    $points = propsOf(($this->as)()->get('/admin/miqdar/analytics'))['timeline'];
    expect(count($points))->toBeLessThanOrEqual(12)->and((float) $points[0]['actual'])->toBe(0.0)->and((float) end($points)['actual'])->toBe(15.0);
});

test('every report opens as a page, a spreadsheet and a print', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, [['title' => 'Pages', 'measure' => 'page', 'quantity' => 40], ['title' => 'Later']], ['program' => 'hifz', 'starts_on' => '2026-09-01', 'target_on' => '2026-10-10']);
    ($this->taught)($assignment, 'Pages', '2026-10-13', ['kind' => 'sabaq', 'from' => 1, 'to' => 10]);
    $as = ($this->as)();
    foreach (SyllabusReports::REPORTS as $report) {
        $page = propsOf($as->get("/admin/miqdar/reports?report={$report}"));
        expect($page['report'])->toBe($report);
        foreach ($page['rows']['data'] as $row) {
            expect(count($row))->toBe(count($page['columns']));
        }
        $as->get("/admin/miqdar/reports/export?report={$report}")->assertOk();
        $as->get("/admin/miqdar/reports/print?report={$report}")->assertOk()->assertSee(SyllabusReports::title($report));
    }
    $rows = fn (string $report): array => propsOf($as->get("/admin/miqdar/reports?report={$report}"))['rows']['data'];
    expect($rows('daily'))->toHaveCount(1)->and($rows('remaining'))->toHaveCount(2)->and($rows('delayed'))->toHaveCount(2)->and($rows('hifz'))->toHaveCount(1)->and($rows('nazra'))->toBe([]);
    expect($as->get('/admin/miqdar/reports/export?report=daily')->streamedContent())->toContain('Awwal')->toContain('2026-10-13');
});

test('a busy dashboard does not ask the database once per class', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->as)()->get('/admin/miqdar/dashboard')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    syllabusIn($this->a, $this->class, $this->fiqh, $this->ten);
    $few = $count();
    foreach (range(1, 6) as $i) {
        $class = classIn($this->a, "Class {$i}");
        syllabusIn($this->a, $class, subjectIn($class, 'Fiqh', $this->a['teacher']), $this->ten);
    }
    expect($count())->toBeLessThanOrEqual($few + 3);
});

test('alerts say each thing once, in the language of the reader, and only what is switched on', function () {
    $late = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten, ['starts_on' => '2026-09-01', 'target_on' => '2026-10-20']);
    ($this->as)('teacher')->post('/teacher/miqdar/plans', ['assignment_id' => $late->id, 'item_id' => topicOf($late, 'Lesson 1')->id, 'planned_on' => '2026-10-15']);
    $this->a['teacher']->forceFill(['locale' => 'ur'])->save();
    ($this->as)();

    app(SyllabusAlerts::class)->send();
    $mine = SyllabusAlert::query()->where('user_id', $this->a['teacher']->id)->pluck('title', 'type');
    expect($mine->keys()->all())->toEqualCanonicalizing(['upcoming', 'behind', 'target_near'])->and($mine['upcoming'])->toBe(__('Lessons planned for tomorrow', [], 'ur'))
        ->and(SyllabusAlert::query()->where('user_id', $this->a['owner']->id)->pluck('type')->all())->toEqualCanonicalizing(['behind', 'target_near']);
    $total = SyllabusAlert::query()->count();
    expect(app(SyllabusAlerts::class)->send())->toBe(0)->and(SyllabusAlert::query()->count())->toBe($total)
        ->and(DB::table('notifications')->count())->toBe($total);

    SyllabusAlert::query()->delete();
    app(SyllabusSettings::class)->save(app(TenantContext::class)->current(), [...app(SyllabusSettings::class)->all(), 'alerts' => [...array_fill_keys(SyllabusSettings::ALERTS, false), 'behind' => true]]);
    app(SyllabusAlerts::class)->send();
    expect(SyllabusAlert::query()->distinct()->pluck('type')->all())->toBe(['behind']);
});

test('a missed entry is asked for until it is recorded or explained', function () {
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten);
    ($this->as)('teacher')->post('/teacher/miqdar/plans', ['assignment_id' => $assignment->id, 'item_id' => topicOf($assignment, 'Lesson 1')->id, 'planned_on' => '2026-10-14']);
    $this->travelTo('2026-10-15 09:00:00');
    ($this->as)();
    app(SyllabusAlerts::class)->send();
    expect(SyllabusAlert::query()->where('type', 'missed_entry')->pluck('user_id')->all())->toEqualCanonicalizing([$this->a['teacher']->id, $this->a['owner']->id]);

    SyllabusAlert::query()->delete();
    ($this->as)('teacher')->post('/teacher/miqdar/plans/'.LessonPlan::query()->value('id').'/missed', ['reason' => 'event']);
    ($this->as)();
    app(SyllabusAlerts::class)->send();
    expect(SyllabusAlert::query()->where('type', 'missed_entry')->count())->toBe(0);
});

test('nothing is called delivered without the word of the provider', function () {
    config(['services.whatsapp_cloud.phone_number_id' => null, 'services.whatsapp_cloud.access_token' => null]);
    Http::fake();
    $assignment = syllabusIn($this->a, $this->class, $this->fiqh, $this->ten, ['starts_on' => '2026-09-01', 'target_on' => '2026-10-20']);
    app(SyllabusSettings::class)->save(app(TenantContext::class)->current(), [...app(SyllabusSettings::class)->all(), 'channel' => 'whatsapp']);
    app(SyllabusAlerts::class)->send();

    Http::assertNothingSent();
    expect(SyllabusAlert::query()->whereIn('delivery_status', ['sent', 'delivered'])->count())->toBe(0)->and(SyllabusAlert::query()->whereNotNull('sent_at')->count())->toBe(0)
        ->and(progressOf($assignment)->status)->toBe('behind');
});

test('the hourly job sends at the hour the madrasa chose', function () {
    syllabusIn($this->a, $this->class, $this->fiqh, $this->ten, ['starts_on' => '2026-09-01', 'target_on' => '2026-10-20']);
    app(SyllabusSettings::class)->save(app(TenantContext::class)->current(), [...app(SyllabusSettings::class)->all(), 'send_hour' => 17]);

    // 09:00 UTC is 14:00 in Karachi.
    app()->call([new SendSyllabusAlerts, 'handle']);
    expect(SyllabusAlert::withoutGlobalScopes()->count())->toBe(0);
    $this->travelTo('2026-10-14 12:05:00');
    app()->call([new SendSyllabusAlerts, 'handle']);
    expect(SyllabusAlert::withoutGlobalScopes()->count())->toBeGreaterThan(0);
});

test('a teacher marks an alert as read, and nobody else can', function () {
    syllabusIn($this->a, $this->class, $this->fiqh, $this->ten, ['starts_on' => '2026-09-01', 'target_on' => '2026-10-20']);
    app(SyllabusAlerts::class)->send();
    $alert = SyllabusAlert::query()->where('user_id', $this->a['teacher']->id)->first();

    ($this->as)('southTeacher')->post("/teacher/miqdar/alerts/{$alert->id}/read")->assertNotFound();
    expect(propsOf(($this->as)('teacher')->get('/teacher/miqdar/teach'))['alerts'])->not->toBe([]);
    ($this->as)('teacher')->post("/teacher/miqdar/alerts/{$alert->id}/read")->assertRedirect();
    expect($alert->fresh()->read_at)->not->toBeNull();
});
