<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\PlatformAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MadrasaLifecycle;
use App\Services\StudentLimit;
use App\Services\SubscriptionSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Every madrasa on the platform: contact details, counts and status, never its records. */
class MadrasaController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Tenant::STATUSES)],
            'plan' => ['nullable', 'integer'],
        ]);
        $search = addcslashes(trim((string) ($filters['search'] ?? '')), '%_\\');

        $madrasas = Tenant::query()->with(['plan', 'applicant:id,name'])
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('name', 'like', "%{$search}%")
                ->orWhere('city', 'like', "%{$search}%")
                ->orWhere('contact_email', 'like', "%{$search}%")))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['plan'] ?? null, fn ($query, int|string $plan) => $query->where('plan_id', (int) $plan))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")
            ->orderBy('name')->paginate(20)->withQueryString();

        $students = DB::table('students')->whereIn('tenant_id', $madrasas->getCollection()->modelKeys())
            ->where('status', 'active')->whereNull('deleted_at')
            ->selectRaw('tenant_id, COUNT(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');
        $branches = DB::table('branches')->whereIn('tenant_id', $madrasas->getCollection()->modelKeys())
            ->selectRaw('tenant_id, COUNT(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');

        return Inertia::render('platform/madrasas/index', [
            'madrasas' => $madrasas->through(fn (Tenant $madrasa): array => [
                ...$this->summary($madrasa),
                'students' => (int) ($students[$madrasa->id] ?? 0),
                'branches' => (int) ($branches[$madrasa->id] ?? 0),
            ]),
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $filters['status'] ?? '', 'plan' => (string) ($filters['plan'] ?? '')],
            'plans' => Plan::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Tenant $tenant, StudentLimit $students, SubscriptionSettings $settings): Response
    {
        $tenant->load(['plan', 'applicant']);
        $roles = DB::table('tenant_user')->where('tenant_id', $tenant->id)
            ->selectRaw('role, COUNT(*) as total')->groupBy('role')->pluck('total', 'role');
        $owners = $tenant->users()->wherePivot('role', Tenant::ROLE_OWNER)->get();
        $contacts = $owners->isEmpty() ? collect([$tenant->applicant])->filter() : $owners;
        $payments = PlanPayment::query()->where('tenant_id', $tenant->id);

        return Inertia::render('platform/madrasas/show', [
            'madrasa' => [
                ...$this->summary($tenant),
                'reason' => $tenant->status_reason,
                'email' => $tenant->contact_email,
                'phone' => $tenant->contact_phone,
                'plan_id' => $tenant->plan_id,
                'student_limit_override' => $tenant->student_limit_override,
                'applied_on' => $tenant->created_at?->toDateString(),
                'approved_on' => $tenant->approved_at?->toDateString(),
            ],
            'usage' => [
                'students' => $students->active($tenant->id),
                'staff' => (int) collect([Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_ACCOUNTANT, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER, Tenant::ROLE_COMPUTER_OPERATOR])
                    ->sum(fn (string $role): int => (int) ($roles[$role] ?? 0)),
                'parents' => (int) ($roles[Tenant::ROLE_PARENT] ?? 0),
                'branches' => DB::table('branches')->where('tenant_id', $tenant->id)->count(),
            ],
            'owners' => $contacts->map(fn (User $user): array => [
                'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
                'verified' => $user->email_verified_at !== null,
            ])->values(),
            'plans' => Plan::query()->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $tenant->plan_id))
                ->orderBy('name')->get(['id', 'name', 'student_limit', 'monthly_price']),
            'trialDays' => $settings->get()['trial_days'],
            'paid' => (int) (clone $payments)->live()->sum('amount'),
            'payments' => $payments->latest('paid_on')->latest('id')->paginate(10, pageName: 'payments')
                ->through(fn (PlanPayment $payment): array => $payment->toRow()),
            'history' => PlatformAuditLog::query()->where('tenant_id', $tenant->id)->with('actor:id,name')
                ->latest('id')->limit(50)->get()
                ->map(fn (PlatformAuditLog $entry): array => [
                    'id' => $entry->id, 'action' => $entry->action, 'note' => $entry->note,
                    'changes' => (object) ($entry->changes ?? []), 'by' => $entry->actor?->name,
                    'at' => $entry->created_at?->toIso8601String(),
                ]),
        ]);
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

    public function subscription(Request $request, Tenant $tenant, MadrasaLifecycle $lifecycle): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')->where(
                fn ($query) => $query->where(fn ($either) => $either->where('is_active', true)->orWhere('id', $tenant->plan_id)),
            )],
            'access_ends_on' => ['nullable', ...MadrasaLifecycle::END_DATE_RULES],
            'student_limit_override' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        /** @var User $actor */
        $actor = $request->user();

        $lifecycle->setSubscription($tenant, $actor, [
            'plan_id' => isset($data['plan_id']) ? (int) $data['plan_id'] : null,
            'access_ends_on' => $data['access_ends_on'] ?? null,
            'student_limit_override' => isset($data['student_limit_override']) ? (int) $data['student_limit_override'] : null,
            'note' => $data['note'] ?? null,
        ]);

        return back()->with('success', __('The plan is saved.'));
    }

    /** @return array<string, mixed> */
    private function summary(Tenant $madrasa): array
    {
        return [
            'id' => $madrasa->id,
            'name' => $madrasa->name,
            'city' => $madrasa->city,
            'status' => $madrasa->status,
            'state' => $madrasa->accessState(),
            'plan' => $madrasa->plan?->name,
            'trial' => $madrasa->is_trial,
            'ends_on' => $madrasa->access_ends_on?->toDateString(),
            'read_only_from' => $madrasa->graceEndsOn()?->addDay()->toDateString(),
            'student_limit' => $madrasa->studentLimit(),
        ];
    }
}
