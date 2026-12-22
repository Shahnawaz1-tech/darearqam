<?php

test('guests see the product page', function () {
    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page->component('landing'));
});
