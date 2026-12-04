<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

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
                'default_locale' => in_array($tenant->default_locale, ['en', 'ur', 'ar'], true)
                    ? $tenant->default_locale
                    : 'en',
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
            'default_locale' => ['required', 'string', 'size:2', 'in:en,ur,ar'],
        ]);

        $tenant->update($validated);

        return back();
    }

    public function updateLogo(Request $request, TenantContext $tenantContext): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);

        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);

        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $logo = $request->file('logo');
        abort_unless($logo instanceof UploadedFile, 422);

        $oldPath = $tenant->logo_path;
        $path = $logo->store("tenants/{$tenant->id}/branding", 'public');

        if (! is_string($path)) {
            throw new RuntimeException('The tenant logo could not be stored.');
        }

        $tenant->update(['logo_path' => $path]);

        if ($oldPath !== null && ! Storage::disk('public')->delete($oldPath)) {
            logger()->warning('Unable to remove the previous tenant logo.', [
                'tenant_id' => $tenant->id,
                'path' => $oldPath,
            ]);
        }

        return back();
    }

    public function removeLogo(TenantContext $tenantContext): RedirectResponse
    {
        Gate::authorize('update', Tenant::class);

        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);

        $oldPath = $tenant->logo_path;

        if ($oldPath === null) {
            return back();
        }

        $tenant->update(['logo_path' => null]);

        if (! Storage::disk('public')->delete($oldPath)) {
            logger()->warning('Unable to remove the tenant logo.', [
                'tenant_id' => $tenant->id,
                'path' => $oldPath,
            ]);
        }

        return back();
    }
}
