<?php

use App\Models\Hostel;
use App\Models\HostelResidency;
use App\Models\HostelRollCall;
use App\Models\HostelRoom;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\Tenant;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    $this->boy = $this->mine['main']['student'];
    $this->boy->update(['gender' => 'male']);
    openAs($this->mine['owner'], $this->mine['tenant']);
});

/** @return array{hostel: Hostel, room: HostelRoom} */
function hostelWith(array $hostel = [], int $beds = 2): array
{
    $hostel = Hostel::create(['name' => 'Boys hostel', 'gender' => 'male', ...$hostel]);
    $room = HostelRoom::create(['hostel_id' => $hostel->id, 'name' => '1', 'beds' => $beds]);

    return compact('hostel', 'room');
}

function boyCalled(string $name, array $more = []): Student
{
    return Student::create(['name' => $name, 'status' => 'active', 'gender' => 'male', 'admission_date' => '2026-01-05', ...$more]);
}

function giveBed(Hostel $hostel, HostelRoom $room, Student $student, string $day = '2026-12-01')
{
    return test()->post(route('hostel.residents.store', $hostel), ['student_id' => $student->id, 'room_id' => $room->id, 'joined_on' => $day]);
}

/** A stay written without the screen, for another madrasa's records. */
function giveBedDirect(HostelRoom $room, Student $student): void
{
    owned(Tenant::findOrFail($room->getAttribute('tenant_id')), HostelResidency::class, [
        'hostel_id' => $room->hostel_id, 'room_id' => $room->id, 'student_id' => $student->id,
        'joined_on' => '2026-12-01', 'current_key' => $student->id,
    ]);
}

test('an admin sets up a hostel and each student has one bed at a time', function (): void {
    $this->post(route('hostel.store'), ['name' => 'Boys hostel', 'gender' => 'male', 'is_active' => true])->assertSessionHasNoErrors();
    $this->post(route('hostel.store'), ['name' => 'Boys hostel', 'gender' => 'male'])->assertSessionHasErrors('name');
    $hostel = Hostel::sole();
    $this->post(route('hostel.rooms.store', $hostel), ['name' => '1', 'beds' => 1])->assertSessionHasNoErrors();
    $this->post(route('hostel.rooms.store', $hostel), ['name' => '2', 'beds' => 2])->assertSessionHasNoErrors();
    [$one, $two] = HostelRoom::orderBy('name')->get()->all();

    giveBed($hostel, $one, $this->boy)->assertSessionHasNoErrors();
    giveBed($hostel, $two, $this->boy)->assertSessionHasErrors('student_id');
    giveBed($hostel, $one, boyCalled('Second'))->assertSessionHasErrors('room_id');
    giveBed($hostel, $two, boyCalled('Girl', ['gender' => 'female']))->assertSessionHasErrors('student_id');
    giveBed($hostel, $two, boyCalled('Left', ['status' => 'left']))->assertSessionHasErrors('student_id');
    giveBed($hostel, $two, boyCalled('Tomorrow'), '2026-12-21')->assertSessionHasErrors('joined_on');

    expect(HostelResidency::sole())->student_id->toBe($this->boy->id)->recorded_by_name->toBe($this->mine['owner']->name);
    $this->get(route('hostel.index'))->assertInertia(fn (Assert $page) => $page->component('hostel/index')
        ->where('hostels.0.residents', 1)->where('hostels.0.beds', 3)->where('hostels.0.rooms', 2));
    $this->get(route('hostel.show', $hostel))->assertInertia(fn (Assert $page) => $page->component('hostel/show')
        ->where('rooms.0.taken', 1)->where('rooms.0.residents.0.student.name', $this->boy->name));
});

test('moving and leaving keep the history', function (): void {
    ['hostel' => $hostel, 'room' => $room] = hostelWith();
    $other = HostelRoom::create(['hostel_id' => $hostel->id, 'name' => '2', 'beds' => 1]);
    giveBed($hostel, $room, $this->boy);
    $stay = HostelResidency::sole();

    $this->post(route('hostel.residents.move', $stay), ['room_id' => $room->id, 'day' => '2026-12-10'])->assertSessionHasErrors('room_id');
    $this->post(route('hostel.residents.move', $stay), ['room_id' => $other->id, 'day' => '2026-11-30'])->assertSessionHasErrors('day');
    $this->post(route('hostel.residents.move', $stay), ['room_id' => $other->id, 'day' => '2026-12-10'])->assertSessionHasNoErrors();
    $this->post(route('hostel.residents.leave', $stay), ['left_on' => '2026-12-15'])->assertSessionHasErrors('message');

    $now = HostelResidency::query()->current()->sole();
    expect($now->room_id)->toBe($other->id)->and($stay->fresh())->left_on->toStartWith('2026-12-10')->current_key->toBeNull();

    $this->post(route('hostel.residents.leave', $now), ['left_on' => '2026-12-18', 'reason' => 'Went home'])->assertSessionHasNoErrors();
    giveBed($hostel, $room, $this->boy, '2026-12-01')->assertSessionHasErrors('joined_on');
    giveBed($hostel, $room, $this->boy, '2026-12-19')->assertSessionHasNoErrors();

    expect(HostelResidency::count())->toBe(3);
    $this->get(route('hostel.show', [$hostel, 'search' => 'nobody']))->assertInertia(fn (Assert $page) => $page
        ->where('past.total', 0)->has('rooms.0.residents', 0));
    $this->get(route('hostel.show', $hostel))->assertInertia(fn (Assert $page) => $page->where('past.total', 2));
});

test('a hostel or room with history is closed, not deleted', function (): void {
    ['hostel' => $hostel, 'room' => $room] = hostelWith();
    $empty = HostelRoom::create(['hostel_id' => $hostel->id, 'name' => '2', 'beds' => 1]);
    giveBed($hostel, $room, $this->boy);
    $form = ['name' => $hostel->name, 'gender' => 'male', 'is_active' => true];

    $this->put(route('hostel.rooms.update', $room), ['name' => '1', 'beds' => 0])->assertSessionHasErrors('beds');
    $this->put(route('hostel.update', $hostel), [...$form, 'gender' => 'female'])->assertSessionHasErrors('gender');
    $this->put(route('hostel.update', $hostel), [...$form, 'is_active' => false])->assertSessionHasErrors('is_active');
    $this->delete(route('hostel.destroy', $hostel))->assertSessionHasErrors('message');
    $this->delete(route('hostel.rooms.destroy', $room))->assertSessionHasErrors('message');
    $this->delete(route('hostel.rooms.destroy', $empty))->assertSessionHasNoErrors();

    $this->post(route('hostel.residents.leave', HostelResidency::sole()), ['left_on' => '2026-12-19']);
    $this->put(route('hostel.update', $hostel), [...$form, 'is_active' => false])->assertSessionHasNoErrors();
    giveBed($hostel, $room, $this->boy, '2026-12-20')->assertSessionHasErrors('room_id');

    $unused = Hostel::create(['name' => 'Unused', 'gender' => 'female']);
    HostelRoom::create(['hostel_id' => $unused->id, 'name' => '1', 'beds' => 1]);
    $this->delete(route('hostel.destroy', $unused))->assertRedirect(route('hostel.index'));
    expect(Hostel::count())->toBe(1);
});

test('a warden takes the roll of their own hostel and moves students, but does not admit or remove them', function (): void {
    $warden = member($this->mine['tenant'], Tenant::ROLE_STAFF);
    ['hostel' => $hostel, 'room' => $room] = hostelWith(['warden_id' => $warden->id]);
    ['hostel' => $second] = hostelWith(['name' => 'Second hostel']);
    $other = HostelRoom::create(['hostel_id' => $hostel->id, 'name' => '2', 'beds' => 1]);
    giveBed($hostel, $room, $this->boy);
    $stay = HostelResidency::sole();

    openAs($warden, $this->mine['tenant']);
    $this->get(route('hostel.index'))->assertInertia(fn (Assert $page) => $page->has('hostels', 1)->where('canManage', false)->has('staff', 0));
    $this->get(route('hostel.show', $second))->assertForbidden();
    $this->get(route('hostel.roll-call.show', $second))->assertForbidden();
    giveBed($hostel, $other, boyCalled('New'))->assertForbidden();
    $this->post(route('hostel.residents.leave', $stay), ['left_on' => '2026-12-20'])->assertForbidden();
    $this->post(route('hostel.rooms.store', $hostel), ['name' => '3', 'beds' => 1])->assertForbidden();
    $this->post(route('hostel.store'), ['name' => 'Mine', 'gender' => 'male'])->assertForbidden();

    $mark = fn (string $status, array $more = []) => $this->post(route('hostel.roll-call.store', $hostel), [
        'night' => '2026-12-20', 'marks' => [['student_id' => $this->boy->id, 'status' => $status, ...$more]],
    ]);
    $mark('asleep')->assertSessionHasErrors('marks.0.status');
    $mark('present')->assertSessionHasNoErrors();
    $mark('present')->assertSessionHasNoErrors();
    expect(HostelRollCall::sole()->changes)->toHaveCount(0);
    $mark('missing', ['note' => 'Not in the room'])->assertSessionHasNoErrors();
    expect(HostelRollCall::sole())->status->toBe('missing')->note->toBe('Not in the room')
        ->and(HostelRollCall::sole()->changes()->sole()->old_status)->toBe('present');
    $this->get(route('hostel.roll-call.show', $hostel))->assertInertia(fn (Assert $page) => $page->component('hostel/roll-call')
        ->where('rows.0.status', 'missing')->where('rows.0.corrected', true));

    $this->post(route('hostel.roll-call.store', $hostel), ['night' => '2026-11-30', 'marks' => [['student_id' => $this->boy->id, 'status' => 'present']]])
        ->assertSessionHasErrors('marks');
    $this->post(route('hostel.roll-call.store', $hostel), ['night' => '2026-12-21', 'marks' => [['student_id' => $this->boy->id, 'status' => 'present']]])
        ->assertSessionHasErrors('night');
    $this->post(route('hostel.residents.move', $stay), ['room_id' => $other->id, 'day' => '2026-12-20'])->assertSessionHasNoErrors();

    openAs(member($this->mine['tenant'], Tenant::ROLE_STAFF), $this->mine['tenant']);
    $this->get(route('hostel.index'))->assertForbidden();
    $this->get(route('hostel.show', $hostel))->assertForbidden();
    openAs($this->boy->user ?? member($this->mine['tenant'], Tenant::ROLE_STUDENT), $this->mine['tenant']);
    $this->get(route('hostel.index'))->assertForbidden();
});

test('a branch admin works with the hostels and students of their branch only', function (): void {
    ['hostel' => $main, 'room' => $mainRoom] = hostelWith(['name' => 'Main', 'branch_id' => $this->mine['main']['branch']->id]);
    ['hostel' => $second] = hostelWith(['name' => 'Second', 'branch_id' => $this->mine['second']['branch']->id]);
    $secondBoy = $this->mine['second']['student'];
    $secondBoy->update(['gender' => 'male']);
    giveBed($main, $mainRoom, $secondBoy)->assertSessionHasErrors('student_id');

    openAs($this->mine['main']['admin'], $this->mine['tenant']);
    $this->get(route('hostel.index'))->assertInertia(fn (Assert $page) => $page->has('hostels', 1)->where('hostels.0.name', 'Main')->has('branches', 0));
    $this->get(route('hostel.show', $second))->assertForbidden();
    $this->post(route('hostel.rooms.store', $second), ['name' => '9', 'beds' => 1])->assertForbidden();
    $this->post(route('hostel.store'), ['name' => 'Third', 'gender' => 'male', 'branch_id' => $this->mine['second']['branch']->id])->assertSessionHasNoErrors();
    expect(Hostel::where('name', 'Third')->value('branch_id'))->toBe($this->mine['main']['branch']->id);
    $this->post(route('hostel.store'), ['name' => 'Fourth', 'gender' => 'male', 'warden_id' => $this->mine['second']['admin']->id])
        ->assertSessionHasErrors('warden_id');
});

test('another madrasa cannot be reached', function (): void {
    ['hostel' => $mine, 'room' => $myRoom] = hostelWith(['name' => 'Mine']);
    $other = moneyMadrasa('Other');
    ['hostel' => $theirs, 'room' => $theirRoom] = hostelWith(['name' => 'Theirs']);
    $theirBoy = $other['main']['student'];
    $theirBoy->update(['gender' => 'male']);
    giveBedDirect($theirRoom, $theirBoy);
    $theirStay = HostelResidency::sole();
    $stranger = User::factory()->create();

    openAs($this->mine['owner'], $this->mine['tenant']);
    $this->get(route('hostel.index'))->assertInertia(fn (Assert $page) => $page->has('hostels', 1));
    $this->get(route('hostel.show', $theirs))->assertNotFound();
    $this->put(route('hostel.rooms.update', $theirRoom), ['name' => 'x', 'beds' => 1])->assertNotFound();
    $this->delete(route('hostel.destroy', $theirs))->assertNotFound();
    $this->post(route('hostel.residents.leave', $theirStay), ['left_on' => '2026-12-20'])->assertNotFound();
    giveBed($mine, $theirRoom, $this->boy)->assertSessionHasErrors('room_id');
    giveBed($mine, $myRoom, $theirBoy)->assertSessionHasErrors('student_id');
    $this->put(route('hostel.update', $mine), ['name' => 'Mine', 'gender' => 'male', 'warden_id' => $stranger->id])->assertSessionHasErrors('warden_id');
    $this->put(route('hostel.update', $mine), ['name' => 'Mine', 'gender' => 'male', 'branch_id' => $other['main']['branch']->id])->assertSessionHasErrors('branch_id');
    $this->post(route('hostel.roll-call.store', $mine), ['night' => '2026-12-20', 'marks' => [['student_id' => $theirBoy->id, 'status' => 'present']]])
        ->assertSessionHasErrors('marks');
});

test('a fee for residents joins the challan of those who lived there that month', function (): void {
    ['hostel' => $hostel, 'room' => $room] = hostelWith(beds: 10);
    $leftEarlier = boyCalled('Left in November');
    $mistake = boyCalled('Added by mistake');
    $wentHome = boyCalled('Left this month');
    boyCalled('Day scholar');
    giveBed($hostel, $room, $this->boy, '2026-12-01');
    foreach ([[$leftEarlier, '2026-11-01', '2026-11-20'], [$mistake, '2026-12-05', '2026-12-05'], [$wentHome, '2026-12-02', '2026-12-09']] as [$student, $from, $to]) {
        giveBed($hostel, $room, $student, $from)->assertSessionHasNoErrors();
        $this->post(route('hostel.residents.leave', HostelResidency::where('student_id', $student->id)->sole()), ['left_on' => $to])->assertSessionHasNoErrors();
    }

    $this->post(route('admin.fees.structures.store'), ['name' => 'Food', 'amount' => 3000, 'frequency' => 'monthly', 'starts_on' => '2026-01-01', 'hostel_only' => true])
        ->assertSessionHasNoErrors();
    $this->post(route('admin.fees.challans.store'), ['month' => '2026-12', 'due_date' => '2026-12-10'])->assertSessionHasNoErrors();

    expect(StudentFeeInvoice::pluck('student_id')->sort()->values()->all())
        ->toBe(collect([$this->boy->id, $wentHome->id])->sort()->values()->all());
});
