<?php

namespace App\Http\Controllers\Platform;

use App\Enums\PlatformRole;
use App\Http\Controllers\Controller;
use App\Models\DemoRequest;
use App\Models\PlanPayment;
use App\Models\PlatformAuditLog;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\PlatformFigures;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The platform owner's start page. Counts only: no madrasa's records are shown. */
class OverviewController extends Controller
{
    /** Where the platform's own days begin and end. */
    public const TIMEZONE = 'Asia/Karachi';

    /** From this share of its student limit a madrasa is shown as close to it. */
    private const NEAR_LIMIT = 0.9;

    public function __invoke(Request $request, PlatformFigures $figures): Response
    {
        $user = $request->user();
        $role = $user?->platformRole();
        $counts = Tenant::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $soon = CarbonImmutable::now(self::TIMEZONE)->addDays(14)->toDateString();
        $active = $this->activeMadrasas();

        return Inertia::render('platform/overview', [
            'counts' => [
                'pending' => (int) ($counts[Tenant::STATUS_PENDING] ?? 0),
                'active' => (int) ($counts[Tenant::STATUS_ACTIVE] ?? 0),
                'suspended' => (int) ($counts[Tenant::STATUS_SUSPENDED] ?? 0),
                'branches' => DB::table('branches')->whereNotNull('tenant_id')->where('is_active', true)->count(),
                'students' => Student::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('status', 'active')->count(),
                ...($role?->helpsMadrasas() ? ['requests' => DemoRequest::query()->where('status', 'new')->count()] : []),
            ],
            // Support does not see money, and only the owner sees what everyone did.
            'payments' => $role?->seesMoney() ? PlanPayment::query()->where('state', PlanPayment::WAITING)->count() : 0,
            'money' => $role?->seesMoney() ? $figures->now() : null,
            'recent' => $role === PlatformRole::Owner
                ? PlatformAuditLog::query()->with(['actor:id,name', 'madrasa:id,name'])->latest('id')->limit(6)->get()
                    ->map(fn (PlatformAuditLog $entry): array => ActivityController::row($entry))
                : null,
            'needsTwoFactor' => $user?->hasEnabledTwoFactorAuthentication() === false,
            'waiting' => Tenant::query()->where('status', Tenant::STATUS_PENDING)->oldest()->limit(5)->get()
                ->map(fn (Tenant $madrasa): array => [
                    'id' => $madrasa->id, 'name' => $madrasa->name, 'city' => $madrasa->city,
                    'date' => $madrasa->created_at?->toImmutable()->setTimezone(self::TIMEZONE)->toDateString(),
                ]),
            'ending' => Tenant::query()->where('status', Tenant::STATUS_ACTIVE)
                ->whereNotNull('access_ends_on')->whereDate('access_ends_on', '<=', $soon)
                ->with('lastSubscription')->orderBy('access_ends_on')->limit(10)->get()
                ->map(fn (Tenant $madrasa): array => [
                    'id' => $madrasa->id, 'name' => $madrasa->name, 'state' => $madrasa->accessState(),
                    'trial' => $madrasa->is_trial, 'date' => $madrasa->access_ends_on?->toDateString(),
                    'cancelled' => $madrasa->lastSubscription?->state === Subscription::CANCELLED,
                ]),
            'joined' => $this->registrationsByMonth(),
            'largest' => $active->where('students', '>', 0)->sortByDesc('students')->take(8)
                ->map(fn (array $madrasa): array => collect($madrasa)->only(['id', 'name', 'students', 'limit'])->all())->values(),
            'nearLimit' => $active->filter(fn (array $madrasa): bool => $madrasa['limit'] !== null && $madrasa['students'] >= $madrasa['limit'] * self::NEAR_LIMIT)
                ->sortByDesc(fn (array $madrasa): float => $madrasa['students'] / max(1, (int) $madrasa['limit']))->take(10)
                ->map(fn (array $madrasa): array => collect($madrasa)->only(['id', 'name', 'students', 'limit'])->all())->values(),
            'plans' => $active->groupBy(fn (array $madrasa): string => $madrasa['plan_id'] === null ? ($madrasa['trial'] ? 'trial' : 'none') : (string) $madrasa['plan_id'])
                ->map(fn (Collection $group): array => [
                    'id' => $group->first()['plan_id'] ?? null,
                    'plan' => $group->first()['plan'] ?? null,
                    'trial' => $group->first()['trial'] ?? false,
                    'madrasas' => $group->count(),
                ])->sortByDesc('madrasas')->values(),
        ]);
    }

    /** @return Collection<int, array{id: int, name: string, plan_id: int|null, plan: string|null, trial: bool, students: int, limit: int|null}> */
    private function activeMadrasas(): Collection
    {
        $students = DB::table('students')->where('status', 'active')->whereNull('deleted_at')
            ->selectRaw('tenant_id, COUNT(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');

        return Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->with('plan')->orderBy('name')
            ->get(['id', 'name', 'plan_id', 'is_trial', 'student_limit_override'])->toBase()
            ->map(fn (Tenant $madrasa): array => [
                'id' => $madrasa->id,
                'name' => $madrasa->name,
                'plan_id' => $madrasa->plan_id,
                'plan' => $madrasa->plan?->name,
                'trial' => $madrasa->is_trial,
                'students' => (int) ($students[$madrasa->id] ?? 0),
                'limit' => $madrasa->studentLimit(),
            ]);
    }

    /**
     * Every application of the last twelve months, whatever became of it.
     *
     * @return list<array{month: string, total: int}>
     */
    private function registrationsByMonth(): array
    {
        $first = CarbonImmutable::now(self::TIMEZONE)->startOfMonth()->subMonths(11);
        $totals = Tenant::query()->where('created_at', '>=', $first->setTimezone((string) config('app.timezone')))
            ->get(['id', 'created_at'])
            ->countBy(fn (Tenant $madrasa): string => (string) $madrasa->created_at?->toImmutable()->setTimezone(self::TIMEZONE)->format('Y-m'));

        return array_map(function (int $offset) use ($first, $totals): array {
            $month = $first->addMonths($offset)->format('Y-m');

            return ['month' => $month, 'total' => (int) ($totals[$month] ?? 0)];
        }, range(0, 11));
    }
}
