<?php

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Academics\TeacherAssignments;
use App\Services\HomepageSettings;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->here = academy('Settings Academy');
    $this->madrasa = $this->here['tenant'];
});

test('the settings page counts what belongs to this madrasa only', function () {
    Branch::query()->withoutGlobalScopes()->whereKey($this->here['south']->id)->update(['is_active' => false]);
    User::factory()->create(['registration_status' => 'pending', 'registration_role' => Tenant::ROLE_PARENT, 'registration_tenant_id' => $this->madrasa->id]);
    $class = classIn($this->here, 'Hifz', ['class_teacher_id' => $this->here['teacher']->id]);
    sectionIn($class, 'A');
    subjectIn($class, 'Tajweed');
    app(TeacherAssignments::class)->sync($class, null);
    $elsewhere = Tenant::create(['name' => 'Elsewhere']);
    member($elsewhere, Tenant::ROLE_STAFF);
    Branch::query()->create(['tenant_id' => $elsewhere->id, 'name' => 'Not ours', 'is_active' => true]);
    User::factory()->create(['registration_status' => 'pending', 'registration_role' => Tenant::ROLE_PARENT, 'registration_tenant_id' => $elsewhere->id]);

    openAs($this->here['owner'], $this->madrasa)->get(route('admin.settings.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/settings/index')
            ->where('now.branches', 1)->where('now.users', 4)->where('now.waiting', 1)->where('now.session', '2026-27')
            ->where('now.classes', 1)->where('now.sections', 1)->where('now.subjects', 1)->where('now.teachers', 1)->where('now.lessons', 0)->where('now.papers', 0)
            ->where('missing', ['logo', 'phone', 'address', 'city', 'prayer']));
});

test('what is filled in is no longer asked for', function () {
    $details = [
        'name' => 'Settings Academy', 'timezone' => 'Asia/Karachi', 'contact_phone' => '042 1234567', 'whatsapp' => '0300 1234567', 'city' => 'Lahore', 'address' => 'Mall Road',
        'prayer' => [...app(HomepageSettings::class)->get()['prayer'], 'city' => ['en' => 'Lahore', 'ur' => 'لاہور', 'ar' => ''], 'latitude' => 31.5204, 'longitude' => 74.3587],
    ];
    openAs($this->here['owner'], $this->madrasa)->patch(route('admin.settings.update'), $details)->assertSessionHasNoErrors();

    $this->get(route('admin.settings.index'))->assertInertia(fn (Assert $page) => $page->where('missing', ['logo'])->where('now.city', 'Lahore'));
    $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->component('admin/settings/branding')
        ->where('settings.city', 'Lahore')->where('settings.whatsapp', fn (?string $number): bool => filled($number))
        ->where('prayer.latitude', 31.5204)->has('today.times', 5));

    // Refused as a whole: nothing of it is saved.
    $this->patch(route('admin.settings.update'), [...$details, 'city' => 'Multan', 'whatsapp' => '12'])->assertSessionHasErrors('whatsapp');
    $this->patch(route('admin.settings.update'), [...$details, 'city' => 'Multan', 'prayer' => [...$details['prayer'], 'latitude' => 300]])->assertSessionHasErrors('prayer.latitude');
    expect($this->madrasa->refresh()->city)->toBe('Lahore');
});

test('only an owner or admin opens the settings', function () {
    openAs(member($this->madrasa, Tenant::ROLE_ADMIN), $this->madrasa)->get(route('admin.settings.index'))->assertOk();
    $others = [$this->here['northAdmin'], ...array_map(fn (string $role): User => member($this->madrasa, $role), [
        Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_COMPUTER_OPERATOR, Tenant::ROLE_STAFF, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT,
    ])];
    foreach ($others as $person) {
        openAs($person, $this->madrasa)->get(route('admin.settings.index'))->assertForbidden();
        $this->patch(route('admin.settings.update'), ['name' => 'Taken over', 'timezone' => 'Asia/Karachi'])->assertForbidden();
    }
    expect($this->madrasa->refresh()->name)->toBe('Settings Academy');
});
