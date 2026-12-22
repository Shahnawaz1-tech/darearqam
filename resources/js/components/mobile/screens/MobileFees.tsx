import { Head, router } from '@inertiajs/react';
import { CheckCircle2, Filter, Wallet, Banknote, CreditCard } from 'lucide-react';
import { useState } from 'react';
import { MobilePageHeader } from '@/components/mobile/MobilePageHeader';
import { MobileSectionHeader } from '@/components/mobile/MobileSectionHeader';
import { MobileStatCard } from '@/components/mobile/MobileStatCard';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export interface MobileFeeRecord {
    id: number;
    title: string;
    amount: number;
    paid_amount: number;
    status: string;
    due_date: string | null;
    month: string | null;
    student: { id: number; name: string } | null;
}

type Props = {
    fees: { data: MobileFeeRecord[]; current_page: number; last_page: number };
    summary: { total: number; collected: number; pending: number };
    filters: { status?: string; month?: string };
    onManage: () => void;
};

const STATUSES = ['', 'paid', 'pending', 'partial', 'waived'] as const;

export function MobileFees({ fees, summary, filters, onManage }: Props) {
    const { t, n } = useI18n();
    const [showFilters, setShowFilters] = useState(false);
    // All figures come from the server summary; the balance is derived here.
    const total = summary.total;
    const paid = summary.collected;
    const remaining = Math.max(total - paid, 0);
    const percent = total > 0 ? Math.min(100, Math.round((paid / total) * 100)) : 0;
    const money = (value: number) => `Rs. ${n(value)}`;
    const radius = 44;
    const circumference = 2 * Math.PI * radius;

    function setStatus(status: string) {
        router.get('/admin/fees', { ...filters, status: status || undefined }, { preserveState: true, replace: true });
    }

    return (
        <>
            <Head title={t('mobile.fees')} />
            <MobilePageHeader
                title={t('mobile.fees')}
                action={
                    <button
                        type="button"
                        onClick={() => setShowFilters((value) => !value)}
                        aria-label="Filter"
                        aria-expanded={showFilters}
                        className="flex size-10 items-center justify-center rounded-xl hover:bg-white/10"
                    >
                        <Filter className="size-5" aria-hidden />
                    </button>
                }
            />
            <div className="space-y-3 p-4">
                {showFilters && (
                    <div className="flex gap-2 overflow-x-auto pb-1">
                        {STATUSES.map((status) => (
                            <button
                                key={status}
                                type="button"
                                onClick={() => setStatus(status)}
                                className={cn(
                                    'shrink-0 rounded-xl px-4 py-2 text-sm font-semibold capitalize',
                                    (filters.status ?? '') === status
                                        ? 'bg-plum text-white'
                                        : 'border border-border bg-card text-foreground-secondary',
                                )}
                            >
                                {status || t('mobile.all')}
                            </button>
                        ))}
                    </div>
                )}

                <div className="grid grid-cols-2 gap-3">
                    <MobileStatCard icon={Banknote} tone="green" value={money(total)} label={t('mobile.totalFees')} />
                    <MobileStatCard icon={CheckCircle2} tone="plum" value={money(paid)} label={t('mobile.paidAmount')} />
                </div>

                <div className="flex items-center justify-around rounded-2xl bg-card p-4 shadow-sm">
                    <div className="relative size-28" role="img" aria-label={`${percent}%`}>
                        <svg viewBox="0 0 100 100" className="size-full -rotate-90 rtl:rotate-90">
                            <circle cx="50" cy="50" r={radius} fill="none" strokeWidth="9" className="stroke-spring-green-100" />
                            <circle
                                cx="50"
                                cy="50"
                                r={radius}
                                fill="none"
                                strokeWidth="9"
                                strokeLinecap="round"
                                className="stroke-spring-green-500 transition-all duration-500"
                                strokeDasharray={circumference}
                                strokeDashoffset={circumference * (1 - percent / 100)}
                            />
                        </svg>
                        <span className="absolute inset-0 flex items-center justify-center text-2xl font-bold">
                            {n(percent)}%
                        </span>
                    </div>
                    <div className="text-center">
                        <p className="text-xl font-bold">{money(remaining)}</p>
                        <p className="text-sm text-foreground-secondary">{t('mobile.remaining')}</p>
                    </div>
                </div>

                <button
                    type="button"
                    onClick={onManage}
                    className="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-plum font-semibold text-white shadow active:bg-plum-700"
                >
                    <CreditCard className="size-5" aria-hidden />
                    {t('mobile.manageFees')}
                </button>

                <MobileSectionHeader title={t('mobile.paymentHistory')} />
                {fees.data.length === 0 ? (
                    <p className="rounded-xl bg-card p-5 text-center text-sm text-foreground-tertiary shadow-sm">
                        {t('mobile.noPayments')}
                    </p>
                ) : (
                    <ul className="space-y-2">
                        {fees.data.map((fee) => {
                            const settled = fee.status === 'paid';
                            // What is still owed, matching the desktop balance column.
                            const shown = settled || fee.status === 'waived'
                                ? fee.amount
                                : Math.max(fee.amount - fee.paid_amount, 0);

                            return (
                                <li key={fee.id} className="flex items-center gap-3 rounded-xl bg-card px-3 py-3 shadow-sm">
                                    <Wallet className="size-6 shrink-0 text-spring-green-600" aria-hidden />
                                    <div className="min-w-0 flex-1 text-sm">
                                        <p className="truncate font-semibold">{fee.student?.name ?? fee.title}</p>
                                        <p className="truncate text-xs text-foreground-tertiary">
                                            {fee.title}
                                            {fee.due_date ? ` · ${fee.due_date}` : ''}
                                        </p>
                                    </div>
                                    <div className="text-end">
                                        <span
                                            className={cn(
                                                'rounded-lg px-2 py-0.5 text-xs font-bold',
                                                settled ? 'bg-spring-green-100 text-spring-green-600' : 'bg-warning-soft text-warning-ink',
                                            )}
                                        >
                                            {money(shown)}
                                        </span>
                                        <p className="mt-0.5 text-[10px] text-foreground-tertiary capitalize">{fee.status}</p>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </div>
        </>
    );
}
