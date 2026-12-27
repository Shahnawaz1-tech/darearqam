<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MadrasaMove;
use App\Tenancy\MadrasaDatabases;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Starts over with the database of a new madrasa, after it could not be made. */
class MadrasaDatabaseController extends Controller
{
    public function __invoke(Request $request, Tenant $tenant, MadrasaMove $move): RedirectResponse
    {
        abort_unless(MadrasaDatabases::enabled() && $tenant->waitsForDatabase() && ! $tenant->isGone(), 404);

        if (! $move->busy($tenant)) {
            /** @var User $actor */
            $actor = $request->user();
            $move->begin($tenant);
            PlatformAuditLog::record($actor, 'database_retried', null, [], $tenant);
        }

        return back()->with('success', __('The database is being made. This page shows when it is ready.'));
    }
}
