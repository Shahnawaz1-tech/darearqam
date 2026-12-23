<?php

use App\Models\MadrasaClass;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Homepage\PublicTenant;
use Inertia\Testing\AssertableInertia as Assert;

test('the first steps come from real records and can be hidden by the office', function () {
    $owner = User::factory()->create();
    $madrasa = Tenant::create(['name' => 'New Madrasa']);
    $madrasa->users()->attach($owner->id, ['role' => Tenant::ROLE_OWNER]);
    // Another madrasa's class must not tick this one's step.
    PublicTenant::run(Tenant::create(['name' => 'Old Madrasa']), fn () => MadrasaClass::create(['name' => 'Class A']));
    $this->actingAs($owner);

    $this->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->has('setup', 5)->where('setup.2.key', 'classes')->where('setup.2.done', false));
    PublicTenant::run($madrasa, fn () => MadrasaClass::create(['name' => 'Class B']));
    $this->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->where('setup.2.done', true));

    $this->post(route('admin.setup.dismiss'))->assertRedirect();
    $this->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page->where('setup', null));
});

test('a teacher cannot hide the first steps', function () {
    $teacher = User::factory()->create();
    $madrasa = Tenant::create(['name' => 'New Madrasa']);
    $madrasa->users()->attach($teacher->id, ['role' => Tenant::ROLE_STAFF]);

    $this->actingAs($teacher)->post(route('admin.setup.dismiss'))->assertForbidden();
    expect($madrasa->fresh()->setup_dismissed_at)->toBeNull();
});
