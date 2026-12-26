<?php

namespace App\Services;

use App\Http\Controllers\Platform\OverviewController;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlanRefund;
use App\Models\Subscription;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What the platform earns, counted from the records each time and stored
 * nowhere. Money counts on the day it was paid, and a refund on the day it was
 * paid back. Payments nobody confirmed, and cancelled ones, count for nothing.
 */
class PlatformFigures
{
    /** @return array{monthly: int, unpriced: int, received: int, owed: int, late: int} */
    public function now(): array
    {
        $today = CarbonImmutable::now(OverviewController::TIMEZONE);
        $recurring = $this->recurring();
        $month = $this->totals($today->startOfMonth()->toDateString(), $today->toDateString());

        return [
            'monthly' => $recurring['monthly'],
            'unpriced' => $recurring['unpriced'],
            'received' => $month['received'] - $month['refunded'],
            'owed' => PlanInvoice::owed(PlanInvoice::query()),
            'late' => PlanInvoice::owed(PlanInvoice::query()->late($today->toDateString())),
        ];
    }

    /**
     * What the plans that run today bring in a month, if nobody leaves. A yearly
     * price counts as one twelfth and a trial as nothing.
     *
     * @return array{monthly: int, unpriced: int, plans: list<array{plan: string|null, madrasas: int, monthly: int}>}
     */
    public function recurring(): array
    {
        $today = CarbonImmutable::now(OverviewController::TIMEZONE)->toDateString();
        $running = Subscription::query()->live()->where('is_trial', false)->whereNotNull('plan_id')
            ->whereDate('starts_on', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))
            ->whereHas('madrasa', fn (Builder $madrasa) => $madrasa->where('status', Tenant::STATUS_ACTIVE))
            ->orderBy('starts_on')->orderBy('id')->get(['id', 'tenant_id', 'plan_id', 'plan_name', 'billing', 'price'])
            // The latest one of each madrasa.
            ->keyBy('tenant_id')->toBase();

        // In twelfths of a paisa, so nothing is lost before the end.
        $yearly = fn (Subscription $period): int => (int) round((float) $period->price * 100) * ($period->billing === Subscription::YEARLY ? 1 : 12);
        $monthly = fn (Collection $periods): int => (int) round($periods->sum($yearly) / 1200);

        return [
            'monthly' => $monthly($running),
            'unpriced' => $running->whereNull('price')->count(),
            'plans' => array_values($running->groupBy('plan_id')->map(fn (Collection $periods): array => [
                'plan' => $periods->last()?->plan_name,
                'madrasas' => $periods->count(),
                'monthly' => $monthly($periods),
            ])->sortByDesc('monthly')->all()),
        ];
    }

    /** @return array{invoiced: int, received: int, refunded: int} */
    public function totals(string $from, string $to): array
    {
        return [
            'invoiced' => (int) $this->invoices($from, $to)->sum('amount'),
            'received' => (int) $this->payments($from, $to)->sum('amount'),
            'refunded' => (int) $this->refunds($from, $to)->sum('amount'),
        ];
    }

    /**
     * Every month from the first to the last, also the empty ones.
     *
     * @return list<array{month: string, invoiced: int, received: int, refunded: int}>
     */
    public function months(string $first, string $last): array
    {
        $from = CarbonImmutable::parse("{$first}-01");
        $to = CarbonImmutable::parse("{$last}-01")->endOfMonth();
        $span = [$from->toDateString(), $to->toDateString()];
        $invoiced = $this->byMonth($this->invoices(...$span), 'issued_on');
        $received = $this->byMonth($this->payments(...$span), 'paid_on');
        $refunded = $this->byMonth($this->refunds(...$span), 'refunded_on');
        $months = [];

        for ($month = $from; $month->lessThanOrEqualTo($to); $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $months[] = [
                'month' => $key,
                'invoiced' => $invoiced[$key] ?? 0,
                'received' => $received[$key] ?? 0,
                'refunded' => $refunded[$key] ?? 0,
            ];
        }

        return $months;
    }

    /** @return list<array{method: string, received: int, refunded: int}> */
    public function methods(string $from, string $to): array
    {
        $received = $this->grouped($this->payments($from, $to), 'method');
        $refunded = $this->grouped($this->refunds($from, $to), 'method');

        return array_values($received->keys()->merge($refunded->keys())->unique()
            ->map(fn (int|string $method): array => [
                'method' => (string) $method, 'received' => $received[$method] ?? 0, 'refunded' => $refunded[$method] ?? 0,
            ])->sortByDesc('received')->all());
    }

    /**
     * Each madrasa that paid in this time or owes something today.
     *
     * @return Collection<int, array{id: int, name: string|null, received: int, refunded: int, owed: int}>
     */
    public function madrasas(string $from, string $to): Collection
    {
        $received = $this->grouped($this->payments($from, $to), 'tenant_id');
        $refunded = $this->grouped($this->refunds($from, $to), 'tenant_id');
        $owed = PlanInvoice::owedByMadrasa();
        $ids = $received->keys()->merge($refunded->keys())->merge($owed->keys())->unique()->values();
        $madrasas = Tenant::query()->whereKey($ids)->get(['id', 'name'])->keyBy('id');

        return $ids->map(fn (int|string $id): array => [
            'id' => (int) $id, 'name' => $madrasas->get((int) $id)?->name,
            'received' => $received[$id] ?? 0, 'refunded' => $refunded[$id] ?? 0, 'owed' => $owed[$id] ?? 0,
        ])->sortBy([fn (array $a, array $b): int => [$b['received'] - $b['refunded'], $b['owed'], $a['name']] <=> [$a['received'] - $a['refunded'], $a['owed'], $b['name']]])->values();
    }

    /** @return Builder<PlanPayment> */
    public function payments(string $from, string $to): Builder
    {
        return PlanPayment::query()->live()->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to);
    }

    /** @return Builder<PlanRefund> */
    public function refunds(string $from, string $to): Builder
    {
        return PlanRefund::query()->live()->whereDate('refunded_on', '>=', $from)->whereDate('refunded_on', '<=', $to);
    }

    /** @return Builder<PlanInvoice> */
    private function invoices(string $from, string $to): Builder
    {
        return PlanInvoice::query()->whereNull('cancelled_at')->whereDate('issued_on', '>=', $from)->whereDate('issued_on', '<=', $to);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Collection<array-key, int>
     */
    private function grouped(Builder $query, string $column): Collection
    {
        return $query->toBase()->select($column)->selectRaw('SUM(amount) as total')->groupBy($column)
            ->pluck('total', $column)->map(fn (mixed $total): int => (int) $total);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return array<string, int>
     */
    private function byMonth(Builder $query, string $day): array
    {
        $months = [];
        foreach ($this->grouped($query, $day) as $date => $total) {
            $month = substr((string) $date, 0, 7);
            $months[$month] = ($months[$month] ?? 0) + $total;
        }

        return $months;
    }
}
