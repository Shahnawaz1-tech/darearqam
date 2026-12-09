<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reports hub: a launcher for the existing reporting modules. It holds no
 * data of its own; each card links to a module that enforces its own access.
 */
class ReportsController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('admin/reports');
    }
}
