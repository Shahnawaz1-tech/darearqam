<?php

use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentPlacement;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;

/** Two classes now, the same two in the next session, and four students in the first one. */
function promotionCase(array $a): array
{
    $next = ['academic_session_id' => $a['next']->id, 'session' => $a['next']->name];
    $one = classIn($a, 'Class 1');

    return [
        'one' => $one,
        'oneNext' => classIn($a, 'Class 1', $next),
        'twoNext' => classIn($a, 'Class 2', $next),
        'students' => array_map(fn (string $name): Student => studentIn($one, $name), ['Ahmad', 'Bilal', 'Hamza', 'Umar']),
    ];
}

/** @param array<int, string> $outcomes */
function promotionForm(array $a, array $case, array $outcomes, array $change = []): array
{
    return [
        'from_session_id' => $a['now']->id, 'from_class_id' => $case['one']->id, 'to_session_id' => $a['next']->id, 'outcomes' => $outcomes,
        'promote' => ['class_id' => $case['twoNext']->id, 'section_id' => null], 'repeat' => ['class_id' => $case['oneNext']->id, 'section_id' => null],
        'effective_on' => now()->toDateString(), 'reason' => 'End of the year', ...$change,
    ];
}

test('each student goes where the office decided, after the review and the confirmation', function () {
    $a = academy();
    $case = promotionCase($a);
    [$up, $again, $done, $left] = $case['students'];
    $outcomes = [$up->id => 'promote', $again->id => 'repeat', $done->id => 'complete', $left->id => 'withdraw'];

    $response = openAs($a['owner'], $a['tenant'])->post(route('admin.promotions.plan'), promotionForm($a, $case, $outcomes))->assertSessionHasNoErrors();
    $review = (string) $response->headers->get('Location');
    // The plan alone changes nothing.
    expect(StudentPlacement::query()->exists())->toBeFalse()->and($up->refresh()->class_id)->toBe($case['one']->id);

    $this->get($review)->assertOk()->assertInertia(fn (Page $page) => $page->component('admin/promotion-review')->has('review.students', 4)->where('review.totals.promote', 1));
    $this->post($review)->assertSessionHasErrors('confirmed');
    expect(StudentPlacement::query()->exists())->toBeFalse();

    $shown = (string) $this->post($review, ['confirmed' => true])->assertSessionHasNoErrors()->headers->get('Location');
    $this->get($shown)->assertOk()->assertInertia(fn (Page $page) => $page->component('admin/promotion')->has('rows', 4));

    expect($up->refresh()->only(['class_id', 'academic_session_id', 'status']))->toBe(['class_id' => $case['twoNext']->id, 'academic_session_id' => $a['next']->id, 'status' => 'active'])
        ->and($again->refresh()->class_id)->toBe($case['oneNext']->id)
        ->and($done->refresh()->status)->toBe('graduated')
        ->and($left->refresh()->status)->toBe('withdrawn');

    // The old places are still there, closed with what happened.
    $old = StudentEnrollment::query()->where('academic_session_id', $a['now']->id)->pluck('status', 'student_id');
    expect($old->all())->toEqual([$up->id => 'promoted', $again->id => 'repeated', $done->id => 'completed', $left->id => 'withdrawn'])
        ->and(StudentPlacement::query()->distinct()->count('batch_id'))->toBe(1)
        ->and(StudentPlacement::query()->where('kind', 'promoted')->sole()->only(['from_class_id', 'to_class_id', 'created_by']))
        ->toBe(['from_class_id' => $case['one']->id, 'to_class_id' => $case['twoNext']->id, 'created_by' => $a['owner']->id]);

    // Now the session can be closed.
    openAs($a['owner'], $a['tenant'])->post(route('admin.academic-sessions.close', $a['now']), ['confirmed' => true, 'next_session_id' => $a['next']->id])->assertSessionHasNoErrors();
    expect($a['now']->refresh()->closed_at)->not->toBeNull();
});

test('pressing the button twice promotes once', function () {
    $a = academy();
    $case = promotionCase($a);
    $review = (string) openAs($a['owner'], $a['tenant'])->post(route('admin.promotions.plan'), promotionForm($a, $case, [$case['students'][0]->id => 'promote']))->headers->get('Location');

    $this->post($review, ['confirmed' => true])->assertSessionHasNoErrors();
    $this->post($review, ['confirmed' => true])->assertRedirect(str_replace('/review', '', $review));

    expect(StudentPlacement::query()->count())->toBe(1)
        ->and(StudentEnrollment::query()->where('student_id', $case['students'][0]->id)->count())->toBe(2);
});

test('who is not decided stays where they are', function () {
    $a = academy();
    $case = promotionCase($a);
    openAs($a['owner'], $a['tenant'])->post(route('admin.promotions.plan'), promotionForm($a, $case, []))->assertSessionHasErrors('outcomes');

    $review = (string) openAs($a['owner'], $a['tenant'])->post(route('admin.promotions.plan'), promotionForm($a, $case, [$case['students'][0]->id => 'promote']))->headers->get('Location');
    $this->post($review, ['confirmed' => true])->assertSessionHasNoErrors();

    expect(Student::query()->where('class_id', $case['one']->id)->count())->toBe(3);
});

test('a plan that cannot be carried out is refused before anything changes', function (Closure $change, string $field) {
    $a = academy();
    $case = promotionCase($a);
    $ids = array_map(fn (Student $student): int => $student->id, $case['students']);
    $form = promotionForm($a, $case, [$ids[0] => 'promote', $ids[1] => 'promote'], $change($a, $case, $ids));

    openAs($a['owner'], $a['tenant'])->post(route('admin.promotions.plan'), $form)->assertSessionHasErrors($field);
    expect(StudentPlacement::query()->exists())->toBeFalse()->and(StudentEnrollment::query()->where('status', '!=', 'active')->exists())->toBeFalse();
})->with([
    'too few seats' => [function ($a, $case) {
        $case['twoNext']->update(['capacity' => 1]);

        return [];
    }, 'capacity'],
    'no class to go to' => [fn () => ['promote' => ['class_id' => null, 'section_id' => null]], 'promote.class_id'],
    'a class that is not in that session' => [fn ($a, $case) => ['promote' => ['class_id' => $case['one']->id, 'section_id' => null]], 'promote.class_id'],
    'repeating in the same session' => [fn ($a, $case, $ids) => ['to_session_id' => $a['now']->id, 'outcomes' => [$ids[0] => 'repeat'], 'repeat' => ['class_id' => $case['one']->id, 'section_id' => null]], 'to_session_id'],
    'an unknown decision' => [fn ($a, $case, $ids) => ['outcomes' => [$ids[0] => 'expel']], 'outcomes.*'],
    'a student of another class' => [fn ($a, $case) => ['outcomes' => [studentIn(classIn($a, 'Class 3'), 'Zaid')->id => 'promote']], 'outcomes'],
    'a student who is there already' => [function ($a, $case, $ids) {
        StudentEnrollment::create(['student_id' => $ids[0], 'class_id' => $case['twoNext']->id, 'academic_session_id' => $a['next']->id, 'academic_year' => $a['next']->name, 'started_at' => now()->toDateString(), 'status' => 'transferred']);
        // Written only for this check, so the test below counts the open places alone.
        StudentEnrollment::query()->where('status', 'transferred')->update(['status' => 'active']);

        return [];
    }, 'outcomes'],
]);

test('a branch admin promotes only students of the own branch', function () {
    $a = academy();
    $next = ['academic_session_id' => $a['next']->id, 'session' => $a['next']->name];
    $make = function (string $branch) use ($a, $next): array {
        $one = classIn($a, "{$branch} 1", ['branch_id' => $a[$branch]->id]);

        return ['one' => $one, 'oneNext' => classIn($a, "{$branch} 1", ['branch_id' => $a[$branch]->id, ...$next]), 'twoNext' => classIn($a, "{$branch} 2", ['branch_id' => $a[$branch]->id, ...$next]), 'students' => [studentIn($one, "{$branch} student")]];
    };
    [$north, $south] = [$make('north'), $make('south')];
    $plan = fn (array $case, array $change = []) => openAs($a['northAdmin'], $a['tenant'])->post(route('admin.promotions.plan'), promotionForm($a, $case, [$case['students'][0]->id => 'promote'], $change));

    $plan($south)->assertForbidden();
    // A student of the other branch slipped into a plan of the own class.
    $plan($north, ['outcomes' => [$south['students'][0]->id => 'promote']])->assertSessionHasErrors('outcomes');
    // The own student into a class of the other branch.
    expect($plan($north, ['promote' => ['class_id' => $south['twoNext']->id, 'section_id' => null]])->status())->toBeIn([302, 403]);
    openAs($a['northAdmin'], $a['tenant'])->get(route('admin.promotions.index', ['from_class_id' => $south['one']->id]))->assertNotFound();
    expect(StudentPlacement::query()->exists())->toBeFalse();

    $review = (string) $plan($north)->assertSessionHasNoErrors()->headers->get('Location');
    $batch = (string) $this->post($review, ['confirmed' => true])->assertSessionHasNoErrors()->headers->get('Location');
    expect($north['students'][0]->refresh()->class_id)->toBe($north['twoNext']->id)->and($south['students'][0]->refresh()->class_id)->toBe($south['one']->id);

    // The other branch does not see what happened here.
    openAs(member($a['tenant'], Tenant::ROLE_BRANCH_ADMIN, $a['south']), $a['tenant'])->get($batch)->assertNotFound();
});

test('a plan belongs to the person and the madrasa that made it', function () {
    $a = academy();
    $case = promotionCase($a);
    $review = (string) openAs($a['owner'], $a['tenant'])->post(route('admin.promotions.plan'), promotionForm($a, $case, [$case['students'][0]->id => 'promote']))->headers->get('Location');
    $this->flushSession();

    openAs(member($a['tenant'], Tenant::ROLE_ADMIN), $a['tenant'])->post($review, ['confirmed' => true])->assertSessionHasErrors('outcomes');
    expect(StudentPlacement::query()->exists())->toBeFalse();
});

test('teachers, students and parents cannot promote', function (string $role) {
    $a = academy();
    $case = promotionCase($a);

    openAs(member($a['tenant'], $role), $a['tenant'])->post(route('admin.promotions.plan'), promotionForm($a, $case, [$case['students'][0]->id => 'promote']))->assertForbidden();
    expect(DB::table('student_placements')->count())->toBe(0)->and(MadrasaClass::query()->count())->toBe(3);
})->with([Tenant::ROLE_STAFF, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT, Tenant::ROLE_ACCOUNTANT]);
