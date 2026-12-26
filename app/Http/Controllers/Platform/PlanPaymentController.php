<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Concerns\SendsPaymentProof;
use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\PlanPayment;
use App\Models\PlanRefund;
use App\Models\StudentFeePayment;
use App\Models\Tenant;
use App\Services\MadrasaLifecycle;
use App\Services\PlanBilling;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What madrasas paid for their plans: written down by the platform owner, or
 * sent by the madrasa and checked here. No money is collected or sent here.
 */
class PlanPaymentController extends Controller
{
    use SendsPaymentProof, WorksWithMoney;

    public function index(Request $request, PlanBilling $billing): Response
    {
        $state = $this->text($request, 'state');
        $filters = [
            'search' => $this->text($request, 'search'),
            'month' => $this->month($request, fallback: ''),
            'state' => in_array($state, [...PlanPayment::STATES, 'cancelled'], true) ? $state : '',
        ];
        $query = PlanPayment::query()
            ->when($filters['month'] !== '', function (Builder $query) use ($filters): void {
                $first = CarbonImmutable::parse($filters['month'].'-01');
                $query->whereDate('paid_on', '>=', $first->toDateString())->whereDate('paid_on', '<=', $first->endOfMonth()->toDateString());
            })
            ->when($filters['state'] !== '', fn (Builder $query) => $filters['state'] === 'cancelled'
                ? $query->whereNotNull('cancelled_at')
                : $query->where('state', $filters['state'])->whereNull('cancelled_at'))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $like = $this->like($filters['search']);
                $query->where(fn (Builder $match) => $match->where('reference', 'like', $like)
                    ->orWhere('id', PlanPayment::idFromNumber($filters['search']) ?? 0)
                    ->orWhereHas('madrasa', fn (Builder $madrasa) => $madrasa->where('name', 'like', $like)));
            });

        $rows = (clone $query)->with(['madrasa.lastSubscription', 'invoice', 'refunds'])->latest('paid_on')->latest('id')
            ->paginate(25)->withQueryString();
        $checks = self::checks($rows->getCollection(), $billing);

        return Inertia::render('platform/payments', [
            'rows' => $rows->through(fn (PlanPayment $payment): array => [
                ...$payment->toRow(),
                'check' => $checks[$payment->id] ?? null,
                'madrasa' => ['id' => $payment->tenant_id, 'name' => $payment->madrasa?->name],
            ]),
            'total' => PlanPayment::received($query),
            // Of all madrasas, whatever the list below is showing.
            'waiting' => PlanPayment::query()->where('state', PlanPayment::WAITING)->count(),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request, Tenant $tenant, PlanBilling $billing): RedirectResponse
    {
        $data = $request->validate([
            ...$this->paymentRules('paid_on'),
            'invoice_id' => ['nullable', 'integer'],
            'access_ends_on' => ['nullable', ...MadrasaLifecycle::END_DATE_RULES],
        ]);

        $payment = $billing->record($tenant, $this->user($request), [
            'amount' => (int) $data['amount'],
            'paid_on' => (string) $data['paid_on'],
            'method' => (string) $data['method'],
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
            'request_key' => (string) $data['request_key'],
            'invoice_id' => isset($data['invoice_id']) ? (int) $data['invoice_id'] : null,
            'access_ends_on' => $data['access_ends_on'] ?? null,
        ]);

        return back()->with('success', __('Payment :number is saved.', ['number' => $payment->number()]));
    }

    public function verify(Request $request, PlanPayment $planPayment, PlanBilling $billing): RedirectResponse
    {
        $data = $request->validate([
            'invoice_id' => ['nullable', 'integer'],
            'access_ends_on' => ['nullable', ...MadrasaLifecycle::END_DATE_RULES],
        ]);
        $billing->verify($planPayment, $this->user($request), isset($data['invoice_id']) ? (int) $data['invoice_id'] : null, $data['access_ends_on'] ?? null);

        return back()->with('success', __('Payment :number is confirmed.', ['number' => $planPayment->number()]));
    }

    public function refuse(Request $request, PlanPayment $planPayment, PlanBilling $billing): RedirectResponse
    {
        $data = $request->validate(['reason' => $this->reasonRule()]);
        $billing->refuse($planPayment, $this->user($request), $data['reason']);

        return back()->with('success', __('Payment :number is refused and the madrasa is told why.', ['number' => $planPayment->number()]));
    }

    public function cancel(Request $request, PlanPayment $planPayment, PlanBilling $billing): RedirectResponse
    {
        $data = $request->validate(['reason' => $this->reasonRule()]);
        $billing->cancelPayment($planPayment, $this->user($request), $data['reason']);

        return back()->with('success', __('Payment :number is cancelled.', ['number' => $planPayment->number()]));
    }

    public function refund(Request $request, PlanPayment $planPayment, PlanBilling $billing): RedirectResponse
    {
        $data = $request->validate([
            'amount' => $this->amountRule(),
            'refunded_on' => $this->dayRule(),
            'method' => ['required', Rule::in(StudentFeePayment::METHODS)],
            'reference' => ['nullable', 'string', 'max:100'],
            'reason' => $this->reasonRule(),
            'request_key' => ['required', 'uuid'],
        ]);
        $refund = $billing->refund($planPayment, $this->user($request), [
            'amount' => (int) $data['amount'],
            'refunded_on' => (string) $data['refunded_on'],
            'method' => (string) $data['method'],
            'reference' => $data['reference'] ?? null,
            'reason' => (string) $data['reason'],
            'request_key' => (string) $data['request_key'],
        ]);

        return back()->with('success', __('Refund :number is saved.', ['number' => $refund->number()]));
    }

    public function cancelRefund(Request $request, PlanRefund $planRefund, PlanBilling $billing): RedirectResponse
    {
        $data = $request->validate(['reason' => $this->reasonRule()]);
        $billing->cancelRefund($planRefund, $this->user($request), $data['reason']);

        return back()->with('success', __('Refund :number is cancelled.', ['number' => $planRefund->number()]));
    }

    public function proof(PlanPayment $planPayment): StreamedResponse
    {
        return $this->sendProof($planPayment);
    }

    /**
     * What helps to check the payments that still wait: the invoices of that
     * madrasa, a last day to suggest, and payments with the same number.
     *
     * @param  Collection<int, PlanPayment>  $payments
     * @return array<int, array<string, mixed>> by payment
     */
    public static function checks(Collection $payments, PlanBilling $billing): array
    {
        $waiting = $payments->where('state', PlanPayment::WAITING);
        $same = PlanPayment::query()->whereIn('reference', $waiting->pluck('reference')->filter()->unique())
            ->where('state', '!=', PlanPayment::REFUSED)->whereNull('cancelled_at')->orderBy('id')->get(['id', 'reference']);
        $invoices = [];
        $checks = [];

        foreach ($waiting as $payment) {
            $madrasa = $payment->madrasa;
            if ($madrasa === null) {
                continue;
            }
            $open = $invoices[$madrasa->id] ??= $billing->openInvoices($madrasa);
            // Paid in the meantime, but still the one this payment names.
            if ($payment->invoice !== null && ! in_array($payment->invoice_id, array_column($open, 'id'), true)) {
                $open = [['id' => $payment->invoice->id, 'number' => $payment->invoice->number(), 'title' => $payment->invoice->title, 'left' => 0, 'suggested' => null], ...$open];
            }
            $checks[$payment->id] = [
                'invoices' => $open,
                'suggested' => $billing->suggestedEnd($madrasa, null),
                'endsOn' => $madrasa->access_ends_on?->toDateString(),
                'canMoveEnd' => in_array($madrasa->status, [Tenant::STATUS_ACTIVE, Tenant::STATUS_SUSPENDED], true),
                'sameReference' => $same->where('id', '!=', $payment->id)
                    ->filter(fn (PlanPayment $other): bool => mb_strtolower((string) $other->reference) === mb_strtolower((string) $payment->reference))
                    ->map(fn (PlanPayment $other): string => $other->number())->values()->all(),
            ];
        }

        return $checks;
    }

    /** No madrasa is open on platform pages, so the day is the platform's own. */
    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(OverviewController::TIMEZONE);
    }
}
