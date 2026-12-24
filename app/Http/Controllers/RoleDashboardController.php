<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class RoleDashboardController extends Controller
{
    public function __invoke(string $role): Response
    {
        $dashboard = match ($role) {
            'staff' => [
                'title' => __('Staff dashboard'),
                'description' => __('Your Madrasa staff workspace.'),
            ],
            'student' => [
                'title' => __('Student dashboard'),
                'description' => __('Your learning workspace.'),
            ],
            'parent' => [
                'title' => __('Parent dashboard'),
                'description' => __('Your family and student workspace.'),
            ],
            default => abort(404),
        };

        return Inertia::render('role-dashboard', $dashboard);
    }
}
