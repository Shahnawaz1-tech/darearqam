<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MadrasaProfileRequest;
use App\Models\Tenant;
use App\Services\HomepageSettings;
use App\Services\MadrasaLogo;
use App\Services\MadrasaPrayerTimes;
use App\Tenancy\MadrasaHost;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Who the madrasa is: its name, logo, contact, language and prayer place. */
class BrandingController extends Controller
{
    public function edit(TenantContext $tenantContext, HomepageSettings $website, MadrasaPrayerTimes $prayerTimes): Response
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
                'whatsapp' => $tenant->whatsapp ?? '',
                'city' => $tenant->city ?? '',
                'address' => $tenant->address ?? '',
                'timezone' => $tenant->timezone ?? 'Asia/Karachi',
                'default_locale' => $tenant->default_locale ?? 'en',
            ],
            // The same record as on the website page, so there is one prayer place.
            'prayer' => Arr::only($website->get()['prayer'], ['city', 'latitude', 'longitude', 'method', 'asr', 'hijri_offset']),
            // From what is saved, so the office can compare it with the clock on the wall.
            'today' => $prayerTimes->on($tenantContext->today(), $tenant),
            // Only the software office changes these.
            'registrationNumber' => $tenant->registration_number,
            'loginLink' => MadrasaHost::url($tenant, 'login'),
        ]);
    }

    public function update(MadrasaProfileRequest $request, TenantContext $tenantContext, HomepageSettings $website): RedirectResponse
    {
        $tenant = $tenantContext->current();
        abort_unless($tenant !== null, 403);
        $validated = $request->validated();

        DB::transaction(function () use ($tenant, $validated, $website, $request): void {
            $tenant->forceFill(Arr::except($validated, 'prayer'))->save();

            if (isset($validated['prayer'])) {
                $settings = $website->get();
                $settings['prayer'] = array_replace($settings['prayer'], $validated['prayer']);
                $website->save($settings, $request->user());
            }
        });

        return back()->with('success', __('The details of the madrasa are saved.'));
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

        return back()->with('success', __('The new logo is saved.'));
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

        return to_route('admin.settings.edit')->with('success', __('The logo is removed.'));
    }
}
