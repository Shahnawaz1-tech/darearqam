<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\SiteContent;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** What the people of a suspended madrasa see. */
class MadrasaClosedController extends Controller
{
    public function __invoke(TenantContext $context, SiteContent $site): Response|RedirectResponse
    {
        $madrasa = $context->current();

        if ($madrasa === null || $madrasa->accessState() !== Tenant::STATUS_SUSPENDED) {
            return to_route('dashboard');
        }

        $isOwner = $madrasa->pivot->role === Tenant::ROLE_OWNER;
        $content = $site->all();

        return Inertia::render('auth/madrasa-closed', [
            'madrasa' => $madrasa->name,
            // The reason and the platform's contact are for the owner; others ask the office.
            'reason' => $isOwner ? $madrasa->status_reason : null,
            'contact' => $isOwner ? ['email' => $content['contact_email'], 'phone' => $content['contact_phone']] : null,
            'others' => $context->tenants()
                ->filter(fn (Tenant $other): bool => $other->isNot($madrasa) && $other->accessState() !== Tenant::STATUS_SUSPENDED)
                ->map(fn (Tenant $other): array => ['id' => $other->id, 'name' => $other->name])
                ->values(),
        ]);
    }
}
