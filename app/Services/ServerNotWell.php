<?php

namespace App\Services;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/** The answer of /up. Asked every minute, it would fill the log. */
class ServerNotWell extends RuntimeException implements ShouldntReport
{
    public function __construct()
    {
        parent::__construct('The server is not well.');
    }
}
