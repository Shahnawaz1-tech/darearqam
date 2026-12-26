<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\Expense;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Money paid out. The amount, date, fund and method are never edited; a wrong
 * entry is cancelled with a reason and entered again.
 */
class ExpenseController extends Controller
{
    use WorksWithMoney;

    private const SUGGESTED = ['Electricity and gas', 'Rent', 'Food', 'Books and stationery', 'Repairs', 'Cleaning', 'Transport', 'Office'];

    private const PRINT_LIMIT = 1000;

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
        $query = $this->expenses($user, $filters);
        $canApprove = $this->finance->canApprove($user);

        return Inertia::render('admin/expenses', [
            'rows' => (clone $query)->with(['fund:id,kind', 'branch:id,name'])->latest('spent_on')->latest('id')
                ->paginate(25)->withQueryString()->through(fn (Expense $expense): array => [
                    'id' => $expense->id,
                    'number' => $expense->number,
                    'date' => $expense->spent_on->toDateString(),
                    'category' => $expense->category,
                    'payee' => $expense->payee,
                    'description' => $expense->description,
                    'amount' => $expense->amount,
                    'fund' => $expense->fund?->kind,
                    'method' => $expense->method,
                    'reference' => $expense->reference,
                    'branch' => $expense->branch?->name,
                    'branchId' => $expense->branch_id,
                    'hasBill' => $expense->bill_path !== null,
                    'by' => $expense->recorded_by_name,
                    'cancelled' => $expense->cancelled_at !== null,
                    'cancelledBy' => $expense->cancelled_by_name,
                    'cancelReason' => $expense->cancel_reason,
                    'canCancel' => $canApprove && $expense->cancelled_at === null && $this->finance->reaches($user, $expense->branch_id),
                ]),
            'total' => (int) (clone $query)->live()->sum('amount'),
            'count' => (clone $query)->live()->count(),
            'byCategory' => (clone $query)->live()->toBase()->selectRaw('category, count(*) as entries, sum(amount) as amount')
                ->groupBy('category')->orderByDesc('amount')->orderBy('category')->limit(12)->get()
                ->map(fn (object $row): array => ['category' => (string) $row->category, 'entries' => (int) $row->entries, 'amount' => (int) $row->amount]),
            'months' => $this->months($this->finance->scope(Expense::query(), $user)->live(), 'spent_on'),
            'filters' => $filters,
            'categories' => $this->finance->scope(Expense::query(), $user)->distinct()->orderBy('category')->limit(100)->pluck('category'),
            'suggestions' => array_map(fn (string $name): string => __($name), self::SUGGESTED),
            'funds' => Fund::spendable(),
            'branches' => $this->finance->branches($user),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->recorder($request);
        $tenantId = $this->tenant()->id;
        $data = $request->validate([
            ...$this->detailRules(),
            'spent_on' => $this->dayRule(),
            'amount' => $this->amountRule(),
            'fund' => ['required', Rule::in(Fund::KINDS)],
            'method' => ['required', Rule::in(StudentFeePayment::METHODS)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'request_key' => ['required', 'uuid'],
        ]);
        // A form sent twice is one expense.
        if (Expense::query()->where('request_key', $data['request_key'])->exists()) {
            return back()->with('success', __('Expense saved.'));
        }
        $branchId = $this->finance->branchFor($user, isset($data['branch_id']) ? (int) $data['branch_id'] : null);
        $file = $request->file('bill');
        $path = $file instanceof UploadedFile ? $file->store("tenants/{$tenantId}/expenses", 'private') : null;

        try {
            DB::transaction(function () use ($data, $user, $branchId, $file, $path): void {
                $fund = $this->balances->payFrom($data['fund'], (int) $data['amount']);
                $expense = Expense::create([
                    ...$this->details($data),
                    'branch_id' => $branchId,
                    'fund_id' => $fund->id,
                    'number' => $this->numbers->next(FinanceNumbers::EXPENSE),
                    'spent_on' => $data['spent_on'],
                    'amount' => (int) $data['amount'],
                    'method' => $data['method'],
                    'bill_path' => $path ?: null,
                    'bill_name' => $file instanceof UploadedFile ? mb_substr($file->getClientOriginalName(), 0, 200) : null,
                    'request_key' => $data['request_key'],
                    'recorded_by' => $user->id,
                    'recorded_by_name' => $user->name,
                ]);
                $this->audit->record('expense.recorded', $expense, $user, $expense->amount);
            });
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('private')->delete($path);
            }
            throw $error;
        }

        return back()->with('success', __('Expense saved.'));
    }

    /** The words and the bill photo. Nothing that changes the money. */
    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $user = $this->recorder($request);
        $this->finance->authorizeRecord($user, $expense->branch_id, existing: true);
        $data = $request->validate($this->detailRules());
        if ($expense->cancelled_at !== null) {
            throw ValidationException::withMessages(['message' => __('This entry was cancelled and cannot be changed.')]);
        }
        $changes = $this->details($data);
        $file = $request->file('bill');
        $old = null;
        if ($file instanceof UploadedFile) {
            $old = $expense->bill_path;
            $changes['bill_path'] = $file->store("tenants/{$this->tenant()->id}/expenses", 'private');
            $changes['bill_name'] = mb_substr($file->getClientOriginalName(), 0, 200);
        }
        $before = $expense->only(['category', 'payee', 'description', 'reference']);
        DB::transaction(function () use ($expense, $changes, $user, $before): void {
            $expense->update($changes);
            $this->audit->record('expense.changed', $expense, $user, $expense->amount, ['before' => $before]);
        });
        if ($old !== null) {
            Storage::disk('private')->delete($old);
        }

        return back()->with('success', __('Expense updated.'));
    }

    public function cancel(Request $request, Expense $expense): RedirectResponse
    {
        $user = $this->user($request);
        $this->finance->authorizeApprove($user, $expense->branch_id);
        $data = $request->validate(['reason' => $this->reasonRule()]);
        DB::transaction(function () use ($expense, $data, $user): void {
            $expense = Expense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            if ($expense->cancelled_at !== null) {
                return;
            }
            $expense->forceFill(['cancelled_at' => now(), 'cancelled_by_name' => $user->name, 'cancel_reason' => $data['reason']])->save();
            $this->audit->record('expense.cancelled', $expense, $user, $expense->amount, ['reason' => $data['reason']]);
        });

        return back()->with('success', __('Expense cancelled.'));
    }

    public function bill(Request $request, Expense $expense): StreamedResponse
    {
        $user = $this->recorder($request);
        $this->finance->authorizeRecord($user, $expense->branch_id, existing: true);
        abort_unless($expense->bill_path !== null && Storage::disk('private')->exists($expense->bill_path), 404);

        return Storage::disk('private')->download($expense->bill_path, $expense->bill_name ?? basename($expense->bill_path));
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->expenses($this->recorder($request), $this->filters($request))->with(['fund:id,kind', 'branch:id,name']);
        $rows = (function () use ($query) {
            foreach ($query->lazyById(500) as $expense) {
                yield [
                    $expense->number, $expense->spent_on->toDateString(), $expense->category, $expense->payee, $expense->description,
                    Fund::label((string) $expense->fund?->kind), MoneyText::method($expense->method), $expense->branch?->name,
                    $expense->amount, $expense->cancelled_at === null ? '' : __('Cancelled'), $expense->recorded_by_name,
                ];
            }
        })();

        return MoneyList::csv('expenses.csv', [
            __('Voucher'), __('Date'), __('Category'), __('Paid to'), __('Details'), __('Fund'), __('Paid by'), __('Branch'),
            __('Amount'), __('Status'), __('Recorded by'),
        ], $rows);
    }

    public function print(Request $request, FeePrinter $printer): SymfonyResponse
    {
        $filters = $this->filters($request);
        $query = $this->expenses($this->recorder($request), $filters)->live();
        $count = (clone $query)->count();
        $total = (int) (clone $query)->sum('amount');
        $rows = array_values((clone $query)->with('fund:id,kind')->orderBy('spent_on')->orderBy('id')->limit(self::PRINT_LIMIT)->get()
            ->map(fn (Expense $expense): array => [
                $expense->number, MoneyText::day($expense->spent_on), $expense->category,
                trim($expense->description.($expense->payee ? " — {$expense->payee}" : '')),
                Fund::label((string) $expense->fund?->kind), $expense->amount,
            ])->all());
        if ($rows !== []) {
            $rows[] = [__('Total'), '', '', '', '', $total];
        }

        return $printer->page('documents.money-table', [
            'title' => __('Expenses'),
            'subtitle' => $filters['month'] === '' ? null : MoneyText::month($filters['month']),
            'left' => max(0, $count - self::PRINT_LIMIT),
            'tables' => [[
                'headings' => [__('Voucher'), __('Date'), __('Category'), __('Details'), __('Fund'), __('Amount')],
                'rows' => $rows,
                'amounts' => [5],
                'total' => true,
            ]],
        ]);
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
            'category' => ['required', 'string', 'max:60'],
            'payee' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'bill' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{category: string, payee: string|null, description: string, reference: string|null}
     */
    private function details(array $data): array
    {
        return [
            'category' => trim((string) $data['category']),
            'payee' => $data['payee'] ?? null,
            'description' => (string) $data['description'],
            'reference' => $data['reference'] ?? null,
        ];
    }

    /** @return array{search: string, category: string, fund: string, month: string, branch_id: string} */
    private function filters(Request $request): array
    {
        $month = $this->text($request, 'month');
        $fund = $this->text($request, 'fund');

        return [
            'search' => $this->text($request, 'search'),
            'category' => $this->text($request, 'category'),
            'fund' => in_array($fund, Fund::KINDS, true) ? $fund : '',
            'month' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : '',
            'branch_id' => $this->number($request, 'branch_id'),
        ];
    }

    /**
     * @param  array{search: string, category: string, fund: string, month: string, branch_id: string}  $filters
     * @return Builder<Expense>
     */
    private function expenses(User $user, array $filters): Builder
    {
        return $this->finance->scope(Expense::query(), $user)
            ->when($filters['branch_id'] !== '', fn (Builder $query) => $query->where('branch_id', (int) $filters['branch_id']))
            ->when($filters['category'] !== '', fn (Builder $query) => $query->where('category', $filters['category']))
            ->when($filters['fund'] !== '', fn (Builder $query) => $query->whereHas('fund', fn (Builder $fund) => $fund->where('kind', $filters['fund'])))
            ->when($filters['month'] !== '', function (Builder $query) use ($filters): void {
                $first = CarbonImmutable::parse($filters['month'].'-01');
                $query->whereDate('spent_on', '>=', $first->toDateString())->whereDate('spent_on', '<=', $first->endOfMonth()->toDateString());
            })
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $like = $this->like($filters['search']);
                $query->where(fn (Builder $match) => $match->where('number', 'like', $like)
                    ->orWhere('description', 'like', $like)->orWhere('payee', 'like', $like));
            });
    }
}
