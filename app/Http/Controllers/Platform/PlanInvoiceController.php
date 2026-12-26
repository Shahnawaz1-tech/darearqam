<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\PlanInvoice;
use App\Models\Tenant;
use App\Services\PlanBilling;
use App\Services\PlanInvoicePrinter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Invoices the platform owner writes to madrasas. */
class PlanInvoiceController extends Controller
{
    use WorksWithMoney;

    private const STATUSES = ['open', 'late', 'paid', 'cancelled'];

    public function index(Request $request): Response
    {
        $status = $this->text($request, 'status');
        $filters = [
            'search' => $this->text($request, 'search'),
            'status' => in_array($status, self::STATUSES, true) ? $status : '',
        ];
        $today = $this->today()->toDateString();

        $query = PlanInvoice::query()
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $like = $this->like($filters['search']);
                $query->where(fn (Builder $match) => $match->where('title', 'like', $like)
                    ->orWhere('id', PlanInvoice::idFromNumber($filters['search']) ?? 0)
                    ->orWhereHas('madrasa', fn (Builder $madrasa) => $madrasa->where('name', 'like', $like)));
            });
        match ($filters['status']) {
            'open' => $query->owing(),
            'late' => $query->late($today),
            'paid' => $query->settled(),
            'cancelled' => $query->whereNotNull('cancelled_at'),
            default => null,
        };

        return Inertia::render('platform/invoices', [
            'rows' => (clone $query)->withPaid()->with('madrasa:id,name')->latest('issued_on')->latest('id')
                ->paginate(25)->withQueryString()->through(fn (PlanInvoice $invoice): array => [
                    ...$invoice->toRow($today),
                    'madrasa' => ['id' => $invoice->tenant_id, 'name' => $invoice->madrasa?->name],
                ]),
            // Of all madrasas, whatever the list below is showing.
            'owed' => PlanInvoice::owed(PlanInvoice::query()),
            'late' => PlanInvoice::owed(PlanInvoice::query()->late($today)),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request, Tenant $tenant, PlanBilling $billing): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'period_from' => ['nullable', 'required_with:period_to', 'date_format:Y-m-d', 'after:2020-01-01', 'before:2100-01-01'],
            'period_to' => ['nullable', 'required_with:period_from', 'date_format:Y-m-d', 'after_or_equal:period_from', 'before:2100-01-01'],
            'amount' => $this->amountRule(),
            'issued_on' => $this->dayRule(),
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:issued_on', 'before:2100-01-01'],
            'note' => ['nullable', 'string', 'max:500'],
            'request_key' => ['required', 'uuid'],
        ]);

        $invoice = $billing->invoice($tenant, $this->user($request), [
            'title' => (string) $data['title'],
            'period_from' => $data['period_from'] ?? null,
            'period_to' => $data['period_to'] ?? null,
            'amount' => (int) $data['amount'],
            'issued_on' => (string) $data['issued_on'],
            'due_on' => (string) $data['due_on'],
            'note' => $data['note'] ?? null,
            'request_key' => (string) $data['request_key'],
        ]);

        return back()->with('success', __('Invoice :number is saved.', ['number' => $invoice->number()]))
            ->with('receipt', route('platform.invoices.print', $invoice));
    }

    public function cancel(Request $request, PlanInvoice $planInvoice, PlanBilling $billing): RedirectResponse
    {
        $data = $request->validate(['reason' => $this->reasonRule()]);
        $billing->cancelInvoice($planInvoice, $this->user($request), $data['reason']);

        return back()->with('success', __('Invoice :number is cancelled.', ['number' => $planInvoice->number()]));
    }

    public function print(PlanInvoice $planInvoice, PlanInvoicePrinter $printer): HttpResponse
    {
        return $printer->page($planInvoice);
    }

    /** No madrasa is open on platform pages, so the day is the platform's own. */
    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now(OverviewController::TIMEZONE);
    }
}
