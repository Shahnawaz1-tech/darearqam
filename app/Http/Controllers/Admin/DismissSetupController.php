<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Hides the first-steps list for the whole madrasa. */
class DismissSetupController extends Controller
{
    public function __invoke(Request $request, TenantContext $context): RedirectResponse
    {
        abort_unless((bool) $request->user()?->isMadrasaAdmin(), 403);
        $context->current()?->forceFill(['setup_dismissed_at' => now()])->save();

        return back();
    }
}
