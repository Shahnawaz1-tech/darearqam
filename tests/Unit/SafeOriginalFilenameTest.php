<?php

use App\Support\SafeOriginalFilename;
use Illuminate\Http\UploadedFile;

test('safe original filename stores only a bounded basename', function () {
    $file = UploadedFile::fake()->create("C:\\fakepath\\student-record.pdf", 10, 'application/pdf');

    expect(SafeOriginalFilename::fromUpload($file))->toBe('student-record.pdf');
});
