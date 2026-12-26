<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\CashTransfer;
use App\Models\Fund;
use App\Models\User;
use App\Services\Finance\CashBook;
use App\Services\Finance\FeePrinter;
use App\Services\Finance\FinanceAudit;
use App\Support\FinanceAccess;
use App\Support\MoneyList;
use App\Support\MoneyText;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The cash book and the month report. Balances belong to the whole madrasa;
 * a branch sees only its own money coming and going.
 *
 * @phpstan-import-type Line from CashBook
 *
 * @phpstan-type Report array{entries: list<Line>, opening: array{cash: int, bank: int}|null, closing: array{cash: int, bank: int}|null, received: int, paid: int, funds: list<array{kind: string, opening: int, received: int, paid: int, closing: int}>|null, income: list<array{type: string, fund: string, amount: int}>, spending: list<array{type: string, category: string|null, amount: int}>}
 */
class CashBookController extends Controller
{
    use WorksWithMoney;

    private const PER_PAGE = 100;

    public function __construct(
        private readonly FinanceAccess $finance,
        private readonly CashBook $book,
        private readonly FinanceAudit $audit,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->recorder($request);
        [$month, $fund] = $this->filters($request);
        $report = $this->report($user, $month, $fund);
        $page = max(1, $request->integer('page', 1));
        $entries = new LengthAwarePaginator(
            array_slice($report['entries'], ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            count($report['entries']), self::PER_PAGE, $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
        $canApprove = $this->finance->canApprove($user);
        $first = CarbonImmutable::parse("{$month}-01");

        return Inertia::render('admin/cash-book', [
            ...$report,
            'entries' => $entries,
            'month' => $month,
            'fund' => $fund,
            'kinds' => Fund::KINDS,
            // What each fund holds today, so a transfer can be checked while it is typed.
            'held' => $this->finance->limit($user) === null
                ? $this->book->opening(CarbonImmutable::parse($this->today())->addDay()->toDateString())
                : null,
            'transfers' => $this->finance->scope(CashTransfer::query(), $user)->with('fund:id,kind')
                ->whereDate('moved_on', '>=', $first->toDateString())->whereDate('moved_on', '<=', $first->endOfMonth()->toDateString())
                ->latest('moved_on')->latest('id')->get()->map(fn (CashTransfer $transfer): array => [
                    'id' => $transfer->id,
                    'date' => $transfer->moved_on->toDateString(),
                    'source' => $transfer->source,
                    'amount' => $transfer->amount,
                    'reference' => $transfer->reference,
                    'fund' => $transfer->fund?->getAttribute('kind'),
                    'by' => $transfer->recorded_by_name,
                    'cancelled' => $transfer->cancelled_at !== null,
                    'cancelReason' => $transfer->cancel_reason,
                    'canCancel' => $canApprove && $transfer->cancelled_at === null && $this->finance->reaches($user, $transfer->branch_id),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->recorder($request);
        $data = $request->validate([
            'fund' => ['required', Rule::in(Fund::KINDS)],
            'source' => ['required', Rule::in(CashTransfer::SOURCES)],
            'amount' => $this->amountRule(),
            'moved_on' => $this->dayRule(),
            'reference' => ['nullable', 'string', 'max:100'],
            'request_key' => ['required', 'uuid'],
        ]);
        if (! CashTransfer::query()->where('request_key', $data['request_key'])->exists()) {
            DB::transaction(function () use ($data, $user): void {
                $transfer = CashTransfer::create([
                    'branch_id' => $this->finance->branchFor($user, null),
                    'fund_id' => Fund::forKind($data['fund'])->id,
                    'moved_on' => $data['moved_on'],
                    'source' => $data['source'],
                    'amount' => (int) $data['amount'],
                    'reference' => $data['reference'] ?? null,
                    'request_key' => $data['request_key'],
                    'recorded_by_name' => $user->name,
                ]);
                $this->audit->record('transfer.made', $transfer, $user, $transfer->amount);
            });
        }

        return back()->with('success', __('Saved.'));
    }

    public function cancel(Request $request, CashTransfer $transfer): RedirectResponse
    {
        $user = $this->user($request);
        $this->finance->authorizeApprove($user, $transfer->branch_id);
        $data = $request->validate(['reason' => $this->reasonRule()]);
        DB::transaction(function () use ($transfer, $data, $user): void {
            $transfer = CashTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($transfer->cancelled_at !== null) {
                return;
            }
            $transfer->forceFill(['cancelled_at' => now(), 'cancelled_by_name' => $user->name, 'cancel_reason' => $data['reason']])->save();
            $this->audit->record('transfer.cancelled', $transfer, $user, $transfer->amount, ['reason' => $data['reason']]);
        });

        return back()->with('success', __('Cancelled.'));
    }

    public function export(Request $request): StreamedResponse
    {
        $user = $this->recorder($request);
        [$month, $fund] = $this->filters($request);
        $rows = array_map(fn (array $entry): array => [
            $entry['date'], $this->typeName($entry['type']), $entry['number'], $entry['details'], $entry['category'],
            Fund::label($entry['fund']), $entry['channel'] === 'cash' ? __('Cash') : __('Bank'),
            $entry['in'], $entry['out'], $entry['cash'], $entry['bank'],
        ], $this->report($user, $month, $fund)['entries']);

        return MoneyList::csv("cash-book-{$month}.csv", [
            __('Date'), __('Kind'), __('Number'), __('Details'), __('Category'), __('Fund'), __('Paid by'),
            __('Money in'), __('Money out'), __('Cash in hand'), __('In the bank'),
        ], $rows);
    }

    public function print(Request $request, FeePrinter $printer): SymfonyResponse
    {
        $user = $this->recorder($request);
        [$month, $fund] = $this->filters($request);
        $report = $this->report($user, $month, $fund);
        $tables = [];

        if ($report['funds'] !== null) {
            $tables[] = [
                'heading' => __('Funds'),
                'headings' => [__('Fund'), __('At the start'), __('Money in'), __('Money out'), __('At the end')],
                'rows' => array_map(fn (array $row): array => [Fund::label($row['kind']), $row['opening'], $row['received'], $row['paid'], $row['closing']], $report['funds']),
                'amounts' => [1, 2, 3, 4],
            ];
        }
        $tables[] = [
            'heading' => __('Money in'),
            'headings' => [__('Kind'), __('Fund'), __('Amount')],
            'rows' => [...array_map(fn (array $row): array => [$this->typeName($row['type']), Fund::label($row['fund']), $row['amount']], $report['income']), [__('Total'), '', $report['received']]],
            'amounts' => [2],
            'total' => true,
        ];
        $tables[] = [
            'heading' => __('Money out'),
            'headings' => [__('Kind'), __('Category'), __('Amount')],
            'rows' => [...array_map(fn (array $row): array => [$this->typeName($row['type']), $row['category'], $row['amount']], $report['spending']), [__('Total'), '', $report['paid']]],
            'amounts' => [2],
            'total' => true,
        ];
        $balances = $report['opening'] !== null;
        $tables[] = [
            'heading' => __('Day by day'),
            'headings' => [__('Date'), __('Number'), __('Details'), __('Paid by'), __('Money in'), __('Money out'), ...($balances ? [__('Cash in hand'), __('In the bank')] : [])],
            'rows' => array_map(fn (array $entry): array => [
                MoneyText::day(CarbonImmutable::parse($entry['date'])), $entry['number'],
                trim($this->typeName($entry['type']).': '.$entry['details'], ': '),
                $entry['channel'] === 'cash' ? __('Cash') : __('Bank'), $entry['in'] ?: '', $entry['out'] ?: '',
                ...($balances ? [$entry['cash'], $entry['bank']] : []),
            ], $report['entries']),
            'amounts' => [4, 5, 6, 7],
        ];

        return $printer->page('documents.money-table', [
            'title' => __('Cash book and month report'),
            'subtitle' => MoneyText::month($month).($fund === '' ? '' : ' — '.Fund::label($fund)),
            'left' => 0,
            'tables' => $tables,
        ]);
    }

    private function recorder(Request $request): User
    {
        $user = $this->user($request);
        $this->finance->authorizeRecord($user);

        return $user;
    }

    /** @return array{0: string, 1: string} The month and the fund, or all funds. */
    private function filters(Request $request): array
    {
        $fund = $this->text($request, 'fund');

        return [$this->month($request), in_array($fund, Fund::KINDS, true) ? $fund : ''];
    }

    private function typeName(string $type): string
    {
        return match ($type) {
            'fee' => __('Fee received'),
            'reversal' => __('Fee payment reversed'),
            'donation' => __('Donation'),
            'expense' => __('Expense'),
            'salary' => __('Salary'),
            default => __('Cash and bank transfer'),
        };
    }

    /** @return Report */
    private function report(User $user, string $month, string $fund): array
    {
        $first = CarbonImmutable::parse("{$month}-01");
        $limit = $this->finance->limit($user);
        $all = $this->book->entries($first->toDateString(), $first->endOfMonth()->toDateString(), $limit);
        $entries = $fund === '' ? $all : array_values(array_filter($all, fn (array $entry): bool => $entry['fund'] === $fund));
        $start = $limit === null ? $this->book->opening($first->toDateString()) : null;

        $opening = null;
        if ($start !== null) {
            $chosen = $fund === '' ? $start : [$fund => $start[$fund]];
            $opening = ['cash' => (int) array_sum(array_column($chosen, 'cash')), 'bank' => (int) array_sum(array_column($chosen, 'bank'))];
        }

        $running = $opening;
        $lines = [];
        $received = 0;
        $paid = 0;
        $income = [];
        $spending = [];
        foreach ($entries as $entry) {
            if ($running !== null) {
                $running[$entry['channel'] === 'cash' ? 'cash' : 'bank'] += $entry['in'] - $entry['out'];
            }
            $lines[] = [...$entry, 'cash' => $running['cash'] ?? null, 'bank' => $running['bank'] ?? null];
            // A transfer moves money; it neither earns nor spends it.
            if ($entry['type'] === 'transfer') {
                continue;
            }
            if ($entry['type'] === 'fee' || $entry['type'] === 'donation' || $entry['type'] === 'reversal') {
                // A reversal takes back fee income rather than being spending.
                $type = $entry['type'] === 'reversal' ? 'fee' : $entry['type'];
                $key = "{$type}|{$entry['fund']}";
                $income[$key] ??= ['type' => $type, 'fund' => $entry['fund'], 'amount' => 0];
                $income[$key]['amount'] += $entry['in'] - $entry['out'];
                $received += $entry['in'] - $entry['out'];
            } else {
                $key = "{$entry['type']}|{$entry['category']}";
                $spending[$key] ??= ['type' => $entry['type'], 'category' => $entry['category'], 'amount' => 0];
                $spending[$key]['amount'] += $entry['out'];
                $paid += $entry['out'];
            }
        }

        $funds = null;
        if ($start !== null) {
            $funds = [];
            foreach (Fund::KINDS as $kind) {
                if ($fund !== '' && $kind !== $fund) {
                    continue;
                }
                $moved = array_filter($entries, fn (array $entry): bool => $entry['fund'] === $kind && $entry['type'] !== 'transfer');
                $in = 0;
                $out = 0;
                foreach ($moved as $entry) {
                    if ($entry['type'] === 'reversal') {
                        $in -= $entry['out'];
                    } else {
                        $in += $entry['in'];
                        $out += $entry['out'];
                    }
                }
                $before = $start[$kind]['cash'] + $start[$kind]['bank'];
                $funds[] = ['kind' => $kind, 'opening' => $before, 'received' => $in, 'paid' => $out, 'closing' => $before + $in - $out];
            }
        }

        return [
            'entries' => $lines,
            'opening' => $opening,
            'closing' => $running,
            'received' => $received,
            'paid' => $paid,
            'funds' => $funds,
            'income' => array_values($income),
            'spending' => array_values($spending),
        ];
    }
}
