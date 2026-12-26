<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\PlanInvoice;
use App\Models\PlanPayment;
use App\Models\PlanRefund;
use App\Services\PlatformFigures;
use App\Support\MoneyList;
use App\Support\MoneyText;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What madrasas paid over a time. A register of payments, not an account book. */
class ReportController extends Controller
{
    use WorksWithMoney;

    private const PER_PAGE = 25;

    /** The longest time one report covers, in months. */
    private const LONGEST = 36;

    public function __construct(private readonly PlatformFigures $figures) {}

    public function index(Request $request): Response
    {
        [$first, $last] = $this->span($request);
        [$from, $to] = $this->days($first, $last);
        $months = $this->figures->months($first, $last);
        $madrasas = $this->figures->madrasas($from, $to);
        $page = max(1, $request->integer('page', 1));

        return Inertia::render('platform/reports', [
            'filters' => ['from' => $first, 'to' => $last],
            'longest' => self::LONGEST,
            'totals' => [
                'invoiced' => array_sum(array_column($months, 'invoiced')),
                'received' => array_sum(array_column($months, 'received')),
                'refunded' => array_sum(array_column($months, 'refunded')),
                // Of today, whatever months are chosen.
                'owed' => PlanInvoice::owed(PlanInvoice::query()),
            ],
            'months' => $months,
            'recurring' => $this->figures->recurring(),
            'methods' => $this->figures->methods($from, $to),
            'madrasas' => new LengthAwarePaginator(
                $madrasas->forPage($page, self::PER_PAGE)->values(), $madrasas->count(), self::PER_PAGE, $page,
                ['path' => $request->url(), 'query' => $request->query()],
            ),
        ]);
    }

    /** Every payment and refund of the chosen months, one line each. */
    public function export(Request $request): StreamedResponse
    {
        [$first, $last] = $this->span($request);
        [$from, $to] = $this->days($first, $last);

        $payments = $this->figures->payments($from, $to)->with(['madrasa:id,name', 'invoice:id'])->get()
            ->map(fn (PlanPayment $payment): array => [
                $payment->paid_on->toDateString(), __('Payment'), $payment->number(), $payment->madrasa?->name,
                $payment->invoice?->number(), MoneyText::method($payment->method), $payment->reference, $payment->amount, null, $payment->recorded_by_name,
            ]);
        $refunds = $this->figures->refunds($from, $to)->with(['madrasa:id,name', 'payment.invoice:id'])->get()
            ->map(fn (PlanRefund $refund): array => [
                $refund->refunded_on->toDateString(), __('Refund'), $refund->number(), $refund->madrasa?->name,
                $refund->payment?->invoice?->number(), MoneyText::method($refund->method), $refund->reference, null, $refund->amount, $refund->recorded_by_name,
            ]);

        return MoneyList::csv("plan-payments-{$first}-{$last}.csv", [
            __('Date'), __('Kind'), __('Number'), __('Madrasa'), __('Invoice'), __('Paid by'), __('Transaction number'),
            __('Received'), __('Paid back'), __('Written down by'),
        ], $payments->toBase()->concat($refunds->toBase())->sortBy(fn (array $row): string => $row[0].$row[2])->values()->all());
    }

    /**
     * The first and last month of the report: the last twelve, unless others are asked for.
     *
     * @return array{string, string}
     */
    private function span(Request $request): array
    {
        $now = CarbonImmutable::now(OverviewController::TIMEZONE)->startOfMonth();
        $last = $this->month($request, 'to', $now->format('Y-m'));
        $end = CarbonImmutable::parse("{$last}-01");
        $first = $this->month($request, 'from', $end->subMonths(11)->format('Y-m'));

        if ($first > $last) {
            [$first, $last] = [$last, $first];
            $end = CarbonImmutable::parse("{$last}-01");
        }

        return [max($first, $end->subMonths(self::LONGEST - 1)->format('Y-m')), $last];
    }

    /** @return array{string, string} */
    private function days(string $first, string $last): array
    {
        return ["{$first}-01", CarbonImmutable::parse("{$last}-01")->endOfMonth()->toDateString()];
    }
}
