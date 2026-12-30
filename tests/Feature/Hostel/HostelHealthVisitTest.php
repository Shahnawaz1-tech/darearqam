<?php

use App\Models\Hostel;
use App\Models\HostelHealthVisit;
use App\Models\HostelResidency;
use App\Models\HostelRoom;
use Inertia\Testing\AssertableInertia as Assert;

test('health visits track and complete follow-ups', function () {
    $school = moneyMadrasa('Health visits');
    $student = $school['main']['student'];
    openAs($school['owner'], $school['tenant']);
    $hostel = Hostel::create(['name' => 'Hostel', 'gender' => 'male']);
    $room = HostelRoom::create(['hostel_id' => $hostel->id, 'name' => '1', 'beds' => 2]);
    HostelResidency::create([
        'hostel_id' => $hostel->id, 'room_id' => $room->id, 'student_id' => $student->id,
        'joined_on' => today()->subDay()->toDateString(), 'current_key' => $student->id,
    ]);
    $data = [
        'student_id' => $student->id, 'visited_on' => today()->toDateString(),
        'category' => 'routine', 'follow_up_on' => today()->addDay()->toDateString(),
    ];
    $this->post(route('hostel.health-visits.store', $hostel), $data)->assertSessionHasNoErrors();
    $visit = HostelHealthVisit::sole();
    $this->get(route('hostel.health-visits.show', [$hostel, 'pending' => 1]))
        ->assertInertia(fn (Assert $page) => $page->component('hostel/health-visits')->where('visits.total', 1));
    $this->post(route('hostel.health-visits.complete', [$hostel, $visit]))->assertSessionHasNoErrors();
    expect($visit->fresh()->completed_on)->not->toBeNull();
    $this->get(route('hostel.health-visits.show', [$hostel, 'pending' => 1]))
        ->assertInertia(fn (Assert $page) => $page->where('visits.total', 0));
});
