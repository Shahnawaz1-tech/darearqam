import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type StatTone = 'brand' | 'success' | 'danger' | 'warning' | 'info' | 'iris';

const TONES: Record<StatTone, string> = {
    brand: 'bg-brand/10 text-brand-ink',
    success: 'bg-success-soft text-success-ink',
    danger: 'bg-danger-soft text-danger-ink',
    warning: 'bg-warning-soft text-warning-ink',
    info: 'bg-info-soft text-info-ink',
    iris: 'bg-iris-soft text-iris-ink',
};

const BARS: Record<StatTone, string> = {
    brand: 'bg-brand',
    success: 'bg-success-ink',
    danger: 'bg-danger-ink',
    warning: 'bg-warning-ink',
    info: 'bg-info-ink',
    iris: 'bg-iris-ink',
};

interface StatCardProps {
    label: string;
    value: string | number;
    icon: LucideIcon;
    tone?: StatTone;
    /** Secondary line under the value, e.g. "+3 this month". */
    hint?: React.ReactNode;
    /** Optional 0–100 progress shown as a thin bar (only for real ratios). */
    progress?: number | null;
    href?: string;
}

/** KPI tile used across dashboards. Shows only the figures it is given; no decorative fake trends. */
export function StatCard({ label, value, icon: Icon, tone = 'brand', hint, progress, href }: StatCardProps) {
    const body = (
        <>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-xs leading-tight font-medium text-muted-foreground">{label}</p>
                    <p className="mt-1 text-2xl leading-none font-bold text-foreground tabular-nums">{value}</p>
                </div>
                <span className={`flex size-10 shrink-0 items-center justify-center rounded-xl ${TONES[tone]}`}>
                    <Icon className="size-5" aria-hidden="true" />
                </span>
            </div>
            {progress != null && (
                <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-subtle" aria-hidden="true">
                    <div
                        className={`h-full rounded-full ${BARS[tone]} transition-[width] duration-500`}
                        style={{ width: `${Math.max(0, Math.min(100, progress))}%` }}
                    />
                </div>
            )}
            {hint && <p className="mt-2 text-xs text-muted-foreground">{hint}</p>}
        </>
    );

    const className =
        'block rounded-2xl border border-border bg-card p-4 shadow-xs transition-all sm:p-5';

    return href ? (
        <Link
            href={href}
            className={`${className} hover:-translate-y-0.5 hover:border-brand/30 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand`}
        >
            {body}
        </Link>
    ) : (
        <div className={className}>{body}</div>
    );
}
