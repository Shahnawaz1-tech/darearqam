<?php

namespace App\Tenancy;

use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/** The madrasa's database is being made, or this server is not set up for it. */
class MadrasaDatabaseUnavailable extends ServiceUnavailableHttpException
{
    public function __construct()
    {
        parent::__construct(message: __('The records of this madrasa cannot be opened at the moment. Please try again later.'));
    }
}
