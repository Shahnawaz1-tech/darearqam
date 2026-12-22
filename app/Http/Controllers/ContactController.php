<?php

namespace App\Http\Controllers;

use App\Models\ContactInquiry;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Collection;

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

        $tenantId = config('madrasa.public_tenant_id');
        $tenant = is_numeric($tenantId) ? Tenant::query()->find((int) $tenantId) : null;

        if (! $tenant instanceof Tenant) {
            return back()->with('contact_error', 'The contact form is temporarily unavailable. Please contact the school directly.');
        }

        $context = app(TenantContext::class);
        $previousTenant = $context->current();
        $previousTenants = $context->tenants();
        $context->initialize(new Collection([$tenant]), $tenant);

        try {
            ContactInquiry::create($validated);
        } finally {
            $context->initialize($previousTenants, $previousTenant);
        }

        return back()->with('contact_success', true);
    }
}
