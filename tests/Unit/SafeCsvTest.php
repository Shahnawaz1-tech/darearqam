<?php

use App\Support\SafeCsv;

test('csv string values that could be formulas are escaped as text', function () {
    expect(SafeCsv::row(['=1+1', ' +SUM(A1:A2)', '@command', '-1', 'Normal name', 12]))
        ->toBe(["'=1+1", "' +SUM(A1:A2)", "'@command", "'-1", 'Normal name', 12]);
});
