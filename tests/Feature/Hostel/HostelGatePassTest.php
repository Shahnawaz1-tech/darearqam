<?php

use App\Models\Hostel;
use App\Models\HostelGatePass;
use App\Models\HostelResidency;
use App\Models\HostelRoom;
use Inertia\Testing\AssertableInertia as Assert;

test('a resident can leave on a pass and return before receiving another', function () {
    $school = moneyMadrasa('Gate passes');
    $student = $school['main']['student'];
    openAs($school['owner'], $school['tenant']);
    $hostel = Hostel::create(['name' => 'Hostel', 'gender' => 'male']);
    $room = HostelRoom::create(['hostel_id' => $hostel->id, 'name' => '1', 'beds' => 2]);
    HostelResidency::create([
        'hostel_id' => $hostel->id, 'room_id' => $room->id, 'student_id' => $student->id,
        'joined_on' => today()->subDay()->toDateString(), 'current_key' => $student->id,
    ]);

    $data = ['student_id' => $student->id, 'expected_on' => today()->toDateString(), 'reason' => 'Family visit'];
    $this->post(route('hostel.gate-passes.store', $hostel), $data)->assertSessionHasNoErrors();
    $pass = HostelGatePass::sole();
    $this->post(route('hostel.gate-passes.store', $hostel), $data)->assertSessionHasErrors('student_id');
    $this->get(route('hostel.gate-passes.show', $hostel))->assertInertia(fn (Assert $page) => $page
        ->component('hostel/gate-passes')->where('residents.0.out', true)->where('passes.total', 1));

    $this->post(route('hostel.gate-passes.return', [$hostel, $pass]))->assertSessionHasNoErrors();
    expect($pass->fresh()->returned_at)->not->toBeNull()->and($pass->fresh()->open_student_id)->toBeNull();
    $this->post(route('hostel.gate-passes.store', $hostel), $data)->assertSessionHasNoErrors();
    expect(HostelGatePass::count())->toBe(2);
});
