<?php

namespace App\Http\Controllers;

use App\Models\ContactInquiry;
use App\Support\Homepage\PublicTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        // Honeypot: people never see this field, form-filling bots usually do.
        if ($request->filled('website')) {
            return back()->with('contact_success', true);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'topic' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $tenant = PublicTenant::find();

        if ($tenant === null || ! $tenant->isWritable()) {
            return back()->with('contact_error', __('The contact form is closed at the moment. Please contact the madrasa directly.'));
        }

        PublicTenant::run($tenant, fn () => ContactInquiry::create($validated));

        return back()->with('contact_success', true);
    }
}
