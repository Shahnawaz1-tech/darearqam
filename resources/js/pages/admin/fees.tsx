import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    ChevronLeft,
    ChevronRight,
    CreditCard,
    Loader2,
    Plus,
    Trash2,
    X,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import InputError from '@/components/input-error';

// ─── Types ────────────────────────────────────────────────────────────────────

interface FeeRecord extends Record<string, unknown> {
    id: number;
    title: string;
    amount: number;
    paid_amount: number;
    status: string;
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
            onFinish: () => setSubmitting(false),
        });
    }

    return (
        <div className="mb-5 overflow-hidden rounded-xl border border-brand/20 bg-brand/5 p-5">
            <div className="mb-4 flex items-center justify-between">
                <h2 className="font-semibold text-brand-ink">Add Fee Record</h2>
                <button
                    type="button"
                    onClick={onClose}
                    aria-label="Close form"
                    className="rounded-lg p-1 text-muted-foreground hover:bg-subtle-strong"
                >
                    <X className="size-4" />
                </button>
            </div>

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
        </div>
    );
}

// ─── Inline payment form ──────────────────────────────────────────────────────

function PaymentForm({ feeId, onClose }: { feeId: number; onClose: () => void }) {
    const [paid, setPaid] = useState('');
    const [paidDate, setPaidDate] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        setSubmitting(true);
        router.patch(
            `/admin/fees/${feeId}`,
            { paid_amount: paid, status: 'paid', paid_date: paidDate },
            {
                onError: (err) => setErrors(err),
                onFinish: () => setSubmitting(false),
            },
        );
    }

    return (
        <form
            onSubmit={handleSubmit}
            className="mt-2 flex flex-wrap items-end gap-2 rounded-lg border border-info-border bg-info-soft p-3"
        >
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary" htmlFor={`paid-${feeId}`}>
                    Amount Paid
                </label>
                <Input
                    id={`paid-${feeId}`}
                    type="number"
                    min="0"
                    step="1"
                    placeholder="0"
                    value={paid}
                    onChange={(e) => setPaid(e.target.value)}
                    className="h-8 w-32 text-sm"
                    required
                />
                <InputError message={errors.paid_amount} className="mt-0.5" />
            </div>
            <div>
                <label className="mb-1 block text-xs font-medium text-foreground-tertiary" htmlFor={`paid-date-${feeId}`}>
                    Date
                </label>
                <Input
                    id={`paid-date-${feeId}`}
                    type="date"
                    value={paidDate}
                    onChange={(e) => setPaidDate(e.target.value)}
                    className="h-8 text-sm"
                />
            </div>
            <Button
                type="submit"
                size="sm"
                disabled={submitting}
                className="bg-brand text-white hover:bg-brand-hover"
            >
                {submitting ? <Loader2 className="size-3.5 animate-spin" /> : 'Record'}
            </Button>
            <button
                type="button"
                onClick={onClose}
                className="rounded px-2 py-1.5 text-xs text-muted-foreground hover:text-foreground-secondary"
            >
                Cancel
            </button>
        </form>
    );
}

// ─── Page ─────────────────────────────────────────────────────────────────────

export default function Fees({ fees, summary, students, filters }: Props) {
    const [showAddForm, setShowAddForm] = useState(false);
    const [openPaymentRow, setOpenPaymentRow] = useState<number | null>(null);

    function handleFilterChange(key: string, value: string) {
        router.get('/admin/fees', { ...filters, [key]: value }, { preserveState: true, replace: true });
    }

    function handleDelete(id: number) {
        if (!confirm('Delete this fee record? This cannot be undone.')) return;
        router.delete(`/admin/fees/${id}`);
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
                        onClick={() => setShowAddForm((v) => !v)}
                        className="bg-brand text-white hover:bg-brand-hover"
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        Add Fee
                    </Button>
                </div>

                {/* ── Summary stats ────────────────────────────────────────── */}
                <div className="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div className="rounded-xl border border-border bg-card px-5 py-4 shadow-sm">
                        <p className="text-xs font-medium text-muted-foreground">Total Fees</p>
                        <p className="mt-1 text-xl font-bold text-foreground">PKR {pkr(summary.total)}</p>
                    </div>
                    <div className="rounded-xl border border-border bg-card px-5 py-4 shadow-sm">
                        <p className="text-xs font-medium text-muted-foreground">Collected</p>
                        <p className="mt-1 text-xl font-bold text-success-ink">PKR {pkr(summary.collected)}</p>
                    </div>
                    <div className="rounded-xl border border-border bg-card px-5 py-4 shadow-sm">
                        <p className="text-xs font-medium text-muted-foreground">Pending</p>
                        <p className="mt-1 text-xl font-bold text-warning-ink">PKR {pkr(summary.pending)}</p>
                    </div>
                    <div className="rounded-xl border border-border bg-card px-5 py-4 shadow-sm">
                        <p className="text-xs font-medium text-muted-foreground">Overdue</p>
                        <p className="mt-1 text-xl font-bold text-danger-ink flex items-center gap-1.5">
                            <AlertCircle className="size-4 shrink-0" aria-hidden="true" />
                            {summary.overdue}
                        </p>
                    </div>
                </div>

                {/* ── Slide-down add form ──────────────────────────────────── */}
                {showAddForm && (
                    <AddFeeForm
                        students={students}
                        onClose={() => setShowAddForm(false)}
                    />
                )}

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
                    <div className="overflow-hidden rounded-2xl border border-border bg-card shadow-sm">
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
                                                            onClick={() =>
                                                                setOpenPaymentRow(isPaymentOpen ? null : fee.id)
                                                            }
                                                            className="inline-flex items-center gap-1 rounded-md border border-info-border bg-info-soft px-2 py-1 text-xs font-medium text-info-ink transition hover:bg-info-soft"
                                                        >
                                                            <CreditCard className="size-3" aria-hidden="true" />
                                                            Payment
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => handleDelete(fee.id)}
                                                            className="inline-flex items-center gap-1 rounded-md border border-danger-border bg-danger-soft px-2 py-1 text-xs font-medium text-danger-ink transition hover:bg-danger-soft"
                                                            aria-label={`Delete fee for ${fee.student?.name}`}
                                                        >
                                                            <Trash2 className="size-3" aria-hidden="true" />
                                                            Delete
                                                        </button>
                                                    </div>
                                                    {isPaymentOpen && (
                                                        <PaymentForm
                                                            feeId={fee.id}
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
