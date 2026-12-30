<?php

use App\Models\Hostel;
use App\Models\HostelResidency;
use App\Models\HostelRoom;
use App\Models\HostelVisit;
use Inertia\Testing\AssertableInertia as Assert;

test('visitor arrival and departure appear in the hostel register', function () {
    $school = moneyMadrasa('Visitor register');
    $student = $school['main']['student'];
    openAs($school['owner'], $school['tenant']);
    $hostel = Hostel::create(['name' => 'Hostel', 'gender' => 'male']);
    $room = HostelRoom::create(['hostel_id' => $hostel->id, 'name' => '1', 'beds' => 2]);
    HostelResidency::create([
        'hostel_id' => $hostel->id, 'room_id' => $room->id, 'student_id' => $student->id,
        'joined_on' => today()->subDay()->toDateString(), 'current_key' => $student->id,
    ]);

    $this->post(route('hostel.visits.store', $hostel), [
        'student_id' => $student->id, 'visitor_name' => 'Family visitor', 'relationship' => 'Father',
    ])->assertSessionHasNoErrors();
    $visit = HostelVisit::sole();
    $this->get(route('hostel.visits.show', [$hostel, 'present' => 1]))->assertInertia(fn (Assert $page) => $page
        ->component('hostel/visits')->where('visits.total', 1)->where('visits.data.0.visitor', 'Family visitor'));

    $this->post(route('hostel.visits.depart', [$hostel, $visit]))->assertSessionHasNoErrors();
    expect($visit->fresh()->departed_at)->not->toBeNull();
    $this->get(route('hostel.visits.show', [$hostel, 'present' => 1]))->assertInertia(fn (Assert $page) => $page->where('visits.total', 0));
    $this->get(route('hostel.visits.show', $hostel))->assertInertia(fn (Assert $page) => $page->where('visits.total', 1));
});
