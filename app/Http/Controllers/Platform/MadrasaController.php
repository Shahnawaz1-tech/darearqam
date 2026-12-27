<?php

namespace App\Http\Controllers\Platform;

use App\Enums\PlatformRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\AdministratorRequest;
use App\Http\Requests\Platform\MadrasaRequest;
use App\Http\Requests\Platform\RegisterMadrasaRequest;
use App\Models\Plan;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlatformAuditLog;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use App\Services\MadrasaCounts;
use App\Services\MadrasaEraser;
use App\Services\MadrasaLifecycle;
use App\Services\MadrasaMove;
use App\Services\MadrasaRegistration;
use App\Services\MadrasaStorage;
use App\Services\MadrasaSubscriptions;
use App\Services\PasswordSetupLink;
use App\Services\PlanBilling;
use App\Services\PlanLimits;
use App\Services\SubscriptionSettings;
use App\Support\Countries;
use App\Support\Homepage\PublicTenant;
use App\Support\WhatsApp;
use App\Tenancy\MadrasaDatabases;
use App\Tenancy\MadrasaHost;
use App\Tenancy\PlatformDatabase;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Every madrasa on the platform: contact details, counts and status, never its records. */
class MadrasaController extends Controller
{
    /** What the list can be put in order by. */
    private const SORTS = ['name', 'students', 'ends_on', 'created'];

    public function index(Request $request, MadrasaCounts $totals): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Tenant::STATUSES)],
            'plan' => ['nullable', 'integer'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $status = $filters['status'] ?? '';
        $sort = $filters['sort'] ?? '';
        $direction = ($filters['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $search = addcslashes(trim((string) ($filters['search'] ?? '')), '%_\\');

        $madrasas = Tenant::query()->with(['plan', 'lastSubscription'])
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('name', 'like', "%{$search}%")
                ->orWhere('city', 'like', "%{$search}%")
                ->orWhere('contact_email', 'like', "%{$search}%")
                ->orWhere('contact_phone', 'like', "%{$search}%")
                ->orWhere('registration_number', 'like', "%{$search}%")
                ->orWhere('slug', 'like', "%{$search}%")))
            // Deleted ones are only shown when they are asked for.
            ->when($status !== '', fn ($query) => $query->where('status', $status), fn ($query) => $query->whereNotIn('status', Tenant::GONE))
            ->when($filters['plan'] ?? null, fn ($query, int|string $plan) => $query->where('plan_id', (int) $plan))
            ->tap(fn (Builder $query) => $this->order($query, $sort, $direction))
            ->paginate(20)->withQueryString();

        [$students, $branches] = [$totals->students(), $totals->branches()];

        return Inertia::render('platform/madrasas/index', [
            'madrasas' => $madrasas->through(fn (Tenant $madrasa): array => [
                ...$this->summary($madrasa),
                'students' => (int) ($students[$madrasa->id] ?? 0),
                'branches' => (int) ($branches[$madrasa->id] ?? 0),
            ]),
            'filters' => [
                'search' => $filters['search'] ?? '', 'status' => $status, 'plan' => (string) ($filters['plan'] ?? ''),
                'sort' => $sort, 'direction' => $sort === '' ? '' : $direction,
            ],
            'counts' => Tenant::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')
                ->map(fn (mixed $total): int => (int) $total),
            'plans' => Plan::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * @param  Builder<Tenant>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function order(Builder $query, string $sort, string $direction): void
    {
        match ($sort) {
            'students' => app(MadrasaCounts::class)->orderByStudents($query, $direction),
            // Without an end date there is nothing to compare, so those come last both ways.
            'ends_on' => $query->orderByRaw('access_ends_on IS NULL')->orderBy('access_ends_on', $direction),
            'created' => $query->orderBy('created_at', $direction),
            'name' => $query->orderBy('name', $direction),
            default => $query->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END"),
        };
        $query->orderBy('name')->orderBy('id');
    }

    public function create(SubscriptionSettings $settings): Response
    {
        $today = CarbonImmutable::now(OverviewController::TIMEZONE);
        $trialDays = $settings->get()['trial_days'];

        return Inertia::render('platform/madrasas/form', [
            'madrasa' => null,
            'countries' => Countries::CODES,
            'base' => route('home').'/m/',
            'plans' => Plan::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', ...Plan::TERMS]),
            'today' => $today->toDateString(),
            'trialDays' => $trialDays,
            'trialEndsOn' => $today->addDays($trialDays)->toDateString(),
        ]);
    }

    public function store(RegisterMadrasaRequest $request, MadrasaRegistration $registration, PasswordSetupLink $links): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();
        $registered = $this->unlessTaken(fn (): array => $registration->register(
            $actor, $request->details(), $request->plan(), $data['billing'] ?? null, AdministratorRequest::person($data), (bool) $data['open'], $request->file('logo'),
        ));

        return to_route('platform.madrasas.show', $registered['madrasa'])->with('success', __(':madrasa is registered.', ['madrasa' => $registered['madrasa']->name])
            .' '.MadrasaAdministratorController::announce($registered['madrasa'], $registered, isset($data['admin_password']), $links));
    }

    public function edit(Tenant $tenant): Response|RedirectResponse
    {
        if ($tenant->isGone()) {
            return to_route('platform.madrasas.show', $tenant);
        }

        return Inertia::render('platform/madrasas/form', [
            'madrasa' => [
                'id' => $tenant->id,
                ...$tenant->only(MadrasaRegistration::DETAILS),
                'logo' => $tenant->logo_path === null ? null : $tenant->logoUrl(),
            ],
            'countries' => Countries::CODES,
            'base' => route('home').'/m/',
        ]);
    }

    public function update(MadrasaRequest $request, Tenant $tenant, MadrasaRegistration $registration): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->unlessTaken(fn () => $registration->update(
            $tenant, $actor, $request->details(), $request->file('logo'), $request->boolean('remove_logo'),
        ));

        return to_route('platform.madrasas.show', $tenant)->with('success', __('The details are saved.'));
    }

    /** Closes it and takes it off the lists. MadrasaLifecycle keeps every record. */
    public function destroy(Request $request, Tenant $tenant, MadrasaLifecycle $lifecycle): RedirectResponse
    {
        $request->merge(['name' => trim((string) $request->string('name'))]);
        $data = $request->validate([
            // Typed by hand, so the wrong madrasa is not deleted by a quick click.
            'name' => ['required', Rule::in([trim($tenant->name)])],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['name.in' => __('This is not the name of the madrasa.')]);
        /** @var User $actor */
        $actor = $request->user();
        $lifecycle->delete($tenant, $actor, $data['reason']);

        return to_route('platform.madrasas.index')->with('success', __(':madrasa is deleted. You can restore it from the list of deleted madrasas.', ['madrasa' => $tenant->name]));
    }

    public function restore(Request $request, Tenant $tenant, MadrasaLifecycle $lifecycle): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $lifecycle->restore($tenant, $actor);

        return to_route('platform.madrasas.show', $tenant)->with('success', __(':madrasa is restored.', ['madrasa' => $tenant->name]));
    }

    /**
     * Two people can take the same address in the same moment, after both passed
     * the check. The database refuses the second, and this says so in words.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $save
     * @return TResult
     */
    private function unlessTaken(callable $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('Someone has just used the same web address, registration number or email. Check them and save again.')]);
        }
    }

    public function show(Request $request, Tenant $tenant, PlanLimits $limits, MadrasaStorage $storage, MadrasaSubscriptions $subscriptions, PlanBilling $billing, SubscriptionSettings $settings): Response
    {
        $role = $request->user()?->platformRole();
        $money = $role?->seesMoney() === true;
        $subscription = $subscriptions->overview($tenant);
        $tenant->load(['plan', 'applicant', 'lastSubscription']);
        $owners = $tenant->owners();
        $contacts = $owners->isEmpty() ? collect([$tenant->applicant])->filter() : $owners;
        $deleted = $tenant->isGone();

        return Inertia::render('platform/madrasas/show', [
            'madrasa' => [
                ...$this->summary($tenant),
                'reason' => $tenant->status_reason,
                'email' => $tenant->contact_email,
                'phone' => $tenant->contact_phone,
                'plan_id' => $tenant->plan_id,
                ...$tenant->only(['student_limit_override', 'staff_limit_override', 'branch_limit_override', 'storage_limit_override']),
                'staff_limit' => $tenant->planLimit(PlanLimits::STAFF),
                'branch_limit' => $tenant->planLimit(PlanLimits::BRANCH),
                'storage_limit' => $tenant->planLimit(PlanLimits::STORAGE),
                'applied_on' => $this->day($tenant->created_at),
                'approved_on' => $this->day($tenant->approved_at),
                ...$tenant->only(['whatsapp', 'country', 'address', 'slug']),
                'whatsapp_link' => WhatsApp::number($tenant->whatsapp),
                'web_address' => PublicTenant::link($tenant),
                'website_open' => PublicTenant::isOpen($tenant),
                // Its people sign in there, also while the website is closed.
                'own_address' => MadrasaHost::of($tenant) !== null,
                'deleted_on' => $deleted ? $this->day($tenant->deleted_at) : null,
                'kept_until' => $deleted ? $this->day(MadrasaEraser::possibleFrom($tenant)) : null,
            ],
            'records' => $this->records($tenant),
            'needsAdministrator' => $owners->isEmpty() && in_array($tenant->status, [Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED], true),
            'invited' => TenantInvitation::query()->where('tenant_id', $tenant->id)->where('role', Tenant::ROLE_OWNER)->pending()
                ->latest('id')->get()->map(fn (TenantInvitation $invitation): array => [
                    'email' => $invitation->email, 'expires_on' => $this->day($invitation->expires_at),
                ]),
            // While it is erased there is nothing to count, and perhaps no database to ask.
            'usage' => $tenant->isErased() ? ['students' => 0, 'staff' => 0, 'parents' => 0, 'branches' => 0, 'storage' => 0] : [
                'students' => $limits->used($tenant->id, PlanLimits::STUDENT),
                'staff' => $limits->used($tenant->id, PlanLimits::STAFF),
                'parents' => PlatformDatabase::table('tenant_user')->where('tenant_id', $tenant->id)->where('role', Tenant::ROLE_PARENT)->count(),
                'branches' => $limits->used($tenant->id, PlanLimits::BRANCH),
                'storage' => $storage->used($tenant),
            ],
            'today' => $tenant->today(),
            'subscription' => $money ? $subscription : self::withoutPrices($subscription),
            'owners' => $contacts->map(fn (User $user): array => [
                'id' => $user->id,
                // Has not chosen a password yet, so a new link can be made here.
                'can_get_link' => ! $deleted && $owners->contains($user) && MadrasaAdministratorController::canGetLink($user, $tenant),
                'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
                'verified' => $user->email_verified_at !== null,
            ])->values(),
            'plans' => ! $money ? [] : Plan::query()->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $tenant->plan_id))
                ->orderBy('name')->get(['id', 'name', ...Plan::TERMS]),
            'trialDays' => $settings->get()['trial_days'],
            // Left out for someone who does not deal with money.
            ...($money ? $this->money($tenant, $billing) : []),
            // It names prices and people, so only the owner reads it.
            'history' => $role !== PlatformRole::Owner ? null : PlatformAuditLog::query()->where('tenant_id', $tenant->id)->with('actor:id,name')
                ->latest('id')->limit(50)->get()->map(fn (PlatformAuditLog $entry): array => $entry->toRow()),
            // What happens to its records after the waiting time is for the owner alone.
            'erasure' => $role === PlatformRole::Owner ? app(MadrasaEraser::class)->overview($tenant) : null,
            'deletedBecause' => $deleted ? PlatformAuditLog::query()->where('tenant_id', $tenant->id)->where('action', 'deleted')->latest('id')->value('note') : null,
        ]);
    }

    /** @return array<string, mixed> what a madrasa owes and paid */
    private function money(Tenant $tenant, PlanBilling $billing): array
    {
        $payments = PlanPayment::query()->where('tenant_id', $tenant->id);
        $shown = (clone $payments)->with(['invoice', 'refunds'])->latest('paid_on')->latest('id')
            ->paginate(10, pageName: 'payments')->withQueryString();
        $shown->getCollection()->each->setRelation('madrasa', $tenant);
        $checks = PlanPaymentController::checks($shown->getCollection(), $billing);
        $invoices = PlanInvoice::query()->where('tenant_id', $tenant->id);

        return [
            'paid' => PlanPayment::received($payments),
            'payments' => $shown->through(fn (PlanPayment $payment): array => [...$payment->toRow(), 'check' => $checks[$payment->id] ?? null]),
            'owed' => PlanInvoice::owed($invoices),
            'invoices' => (clone $invoices)->withPaid()->latest('issued_on')->latest('id')->paginate(10, pageName: 'invoices')
                ->withQueryString()->through(fn (PlanInvoice $invoice): array => $invoice->toRow($tenant->today())),
            'openInvoices' => $billing->openInvoices($tenant),
            'suggestedEnd' => $billing->suggestedEnd($tenant, null),
        ];
    }

    /**
     * Which plan runs and until when, without what it costs.
     *
     * @param  array<string, mixed>  $subscription
     * @return array<string, mixed>
     */
    private static function withoutPrices(array $subscription): array
    {
        return [
            ...$subscription,
            'price' => null,
            'now' => $subscription['now'] === null ? null : [...$subscription['now'], 'price' => null],
            'periods' => array_map(fn (array $period): array => [...$period, 'price' => null], $subscription['periods']),
        ];
    }

    public function status(Request $request, Tenant $tenant, MadrasaLifecycle $lifecycle): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'reject', 'suspend', 'reactivate'])],
            'reason' => ['required_if:action,reject,suspend', 'nullable', 'string', 'max:500'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $reason = (string) ($data['reason'] ?? '');

        match ($data['action']) {
            'approve' => $lifecycle->approve($tenant, $actor),
            'reject' => $lifecycle->reject($tenant, $actor, $reason),
            'suspend' => $lifecycle->suspend($tenant, $actor, $reason),
            default => $lifecycle->reactivate($tenant, $actor),
        };

        return back()->with('success', match ($data['action']) {
            'approve' => __('The madrasa is approved and its trial has started.'),
            'reject' => __('The application was turned down.'),
            'suspend' => __('The madrasa is suspended.'),
            default => __('The madrasa is active again.'),
        });
    }

    /** The date on the platform owner's calendar. Times are saved in UTC, where the day begins five hours later. */
    private function day(?CarbonInterface $time): ?string
    {
        return $time?->toImmutable()->setTimezone(OverviewController::TIMEZONE)->toDateString();
    }

    /** @return array<string, mixed> */
    private function summary(Tenant $madrasa): array
    {
        return [
            'id' => $madrasa->id,
            'name' => $madrasa->name,
            'city' => $madrasa->city,
            'logo' => $madrasa->logo_path === null ? null : $madrasa->logoUrl(),
            'registration_number' => $madrasa->registration_number,
            'created_on' => $this->day($madrasa->created_at),
            'status' => $madrasa->status,
            'state' => $madrasa->accessState(),
            'plan' => $madrasa->plan?->name,
            'trial' => $madrasa->is_trial,
            'ends_on' => $madrasa->access_ends_on?->toDateString(),
            'plan_cancelled' => $madrasa->lastSubscription?->state === Subscription::CANCELLED,
            'read_only_from' => $madrasa->graceEndsOn()?->addDay()->toDateString(),
            'student_limit' => $madrasa->studentLimit(),
            'can_delete' => in_array($madrasa->status, MadrasaLifecycle::DELETABLE, true) && ! PublicTenant::isConfigured($madrasa),
            // Only while it cannot be opened for that reason.
            'database' => $madrasa->waitsForDatabase() ? $madrasa->database_state : null,
        ];
    }

    /**
     * Where the records are kept. Nothing to say while all madrasas share one database.
     *
     * @return array{state: string, since: string|null, step: string|null, can_retry: bool}|null
     */
    private function records(Tenant $madrasa): ?array
    {
        $enabled = MadrasaDatabases::enabled();
        // Not read before the server has the new columns.
        $state = $madrasa->getAttributes()['database_state'] ?? null;
        if ($madrasa->isErased() || ($state === null && ! $enabled)) {
            return null;
        }

        return [
            'state' => $state ?? 'shared',
            'since' => $state === null ? null : $this->day($madrasa->database_since),
            'step' => $madrasa->waitsForDatabase() ? $madrasa->database_note : null,
            'can_retry' => $enabled && $madrasa->waitsForDatabase() && ! $madrasa->isGone() && ! app(MadrasaMove::class)->busy($madrasa),
        ];
    }
}
