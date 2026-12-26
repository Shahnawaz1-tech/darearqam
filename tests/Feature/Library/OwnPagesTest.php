<?php

use App\Models\Hostel;
use App\Models\HostelResidency;
use App\Models\HostelRoom;
use App\Models\LibraryBook;
use App\Models\LibraryCopy;
use App\Models\LibraryLibrarian;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Services\LibraryLending;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2026-12-20 10:00:00');
    $this->mine = moneyMadrasa('Mine');
    $this->tenant = $this->mine['tenant'];
    $this->student = $this->mine['main']['student'];
    $this->account = member($this->tenant, Tenant::ROLE_STUDENT);
    $this->student->update(['user_id' => $this->account->id]);
    $this->parent = member($this->tenant, Tenant::ROLE_PARENT);
    StudentGuardian::create(['student_id' => $this->student->id, 'user_id' => $this->parent->id, 'name' => 'Father', 'relationship' => 'father']);
});

/** The permissions the menu is built from, as this person. */
function permissionsOf($user, Tenant $tenant): array
{
    $can = [];
    openAs($user, $tenant)->get(route('dashboard'));
    openAs($user, $tenant)->get(route('profile.edit'))->assertInertia(function (Assert $page) use (&$can): void {
        $can = $page->toArray()['props']['auth']['can'];
    });

    return array_keys(array_filter($can));
}

function stayAndLoan(): void
{
    $hostel = Hostel::create(['name' => 'Boys', 'gender' => 'male']);
    $room = HostelRoom::create(['hostel_id' => $hostel->id, 'name' => '4', 'beds' => 2]);
    $student = test()->student;
    HostelResidency::create(['hostel_id' => $hostel->id, 'room_id' => $room->id, 'student_id' => $student->id, 'joined_on' => '2026-12-01', 'current_key' => $student->id]);
    $book = LibraryBook::create(['title' => 'Nahw Meer']);
    $copy = LibraryCopy::create(['book_id' => $book->id, 'number' => 'K-1', 'status' => 'available']);
    app(LibraryLending::class)->issue($copy, ['student_id' => $student->id, 'user_id' => null, 'name' => $student->name], '2026-12-01', '2026-12-10', test()->mine['owner']);
}

test('students see their room and books, and parents their child\'s room', function (): void {
    expect(permissionsOf($this->account, $this->tenant))->not->toContain('hostel.own', 'library.own')
        ->and(permissionsOf($this->parent, $this->tenant))->not->toContain('hostel.own');
    stayAndLoan();

    expect(permissionsOf($this->account, $this->tenant))->toContain('hostel.own', 'library.own')->not->toContain('hostel.work', 'library.work');
    openAs($this->account, $this->tenant)->get(route('my.hostel'))->assertInertia(fn (Assert $page) => $page->component('my-hostel')
        ->has('stays', 1)->where('stays.0.room', '4'));
    $this->get(route('my.library'))->assertInertia(fn (Assert $page) => $page->component('my-library')
        ->where('rows.total', 1)->where('rows.data.0.late', true));
    $this->get(route('hostel.index'))->assertForbidden();
    $this->get(route('library.index'))->assertForbidden();

    expect(permissionsOf($this->parent, $this->tenant))->toContain('hostel.own')->not->toContain('library.own');
    openAs($this->parent, $this->tenant)->get(route('my.hostel'))->assertInertia(fn (Assert $page) => $page->has('stays', 1));
    $this->get(route('my.library'))->assertForbidden();

    openAs(member($this->tenant, Tenant::ROLE_PARENT), $this->tenant)->get(route('my.hostel'))
        ->assertInertia(fn (Assert $page) => $page->has('stays', 0));
    openAs(member($this->tenant, Tenant::ROLE_STUDENT), $this->tenant)->get(route('my.library'))
        ->assertInertia(fn (Assert $page) => $page->where('rows.total', 0));
});

test('the menu offers hostel and library work to those who were given it', function (): void {
    $staff = member($this->tenant, Tenant::ROLE_STAFF);
    expect(permissionsOf($staff, $this->tenant))->not->toContain('hostel.work', 'library.work')
        ->and(permissionsOf($this->mine['owner'], $this->tenant))->toContain('hostel.work', 'library.work');

    openAs($this->mine['owner'], $this->tenant)->get(route('dashboard'));
    Hostel::create(['name' => 'Boys', 'gender' => 'male', 'warden_id' => $staff->id]);
    LibraryLibrarian::create(['user_id' => $staff->id]);

    expect(permissionsOf($staff, $this->tenant))->toContain('hostel.work', 'library.work');
});
