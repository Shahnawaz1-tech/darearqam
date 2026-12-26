<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\Fund;
use App\Models\SalaryPerson;
use App\Models\SalarySlip;
use App\Models\StudentFeePayment;
use App\Models\User;
use App\Services\Finance\FeePrinter;
use App\Services\Finance\FinanceAudit;
use App\Services\Finance\SalaryBook;
use App\Support\FinanceAccess;
use App\Support\MoneyList;
use App\Support\StaffAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
 * Salaries. The office makes and pays slips. What someone earns, additions,
 * deductions and cancelling need the owner or an admin, and nobody below them
 * may touch their own pay.
 */
class SalaryController extends Controller
{
    use WorksWithMoney;

    public function __construct(
        private readonly FinanceAccess $finance,
        private readonly SalaryBook $book,
        private readonly FinanceAudit $audit,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->recorder($request);
        $month = $this->month($request);
        $canApprove = $this->finance->canApprove($user);
        $slips = $this->slips($user, $month)->with(['person:id,name,job_title,user_id,branch_id', 'fund:id,kind'])->orderBy('id')->get();
        $live = $slips->where('status', '!=', 'cancelled');

        return Inertia::render('admin/salaries', [
            'month' => $month,
            'slips' => $slips->map(fn (SalarySlip $slip): array => [
                'id' => $slip->id,
                'personId' => $slip->person_id,
                'number' => $slip->number,
                'name' => $slip->person?->name,
                'jobTitle' => $slip->person?->job_title,
                'basic' => $slip->basic,
                'additions' => $slip->additions,
                'additionsNote' => $slip->additions_note,
                'deductions' => $slip->deductions,
                'deductionsNote' => $slip->deductions_note,
                'net' => $slip->net,
                'status' => $slip->status,
                'paidOn' => $slip->paid_on?->toDateString(),
                'method' => $slip->method,
                'fund' => $slip->fund?->kind,
                'cancelReason' => $slip->cancel_reason,
                'canPay' => $slip->status === 'draft' && $this->mayTouch($user, $slip->person),
                'canChange' => $slip->status === 'draft' && $canApprove && $this->mayTouch($user, $slip->person),
                'canCancel' => $slip->status !== 'cancelled' && $canApprove && $this->mayTouch($user, $slip->person),
            ])->values(),
            'totals' => [
                'net' => (int) $live->sum('net'),
                'paid' => (int) $live->where('status', 'paid')->sum('net'),
                'unpaid' => (int) $live->where('status', 'draft')->sum('net'),
            ],
            'people' => $this->finance->scope(SalaryPerson::query(), $user)->with('branch:id,name')->withExists('slips')->orderByDesc('is_active')->orderBy('name')->get()
                ->map(fn (SalaryPerson $person): array => [
                    'id' => $person->id,
                    'name' => $person->name,
                    'jobTitle' => $person->job_title,
                    'userId' => $person->user_id,
                    'branchId' => $person->branch_id,
                    'branch' => $person->branch?->name,
                    'amount' => $person->monthly_amount,
                    'active' => $person->is_active,
                    'canEdit' => $canApprove && $this->mayTouch($user, $person),
                    'canRemove' => $canApprove && ! $person->getAttribute('slips_exists') && $this->mayTouch($user, $person),
                ]),
            'accounts' => $canApprove ? $this->accounts($user) : [],
            'canApprove' => $canApprove,
            'funds' => Fund::spendable(),
            'branches' => $this->finance->branches($user),
        ]);
    }

    public function storePerson(Request $request): RedirectResponse
    {
        $user = $this->approver($request);
        $data = $this->person($request, $user);
        $person = DB::transaction(function () use ($data, $user): SalaryPerson {
            $person = SalaryPerson::create([...$data, 'created_by_name' => $user->name]);
            $this->audit->record('salary.person.added', $person, $user, $person->monthly_amount);

            return $person;
        });

        return back()->with('success', __(':name added.', ['name' => $person->name]));
    }

    public function updatePerson(Request $request, SalaryPerson $person): RedirectResponse
    {
        $user = $this->approver($request);
        abort_unless($this->mayTouch($user, $person), 403);
        $data = $this->person($request, $user, $person);
        $before = $person->only(['name', 'monthly_amount', 'is_active']);
        DB::transaction(function () use ($person, $data, $user, $before): void {
            $person->update($data);
            $this->audit->record('salary.person.changed', $person, $user, $person->monthly_amount, ['before' => $before]);
        });

        return back()->with('success', __('Saved.'));
    }

    /** Only someone added by mistake. Whoever has a slip stays, or the books would have a gap. */
    public function destroyPerson(Request $request, SalaryPerson $person): RedirectResponse
    {
        $user = $this->approver($request);
        abort_unless($this->mayTouch($user, $person), 403);
        DB::transaction(function () use ($person, $user): void {
            $person = SalaryPerson::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            if ($person->slips()->exists()) {
                throw ValidationException::withMessages(['message' => __('This person has salary slips, so they stay. Switch them off instead.')]);
            }
            $this->audit->record('salary.person.removed', $person, $user, $person->monthly_amount, ['name' => $person->name]);
            $person->delete();
        });

        return back()->with('success', __(':name removed.', ['name' => $person->name]));
    }

    /** Draft slips for the month, for everyone who is active and has none. */
    public function store(Request $request): RedirectResponse
    {
        $user = $this->recorder($request);
        $today = $this->today();
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m', 'after_or_equal:'.$today->subYear()->format('Y-m'), 'before_or_equal:'.$today->addMonthNoOverflow()->format('Y-m')],
        ]);
        $people = $this->finance->scope(SalaryPerson::query()->where('is_active', true)->where('monthly_amount', '>', 0), $user)->orderBy('name')->get();
        $made = $this->book->make($data['month'], $people, $user);

        return back()->with('success', __('Slips made: :count.', ['count' => $made]));
    }

    public function update(Request $request, SalarySlip $slip): RedirectResponse
    {
        $user = $this->approver($request);
        abort_unless($this->mayTouch($user, $slip->person), 403);
        $max = 'max:'.config('madrasa.finance.max_amount');
        $data = $request->validate([
            'additions' => ['required', 'integer', 'min:0', $max],
            'additions_note' => ['nullable', 'required_unless:additions,0', 'string', 'max:255'],
            'deductions' => ['required', 'integer', 'min:0', $max],
            'deductions_note' => ['nullable', 'required_unless:deductions,0', 'string', 'max:255'],
        ]);
        $this->book->adjust($slip, [
            'additions' => (int) $data['additions'],
            'additions_note' => $data['additions_note'] ?? null,
            'deductions' => (int) $data['deductions'],
            'deductions_note' => $data['deductions_note'] ?? null,
        ], $user);

        return back()->with('success', __('Slip updated.'));
    }

    public function pay(Request $request, SalarySlip $slip): RedirectResponse
    {
        $user = $this->recorder($request);
        abort_unless($this->mayTouch($user, $slip->person), 403);
        $this->book->pay([$slip->id], $this->paymentForm($request), $user);

        return back()->with('success', __('Salary paid.'));
    }

    /** Every draft of the month that this person may pay. */
    public function payAll(Request $request): RedirectResponse
    {
        $user = $this->recorder($request);
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];
        $ids = array_values($this->slips($user, $month)->where('status', 'draft')->with('person')->get()
            ->filter(fn (SalarySlip $slip): bool => $this->mayTouch($user, $slip->person))
            ->map(fn (SalarySlip $slip): int => $slip->id)->all());
        $paid = $this->book->pay($ids, $this->paymentForm($request), $user);

        return back()->with('success', __('Salaries paid: :count.', ['count' => $paid]));
    }

    public function cancel(Request $request, SalarySlip $slip): RedirectResponse
    {
        $user = $this->approver($request);
        abort_unless($this->mayTouch($user, $slip->person), 403);
        $data = $request->validate(['reason' => $this->reasonRule()]);
        $this->book->cancel($slip, $data['reason'], $user);

        return back()->with('success', __('Slip cancelled.'));
    }

    public function printSlip(Request $request, SalarySlip $slip, FeePrinter $printer): SymfonyResponse
    {
        $user = $this->recorder($request);
        abort_unless($this->finance->reaches($user, $slip->branch_id), 403);
        $slip->load('person', 'fund');

        return $printer->page('documents.salary-slip', ['slips' => new Collection([$slip])]);
    }

    public function print(Request $request, FeePrinter $printer): SymfonyResponse
    {
        $slips = $this->slips($this->recorder($request), $this->month($request))->where('status', '!=', 'cancelled')
            ->with(['person', 'fund'])->orderBy('id')->get();
        abort_if($slips->isEmpty(), 404, __('There are no salary slips for this month.'));

        return $printer->page('documents.salary-slip', ['slips' => $slips]);
    }

    public function export(Request $request): StreamedResponse
    {
        $month = $this->month($request);
        $slips = $this->slips($this->recorder($request), $month)->with('person')->orderBy('id')->get();

        return MoneyList::csv("salaries-{$month}.csv", [
            __('Slip'), __('Name'), __('Job'), __('Month'), __('Salary'), __('Additions'), __('Deductions'), __('Net pay'), __('Status'), __('Paid on'),
        ], array_values($slips->map(fn (SalarySlip $slip): array => [
            $slip->number, $slip->person?->name, $slip->person?->job_title, $slip->month, $slip->basic, $slip->additions,
            $slip->deductions, $slip->net, $this->statusLabel($slip->status), $slip->paid_on?->toDateString(),
        ])->all()));
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'paid' => __('Paid'),
            'cancelled' => __('Cancelled'),
            default => __('Not paid'),
        };
    }

    private function recorder(Request $request): User
    {
        $user = $this->user($request);
        $this->finance->authorizeRecord($user);

        return $user;
    }

    private function approver(Request $request): User
    {
        $user = $this->user($request);
        abort_unless($this->finance->canApprove($user), 403);

        return $user;
    }

    /** Within their branch and, unless owner or admin, not their own pay. */
    private function mayTouch(User $user, ?SalaryPerson $person): bool
    {
        return $person !== null
            && $this->finance->reaches($user, $person->branch_id)
            && ($user->isMadrasaAdmin() || $person->user_id !== $user->id);
    }

    /** @return Builder<SalarySlip> */
    private function slips(User $user, string $month): Builder
    {
        return $this->finance->scope(SalarySlip::query(), $user)->where('month', $month);
    }

    /** @return array{paid_on: string, method: string, reference: string|null, fund: string} */
    private function paymentForm(Request $request): array
    {
        $data = $request->validate([
            'paid_on' => $this->dayRule(),
            'method' => ['required', Rule::in(StudentFeePayment::METHODS)],
            'reference' => ['nullable', 'string', 'max:100'],
            'fund' => ['required', Rule::in(Fund::KINDS)],
        ]);

        return [
            'paid_on' => (string) $data['paid_on'],
            'method' => (string) $data['method'],
            'reference' => $data['reference'] ?? null,
            'fund' => (string) $data['fund'],
        ];
    }

    /** @return array{name: string, job_title: string|null, monthly_amount: int, user_id: int|null, branch_id: int|null, is_active: bool} */
    private function person(Request $request, User $user, ?SalaryPerson $existing = null): array
    {
        $tenantId = $this->tenant()->id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'job_title' => ['nullable', 'string', 'max:100'],
            'monthly_amount' => $this->amountRule(),
            'user_id' => ['nullable', 'integer', Rule::unique('salary_people', 'user_id')->where('tenant_id', $tenantId)->ignore($existing?->id)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'is_active' => ['boolean'],
        ]);
        $userId = isset($data['user_id']) ? (int) $data['user_id'] : null;
        if ($userId !== null && ! collect($this->accounts($user))->contains('id', $userId)) {
            throw ValidationException::withMessages(['user_id' => __('This account is not one of your staff.')]);
        }
        if ($userId === $user->id && ! $user->isMadrasaAdmin()) {
            throw ValidationException::withMessages(['user_id' => __('You cannot set your own salary.')]);
        }

        return [
            'name' => $data['name'],
            'job_title' => $data['job_title'] ?? null,
            'monthly_amount' => (int) $data['monthly_amount'],
            'user_id' => $userId,
            'branch_id' => $this->finance->branchFor($user, isset($data['branch_id']) ? (int) $data['branch_id'] : null),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    /**
     * Sign-ins of people who work here, inside the user's branch.
     *
     * @return list<array{id: int, name: string}>
     */
    private function accounts(User $user): array
    {
        return StaffAccounts::options($this->finance->limit($user));
    }
}
