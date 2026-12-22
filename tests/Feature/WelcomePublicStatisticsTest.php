<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('public welcome statistics and departments reflect admin-managed records for the configured madrasa only', function () {
    $publicTenant = Tenant::create(['name' => 'Public Madrasa']);
    $otherTenant = Tenant::create(['name' => 'Other Madrasa']);

    foreach ([
        [$publicTenant, 'Hifz A', 'hifz', true],
        [$publicTenant, 'Hifz B', 'hifz', true],
        [$publicTenant, 'Nazra A', 'nazra', true],
        [$publicTenant, 'Closed Class', 'general', false],
        [$otherTenant, 'Other Class', 'modern', true],
    ] as [$tenant, $name, $type, $active]) {
        DB::table('classes')->insert([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'type' => $type,
            'session' => '2026',
            'is_active' => $active,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    foreach ([[$publicTenant, 'Student One'], [$publicTenant, 'Student Two'], [$otherTenant, 'Other Student']] as [$tenant, $name]) {
        DB::table('students')->insert([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    foreach ([[$publicTenant, Tenant::ROLE_STAFF], [$publicTenant, Tenant::ROLE_STAFF], [$publicTenant, Tenant::ROLE_MEMBER], [$otherTenant, Tenant::ROLE_STAFF]] as [$tenant, $role]) {
        $teacher = User::factory()->create();
        $tenant->users()->attach($teacher->id, ['role' => $role]);
    }

    config(['madrasa.public_tenant_id' => $publicTenant->id]);

    $this->get(route('madrasa.site'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('stats.students', 2)
        ->where('stats.teachers', 2)
        ->where('stats.classes', 3)
        ->where('stats.depts', 2)
        ->where('departments.0.type', 'hifz')
        ->where('departments.0.classCount', 2)
        ->where('departments.1.type', 'nazra')
        ->where('departments.1.classCount', 1));
});

test('public welcome page does not combine madrasa data when no public tenant is configured', function () {
    config(['madrasa.public_tenant_id' => null]);

    $this->get(route('madrasa.site'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('stats.students', 0)
        ->where('stats.teachers', 0)
        ->where('stats.classes', 0)
        ->where('stats.depts', 0)
        ->has('departments', 0));
});
