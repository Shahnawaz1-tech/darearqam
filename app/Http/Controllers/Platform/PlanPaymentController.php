<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\PlanPayment;
use App\Models\Tenant;
use App\Services\MadrasaLifecycle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** What madrasas paid for their plans. The owner writes it down; nothing is collected here. */
class PlanPaymentController extends Controller
{
    use WorksWithMoney;

    public function index(Request $request): Response
    {
        $filters = ['search' => $this->text($request, 'search'), 'month' => $this->month($request, fallback: '')];
        $query = PlanPayment::query()
            ->when($filters['month'] !== '', function (Builder $query) use ($filters): void {
                $first = CarbonImmutable::parse($filters['month'].'-01');
                $query->whereDate('paid_on', '>=', $first->toDateString())->whereDate('paid_on', '<=', $first->endOfMonth()->toDateString());
            })
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $like = $this->like($filters['search']);
                $query->where(fn (Builder $match) => $match->where('reference', 'like', $like)
                    ->orWhere('id', PlanPayment::idFromNumber($filters['search']) ?? 0)
                    ->orWhereHas('madrasa', fn (Builder $madrasa) => $madrasa->where('name', 'like', $like)));
            });

        return Inertia::render('platform/payments', [
            'rows' => (clone $query)->with('madrasa:id,name')->latest('paid_on')->latest('id')
                ->paginate(25)->withQueryString()->through(fn (PlanPayment $payment): array => [
                    ...$payment->toRow(),
                    'madrasa' => ['id' => $payment->tenant_id, 'name' => $payment->madrasa?->name],
                ]),
            'total' => (int) (clone $query)->live()->sum('amount'),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request, Tenant $tenant, MadrasaLifecycle $lifecycle): RedirectResponse
    {
        $data = $request->validate([
            ...$this->paymentRules('paid_on'),
            'access_ends_on' => ['nullable', ...MadrasaLifecycle::END_DATE_RULES],
        ]);

        $payment = $lifecycle->recordPayment($tenant, $this->user($request), [
            'amount' => (int) $data['amount'],
            'paid_on' => (string) $data['paid_on'],
            'method' => (string) $data['method'],
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
            'request_key' => (string) $data['request_key'],
            'access_ends_on' => $data['access_ends_on'] ?? null,
        ]);

        return back()->with('success', __('Payment :number is saved.', ['number' => $payment->number()]));
    }

    public function cancel(Request $request, PlanPayment $planPayment, MadrasaLifecycle $lifecycle): RedirectResponse
    {
        $data = $request->validate(['reason' => $this->reasonRule()]);
        $lifecycle->cancelPayment($planPayment, $this->user($request), $data['reason']);

        return back()->with('success', __('Payment :number is cancelled.', ['number' => $planPayment->number()]));
    }

    /** No madrasa is open on platform pages, so the day is the platform's own. */
    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(OverviewController::TIMEZONE);
    }
}
