<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

class SafeOriginalFilename
{
    public static function fromUpload(UploadedFile $file): string
    {
        $basename = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $safeName = preg_replace('/[\x00-\x1F\x7F]/u', '_', $basename) ?: 'upload';

        return mb_substr($safeName, 0, 255);
    }
}
