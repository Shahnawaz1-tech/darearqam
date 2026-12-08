<?php

test('public result lookup fails closed when no public tenant is configured', function () {
    config(['madrasa.public_tenant_id' => null]);

    $this->from('/')
        ->post(route('results.internal'), ['roll' => 'R-100', 'reg' => 'REG-100'])
        ->assertRedirect('/')
        ->assertSessionHas('result_error', __('result.not_found'));
});

test('public result lookup rejects identical roll and registration numbers', function () {
    config(['madrasa.public_tenant_id' => 1]);

    $this->from('/')
        ->post(route('results.wifaq'), ['roll' => 'SAME-100', 'reg' => 'SAME-100'])
        ->assertRedirect('/')
        ->assertSessionHas('wifaq_error', __('result.not_found'));
});
