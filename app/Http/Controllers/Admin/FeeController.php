<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fee;
use App\Models\Student;
use App\Models\StudentFeeDiscount;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeePayment;
use App\Models\StudentFeePaymentReversal;
use App\Support\SafeCsv;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FeeController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Student::class);
        $accessibleFees = fn () => Fee::whereHas(
            'student',
            fn ($query) => app(StudentAccess::class)->scope($query, $request->user()),
        );

        $fees = Fee::with(['student:id,name,roll_number', 'invoice:id,fee_id,total'])
            ->whereHas('student', fn ($query) => app(StudentAccess::class)->scope($query, $request->user()))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->month, fn ($q, $m) => $q->where('month', $m))
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn ($f) => [
                'id' => $f->id,
                'title' => $f->title,
                'amount' => $f->invoice?->total ?? $f->amount,
                'paid_amount' => $f->invoice?->paid ?? $f->paid_amount,
                'status' => $f->invoice?->status ?? $f->status,
                'invoice_id' => $f->invoice?->id,
                'due_date' => $f->due_date?->toDateString(),
                'month' => $f->month,
                'student' => $f->student ? [
                    'id' => $f->student->id,
                    'name' => $f->student->name,
                    'roll_number' => $f->student->roll_number,
                ] : null,
            ]);

        $summary = [
            'total' => $accessibleFees()->sum('amount'),
            'collected' => $accessibleFees()->sum('paid_amount'),
            'pending' => $accessibleFees()
                ->selectRaw('COALESCE(SUM(CASE WHEN amount > paid_amount THEN amount - paid_amount ELSE 0 END), 0) as outstanding')
                ->value('outstanding'),
            'overdue' => $accessibleFees()
                ->whereIn('status', ['pending', 'partial'])
                ->whereDate('due_date', '<', now()->toDateString())
                ->whereColumn('amount', '>', 'paid_amount')
                ->count(),
        ];

        $students = app(StudentAccess::class)->scope(Student::active(), $request->user())->get(['id', 'name', 'roll_number']);

        return Inertia::render('admin/fees', [
            'fees' => $fees,
            'summary' => $summary,
            'students' => $students,
            'filters' => $request->only(['status', 'month']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        $validated = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('tenant_id', $tenant->id)],
            'title' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer', 'min:1'],
            'due_date' => ['nullable', 'date'],
            'month' => ['nullable', 'string', 'max:20'],
        ]);
        $student = Student::findOrFail($validated['student_id']);
        Gate::authorize('manageFees', $student);

        DB::transaction(function () use ($tenant, $validated, $request): void {
            $fee = Fee::create($validated + ['status' => 'pending', 'paid_amount' => 0]);
            $invoiceNumber = 'INV-'.$tenant->id.'-'.str_pad((string) $fee->id, 6, '0', STR_PAD_LEFT);
            StudentFeeInvoice::create([
                'student_id' => $validated['student_id'],
                'fee_id' => $fee->id,
                'invoice_number' => $invoiceNumber,
                'title' => $validated['title'],
                'subtotal' => $validated['amount'],
                'discount_amount' => 0,
                'late_fee' => 0,
                'total' => $validated['amount'],
                'due_date' => $validated['due_date'] ?? null,
                'status' => 'pending',
                'created_by' => $request->user()->id,
            ]);
        });

        return back()->with('success', 'Fee record created.');
    }

    public function update(Request $request, Fee $fee): RedirectResponse
    {
        Gate::authorize('manageFees', $fee->student);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer', 'min:1'],
            'due_date' => ['nullable', 'date'],
            'month' => ['nullable', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($fee, $validated): void {
            $invoice = StudentFeeInvoice::where('fee_id', $fee->id)->lockForUpdate()->first();
            $lockedFee = Fee::whereKey($fee->id)->lockForUpdate()->firstOrFail();

            if ($invoice) {
                $paid = $invoice->paid;
                $discounts = (int) StudentFeeDiscount::where('invoice_id', $invoice->id)->sum('amount');
                $newTotal = (int) $validated['amount'] + (int) $invoice->late_fee - $discounts;
                if ($newTotal < 0 || $newTotal < $paid) {
                    throw ValidationException::withMessages([
                        'amount' => 'The fee cannot be reduced below existing discounts or the amount already collected.',
                    ]);
                }

                $invoice->update([
                    'title' => $validated['title'],
                    'subtotal' => $validated['amount'],
                    'discount_amount' => $discounts,
                    'total' => $newTotal,
                    'due_date' => $validated['due_date'] ?? null,
                    'note' => $validated['note'] ?? null,
                ]);
                $lockedFee->update($validated);
                $this->syncFeeLedger($invoice, $newTotal);
            } else {
                $lockedFee->update($validated);
            }
        });

        return back()->with('success', 'Fee updated.');
    }

    public function destroy(Fee $fee): RedirectResponse
    {
        Gate::authorize('manageFees', $fee->student);
        throw ValidationException::withMessages([
            'fee' => 'Financial records cannot be permanently deleted. Reverse or waive the invoice instead.',
        ]);
    }

    public function recordPayment(Request $request, StudentFeeInvoice $invoice): RedirectResponse
    {
        Gate::authorize('manageFees', $invoice->student);
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        abort_unless((int) $invoice->tenant_id === (int) $tenant->id, 404);

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'paid_at' => ['required', 'date'],
            'method' => ['required', Rule::in(['cash', 'bank', 'card', 'mobile', 'other'])],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($invoice, $validated, $request): void {
            $invoice = StudentFeeInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $balance = $invoice->balance;
            if ($validated['amount'] > $balance) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds the outstanding invoice balance.']);
            }

            $receipt = 'RCP-'.Str::upper((string) Str::uuid());
            StudentFeePayment::create([
                'student_id' => $invoice->student_id,
                'invoice_id' => $invoice->id,
                'receipt_number' => $receipt,
                'amount' => $validated['amount'],
                'paid_at' => $validated['paid_at'],
                'method' => $validated['method'],
                'reference' => $validated['reference'] ?? null,
                'note' => $validated['note'] ?? null,
                'recorded_by' => $request->user()->id,
            ]);

            $this->syncFeeLedger($invoice, paidDate: $validated['paid_at']);
        });

        return back()->with('success', 'Payment recorded.');
    }

    public function reversePayment(Request $request, StudentFeePayment $payment): RedirectResponse
    {
        Gate::authorize('manageFees', $payment->student);
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        abort_unless((int) $payment->tenant_id === (int) $tenant->id, 404);

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($payment, $validated, $request): void {
            $payment = StudentFeePayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $alreadyReversed = (int) $payment->reversals()->sum('amount');
            $available = (int) $payment->amount - $alreadyReversed;
            if ($validated['amount'] > $available) {
                throw ValidationException::withMessages(['amount' => 'Reversal exceeds the available payment amount.']);
            }

            StudentFeePaymentReversal::create([
                'payment_id' => $payment->id,
                'amount' => $validated['amount'],
                'reason' => $validated['reason'],
                'reversed_by' => $request->user()->id,
            ]);

            $invoice = StudentFeeInvoice::whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
            $this->syncFeeLedger($invoice);
        });

        return back()->with('success', 'Payment reversed.');
    }

    public function applyDiscount(Request $request, StudentFeeInvoice $invoice): RedirectResponse
    {
        Gate::authorize('manageFees', $invoice->student);
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);
        abort_unless((int) $invoice->tenant_id === (int) $tenant->id, 404);

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($invoice, $validated, $request): void {
            $invoice = StudentFeeInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $gross = (int) $invoice->subtotal + (int) $invoice->late_fee;
            $existingDiscounts = (int) StudentFeeDiscount::where('invoice_id', $invoice->id)->sum('amount');
            $available = max(0, $gross - $existingDiscounts - $invoice->paid);
            if ($validated['amount'] > $available) {
                throw ValidationException::withMessages([
                    'amount' => 'The discount cannot exceed the remaining balance after existing discounts and payments.',
                ]);
            }

            StudentFeeDiscount::create([
                'student_id' => $invoice->student_id,
                'invoice_id' => $invoice->id,
                'reason' => $validated['reason'],
                'amount' => $validated['amount'],
                'authorized_by' => $request->user()->id,
            ]);

            $totalDiscount = $existingDiscounts + (int) $validated['amount'];
            $invoice->update([
                'discount_amount' => $totalDiscount,
                'total' => $gross - $totalDiscount,
            ]);
            $this->syncFeeLedger($invoice);
        });

        return back()->with('success', 'Discount applied.');
    }

    public function exportReport(Request $request): StreamedResponse
    {
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant !== null, 403);

        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'partial', 'paid', 'waived'])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $invoices = StudentFeeInvoice::with('student:id,name,roll_number')
            ->whereHas('student', fn ($query) => app(StudentAccess::class)->scope($query, $request->user()))
            ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->when(isset($validated['date_from']), fn ($query) => $query->whereDate('due_date', '>=', $validated['date_from']))
            ->when(isset($validated['date_to']), fn ($query) => $query->whereDate('due_date', '<=', $validated['date_to']))
            ->orderBy('due_date')
            ->get();

        return response()->streamDownload(function () use ($invoices): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Invoice', 'Student', 'Roll Number', 'Title', 'Total', 'Paid', 'Balance', 'Status', 'Due Date']);
            foreach ($invoices as $invoice) {
                fputcsv($output, SafeCsv::row([
                    $invoice->invoice_number,
                    $invoice->student?->name,
                    $invoice->student?->roll_number,
                    $invoice->title,
                    $invoice->total,
                    $invoice->paid,
                    $invoice->balance,
                    $invoice->status,
                    $invoice->due_date?->toDateString(),
                ]));
            }
            fclose($output);
        }, 'fee-report.csv', ['Content-Type' => 'text/csv']);
    }

    private function syncFeeLedger(
        StudentFeeInvoice $invoice,
        ?int $feeAmount = null,
        ?string $paidDate = null,
    ): void {
        $invoice = $invoice->fresh();
        $paid = $invoice->paid;
        $status = match (true) {
            $invoice->balance === 0 && $paid === 0 => 'waived',
            $invoice->balance === 0 => 'paid',
            $paid > 0 => 'partial',
            default => 'pending',
        };

        $invoice->update(['status' => $status]);

        if ($invoice->fee_id !== null) {
            $feeChanges = [
                'amount' => $feeAmount ?? $invoice->total,
                'paid_amount' => $paid,
                'status' => $status,
                'due_date' => $invoice->due_date?->toDateString(),
            ];
            if ($paidDate !== null) {
                $feeChanges['paid_date'] = $paidDate;
            }
            Fee::whereKey($invoice->fee_id)->update($feeChanges);
        }
    }
}
