<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;

class ClearApplicationCachesController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        Gate::authorize('platformOwner', Tenant::class);

        Artisan::call('optimize:clear');

        return redirect()
            ->route('admin.dashboard')
            ->with('success', __('Application, config, route, and view caches cleared.'));
    }
}
