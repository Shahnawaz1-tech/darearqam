<?php

use App\Models\Hostel;
use App\Models\HostelPrayerAttendance;
use App\Models\HostelPrayerChange;
use App\Models\HostelResidency;
use App\Models\HostelRoom;
use Inertia\Testing\AssertableInertia as Assert;

test('prayer marks are kept per day and prayer with correction history', function () {
    $school = moneyMadrasa('Prayer attendance');
    $student = $school['main']['student'];
    openAs($school['owner'], $school['tenant']);
    $hostel = Hostel::create(['name' => 'Hostel', 'gender' => 'male']);
    $room = HostelRoom::create(['hostel_id' => $hostel->id, 'name' => '1', 'beds' => 2]);
    HostelResidency::create([
        'hostel_id' => $hostel->id, 'room_id' => $room->id, 'student_id' => $student->id,
        'joined_on' => today()->subDay()->toDateString(), 'current_key' => $student->id,
    ]);
    $day = today()->toDateString();
    $mark = ['day' => $day, 'prayer' => 'fajr', 'marks' => [['student_id' => $student->id, 'status' => 'present']]];
    $this->post(route('hostel.prayer-attendance.store', $hostel), $mark)->assertSessionHasNoErrors();
    $this->post(route('hostel.prayer-attendance.store', $hostel), $mark)->assertSessionHasNoErrors();
    expect(HostelPrayerChange::count())->toBe(0);

    $mark['marks'][0]['status'] = 'excused';
    $this->post(route('hostel.prayer-attendance.store', $hostel), $mark)->assertSessionHasNoErrors();
    expect(HostelPrayerAttendance::sole()->status)->toBe('excused')
        ->and(HostelPrayerChange::sole()->old_status)->toBe('present');
    $this->get(route('hostel.prayer-attendance.show', [$hostel, 'day' => $day, 'prayer' => 'fajr']))
        ->assertInertia(fn (Assert $page) => $page->component('hostel/prayer-attendance')
            ->where('rows.0.status', 'excused')->where('rows.0.changes.0.status', 'present'));

    $mark['prayer'] = 'isha';
    $this->post(route('hostel.prayer-attendance.store', $hostel), $mark)->assertSessionHasNoErrors();
    expect(HostelPrayerAttendance::count())->toBe(2);
});
