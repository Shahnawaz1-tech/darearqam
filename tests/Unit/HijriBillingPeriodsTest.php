<?php

use App\Services\Finance\HijriBillingPeriods;

test('resolves a Hijri month and its exclusive end', function () {
    $periods = new HijriBillingPeriods;

    expect($periods->resolve(1445, 9))->toBe([
        'calendar' => 'islamic-umalqura',
        'key' => '1445-09',
        'starts_on' => '2024-03-11',
        'ends_before' => '2024-04-10',
    ])->and($periods->resolve(1445, 9)['ends_before'])->toBe($periods->resolve(1445, 10)['starts_on']);
})->skip(! extension_loaded('intl'), 'The intl extension is required.');

test('periods meet across the Hijri year boundary', function () {
    $periods = new HijriBillingPeriods;

    expect($periods->resolve(1445, 12)['ends_before'])->toBe($periods->resolve(1446, 1)['starts_on']);
})->skip(! extension_loaded('intl'), 'The intl extension is required.');

test('preview includes complete current and following Hijri years', function () {
    $periods = (new HijriBillingPeriods)->preview('2024-03-11');

    expect($periods)->toHaveCount(24)
        ->and($periods[0]['key'])->toBe('1445-01')
        ->and($periods[23]['key'])->toBe('1446-12');
})->skip(! extension_loaded('intl'), 'The intl extension is required.');

test('local day offsets shift both period boundaries consistently', function () {
    $periods = new HijriBillingPeriods;

    expect($periods->resolve(1445, 9, 2)['starts_on'])->toBe('2024-03-09')
        ->and($periods->resolve(1445, 9, 2)['ends_before'])->toBe('2024-04-08')
        ->and($periods->resolve(1445, 9, -1)['starts_on'])->toBe('2024-03-12');
})->skip(! extension_loaded('intl'), 'The intl extension is required.');

test('rejects invalid Hijri periods and offsets', function () {
    $periods = new HijriBillingPeriods;

    foreach ([[0, 1, 0], [1445, 0, 0], [1445, 13, 0], [1445, 1, 3]] as $input) {
        expect(fn () => $periods->resolve(...$input))->toThrow(InvalidArgumentException::class);
    }
});
