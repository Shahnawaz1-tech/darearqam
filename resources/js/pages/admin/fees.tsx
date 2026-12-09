import { useState } from 'react';
import { MobileFees } from '@/components/mobile/screens/MobileFees';
import { useIsMobile } from '@/hooks/use-mobile';
import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    ChevronLeft,
    ChevronRight,
    CreditCard,
    Loader2,
    Plus,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

// ─── Types ────────────────────────────────────────────────────────────────────

interface FeeRecord extends Record<string, unknown> {
    id: number;
    title: string;
    amount: number;
    paid_amount: number;
    status: string;
    invoice_id: number | null;
    due_date: string | null;
    month: string | null;
    student: { id: number; name: string; roll_number: string | null } | null;
}

interface StudentOption extends Record<string, unknown> {
    id: number;
    name: string;
    roll_number: string | null;
}

interface FeeSummary extends Record<string, unknown> {
    total: number;
    collected: number;
    pending: number;
    overdue: number;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface PaginatedFees extends Record<string, unknown> {
    data: FeeRecord[];
    current_page: number;
    last_page: number;
    total: number;
    links: PaginationLink[];
}

interface Props extends Record<string, unknown> {
    fees: PaginatedFees;
    summary: FeeSummary;
    students: StudentOption[];
    filters: { status?: string; month?: string };
}

// ─── Constants ────────────────────────────────────────────────────────────────

const STATUS_OPTIONS = ['', 'paid', 'pending', 'partial', 'waived'] as const;

// ─── Helpers ──────────────────────────────────────────────────────────────────

function pkr(amount: number): string {
    return new Intl.NumberFormat('en-PK').format(amount);
}

function statusBadge(status: string): string {
    const map: Record<string, string> = {
        paid: 'bg-success-soft text-success-ink',
        pending: 'bg-warning-soft text-warning-ink',
        partial: 'bg-info-soft text-info-ink',
        waived: 'bg-subtle text-foreground-secondary',
    };
    return map[status] ?? 'bg-subtle text-foreground-tertiary';
}

// ─── Add-fee form ─────────────────────────────────────────────────────────────

interface AddFeeFormProps {
    students: StudentOption[];
    onClose: () => void;
}

function AddFeeForm({ students, onClose }: AddFeeFormProps) {
    const [form, setForm] = useState({
        student_id: '',
        title: '',
        amount: '',
        due_date: '',
        month: '',
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);

    function handleChange(e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) {
        setForm((prev) => ({ ...prev, [e.target.name]: e.target.value }));
    }

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        setSubmitting(true);
        router.post('/admin/fees', form, {
            onError: (err) => setErrors(err),
            onSuccess: onClose,
            onFinish: () => setSubmitting(false),
        });
    }

    return (
        <>
            <form onSubmit={handleSubmit} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label className="mb-1 block text-xs font-medium text-foreground-tertiary" htmlFor="add-student">
                        Student
                    </label>
                    <select
                        id="add-student"
                        name="student_id"
                        value={form.student_id}
                        onChange={handleChange}
                        required
                        className="h-9 w-full rounded-md border border-border-strong bg-card px-3 text-sm text-foreground-secondary focus:outline-none focus:ring-2 focus:ring-brand/30"
                    >
                        <option value="">Select student…</option>
                        {students.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name} {s.roll_number ? `(${s.roll_number})` : ''}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.student_id} className="mt-1" />
                </div>

                <div>
                    <label className="mb-1 block text-xs font-medium text-foreground-tertiary" htmlFor="add-title">
                        Title
                    </label>
                    <Input
                        id="add-title"
                        name="title"
                        placeholder="e.g. Monthly Fee"
                        value={form.title}
                        onChange={handleChange}
                        required
                    />
                    <InputError message={errors.title} className="mt-1" />
                </div>

                <div>
                    <label className="mb-1 block text-xs font-medium text-foreground-tertiary" htmlFor="add-amount">
                        Amount (PKR)
                    </label>
                    <Input
                        id="add-amount"
                        name="amount"
                        type="number"
                        min="0"
                        step="1"
                        placeholder="0"
                        value={form.amount}
                        onChange={handleChange}
                        required
                    />
                    <InputError message={errors.amount} className="mt-1" />
                </div>

                <div>
                    <label className="mb-1 block text-xs font-medium text-foreground-tertiary" htmlFor="add-due-date">
                        Due Date
                    </label>
                    <Input
                        id="add-due-date"
                        name="due_date"
                        type="date"
                        value={form.due_date}
                        onChange={handleChange}
                    />
                    <InputError message={errors.due_date} className="mt-1" />
                </div>

                <div>
                    <label className="mb-1 block text-xs font-medium text-foreground-tertiary" htmlFor="add-month">
                        Month
                    </label>
                    <Input
                        id="add-month"
                        name="month"
                        type="month"
                        value={form.month}
                        onChange={handleChange}
                    />
                    <InputError message={errors.month} className="mt-1" />
                </div>

                <div className="flex items-end">
                    <Button
                        type="submit"
                        disabled={submitting}
                        className="w-full bg-brand text-white hover:bg-brand-hover"
                    >
                        {submitting ? (
                            <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                        ) : (
                            <Plus className="size-4" aria-hidden="true" />
                        )}
                        {submitting ? 'Saving…' : 'Add Fee'}
                    </Button>
                </div>
            </form>
        </>
    );
}

// ─── Inline payment form ──────────────────────────────────────────────────────

function PaymentForm({ fieldPrefix, invoiceId, onClose }: { fieldPrefix: string; invoiceId: number; onClose: () => void }) {
    const [paid, setPaid] = useState('');
    const [paidDate, setPaidDate] = useState(() => {
        const today = new Date();
        today.setMinutes(today.getMinutes() - today.getTimezoneOffset());
        return today.toISOString().slice(0, 10);
    });
    const [method, setMethod] = useState('cash');
    const [submitting, setSubmitting] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        setSubmitting(true);
        router.post(
            `/admin/fees/invoices/${invoiceId}/payments`,
            { amount: paid, paid_at: paidDate, method },
            {
                onError: (err) => setErrors(err),
                onSuccess: onClose,
                onFinish: () => setSubmitting(false),
            },
        );
    }

    return (
        <form
            onSubmit={handleSubmit}
            className="mt-2 grid w-full gap-3 rounded-lg border border-info-border bg-info-soft p-3 sm:flex sm:flex-wrap sm:items-end"
        >
            <div>
                    <label className="mb-1 block text-xs font-medium text-foreground-tertiary" htmlFor={`paid-${fieldPrefix}`}>
                    Amount Paid
                </label>
                <Input
                    id={`paid-${fieldPrefix}`}
                    type="number"
                    min="1"
                    step="1"
                    placeholder="0"
                    value={paid}
                    onChange={(e) => setPaid(e.target.value)}
                    className="h-10 w-full text-sm sm:w-32"
                    required
                />
                <InputError message={errors.amount} className="mt-0.5" />
            </div>
            <div>
                    <label className="mb-1 block text-xs font-medium text-foreground-tertiary" htmlFor={`paid-date-${fieldPrefix}`}>
                    Date
                </label>
                <Input
                    id={`paid-date-${fieldPrefix}`}
                    type="date"
                    value={paidDate}
                    onChange={(e) => setPaidDate(e.target.value)}
                    className="h-10 w-full text-sm sm:w-auto"
                    required
                />
                <InputError message={errors.paid_at} className="mt-0.5" />
            </div>
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary" htmlFor={`method-${fieldPrefix}`}>
                    Method
                </label>
                <select id={`method-${fieldPrefix}`} value={method} onChange={(e) => setMethod(e.target.value)} className="h-10 w-full rounded-md border border-border-strong bg-card px-3 text-sm sm:w-auto">
                    {['cash', 'bank', 'card', 'mobile', 'other'].map((option) => <option key={option} value={option}>{option[0].toUpperCase() + option.slice(1)}</option>)}
                </select>
                <InputError message={errors.method} className="mt-0.5" />
            </div>
            <Button
                type="submit"
                size="sm"
                disabled={submitting}
                className="w-full bg-brand text-white hover:bg-brand-hover sm:w-auto"
            >
                {submitting ? <Loader2 className="size-3.5 animate-spin" /> : 'Record'}
            </Button>
            <button
                type="button"
                onClick={onClose}
                className="rounded px-2 py-2 text-xs text-muted-foreground hover:text-foreground-secondary"
            >
                Cancel
            </button>
        </form>
    );
}

// ─── Page ─────────────────────────────────────────────────────────────────────

function FeesDesktop({ fees, summary, students, filters }: Props) {
    const [showAddForm, setShowAddForm] = useState(false);
    const [openPaymentRow, setOpenPaymentRow] = useState<number | null>(null);

    function handleFilterChange(key: string, value: string) {
        router.get('/admin/fees', { ...filters, [key]: value }, { preserveState: true, replace: true });
    }

    return (
        <>
            <Head title="Fees Management" />
            <div className="min-h-[calc(100svh-72px)] bg-page p-3 sm:p-5 lg:p-7">

                {/* ── Header ───────────────────────────────────────────────── */}
                <div className="mb-6 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-brand-ink">Fees Management</h1>
                        <p className="mt-0.5 text-sm text-muted-foreground">Track and record student fee payments.</p>
                    </div>
                    <Button
                        onClick={() => setShowAddForm(true)}
                        className="w-full bg-brand text-white hover:bg-brand-hover sm:w-auto"
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        Add Fee
                    </Button>
                </div>

                {/* ── Summary stats ────────────────────────────────────────── */}
                <div className="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div className="rounded-xl border border-border bg-card px-3 py-4 shadow-sm sm:px-5">
                        <p className="text-xs font-medium text-muted-foreground">Total Fees</p>
                        <p className="mt-1 break-words text-lg font-bold text-foreground sm:text-xl">PKR {pkr(summary.total)}</p>
                    </div>
                    <div className="rounded-xl border border-border bg-card px-3 py-4 shadow-sm sm:px-5">
                        <p className="text-xs font-medium text-muted-foreground">Collected</p>
                        <p className="mt-1 break-words text-lg font-bold text-success-ink sm:text-xl">PKR {pkr(summary.collected)}</p>
                    </div>
                    <div className="rounded-xl border border-border bg-card px-3 py-4 shadow-sm sm:px-5">
                        <p className="text-xs font-medium text-muted-foreground">Pending</p>
                        <p className="mt-1 break-words text-lg font-bold text-warning-ink sm:text-xl">PKR {pkr(summary.pending)}</p>
                    </div>
                    <div className="rounded-xl border border-border bg-card px-3 py-4 shadow-sm sm:px-5">
                        <p className="text-xs font-medium text-muted-foreground">Overdue</p>
                        <p className="mt-1 flex items-center gap-1.5 text-lg font-bold text-danger-ink sm:text-xl">
                            <AlertCircle className="size-4 shrink-0" aria-hidden="true" />
                            {summary.overdue}
                        </p>
                    </div>
                </div>

                <Dialog open={showAddForm} onOpenChange={setShowAddForm}>
                    <DialogContent className="max-h-[calc(100svh-2rem)] overflow-y-auto rounded-2xl border-border bg-card sm:max-w-2xl">
                        <DialogHeader>
                            <DialogTitle>Add Fee Record</DialogTitle>
                            <DialogDescription>Record a fee for a student and set its due date.</DialogDescription>
                        </DialogHeader>
                    <AddFeeForm
                        students={students}
                        onClose={() => setShowAddForm(false)}
                    />
                    </DialogContent>
                </Dialog>

                {/* ── Filter bar ───────────────────────────────────────────── */}
                <div className="mb-4 flex flex-wrap items-center gap-3">
                    <select
                        value={filters.status ?? ''}
                        onChange={(e) => handleFilterChange('status', e.target.value)}
                        aria-label="Filter by status"
                        className="h-9 rounded-lg border border-border bg-card px-3 text-sm text-foreground-secondary shadow-sm focus:outline-none focus:ring-2 focus:ring-brand/30"
                    >
                        <option value="">All Statuses</option>
                        {STATUS_OPTIONS.filter(Boolean).map((s) => (
                            <option key={s} value={s}>
                                {s.charAt(0).toUpperCase() + s.slice(1)}
                            </option>
                        ))}
                    </select>

                    <Input
                        type="month"
                        defaultValue={filters.month ?? ''}
                        onChange={(e) => handleFilterChange('month', e.target.value)}
                        aria-label="Filter by month"
                        className="h-9 w-auto"
                    />

                    <span className="ml-auto text-xs text-foreground-faint">
                        {fees.total} record{fees.total !== 1 ? 's' : ''}
                    </span>
                </div>

                {/* ── Fees table ───────────────────────────────────────────── */}
                {fees.data.length === 0 ? (
                    <div className="rounded-2xl border border-dashed border-border-strong bg-card px-6 py-16 text-center">
                        <CreditCard className="mx-auto size-10 text-foreground-faint" aria-hidden="true" />
                        <p className="mt-3 font-medium text-foreground-tertiary">No fee records found</p>
                        <p className="mt-1 text-sm text-foreground-faint">Adjust filters or add a new fee record.</p>
                    </div>
                ) : (
                <div className="hidden overflow-hidden rounded-2xl border border-border bg-card shadow-sm md:block">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b border-border-subtle bg-muted text-left">
                                        {['Student', 'Title', 'Amount', 'Paid', 'Balance', 'Status', 'Due Date', 'Actions'].map(
                                            (h) => (
                                                <th
                                                    key={h}
                                                    className="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-muted-foreground"
                                                >
                                                    {h}
                                                </th>
                                            ),
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border-subtle">
                                    {fees.data.map((fee) => {
                                        const balance = fee.amount - fee.paid_amount;
                                        const isPaymentOpen = openPaymentRow === fee.id;

                                        return (
                                            <tr key={fee.id} className="align-top transition-colors hover:bg-muted">
                                                <td className="px-4 py-3">
                                                    <p className="font-medium text-foreground">
                                                        {fee.student?.name ?? '—'}
                                                    </p>
                                                    {fee.student?.roll_number && (
                                                        <p className="text-xs text-foreground-faint">
                                                            {fee.student.roll_number}
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-foreground-secondary">{fee.title}</td>
                                                <td className="whitespace-nowrap px-4 py-3 text-foreground">
                                                    {pkr(fee.amount)}
                                                </td>
                                                <td className="whitespace-nowrap px-4 py-3 text-success-ink">
                                                    {pkr(fee.paid_amount)}
                                                </td>
                                                <td
                                                    className={`whitespace-nowrap px-4 py-3 font-medium ${
                                                        balance > 0 ? 'text-danger-ink' : 'text-muted-foreground'
                                                    }`}
                                                >
                                                    {pkr(balance)}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span
                                                        className={`inline-block rounded-full px-2.5 py-0.5 text-xs font-medium ${statusBadge(
                                                            fee.status,
                                                        )}`}
                                                    >
                                                        {fee.status}
                                                    </span>
                                                </td>
                                                <td className="whitespace-nowrap px-4 py-3 text-muted-foreground">
                                                    {fee.due_date ?? '—'}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <button
                                                            type="button"
                                                            disabled={!fee.invoice_id}
                                                            onClick={() =>
                                                                setOpenPaymentRow(isPaymentOpen ? null : fee.id)
                                                            }
                                                            className="inline-flex min-h-9 items-center gap-1 rounded-md border border-info-border bg-info-soft px-3 py-2 text-xs font-medium text-info-ink transition hover:bg-info-soft disabled:cursor-not-allowed disabled:opacity-50"
                                                        >
                                                            <CreditCard className="size-3" aria-hidden="true" />
                                                            Payment
                                                        </button>
                                                    </div>
                                                    {isPaymentOpen && (
                                                        fee.invoice_id !== null && <PaymentForm
                                                        fieldPrefix={`desktop-${fee.id}`}
                                                            invoiceId={fee.invoice_id}
                                                            onClose={() => setOpenPaymentRow(null)}
                                                        />
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {fees.data.length > 0 && (
                    <div className="space-y-3 md:hidden">
                        {fees.data.map((fee) => {
                            const balance = Math.max(0, fee.amount - fee.paid_amount);
                            const isPaymentOpen = openPaymentRow === fee.id;

                            return (
                                <article key={fee.id} className="min-w-0 rounded-xl border border-border bg-card p-4 shadow-sm">
                                    <div className="flex min-w-0 items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <h2 className="break-words font-semibold text-foreground">{fee.student?.name ?? 'Student'}</h2>
                                            {fee.student?.roll_number && <p className="break-all text-xs text-foreground-faint">{fee.student.roll_number}</p>}
                                        </div>
                                        <span className={`shrink-0 rounded-full px-2.5 py-1 text-xs font-medium ${statusBadge(fee.status)}`}>{fee.status}</span>
                                    </div>
                                    <p className="mt-3 break-words text-sm text-foreground-secondary">{fee.title}</p>
                                    <dl className="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
                                        <div><dt className="text-xs text-muted-foreground">Amount</dt><dd className="font-medium">PKR {pkr(fee.amount)}</dd></div>
                                        <div><dt className="text-xs text-muted-foreground">Paid</dt><dd className="font-medium text-success-ink">PKR {pkr(fee.paid_amount)}</dd></div>
                                        <div><dt className="text-xs text-muted-foreground">Balance</dt><dd className="font-medium">PKR {pkr(balance)}</dd></div>
                                        <div><dt className="text-xs text-muted-foreground">Due date</dt><dd>{fee.due_date ?? '—'}</dd></div>
                                    </dl>
                                    <Button type="button" variant="outline" className="mt-4 min-h-10 w-full" disabled={!fee.invoice_id} onClick={() => setOpenPaymentRow(isPaymentOpen ? null : fee.id)}>
                                        <CreditCard className="size-4" aria-hidden="true" />
                                        {fee.invoice_id ? (isPaymentOpen ? 'Close payment form' : 'Record payment') : 'Invoice unavailable'}
                                    </Button>
                                    {isPaymentOpen && fee.invoice_id !== null && <PaymentForm fieldPrefix={`mobile-${fee.id}`} invoiceId={fee.invoice_id} onClose={() => setOpenPaymentRow(null)} />}
                                </article>
                            );
                        })}
                    </div>
                )}

                {/* ── Pagination ───────────────────────────────────────────── */}
                {fees.last_page > 1 && (
                    <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
                        <p className="text-xs text-muted-foreground">
                            Page {fees.current_page} of {fees.last_page}
                        </p>
                        <div className="flex items-center gap-1">
                            {fees.links.map((link, i) => {
                                const isFirst = i === 0;
                                const isLast = i === fees.links.length - 1;

                                if (isFirst || isLast) {
                                    return (
                                        <Link
                                            key={i}
                                            href={link.url ?? '#'}
                                            className={`flex size-8 items-center justify-center rounded-lg border text-sm transition ${
                                                link.url
                                                    ? 'border-border-strong text-foreground-tertiary hover:bg-subtle'
                                                    : 'pointer-events-none border-border text-foreground-faint'
                                            }`}
                                            aria-label={isFirst ? 'Previous page' : 'Next page'}
                                        >
                                            {isFirst ? (
                                                <ChevronLeft className="size-4" />
                                            ) : (
                                                <ChevronRight className="size-4" />
                                            )}
                                        </Link>
                                    );
                                }

                                return (
                                    <Link
                                        key={i}
                                        href={link.url ?? '#'}
                                        className={`flex h-8 min-w-8 items-center justify-center rounded-lg border px-2 text-sm transition ${
                                            link.active
                                                ? 'border-brand bg-brand text-white'
                                                : link.url
                                                  ? 'border-border-strong text-foreground-tertiary hover:bg-subtle'
                                                  : 'pointer-events-none border-border text-foreground-faint'
                                        }`}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

export default function Fees(props: Props) {
    const isMobile = useIsMobile();
    // The mobile overview hands off to the full manager (add fee, record payment).
    const [manage, setManage] = useState(false);

    if (isMobile && !manage) {
        return (
            <MobileFees
                fees={props.fees}
                summary={props.summary}
                filters={props.filters}
                onManage={() => setManage(true)}
            />
        );
    }

    return <FeesDesktop {...props} />;
}
