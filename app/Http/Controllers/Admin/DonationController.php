<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Models\Fund;
use App\Models\StudentFeePayment;
use App\Models\User;
use App\Services\Finance\FeePrinter;
use App\Services\Finance\FinanceAudit;
use App\Services\Finance\FinanceNumbers;
use App\Services\Finance\FundBalances;
use App\Support\FinanceAccess;
use App\Support\MoneyList;
use App\Support\MoneyText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gifts into the funds. Zakat is received here and kept apart; nothing is paid
 * out of it until the mufti's answers are added.
 */
class DonationController extends Controller
{
    use WorksWithMoney;

    public function __construct(
        private readonly FinanceAccess $finance,
        private readonly FinanceNumbers $numbers,
        private readonly FinanceAudit $audit,
        private readonly FundBalances $balances,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->recorder($request);
        $filters = $this->filters($request);
        $query = $this->donations($user, $filters);
        $canApprove = $this->finance->canApprove($user);

        return Inertia::render('admin/donations', [
            'rows' => (clone $query)->with(['fund:id,kind', 'branch:id,name'])->latest('received_on')->latest('id')
                ->paginate(25)->withQueryString()->through(fn (Donation $donation): array => [
                    'id' => $donation->id,
                    'number' => $donation->number,
                    'date' => $donation->received_on->toDateString(),
                    'donor' => $donation->donor_name,
                    'phone' => $donation->donor_phone,
                    'amount' => $donation->amount,
                    'fund' => $donation->fund?->kind,
                    'method' => $donation->method,
                    'reference' => $donation->reference,
                    'note' => $donation->note,
                    'branch' => $donation->branch?->name,
                    'branchId' => $donation->branch_id,
                    'by' => $donation->recorded_by_name,
                    'cancelled' => $donation->cancelled_at !== null,
                    'cancelledBy' => $donation->cancelled_by_name,
                    'cancelReason' => $donation->cancel_reason,
                    'canCancel' => $canApprove && $donation->cancelled_at === null && $this->finance->reaches($user, $donation->branch_id),
                ]),
            'total' => (int) (clone $query)->live()->sum('amount'),
            'count' => (clone $query)->live()->count(),
            'months' => $this->months($this->finance->scope(Donation::query(), $user)->live(), 'received_on'),
            'filters' => $filters,
            // Fund balances belong to the whole madrasa, so a branch does not see them.
            'funds' => $this->finance->limit($user) === null ? $this->funds() : null,
            'kinds' => Fund::KINDS,
            'branches' => $this->finance->branches($user),
            'canOpen' => $user->isMadrasaAdmin(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->recorder($request);
        $tenantId = $this->tenant()->id;
        $data = $request->validate([
            ...$this->detailRules(),
            'fund' => ['required', Rule::in(Fund::KINDS)],
            'received_on' => $this->dayRule(),
            'amount' => $this->amountRule(),
            'method' => ['required', Rule::in(StudentFeePayment::METHODS)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'request_key' => ['required', 'uuid'],
        ]);
        $donation = Donation::query()->where('request_key', $data['request_key'])->first();
        if ($donation === null) {
            $branchId = $this->finance->branchFor($user, isset($data['branch_id']) ? (int) $data['branch_id'] : null);
            $donation = DB::transaction(function () use ($data, $user, $branchId): Donation {
                $donation = Donation::create([
                    ...$this->details($data),
                    'branch_id' => $branchId,
                    'fund_id' => Fund::forKind($data['fund'])->id,
                    'number' => $this->numbers->next(FinanceNumbers::DONATION),
                    'received_on' => $data['received_on'],
                    'amount' => (int) $data['amount'],
                    'method' => $data['method'],
                    'request_key' => $data['request_key'],
                    'recorded_by' => $user->id,
                    'recorded_by_name' => $user->name,
                ]);
                $this->audit->record('donation.received', $donation, $user, $donation->amount);

                return $donation;
            });
        }

        return back()->with('success', __('Donation saved. Receipt :number', ['number' => $donation->number]))
            ->with('receipt', route('admin.donations.receipt', $donation, false));
    }

    /** Who gave it and the notes. The amount, date, fund and method are never edited. */
    public function update(Request $request, Donation $donation): RedirectResponse
    {
        $user = $this->recorder($request);
        $this->finance->authorizeRecord($user, $donation->branch_id, existing: true);
        $data = $request->validate($this->detailRules());
        DB::transaction(function () use ($donation, $data, $user): void {
            $donation = Donation::query()->whereKey($donation->id)->lockForUpdate()->firstOrFail();
            if ($donation->cancelled_at !== null) {
                throw ValidationException::withMessages(['message' => __('This entry was cancelled and cannot be changed.')]);
            }
            $before = $donation->only(['donor_name', 'donor_phone', 'reference', 'note']);
            $donation->update($this->details($data));
            $this->audit->record('donation.changed', $donation, $user, $donation->amount, ['before' => $before]);
        });

        return back()->with('success', __('Donation updated.'));
    }

    public function cancel(Request $request, Donation $donation): RedirectResponse
    {
        $user = $this->user($request);
        $this->finance->authorizeApprove($user, $donation->branch_id);
        $data = $request->validate(['reason' => $this->reasonRule()]);
        DB::transaction(function () use ($donation, $data, $user): void {
            $fund = Fund::query()->whereKey($donation->fund_id)->lockForUpdate()->firstOrFail();
            $donation = Donation::query()->whereKey($donation->id)->lockForUpdate()->firstOrFail();
            if ($donation->cancelled_at !== null) {
                return;
            }
            // Money already paid out of a restricted fund cannot be taken back.
            if ($fund->kind !== Fund::GENERAL && $donation->amount > $this->balances->of($fund)) {
                throw ValidationException::withMessages(['reason' => __('Part of this money has already been paid out, so the donation cannot be cancelled.')]);
            }
            $donation->forceFill(['cancelled_at' => now(), 'cancelled_by_name' => $user->name, 'cancel_reason' => $data['reason']])->save();
            $this->audit->record('donation.cancelled', $donation, $user, $donation->amount, ['reason' => $data['reason']]);
        });

        return back()->with('success', __('Donation cancelled.'));
    }

    /** What was in hand when the madrasa started using this. */
    public function opening(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->isMadrasaAdmin(), 403);
        $rule = ['required', 'integer', 'min:0', 'max:'.config('madrasa.finance.max_amount')];
        $data = $request->validate(['fund' => ['required', Rule::in(Fund::KINDS)], 'opening_cash' => $rule, 'opening_bank' => $rule]);
        DB::transaction(function () use ($data, $user): void {
            Fund::forKind($data['fund']);
            $fund = Fund::query()->where('kind', $data['fund'])->lockForUpdate()->firstOrFail();
            $before = $fund->only(['opening_cash', 'opening_bank']);
            $fund->update(['opening_cash' => (int) $data['opening_cash'], 'opening_bank' => (int) $data['opening_bank']]);
            if ($fund->kind !== Fund::GENERAL && $this->balances->of($fund) < 0) {
                throw ValidationException::withMessages(['opening_cash' => __('More than this has already been paid out of this fund.')]);
            }
            $this->audit->record('fund.opening', $fund, $user, $fund->opening_cash + $fund->opening_bank, ['before' => $before]);
        });

        return back()->with('success', __('Opening balance saved.'));
    }

    public function receipt(Request $request, Donation $donation, FeePrinter $printer): SymfonyResponse
    {
        $user = $this->recorder($request);
        $this->finance->authorizeRecord($user, $donation->branch_id, existing: true);

        return $printer->page('documents.donation-receipt', ['donation' => $donation->load('fund')]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->donations($this->recorder($request), $this->filters($request))->with(['fund:id,kind', 'branch:id,name']);
        $rows = (function () use ($query) {
            foreach ($query->lazyById(500) as $donation) {
                yield [
                    $donation->number, $donation->received_on->toDateString(), $donation->donor_name, $donation->donor_phone,
                    Fund::label((string) $donation->fund?->kind), MoneyText::method($donation->method), $donation->branch?->name,
                    $donation->amount, $donation->cancelled_at === null ? '' : __('Cancelled'), $donation->recorded_by_name,
                ];
            }
        })();

        return MoneyList::csv('donations.csv', [
            __('Receipt'), __('Date'), __('Donor'), __('Phone'), __('Fund'), __('Paid by'), __('Branch'),
            __('Amount'), __('Status'), __('Recorded by'),
        ], $rows);
    }

    private function recorder(Request $request): User
    {
        $user = $this->user($request);
        $this->finance->authorizeRecord($user);

        return $user;
    }

    /** @return array<string, list<mixed>> */
    private function detailRules(): array
    {
        return [
            'donor_name' => ['nullable', 'string', 'max:120'],
            'donor_phone' => ['nullable', 'string', 'max:32'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{donor_name: string|null, donor_phone: string|null, reference: string|null, note: string|null}
     */
    private function details(array $data): array
    {
        return [
            'donor_name' => $data['donor_name'] ?? null,
            'donor_phone' => $data['donor_phone'] ?? null,
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
        ];
    }

    /** @return list<array{kind: string, balance: int, openingCash: int, openingBank: int, locked: bool}> */
    private function funds(): array
    {
        $saved = Fund::query()->get()->keyBy('kind');

        return array_map(function (string $kind) use ($saved): array {
            $fund = $saved->get($kind);

            return [
                'kind' => $kind,
                'balance' => $fund === null ? 0 : $this->balances->of($fund),
                'openingCash' => $fund->opening_cash ?? 0,
                'openingBank' => $fund->opening_bank ?? 0,
                'locked' => in_array($kind, Fund::LOCKED, true),
            ];
        }, Fund::KINDS);
    }

    /** @return array{search: string, fund: string, month: string, branch_id: string} */
    private function filters(Request $request): array
    {
        $month = $this->text($request, 'month');
        $fund = $this->text($request, 'fund');

        return [
            'search' => $this->text($request, 'search'),
            'fund' => in_array($fund, Fund::KINDS, true) ? $fund : '',
            'month' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : '',
            'branch_id' => $this->number($request, 'branch_id'),
        ];
    }

    /**
     * @param  array{search: string, fund: string, month: string, branch_id: string}  $filters
     * @return Builder<Donation>
     */
    private function donations(User $user, array $filters): Builder
    {
        return $this->finance->scope(Donation::query(), $user)
            ->when($filters['branch_id'] !== '', fn (Builder $query) => $query->where('branch_id', (int) $filters['branch_id']))
            ->when($filters['fund'] !== '', fn (Builder $query) => $query->whereHas('fund', fn (Builder $fund) => $fund->where('kind', $filters['fund'])))
            ->when($filters['month'] !== '', function (Builder $query) use ($filters): void {
                $first = CarbonImmutable::parse($filters['month'].'-01');
                $query->whereDate('received_on', '>=', $first->toDateString())->whereDate('received_on', '<=', $first->endOfMonth()->toDateString());
            })
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $like = $this->like($filters['search']);
                $query->where(fn (Builder $match) => $match->where('number', 'like', $like)
                    ->orWhere('donor_name', 'like', $like)->orWhere('donor_phone', 'like', $like));
            });
    }
}
