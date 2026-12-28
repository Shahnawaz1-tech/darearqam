import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/** Pieces for the page that prepares a device and for the offline register. No server, no page around them. */

const TONES = {
    good: 'border-success-border bg-success-soft text-success-ink',
    wait: 'border-warning-border bg-warning-soft text-warning-ink',
    bad: 'border-danger-border bg-danger-soft text-danger-ink',
    info: 'border-info-border bg-info-soft text-info-ink',
};

export type Tone = keyof typeof TONES;

export function Notice({
    tone,
    icon: Icon,
    title,
    children,
    actions,
}: {
    tone: Tone;
    icon: LucideIcon;
    title?: string;
    children?: ReactNode;
    actions?: ReactNode;
}) {
    return (
        <div
            role={tone === 'bad' ? 'alert' : 'status'}
            className={`flex min-w-0 flex-wrap items-start gap-3 rounded-2xl border p-4 text-sm ${TONES[tone]}`}
        >
            <Icon aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
            <div className="min-w-0 flex-1 basis-52">
                {title && <p className="font-semibold">{title}</p>}
                {children && (
                    <div className={title ? 'mt-1 space-y-1' : 'space-y-1'}>
                        {children}
                    </div>
                )}
            </div>
            {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
        </div>
    );
}

export function IconBox({
    icon: Icon,
    tone,
}: {
    icon: LucideIcon;
    tone: Tone;
}) {
    return (
        <span
            aria-hidden="true"
            className={`flex size-11 shrink-0 items-center justify-center rounded-xl border ${TONES[tone]}`}
        >
            <Icon className="size-5" />
        </span>
    );
}

/** So many days before its end a device asks to be brought up to date. */
const SOON = 3;

export type Validity = 'ready' | 'soon' | 'over';

export function daysLeft(expiresAt: string, now = Date.now()): number {
    return Math.max(
        0,
        Math.ceil((new Date(expiresAt).getTime() - now) / 86_400_000),
    );
}

export function validity(expiresAt: string | null, now = Date.now()): Validity {
    if (expiresAt === null || new Date(expiresAt).getTime() <= now)
        return 'over';

    return daysLeft(expiresAt, now) <= SOON ? 'soon' : 'ready';
}
