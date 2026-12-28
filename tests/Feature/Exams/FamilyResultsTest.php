<?php

use App\Models\Exam;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\WifaqEntry;
use App\Models\WifaqPaper;
use App\Services\Academics\PromotionPlanner;
use Inertia\Testing\AssertableInertia as Page;

/** Ali and Bilal sat a published exam in class Ula, section A. Ali has a login, and a parent. */
beforeEach(function () {
    $this->here = academy();
    $this->class = classIn($this->here, 'Ula');
    $this->section = sectionIn($this->class, 'A');
    [$this->fiqh, $this->sarf] = [subjectIn($this->class, 'Fiqh'), subjectIn($this->class, 'Sarf')];
    foreach ([$this->fiqh, $this->sarf] as $subject) {
        $subject->update(['total_marks' => 100, 'passing_marks' => 40]);
    }
    $this->pupil = member($this->here['tenant'], Tenant::ROLE_STUDENT);
    $this->parent = member($this->here['tenant'], Tenant::ROLE_PARENT);
    $this->ali = studentIn($this->class, 'Ali', $this->section, ['user_id' => $this->pupil->id, 'roll_number' => 'R-1', 'registration_number' => 'REG-1']);
    $this->bilal = studentIn($this->class, 'Bilal', $this->section, ['roll_number' => 'R-2', 'registration_number' => 'REG-2']);
    StudentGuardian::create(['student_id' => $this->ali->id, 'user_id' => $this->parent->id, 'name' => 'Parent', 'relationship' => 'Father']);

    $this->exam = function (string $title, array $marks, array $change = []): Exam {
        openAs($this->here['owner'], $this->here['tenant']);
        $this->post(route('admin.exams.store'), ['title' => $title, 'type' => 'midterm', 'academic_session_id' => $this->here['now']->id, 'class_id' => $this->class->id, ...$change])->assertSessionHasNoErrors();
        $exam = Exam::query()->latest('id')->first();
        $this->post(route('admin.exams.marks.store', $exam), ['entries' => array_map(
            fn (array $row): array => ['student_id' => $row[0]->id, 'subject_id' => $row[1]->id, 'marks' => $row[2], 'absent' => $row[2] === null], $marks)])->assertSessionHasNoErrors();

        return $exam;
    };
    $this->publish = fn (Exam $exam, array $more = []) => $this->post(route('admin.exams.publish', $exam), $more)->assertSessionHasNoErrors();
    /** What the student portal gets, as this person sees it. */
    $this->portal = function (): array {
        openAs($this->pupil, $this->here['tenant']);

        return $this->get(route('student.results'))->assertOk()->viewData('page')['props'];
    };
});

test('a student and their parent see the same full result, and nobody else does', function () {
    $exam = ($this->exam)('Mid term', [[$this->ali, $this->fiqh, 80], [$this->ali, $this->sarf, null], [$this->bilal, $this->fiqh, 90], [$this->bilal, $this->sarf, 70]]);
    expect(($this->portal)()['resultsHistory'])->toBe([]);
    openAs($this->here['owner'], $this->here['tenant']);
    ($this->publish)($exam);

    $props = ($this->portal)();
    expect($props['resultsHistory'])->toHaveCount(1);
    $result = $props['resultsHistory'][0];
    expect(array_diff_key($result, ['subjects' => true, 'percent' => true, 'grade' => true, 'date' => true]))->toBe([
        'examId' => $exam->id, 'exam' => 'Mid term', 'type' => 'midterm', 'session' => '2026-27', 'class' => 'Ula', 'section' => 'A',
        'marks' => 80, 'total' => 200, 'position' => 2, 'status' => 'fail', 'card' => true,
    ])->and((float) $result['percent'])->toBe(40.0)->and($result['grade'])->not->toBeNull()
        ->and(array_map(fn (array $row): array => [$row['name'], $row['marks'], $row['total'], $row['passing'], $row['absent'], $row['passed']], $result['subjects']))
        ->toBe([['Fiqh', 80, 100, 40, false, true], ['Sarf', null, 100, 40, true, false]])
        // Nothing of anyone else is in the page.
        ->and(json_encode($props))->not->toContain('Bilal');

    openAs($this->parent, $this->here['tenant']);
    $this->get(route('parent.children.show', $this->ali))->assertInertia(fn (Page $page) => $page->where('resultsHistory', fn ($rows): bool => json_encode($rows) === json_encode($props['resultsHistory'])));
    $this->get(route('parent.children.show', $this->bilal))->assertNotFound();
    $this->get(route('parent.children.result-card', [$this->bilal, $exam]))->assertNotFound();
    $this->get(route('student.results'))->assertForbidden();

    // Taken back, it is gone from every place at once.
    openAs($this->here['owner'], $this->here['tenant'])->post(route('admin.exams.unpublish', $exam), ['reason' => 'A mark was wrong'])->assertSessionHasNoErrors();
    expect(($this->portal)()['resultsHistory'])->toBe([]);
    $this->get(route('student.result.print', $exam))->assertNotFound();
});

test('earlier results stay, with the class and section of that time', function () {
    $first = ($this->exam)('First', [[$this->ali, $this->fiqh, 50], [$this->ali, $this->sarf, 50], [$this->bilal, $this->fiqh, 50], [$this->bilal, $this->sarf, 50]], ['exam_date' => now()->subMonths(2)->toDateString()]);
    ($this->publish)($first);

    $next = classIn($this->here, 'Sania');
    $other = sectionIn($next, 'B');
    StudentEnrollment::query()->where('student_id', $this->ali->id)->update(['status' => 'promoted', 'ended_at' => now()->toDateString()]);
    StudentEnrollment::create(['student_id' => $this->ali->id, 'class_id' => $next->id, 'section_id' => $other->id, 'academic_session_id' => $this->here['now']->id, 'academic_year' => '2026-27', 'started_at' => now()->toDateString(), 'status' => 'active']);
    $this->ali->update(['class_id' => $next->id, 'section_id' => $other->id]);
    $nahw = subjectIn($next, 'Nahw');
    $second = ($this->exam)('Second', [[$this->ali, $nahw, 90]], ['class_id' => $next->id, 'exam_date' => now()->toDateString()]);
    ($this->publish)($second);

    expect(array_map(fn (array $row): array => [$row['exam'], $row['class'], $row['section']], ($this->portal)()['resultsHistory']))
        ->toBe([['Second', 'Sania', 'B'], ['First', 'Ula', 'A']]);
    $this->get(route('student.result.print', $first))->assertOk()->assertSee('Ula')->assertDontSee('Sania');

    // The home page compares the last two.
    $this->get(route('student.dashboard'))->assertInertia(fn (Page $page) => $page->where('latestResult.exam', 'Second')->where('kpis.trend', fn ($trend): bool => (float) $trend === 40.0));
});

test('a result with a mark missing is called incomplete everywhere', function () {
    config(['madrasa.public_tenant_id' => $this->here['tenant']->id]);
    $exam = ($this->exam)('Mid term', [[$this->ali, $this->fiqh, 80], [$this->bilal, $this->fiqh, 90], [$this->bilal, $this->sarf, 70]]);
    ($this->publish)($exam, ['incomplete' => true, 'reason' => 'Ali writes Sarf next week']);

    $props = ($this->portal)();
    expect($props['resultsHistory'][0])->status->toBe('incomplete')->percent->toBeNull()->grade->toBeNull()->position->toBeNull()
        ->and($props['resultsHistory'][0]['subjects'][1])->marks->toBeNull()->absent->toBeFalse()
        ->and($props['kpis'])->average->toBeNull()->trend->toBeNull();
    $this->get(route('student.result.print', $exam))->assertOk()->assertSee('Incomplete')->assertSee('Some marks are not entered yet');

    openAs($this->here['owner'], $this->here['tenant']);
    $this->get(route('admin.exams.result-sheet.print', $exam))->assertOk()->assertSee('Incomplete');
    $this->get(route('admin.students.show', [$this->ali, 'tab' => 'results']))->assertInertia(fn (Page $page) => $page->where('results.0.summary.incomplete', true));

    // Nobody is held back or promoted on half a result.
    $places = app(PromotionPlanner::class)->candidates($this->here['owner'], $this->here['now'], $this->class->id, null)->keyBy('name');
    expect($places['Ali']['result'])->toBeNull()->and($places['Bilal']['result'])->not->toBeNull();

    $this->from('/')->post(route('results.internal'), ['roll' => 'R-1', 'reg' => 'REG-1'])
        ->assertSessionHas('result_data', fn (array $data): bool => $data['status'] === 'incomplete' && $data['percent'] === null && $data['exam'] === 'Mid term' && $data['subjects'][1]['marks'] === null);
});

test('Wifaq results stand apart, with their subjects and numbers', function () {
    config(['madrasa.public_tenant_id' => $this->here['tenant']->id]);
    openAs($this->here['owner'], $this->here['tenant']);
    $record = function (Student $student, int $year, string $roll, string $number, string $marks): void {
        $this->post(route('admin.wifaq.store'), ['year' => $year, 'level' => 'mutawassitah', 'student_ids' => [$student->id]])->assertSessionHasNoErrors();
        $this->put(route('admin.wifaq.papers'), ['year' => $year, 'level' => 'mutawassitah', 'papers' => [['id' => null, 'name' => 'Fiqh', 'total' => 100], ['id' => null, 'name' => 'Urdu', 'total' => 100]]])->assertSessionHasNoErrors();
        [$fiqh, $urdu] = WifaqPaper::query()->where('year', $year)->orderBy('position')->pluck('id')->all();
        $entry = WifaqEntry::query()->where('student_id', $student->id)->where('year', $year)->sole();
        $this->put(route('admin.wifaq.save'), ['year' => $year, 'level' => 'mutawassitah', 'rows' => [['id' => $entry->id, 'registration' => $number, 'roll_number' => $roll, 'papers' => [$fiqh => $marks, $urdu => 'absent'], 'grade' => 'جید', 'outcome' => 'supplementary']]])->assertSessionHasNoErrors();
    };
    $publish = fn (int $year) => $this->post(route('admin.wifaq.publish'), ['year' => $year, 'level' => 'mutawassitah', 'publish' => true])->assertSessionHasNoErrors();
    $record($this->ali, 1447, '501', 'W-1', '60');
    $record($this->ali, 1448, '501', 'W-1', '75');
    expect(($this->portal)()['wifaqResults'])->toBe([]);

    openAs($this->here['owner'], $this->here['tenant']);
    $publish(1447);
    $publish(1448);
    $props = ($this->portal)();
    expect($props['resultsHistory'])->toBe([])->and($props['wifaqResults'])->toHaveCount(2);
    expect($props['wifaqResults'][0])->year->toBe(1448)->rollNumber->toBe('501')->registration->toBe('W-1')->obtained->toBe(75)->total->toBe(200)->status->toBe('supplementary')->passed->toBeFalse()
        ->subjects->toBe([['name' => 'Fiqh', 'total' => 100, 'marks' => 75, 'absent' => false], ['name' => 'Urdu', 'total' => 100, 'marks' => null, 'absent' => true]]);

    // The website finds one by its numbers, of the year that was asked for.
    $lookUp = fn (array $more = [], string $reg = 'W-1') => $this->from('/')->post(route('results.wifaq'), ['roll' => '501', 'reg' => $reg, ...$more]);
    $lookUp()->assertSessionHas('wifaq_data', fn (array $data): bool => $data['session'] === '1448' && $data['obtained'] === 75 && count($data['subjects']) === 2 && $data['outcome'] === 'Supplementary');
    $lookUp(['year' => 1447])->assertSessionHas('wifaq_data', fn (array $data): bool => $data['session'] === '1447' && $data['obtained'] === 60);
    $lookUp(['year' => 1446])->assertSessionHas('wifaq_error');
    $lookUp(['year' => 'x'])->assertSessionHasErrors('year');
    $lookUp([], 'W-2')->assertSessionHas('wifaq_error');

    openAs($this->here['owner'], $this->here['tenant']);
    $this->get(route('admin.wifaq.card', WifaqEntry::query()->where('year', 1448)->sole()))->assertOk()->assertSee(['Fiqh', 'Urdu', '75', 'Absent']);
});

test('nothing of another madrasa reaches the portal', function () {
    $exam = ($this->exam)('Mid term', [[$this->ali, $this->fiqh, 80], [$this->ali, $this->sarf, 70], [$this->bilal, $this->fiqh, 90], [$this->bilal, $this->sarf, 70]]);
    ($this->publish)($exam);

    $elsewhere = academy('Elsewhere');
    $class = classIn($elsewhere, 'Ula');
    $stranger = member($elsewhere['tenant'], Tenant::ROLE_STUDENT);
    studentIn($class, 'Stranger', null, ['user_id' => $stranger->id]);
    openAs($stranger, $elsewhere['tenant']);
    $this->get(route('student.results'))->assertInertia(fn (Page $page) => $page->has('resultsHistory', 0)->has('wifaqResults', 0));
    $this->get(route('student.result.print', $exam))->assertNotFound();
    $this->get("/student/result/{$exam->id}/print?student={$this->ali->id}")->assertNotFound();
});
