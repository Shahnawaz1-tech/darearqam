<?php

namespace App\Http\Controllers\Platform;

use App\Enums\PlatformRole;
use App\Http\Controllers\Controller;
use App\Models\DemoRequest;
use App\Models\PlanPayment;
use App\Models\PlatformAuditLog;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\MadrasaCounts;
use App\Services\MadrasaStorage;
use App\Services\PlanLimits;
use App\Services\PlatformFigures;
use App\Services\ServerCheck;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/** The platform owner's start page. Counts only: no madrasa's records are shown. */
class OverviewController extends Controller
{
    /** Where the platform's own days begin and end. */
    public const TIMEZONE = 'Asia/Karachi';

    public function __invoke(Request $request, PlatformFigures $figures, MadrasaCounts $totals, ServerCheck $server): Response
    {
        $user = $request->user();
        $role = $user?->platformRole();
        $counts = Tenant::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $soon = CarbonImmutable::now(self::TIMEZONE)->addDays(14)->toDateString();
        $students = $totals->students();
        $active = $this->activeMadrasas($students);

        return Inertia::render('platform/overview', [
            'counts' => [
                'pending' => (int) ($counts[Tenant::STATUS_PENDING] ?? 0),
                'active' => (int) ($counts[Tenant::STATUS_ACTIVE] ?? 0),
                'suspended' => (int) ($counts[Tenant::STATUS_SUSPENDED] ?? 0),
                'branches' => $totals->branches()->sum(),
                'students' => $students->sum(),
                ...($role?->helpsMadrasas() ? ['requests' => DemoRequest::query()->where('status', 'new')->count()] : []),
            ],
            // Support does not see money, and only the owner sees what everyone did.
            'payments' => $role?->seesMoney() ? PlanPayment::query()->where('state', PlanPayment::WAITING)->count() : 0,
            'money' => $role?->seesMoney() ? $figures->now() : null,
            'recent' => $role === PlatformRole::Owner
                ? PlatformAuditLog::query()->with(['actor:id,name', 'madrasa:id,name'])->latest('id')->limit(6)->get()
                    ->map(fn (PlatformAuditLog $entry): array => ActivityController::row($entry))
                : null,
            'serverProblems' => fn (): int => $role === PlatformRole::Owner ? $server->problems($request) : 0,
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
            'nearLimit' => $active->flatMap(fn (array $madrasa): array => [
                ['id' => $madrasa['id'], 'name' => $madrasa['name'], 'kind' => PlanLimits::STUDENT, 'used' => $madrasa['students'], 'limit' => $madrasa['limit']],
                ['id' => $madrasa['id'], 'name' => $madrasa['name'], 'kind' => PlanLimits::STORAGE, 'used' => $madrasa['storage'], 'limit' => $madrasa['storage_limit']],
            ])->filter(fn (array $row): bool => $row['limit'] !== null && $row['used'] >= $row['limit'] * PlanLimits::NEARLY_FULL)
                ->sortByDesc(fn (array $row): float => $row['used'] / max(1, (int) $row['limit']))->take(10)->values(),
            'plans' => $active->groupBy(fn (array $madrasa): string => $madrasa['plan_id'] === null ? ($madrasa['trial'] ? 'trial' : 'none') : (string) $madrasa['plan_id'])
                ->map(fn (Collection $group): array => [
                    'id' => $group->first()['plan_id'] ?? null,
                    'plan' => $group->first()['plan'] ?? null,
                    'trial' => $group->first()['trial'] ?? false,
                    'madrasas' => $group->count(),
                ])->sortByDesc('madrasas')->values(),
        ]);
    }

    /**
     * @param  Collection<int, int>  $students  Active students by the madrasa's id.
     * @return Collection<int, array{id: int, name: string, plan_id: int|null, plan: string|null, trial: bool, students: int, limit: int|null, storage: int, storage_limit: int|null}>
     */
    private function activeMadrasas(Collection $students): Collection
    {
        $storage = app(MadrasaStorage::class);

        return Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->with('plan')->orderBy('name')
            ->get(['id', 'name', 'plan_id', 'is_trial', 'student_limit_override', 'storage_limit_override', 'storage_bytes'])->toBase()
            ->map(fn (Tenant $madrasa): array => [
                'id' => $madrasa->id,
                'name' => $madrasa->name,
                'plan_id' => $madrasa->plan_id,
                'plan' => $madrasa->plan?->name,
                'trial' => $madrasa->is_trial,
                'students' => (int) ($students[$madrasa->id] ?? 0),
                'limit' => $madrasa->studentLimit(),
                // As written down: counting the files of every madrasa here would take too long.
                'storage' => (int) $madrasa->storage_bytes,
                'storage_limit' => $storage->limit($madrasa),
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
