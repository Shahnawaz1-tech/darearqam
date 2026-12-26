<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\MadrasaLogo;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BrandingController extends Controller
{
    public function edit(TenantContext $tenantContext): Response
    {
        Gate::authorize('update', Tenant::class);

        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);

        return Inertia::render('admin/settings/branding', [
            'tenantName' => $tenant->name,
            'hasCustomLogo' => $tenant->logo_path !== null,
            'settings' => [
                'name' => $tenant->name,
                'tagline' => $tenant->tagline ?? '',
                'contact_email' => $tenant->contact_email ?? '',
                'contact_phone' => $tenant->contact_phone ?? '',
                'address' => $tenant->address ?? '',
                'timezone' => $tenant->timezone ?? 'Asia/Karachi',
                'default_locale' => $tenant->default_locale ?? 'en',
            ],
        ]);
    }

    public function update(Request $request, TenantContext $tenantContext): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);

        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:180'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'timezone' => ['required', 'timezone'],
            'default_locale' => ['sometimes', 'required', 'string', Rule::in(['en', 'ur', 'ar'])],
        ]);

        $tenant->update($validated);

        return back();
    }

    public function updateLogo(Request $request, TenantContext $tenantContext, MadrasaLogo $logos): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);

        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);

        $request->validate([
            'logo' => ['required', ...MadrasaLogo::rules()],
        ]);

        $logo = $request->file('logo');
        abort_unless($logo instanceof UploadedFile, 422);

        $oldPath = $tenant->logo_path;
        $tenant->update(['logo_path' => $logos->store($tenant, $logo)]);
        $logos->delete($tenant, $oldPath);

        return back();
    }

    public function removeLogo(TenantContext $tenantContext, MadrasaLogo $logos): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);

        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);

        $oldPath = $tenant->logo_path;

        if ($oldPath === null) {
            return to_route('admin.settings.edit');
        }

        $tenant->update(['logo_path' => null]);
        $logos->delete($tenant, $oldPath);

        return to_route('admin.settings.edit');
    }
}
