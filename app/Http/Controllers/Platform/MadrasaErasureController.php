<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MadrasaEraser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Erases a deleted madrasa for good. See MadrasaEraser. */
class MadrasaErasureController extends Controller
{
    /** The name and the password: neither a wrong click nor an open computer may be enough. */
    public function store(Request $request, Tenant $tenant, MadrasaEraser $eraser): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->string('name'))]);
        $data = $request->validate([
            'name' => ['required', 'string', Rule::in([trim($tenant->name)])],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'password' => ['required', 'string', 'current_password'],
        ], ['name.in' => __('This is not the name of the madrasa.')]);

        /** @var User $actor */
        $actor = $request->user();
        $eraser->begin($tenant, $actor, $data['reason']);

        return back()->with('success', __('The records are being saved and then erased. This page shows when it is finished.'));
    }

    /** It was decided already; this only finishes what stopped halfway. */
    public function again(Request $request, Tenant $tenant, MadrasaEraser $eraser): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $eraser->again($tenant, $actor);

        return back()->with('success', __('The records are being saved and then erased. This page shows when it is finished.'));
    }
}
