<?php

use App\Models\LessonPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Syllabus\SyllabusCatalog;
use App\Services\Syllabus\SyllabusReports;
use App\Services\Syllabus\SyllabusSettings;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-10-14 09:00:00');
    $this->a = academy();
    $this->other = member($this->a['tenant'], Tenant::ROLE_STAFF);
    $this->awwal = classIn($this->a, 'Awwal');
    $this->sani = classIn($this->a, 'Sani');
    $dates = ['starts_on' => '2026-10-03', 'target_on' => '2026-10-31'];
    $this->fiqh = syllabusIn($this->a, $this->awwal, subjectIn($this->awwal, 'Fiqh', $this->a['teacher']), [['title' => 'Wudu'], ['title' => 'Ghusl']], $dates);
    $this->nahw = syllabusIn($this->a, $this->awwal, subjectIn($this->awwal, 'Nahw', $this->other), [['title' => 'Kalima'], ['title' => 'Kalam']], $dates);
    $this->sarf = syllabusIn($this->a, $this->sani, subjectIn($this->sani, 'Sarf', $this->a['teacher']), [['title' => 'Bab 1'], ['title' => 'Bab 2']], $dates);
    $this->as = fn (?User $user = null) => openAs($user ?? $this->a['owner'], $this->a['tenant']);
    $this->see = function (string $url, ?User $user = null): array {
        $props = [];
        ($this->as)($user)->get($url)->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

        return $props;
    };
});

test('every page of the module opens for those who may use it', function () {
    $pages = [
        'dashboard' => 'dashboard', 'classes' => 'classes', 'subjects' => 'subjects', 'analytics' => 'analytics', 'planner' => 'planner', 'history' => 'history',
        'reports' => 'reports', "progress/{$this->fiqh->id}" => 'progress', 'teach' => 'teach',
    ];
    foreach (['/admin' => $this->a['owner'], '/teacher' => $this->a['teacher']] as $area => $user) {
        foreach ($pages as $path => $component) {
            // Also fails when the page file does not exist.
            ($this->as)($user)->get("{$area}/miqdar/{$path}")->assertOk()->assertInertia(fn (Assert $page) => $page->component("miqdar/{$component}")->where('base', "{$area}/miqdar"));
        }
    }
    foreach (['syllabi' => 'library', 'syllabi/create' => 'syllabus-form', "syllabi/{$this->fiqh->syllabus_id}" => 'builder', "syllabi/{$this->fiqh->syllabus_id}/edit" => 'syllabus-form', 'settings' => 'settings'] as $path => $component) {
        ($this->as)()->get("/admin/miqdar/{$path}")->assertOk()->assertInertia(fn (Assert $page) => $page->component("miqdar/{$component}"));
    }
});

test('several filters narrow together', function () {
    ($this->as)()->post('/admin/miqdar/entries', ['assignment_id' => $this->fiqh->id, 'item_id' => topicOf($this->fiqh, 'Wudu')->id, 'taught_on' => '2026-10-13', 'kind' => 'lesson', 'part' => 100])->assertSessionHasNoErrors();
    ($this->as)()->post('/admin/miqdar/entries', ['assignment_id' => $this->fiqh->id, 'item_id' => topicOf($this->fiqh, 'Ghusl')->id, 'taught_on' => '2026-10-14', 'kind' => 'lesson', 'part' => 100])->assertSessionHasNoErrors();
    $keys = fn (array $query): array => array_column(($this->see)('/admin/miqdar/analytics?'.http_build_query($query))['rows'], 'subject');

    expect($keys(['teacher' => $this->a['teacher']->id]))->toEqualCanonicalizing(['Fiqh', 'Sarf'])
        ->and($keys(['class' => $this->awwal->id]))->toEqualCanonicalizing(['Fiqh', 'Nahw'])
        ->and($keys(['class' => $this->awwal->id, 'teacher' => $this->a['teacher']->id]))->toBe(['Fiqh'])
        ->and($keys(['class' => $this->awwal->id, 'status' => 'completed']))->toBe(['Fiqh'])
        ->and($keys(['class' => $this->sani->id, 'status' => 'completed']))->toBe([])
        ->and($keys(['teacher' => $this->other->id, 'status' => 'completed']))->toBe([]);
});

test('the daily page opens what the link names and nothing of someone else', function () {
    // Two subjects: the teacher chooses. A link to one of them opens it.
    expect(($this->see)('/teacher/miqdar/teach', $this->a['teacher'])['chosen'])->toBeNull();
    $chosen = ($this->see)("/teacher/miqdar/teach?track={$this->sarf->id}:0", $this->a['teacher'])['chosen'];
    expect($chosen['key'])->toBe("{$this->sarf->id}:0")->and(array_column($chosen['topics'], 'title'))->toBe(['Bab 1', 'Bab 2'])->and($chosen['teachers'])->toBe([]);

    // With one subject there is nothing to choose, and a link to another class opens nothing else.
    $only = ($this->see)("/teacher/miqdar/teach?track={$this->sarf->id}:0", $this->other);
    expect(array_column($only['tracks'], 'subject'))->toBe(['Nahw'])->and($only['chosen']['key'])->toBe("{$this->nahw->id}:0");

    // A planned lesson opens its class with the topic.
    ($this->as)()->post('/admin/miqdar/plans', ['assignment_id' => $this->sarf->id, 'item_id' => topicOf($this->sarf, 'Bab 2')->id, 'planned_on' => '2026-10-14'])->assertSessionHasNoErrors();
    $plan = LessonPlan::query()->sole();
    $page = ($this->see)("/teacher/miqdar/teach?plan={$plan->id}", $this->a['teacher']);
    expect($page['chosen']['plan']['item_id'])->toBe(topicOf($this->sarf, 'Bab 2')->id)->and($page['plannedToday'])->toHaveCount(1);
    expect(($this->see)("/teacher/miqdar/teach?plan={$plan->id}", $this->other)['chosen']['plan'])->toBeNull();
});

test('two forms on the settings page keep their own mistakes', function () {
    ($this->as)()->followingRedirects()->withHeader('X-Inertia-Error-Bag', 'holiday')->from('/admin/miqdar/settings')
        ->post('/admin/miqdar/holidays', ['name' => ''])->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('miqdar/settings')->has('errors.holiday.name')->missing('errors.name'));
});

test('every word the server sends to a screen has a text', function () {
    $words = json_decode((string) file_get_contents(resource_path('js/i18n/locales/en.json')), true);
    $lists = [
        'miqdar.unit.' => SyllabusCatalog::MEASURES, 'miqdar.kind.' => SyllabusCatalog::KINDS, 'miqdar.quality.' => SyllabusCatalog::QUALITY, 'miqdar.program.' => array_keys(SyllabusCatalog::PROGRAMS),
        'miqdar.report.' => SyllabusReports::REPORTS, 'miqdar.why.' => LessonPlan::REASONS, 'miqdar.plan.' => LessonPlan::STATUSES, 'miqdar.alert.' => SyllabusSettings::ALERTS, 'miqdar.alertHint.' => SyllabusSettings::ALERTS,
        'miqdar.channel.' => SyllabusSettings::CHANNELS, 'miqdar.channelOff.' => SyllabusSettings::CHANNELS, 'miqdar.record.' => ['syllabus', 'version', 'topic', 'assignment', 'entry', 'plan', 'holiday', 'program'],
        'miqdar.status.' => ['behind', 'on_track', 'ahead', 'completed', 'not_started', 'no_dates', 'not_ready'], 'miqdar.delivery.' => ['queued', 'sent', 'failed', 'skipped'],
    ];
    // The names of the changes are written where they are made.
    $source = implode('', array_map(file_get_contents(...), [...glob(app_path('Services/Syllabus/*.php')), ...glob(app_path('Http/Controllers/Syllabus/*.php'))]));
    preg_match_all("/record\('([a-z_]+)'/", $source, $actions);
    $lists['miqdar.action.'] = array_unique($actions[1]);

    $missing = [];
    foreach ($lists as $prefix => $names) {
        expect($names)->not->toBeEmpty();
        array_push($missing, ...array_filter(array_map(fn (string $name): string => $prefix.$name, $names), fn (string $key): bool => ! isset($words[$key])));
    }
    expect($missing)->toBe([]);
});

test('the screens leave no fixed left or right and no table without a phone layout', function () {
    $files = [...glob(resource_path('js/pages/miqdar/*.tsx')), ...glob(resource_path('js/components/miqdar/*.tsx'))];
    expect(count($files))->toBeGreaterThan(20);
    foreach ($files as $file) {
        $code = (string) file_get_contents($file);
        // Urdu and Arabic run from right to left: only logical sides.
        expect(preg_match('/[\s"`](?:-?m[lr]|p[lr]|left|right|border-[lr]|rounded-[lr]|text-left|text-right)-/', $code))->toBe(0, basename($file));
        // Lists use the shared table, which turns into cards on a phone.
        if (str_contains($code, '<table')) {
            expect($code)->toContain('overflow-auto');
        }
    }
});

test('a printed report shows days and page ranges in reading order', function () {
    $book = syllabusIn($this->a, $this->sani, subjectIn($this->sani, 'Hadith', $this->a['teacher']), [['title' => 'Kitab al-Ilm', 'measure' => 'page', 'quantity' => 10, 'first_unit' => 41]], ['starts_on' => '2026-10-03', 'target_on' => '2026-10-31']);
    ($this->as)()->post('/admin/miqdar/entries', ['assignment_id' => $book->id, 'item_id' => topicOf($book, 'Kitab al-Ilm')->id, 'taught_on' => '2026-10-13', 'kind' => 'lesson', 'from' => 42, 'to' => 44])->assertSessionHasNoErrors();

    ($this->as)()->get('/admin/miqdar/reports/print?report=daily')->assertOk()
        ->assertSee("\u{2066}42–44\u{2069}", false)->assertSee("\u{2066}13\u{2011}10\u{2011}2026\u{2069}", false)->assertDontSee('2026-10-13');
    // A spreadsheet gets the plain values.
    expect(($this->as)()->get('/admin/miqdar/reports/export?report=daily')->assertOk()->streamedContent())->toContain('42–44', '2026-10-13')->not->toContain("\u{2066}");
});
