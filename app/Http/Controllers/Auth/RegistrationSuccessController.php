<?php

namespace App\Http\Controllers\Auth;

use Inertia\Inertia;
use Inertia\Response;

class RegistrationSuccessController
{
    public function __invoke(): Response
    {
        return Inertia::render('auth/registration-success');
    }
}
