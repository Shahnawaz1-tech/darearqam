<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\User;
use App\Services\MadrasaDomains;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\MadrasaHost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Where each madrasa is on the web, and the domains of their own. Only for the owner. */
class DomainController extends Controller
{
    use WorksWithMoney;

    public function __construct(private readonly MadrasaDomains $domains) {}

    public function index(Request $request): Response
    {
        $search = $this->text($request, 'search');
        $like = $this->like($search);
        $open = fn (Builder $query): Builder => $query->whereNotIn('status', Tenant::NOT_OPEN);

        return Inertia::render('platform/domains', [
            'domain' => MadrasaHost::domain(),
            'filters' => ['search' => $search],
            'domains' => TenantDomain::query()->with('madrasa')->orderBy('host')->get()
                ->map(fn (TenantDomain $domain): array => $this->row($domain))->all(),
            'madrasas' => Tenant::query()->tap($open)
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                    ->where('name', 'like', $like)->orWhere('slug', 'like', $like)))
                ->orderBy('name')->orderBy('id')->paginate(20)->withQueryString()
                ->through(fn (Tenant $madrasa): array => [
                    ...$madrasa->only(['id', 'name', 'city']),
                    'address' => $this->platformAddress($madrasa),
                    // Whether its website shows there. Signing in works in either case.
                    'website' => PublicTenant::isOpen($madrasa),
                    'main' => PublicTenant::isConfigured($madrasa),
                ]),
            // For the form: a madrasa that can get a domain.
            'choices' => MadrasaHost::domain() === null ? [] : Tenant::query()->tap($open)->orderBy('name')->get(['id', 'name', 'city']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenant_id' => ['required', 'integer', Rule::exists(Tenant::class, 'id')],
            'host' => ['required', 'string', 'max:255'],
        ]);
        $domain = $this->domains->add(Tenant::query()->findOrFail($request->integer('tenant_id')), $data['host'], $this->actor($request));

        // The page then shows which DNS record is needed.
        Inertia::flash('domainAdded', $domain->id);

        return back()->with('success', __('The domain is written down. It opens after the DNS record is found.'));
    }

    public function check(Request $request, TenantDomain $tenantDomain): RedirectResponse
    {
        $this->domains->check($tenantDomain, $this->actor($request));

        return back()->with('success', __('The record is right. The domain now opens this madrasa.'));
    }

    public function update(Request $request, TenantDomain $tenantDomain): RedirectResponse
    {
        $data = $request->validate(['main' => ['required', 'boolean']]);
        $this->domains->prefer($tenantDomain, (bool) $data['main'], $this->actor($request));

        return back()->with('success', $data['main']
            ? __('People are now sent to this domain.')
            : __('People are sent to the platform address again.'));
    }

    public function destroy(Request $request, TenantDomain $tenantDomain): RedirectResponse
    {
        $this->domains->remove($tenantDomain, $this->actor($request));

        return back()->with('success', __('The domain is removed. It no longer opens the madrasa.'));
    }

    /** @return array<string, mixed> */
    private function row(TenantDomain $domain): array
    {
        $day = fn ($time): ?string => $time?->toIso8601String();

        return [
            'id' => $domain->id,
            'host' => $domain->host,
            'url' => MadrasaHost::address($domain->host),
            'madrasa' => $domain->madrasa?->only(['id', 'name']),
            'verified' => $domain->verified_at !== null,
            'open' => $domain->madrasa !== null && ! in_array($domain->madrasa->status, Tenant::NOT_OPEN, true),
            'main' => $domain->is_primary,
            'checkedAt' => $day($domain->checked_at),
            'record' => ['name' => $domain->recordName(), 'value' => $domain->recordValue()],
        ];
    }

    /** The address the platform gives, whether or not the madrasa has a domain too. */
    private function platformAddress(Tenant $madrasa): ?string
    {
        $domain = MadrasaHost::domain();

        return match (true) {
            $madrasa->slug === null => null,
            $domain === null => url("m/{$madrasa->slug}"),
            default => MadrasaHost::address("{$madrasa->slug}.{$domain}"),
        };
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
