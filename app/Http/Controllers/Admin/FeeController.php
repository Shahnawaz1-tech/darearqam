<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentFeeDiscount;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Models\StudentFeePaymentReversal;
use App\Models\User;
use App\Services\Finance\ChallanMaker;
use App\Services\Finance\FeeLedger;
use App\Services\Finance\FinanceAudit;
use App\Support\FinanceAccess;
use App\Support\SafeCsv;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Fee bills (challans): the list, one bill, and corrections to it. */
class FeeController extends Controller
{
    use WorksWithMoney;

    /** "open" is pending and part-paid together; "overdue" is open and late. */
    private const FILTER_STATUSES = ['open', 'overdue', ...StudentFeeInvoice::STATUSES];

    public function __construct(
        private readonly StudentAccess $students,
        private readonly FinanceAccess $finance,
        private readonly FeeLedger $ledger,
        private readonly ChallanMaker $maker,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Student::class);
        $user = $this->user($request);
        $filters = $this->filters($request);
        $view = $this->text($request, 'view') === 'classes' ? 'classes' : '';
        $live = $this->bills($user, [...$filters, 'status' => ''])->live();
        $totals = (clone $live)->toBase()
            ->selectRaw('coalesce(sum(total), 0) as billed, coalesce(sum(paid_amount), 0) as paid')->first();
        $late = (clone $live)->overdue()->toBase()
            ->selectRaw('count(*) as bills, coalesce(sum(total), 0) as billed, coalesce(sum(paid_amount), 0) as paid')->first();

        return Inertia::render('admin/fees', [
            'bills' => $this->bills($user, $filters)
                ->with(['student:id,name,father_name,roll_number,admission_number,class_id', 'student.class:id,name'])->withExists('items')
                ->latest('id')->paginate(25)->withQueryString()
                ->through(fn (StudentFeeInvoice $bill): array => [
                    ...$this->row($bill),
                    'subtotal' => $bill->subtotal,
                    'fixedAmount' => (bool) $bill->getAttribute('items_exists'),
                    'note' => $bill->note,
                ]),
            'counts' => $this->counts($user, $filters),
            'today' => $this->receivedToday($user),
            'view' => $view,
            'byClass' => $view === 'classes' ? $this->byClass($user, $filters) : null,
            'canApprove' => $this->finance->canApprove($user),
            'summary' => [
                'billed' => (int) $totals->billed,
                'paid' => (int) $totals->paid,
                'owed' => (int) $totals->billed - (int) $totals->paid,
                'lateBills' => (int) $late->bills,
                'lateAmount' => (int) $late->billed - (int) $late->paid,
            ],
            'doubles' => DB::query()->fromSub($this->doubles($user), 'doubles')->count(),
            'filters' => $filters,
            'classes' => $this->classes($user),
            'branches' => $this->finance->branches($user),
            'students' => Inertia::optional(fn (): Collection => $this->studentChoices($request, $user)),
            'plan' => Inertia::optional(fn (): array => $this->maker->summary(
                $this->month($request, 'plan_month'),
                $this->maker->students($user, (int) $this->number($request, 'plan_class') ?: null, (int) $this->number($request, 'plan_branch') ?: null),
            )),
            'dueDay' => $this->tenant()->financeSetting('due_day'),
        ]);
    }

    public function show(Request $request, StudentFeeInvoice $invoice, FinanceAudit $audit): Response
    {
        $student = $this->authorizeBill($invoice);
        $invoice->load([
            'payments' => fn (Relation $payments) => $payments->with('reversals')->oldest('id'),
            'discounts' => fn (Relation $discounts) => $discounts->oldest('id'),
            'student.class:id,name', 'branch:id,name',
        ]);
        $older = StudentFeeInvoice::query()->owing()->where('student_id', $student->id)->whereKeyNot($invoice->id)->orderBy('due_date')->get();

        return Inertia::render('admin/fee-bill', [
            'bill' => [
                ...$this->row($invoice),
                'branch' => $invoice->branch?->name,
                'subtotal' => $invoice->subtotal,
                'discount' => $invoice->discount_amount,
                'lines' => $invoice->lines(),
                'fixedAmount' => $invoice->items->isNotEmpty(),
                'note' => $invoice->note,
                'madeBy' => $invoice->created_by_name,
                'madeAt' => $invoice->created_at?->toIso8601String(),
                'cancelledBy' => $invoice->cancelled_by_name,
                'cancelledAt' => $invoice->cancelled_at?->toIso8601String(),
                'cancelReason' => $invoice->cancel_reason,
            ],
            'payments' => $invoice->payments->map(fn (StudentFeePayment $payment): array => [
                'id' => $payment->id,
                'receipt' => $payment->receipt_number,
                'amount' => $payment->amount,
                'reversed' => (int) $payment->reversals->sum('amount'),
                'reversals' => $payment->reversals->map(fn (StudentFeePaymentReversal $reversal): array => [
                    'id' => $reversal->id, 'amount' => $reversal->amount, 'reason' => $reversal->reason,
                    'by' => $reversal->reversed_by_name, 'on' => $reversal->reversed_on?->toDateString(),
                ])->values(),
                'paidOn' => $payment->paid_at->toDateString(),
                'method' => $payment->method,
                'reference' => $payment->reference,
                'by' => $payment->recorded_by_name,
            ])->values(),
            'discounts' => $invoice->discounts->map(fn (StudentFeeDiscount $discount): array => [
                'id' => $discount->id,
                'amount' => $discount->amount,
                'reason' => $discount->reason,
                'by' => $discount->authorized_by_name,
                'cancelled' => $discount->cancelled_at !== null,
                'cancelReason' => $discount->cancel_reason,
            ])->values(),
            'older' => $older->map(fn (StudentFeeInvoice $bill): array => [
                'id' => $bill->id, 'number' => $bill->invoice_number, 'title' => $bill->title, 'balance' => $bill->balance,
            ])->values(),
            'history' => $audit->history($invoice),
            'canApprove' => Gate::allows('approveFees', $student),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('tenant_id', $this->tenant()->id)->whereNull('deleted_at')],
            ...$this->rules(),
            'month' => ['nullable', 'date_format:Y-m', ...$this->monthRange()],
        ]);
        $student = Student::query()->findOrFail((int) $data['student_id']);
        Gate::authorize('manageFees', $student);
        $this->ledger->open($student, [...$this->wording($data), 'month' => $data['month'] ?? null], $user);

        return back()->with('success', __('Bill made.'));
    }

    /** The office may correct the wording and dates. Changing the amount needs approval. */
    public function update(Request $request, StudentFeeInvoice $invoice): RedirectResponse
    {
        $student = $this->authorizeBill($invoice);
        $data = $request->validate($this->rules());
        if ((int) $data['amount'] !== $invoice->subtotal) {
            Gate::authorize('approveFees', $student);
        }
        $this->ledger->correct($invoice, $this->wording($data), $this->user($request));

        return back()->with('success', __('Bill updated.'));
    }

    public function cancel(Request $request, StudentFeeInvoice $invoice): RedirectResponse
    {
        Gate::authorize('approveFees', $this->authorizeBill($invoice));
        $data = $request->validate(['reason' => $this->reasonRule()]);
        $this->ledger->cancel($invoice, $data['reason'], $this->user($request));

        return back()->with('success', __('Bill cancelled.'));
    }

    public function exportReport(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', Student::class);
        $user = $this->user($request);
        $filters = $this->filters($request);
        $dates = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);
        $bills = $this->bills($user, $filters)
            ->when($dates['date_from'] ?? null, fn (Builder $query, string $from) => $query->whereDate('due_date', '>=', $from))
            ->when($dates['date_to'] ?? null, fn (Builder $query, string $to) => $query->whereDate('due_date', '<=', $to))
            ->with(['student:id,name,father_name,roll_number,class_id', 'student.class:id,name'])->orderBy('id');

        return response()->streamDownload(function () use ($bills): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [__('Bill number'), __('Student'), __('Father name'), __('Roll number'), __('Class'), __('Fee'), __('Month'), __('Total'), __('Paid'), __('Left to pay'), __('Status'), __('Due date')]);
            foreach ($bills->lazyById(500) as $bill) {
                fputcsv($output, SafeCsv::row([
                    $bill->invoice_number, $bill->student?->name, $bill->student?->father_name, $bill->student?->roll_number,
                    $bill->student?->class?->name, $bill->title, $bill->billing_month, $bill->total, $bill->paid_amount,
                    $bill->balance, $bill->statusLabel(), $bill->due_date?->toDateString(),
                ]));
            }
            fclose($output);
        }, 'fee-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function row(StudentFeeInvoice $bill): array
    {
        return [
            'id' => $bill->id,
            'number' => $bill->invoice_number,
            'title' => $bill->title,
            'month' => $bill->billing_month,
            'dueDate' => $bill->due_date?->toDateString(),
            'total' => $bill->total,
            'paid' => $bill->paid_amount,
            'balance' => $bill->balance,
            'status' => $bill->status,
            'late' => $bill->isOverdue(),
            'student' => $bill->student === null ? null : [
                'id' => $bill->student->id,
                'name' => $bill->student->name,
                'father' => $bill->student->father_name,
                'number' => $bill->student->roll_number ?: $bill->student->admission_number,
                'class' => $bill->student->class?->name,
            ],
        ];
    }

    /** @return array{search: string, status: string, month: string, class_id: string, branch_id: string, doubles: string} */
    private function filters(Request $request): array
    {
        $status = $this->text($request, 'status');

        return [
            'search' => $this->text($request, 'search'),
            'status' => in_array($status, self::FILTER_STATUSES, true) ? $status : '',
            'month' => $this->month($request, fallback: ''),
            'class_id' => $this->number($request, 'class_id'),
            'branch_id' => $this->number($request, 'branch_id'),
            'doubles' => $this->text($request, 'doubles') === '1' ? '1' : '',
        ];
    }

    /**
     * @param  array{search: string, status: string, month: string, class_id: string, branch_id: string, doubles: string}  $filters
     * @return Builder<StudentFeeInvoice>
     */
    private function bills(User $user, array $filters): Builder
    {
        return StudentFeeInvoice::query()
            ->whereHas('student', fn (Builder $student) => $this->students->scope($student, $user)
                ->when($filters['class_id'] !== '', fn (Builder $query) => $query->where('students.class_id', (int) $filters['class_id']))
                ->when($filters['branch_id'] !== '', fn (Builder $query) => $query->where('students.branch_id', (int) $filters['branch_id'])))
            ->when($filters['month'] !== '', fn (Builder $query) => $query->where('billing_month', $filters['month']))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $like = $this->like($filters['search']);
                $query->where(fn (Builder $match) => $match->where('invoice_number', 'like', $like)
                    ->orWhereHas('student', fn (Builder $student) => $student->where(fn (Builder $name) => $name
                        ->where('name', 'like', $like)->orWhere('father_name', 'like', $like)
                        ->orWhere('roll_number', 'like', $like)->orWhere('admission_number', 'like', $like))));
            })
            ->when($filters['doubles'] === '1', fn (Builder $query) => $query->live()->whereNotNull('billing_month')
                ->whereExists(fn ($other) => $other->from('student_fee_invoices as other')
                    ->whereColumn('other.tenant_id', 'student_fee_invoices.tenant_id')
                    ->whereColumn('other.student_id', 'student_fee_invoices.student_id')
                    ->whereColumn('other.billing_month', 'student_fee_invoices.billing_month')
                    ->whereColumn('other.id', '!=', 'student_fee_invoices.id')
                    ->whereNull('other.cancelled_at')))
            ->when($filters['status'] !== '', fn (Builder $query) => match ($filters['status']) {
                'open' => $query->owing(),
                'overdue' => $query->overdue(),
                'cancelled' => $query->whereNotNull('student_fee_invoices.cancelled_at'),
                default => $query->live()->where('student_fee_invoices.status', $filters['status']),
            });
    }

    /**
     * How many bills each choice of status would show.
     *
     * @param  array{search: string, status: string, month: string, class_id: string, branch_id: string, doubles: string}  $filters
     * @return array<string, int>
     */
    private function counts(User $user, array $filters): array
    {
        $live = 'student_fee_invoices.cancelled_at is null';
        $open = "{$live} and student_fee_invoices.status in ('pending', 'partial')";
        $row = $this->bills($user, [...$filters, 'status' => ''])->toBase()
            ->selectRaw('count(*) as every')
            ->selectRaw("coalesce(sum(case when {$open} then 1 else 0 end), 0) as open")
            ->selectRaw("coalesce(sum(case when {$open} and student_fee_invoices.due_date < ? then 1 else 0 end), 0) as overdue", [$this->today()->toDateString()])
            ->selectRaw("coalesce(sum(case when {$live} and student_fee_invoices.status = 'partial' then 1 else 0 end), 0) as partial")
            ->selectRaw("coalesce(sum(case when {$live} and student_fee_invoices.status = 'paid' then 1 else 0 end), 0) as paid")
            ->selectRaw("coalesce(sum(case when {$live} and student_fee_invoices.status = 'waived' then 1 else 0 end), 0) as waived")
            ->selectRaw('coalesce(sum(case when student_fee_invoices.cancelled_at is not null then 1 else 0 end), 0) as cancelled')
            ->first();

        return [
            'all' => (int) ($row->every ?? 0),
            'open' => (int) ($row->open ?? 0),
            'overdue' => (int) ($row->overdue ?? 0),
            'partial' => (int) ($row->partial ?? 0),
            'paid' => (int) ($row->paid ?? 0),
            'waived' => (int) ($row->waived ?? 0),
            'cancelled' => (int) ($row->cancelled ?? 0),
        ];
    }

    /** @return array{amount: int, receipts: int} What the fee desk took today, less what was put back. */
    private function receivedToday(User $user): array
    {
        $payments = StudentFeePayment::query()->whereDate('paid_at', $this->today()->toDateString())
            ->whereHas('student', fn (Builder $student) => $this->students->scope($student, $user))
            ->withSum('reversals', 'amount')->get(['id', 'amount'])
            ->map(fn (StudentFeePayment $payment): int => $payment->amount - (int) $payment->getAttribute('reversals_sum_amount'))
            ->filter(fn (int $amount): bool => $amount > 0);

        return ['amount' => (int) $payments->sum(), 'receipts' => $payments->count()];
    }

    /**
     * How far each class is with paying.
     *
     * @param  array{search: string, status: string, month: string, class_id: string, branch_id: string, doubles: string}  $filters
     * @return list<array{id: int, name: string|null, bills: int, paidBills: int, billed: int, paid: int, left: int, late: int}>
     */
    private function byClass(User $user, array $filters): array
    {
        $rows = $this->bills($user, [...$filters, 'status' => ''])->live()->toBase()
            ->selectSub(Student::withTrashed()->select('students.class_id')->whereColumn('students.id', 'student_fee_invoices.student_id')->toBase(), 'of_class')
            ->selectRaw('count(*) as bills, sum(total) as billed, sum(paid_amount) as paid')
            ->selectRaw("sum(case when student_fee_invoices.status in ('paid', 'waived') then 1 else 0 end) as paid_bills")
            ->selectRaw("sum(case when student_fee_invoices.status in ('pending', 'partial') and student_fee_invoices.due_date < ? then total - paid_amount else 0 end) as late", [$this->today()->toDateString()])
            ->groupBy('of_class')->get();
        $names = MadrasaClass::query()->whereIn('id', $rows->pluck('of_class')->filter())->pluck('name', 'id');

        return array_values($rows->map(fn (object $row): array => [
            'id' => (int) $row->of_class,
            'name' => $names->get((int) $row->of_class),
            'bills' => (int) $row->bills,
            'paidBills' => (int) $row->paid_bills,
            'billed' => (int) $row->billed,
            'paid' => (int) $row->paid,
            'left' => (int) $row->billed - (int) $row->paid,
            'late' => (int) $row->late,
        ])->sortBy([['left', 'desc'], ['name', 'asc']])->all());
    }

    /** Students with more than one live bill for the same month. */
    private function doubles(User $user): QueryBuilder
    {
        return $this->bills($user, ['search' => '', 'status' => '', 'month' => '', 'class_id' => '', 'branch_id' => '', 'doubles' => ''])
            ->live()->whereNotNull('billing_month')->toBase()
            ->select('student_id', 'billing_month')->groupBy('student_id', 'billing_month')->having(DB::raw('count(*)'), '>', 1);
    }

    /** @return Collection<int, MadrasaClass> */
    private function classes(User $user): Collection
    {
        $limit = $this->finance->limit($user);

        return MadrasaClass::active()->when($limit !== null, fn (Builder $query) => $query->where('branch_id', $limit))
            ->orderBy('name')->get(['id', 'name'])->toBase();
    }

    /** @return Collection<int, array{id: int, name: string, number: string|null, hasParent: bool}> */
    private function studentChoices(Request $request, User $user): Collection
    {
        return $this->students->scope(Student::active(), $user)
            ->where('class_id', $request->integer('for_class'))->orderBy('name')->get(['id', 'name', 'roll_number', 'admission_number'])
            ->map(fn (Student $student): array => [
                'id' => $student->id, 'name' => $student->name,
                'number' => $student->roll_number ?: $student->admission_number, 'hasParent' => false,
            ])->toBase();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, amount: int, due_date: string|null, note: string|null}
     */
    private function wording(array $data): array
    {
        return [
            'title' => (string) $data['title'],
            'amount' => (int) $data['amount'],
            'due_date' => $data['due_date'] ?? null,
            'note' => $data['note'] ?? null,
        ];
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
            'amount' => $this->amountRule(),
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return list<mixed> A slip such as 2062 for 2026 is refused. */
    private function monthRange(): array
    {
        $today = $this->today();

        return ['after_or_equal:'.$today->subYears(3)->format('Y-m'), 'before_or_equal:'.$today->addMonthsNoOverflow(3)->format('Y-m')];
    }

    private function authorizeBill(StudentFeeInvoice $invoice): Student
    {
        $student = $invoice->student ?? throw ValidationException::withMessages(['message' => __('This student no longer exists.')]);
        Gate::authorize('manageFees', $student);

        return $student;
    }
}
