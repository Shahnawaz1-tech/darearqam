import { Building2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { isolate } from '@/components/admissions/isolate';
import type { TranslationKey } from '@/lib/i18n';
import { useI18n } from '@/lib/i18n';

export type MadrasaState =
    | 'pending'
    | 'active'
    | 'grace'
    | 'read_only'
    | 'suspended'
    | 'rejected'
    | 'deleted'
    | 'erasing'
    | 'erased';

export type MadrasaStatus =
    | 'pending'
    | 'active'
    | 'suspended'
    | 'rejected'
    | 'deleted'
    | 'erasing'
    | 'erased';

/** Off the lists. Nobody can use or change it. */
export const GONE: MadrasaStatus[] = ['deleted', 'erasing', 'erased'];

export type MadrasaSummary = {
    id: number;
    name: string;
    city: string | null;
    /** Null: it has not chosen one. */
    logo: string | null;
    registration_number: string | null;
    created_on: string | null;
    status: MadrasaStatus;
    state: MadrasaState;
    plan: string | null;
    trial: boolean;
    ends_on: string | null;
    read_only_from: string | null;
    student_limit: number | null;
    /** Its plan ends on its last day and nobody expects it to be renewed. */
    plan_cancelled: boolean;
    /** Not while its application waits, and not the madrasa this server belongs to. */
    can_delete: boolean;
    /** It cannot be opened, because its own database is being made or that failed. */
    database: 'preparing' | 'failed' | null;
};

export type Billing = 'monthly' | 'yearly';

/** What a plan gives, and for how much. No number means no limit. */
export type PlanTerms = {
    student_limit: number | null;
    staff_limit: number | null;
    branch_limit: number | null;
    /** In MB. */
    storage_limit: number | null;
    monthly_price: string | null;
    yearly_price: string | null;
};

/** The same day some months later, or the last day of a shorter month. */
export function monthsLater(day: string, months: number): string {
    const [year, month, date] = day.split('-').map(Number);
    const last = new Date(Date.UTC(year, month + months, 0)).getUTCDate();

    return new Date(Date.UTC(year, month - 1 + months, Math.min(date, last)))
        .toISOString()
        .slice(0, 10);
}

/** The last day of a period of so many months. The next one begins the day after. */
export function lastDay(start: string, months: number): string {
    const next = new Date(`${monthsLater(start, months)}T00:00:00Z`);
    next.setUTCDate(next.getUTCDate() - 1);

    return next.toISOString().slice(0, 10);
}

/** Periods that are often sold, for a date field. */
export function usePeriods() {
    const { t, n } = useI18n();

    return [1, 3, 6, 12].map((months) => ({
        months,
        label: t(
            months === 1
                ? 'platform.register.month'
                : 'platform.register.months',
            { count: n(months) },
        ),
    }));
}

/** "Rs 2,000 per month", or nothing without a price. */
export function usePrice() {
    const { t } = useI18n();

    return (amount: string | null | undefined, billing: Billing | null) =>
        amount == null
            ? null
            : t(
                  billing === 'yearly'
                      ? 'platform.plans.yearly'
                      : 'platform.plans.price',
                  { amount: Number(amount).toLocaleString('en-PK') },
              );
}

/** One MB in bytes. Limits for files are kept in MB. */
export const MB = 1024 * 1024;

const UNITS = ['byte', 'kilobyte', 'megabyte', 'gigabyte', 'terabyte'];

/** "4.6 GB", from a number of bytes. */
export function fileSize(bytes: number, locale: string): string {
    const step = Math.min(
        bytes < 1 ? 0 : Math.floor(Math.log(bytes) / Math.log(1024)),
        UNITS.length - 1,
    );

    return isolate(
        new Intl.NumberFormat(locale, {
            style: 'unit',
            unit: UNITS[step],
            maximumFractionDigits: 1,
            numberingSystem: 'latn',
        })
            .format(bytes / 1024 ** step)
            // The number and its unit stay on one line.
            .replace(/\s/g, '\u00a0'),
    );
}

/** A limit for files is typed in GB. */
export function inGigabytes(megabytes: number | null): string {
    return megabytes === null
        ? ''
        : String(Math.round((megabytes / 1024) * 10) / 10);
}

/** What was typed in GB, for the server. Empty stays empty: no limit. */
export function inMegabytes(gigabytes: string): string {
    return gigabytes === '' ? '' : String(Math.round(Number(gigabytes) * 1024));
}

/** A field for GB: tenths too, up to the most the server takes. */
export const GIGABYTES = {
    min: 0.1,
    max: 900,
    step: 0.1,
    inputMode: 'decimal',
} as const;

/** What a plan allows, one line for each. */
export function useAllowed() {
    const { t, n, locale } = useI18n();

    return (plan: PlanTerms) => [
        plan.student_limit === null
            ? t('platform.plans.noLimit')
            : t('platform.plans.limit', { count: n(plan.student_limit) }),
        plan.staff_limit === null
            ? t('platform.plans.noStaffLimit')
            : t('platform.plans.staffLimit', { count: n(plan.staff_limit) }),
        plan.branch_limit === null
            ? t('platform.plans.noBranchLimit')
            : t('platform.plans.branchLimit', { count: n(plan.branch_limit) }),
        plan.storage_limit === null
            ? t('platform.plans.noStorageLimit')
            : t('platform.plans.storageLimit', {
                  size: fileSize(plan.storage_limit * MB, locale),
              }),
    ];
}

const TONE: Record<MadrasaState, string> = {
    pending: 'bg-info-soft text-info-ink',
    active: 'bg-success-soft text-success-ink',
    grace: 'bg-danger-soft text-danger-ink',
    read_only: 'bg-danger-soft text-danger-ink',
    suspended: 'bg-destructive text-white',
    rejected: 'bg-muted text-muted-foreground',
    deleted: 'bg-muted text-muted-foreground line-through',
    erasing: 'bg-danger-soft text-danger-ink',
    erased: 'bg-muted text-muted-foreground line-through',
};

/** Beside the state of a madrasa whose database is not ready. */
export function DatabaseBadge({ madrasa }: { madrasa: MadrasaSummary }) {
    const { t } = useI18n();

    return (
        madrasa.database && (
            <span
                className={`inline-block rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${madrasa.database === 'failed' ? TONE.grace : TONE.pending}`}
            >
                {t(`platform.records.badge.${madrasa.database}`)}
            </span>
        )
    );
}

export function StateBadge({ state }: { state: MadrasaState }) {
    const { t } = useI18n();

    return (
        <span
            className={`inline-block rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${TONE[state]}`}
        >
            {t(`platform.state.${state}` as TranslationKey)}
        </span>
    );
}

/** Plan name, "Trial", or "No plan" for madrasas from before plans existed. */
export function usePlanName() {
    const { t } = useI18n();

    return (madrasa: Pick<MadrasaSummary, 'plan' | 'trial'>) =>
        madrasa.plan ?? t(madrasa.trial ? 'platform.trial' : 'platform.noPlan');
}

/** One page of the platform: a heading with its buttons, then the content. */
export function PlatformPage({
    title,
    description,
    action,
    header,
    children,
}: {
    title: string;
    description?: string;
    action?: ReactNode;
    /** Takes the place of the usual heading. */
    header?: ReactNode;
    children: ReactNode;
}) {
    const { t } = useI18n();

    return (
        <AdminPageContent className="platform-page space-y-5">
            {header ?? (
                <AdminPageHeader
                    eyebrow={t('nav.group.platform')}
                    title={title}
                    description={description}
                    actions={action}
                />
            )}
            {children}
        </AdminPageContent>
    );
}

/** The madrasa's logo, small, beside its name. */
export function MadrasaLogo({
    src,
    className = 'size-10',
}: {
    src: string | null;
    className?: string;
}) {
    const [broken, setBroken] = useState<string | null>(null);
    const shown = src !== null && src !== broken;

    return (
        <span
            className={`flex shrink-0 items-center justify-center overflow-hidden rounded-xl border border-border ${shown ? 'bg-white p-1' : 'bg-subtle text-muted-foreground'} ${className}`}
        >
            {shown ? (
                <img
                    src={src}
                    alt=""
                    onError={() => setBroken(src)}
                    className="size-full object-contain"
                />
            ) : (
                <Building2 aria-hidden="true" className="size-1/2" />
            )}
        </span>
    );
}

/** Parts of an address on one line, each kept whole beside names in another script. */
export function useJoined() {
    const { isRtl } = useI18n();

    return (...parts: (string | null)[]) =>
        parts
            .filter(Boolean)
            .map((part) => isolate(part))
            .join(isRtl ? '، ' : ', ');
}

/** The country's name in the reader's language. The server knows only its two letters. */
export function useCountryName() {
    const { locale } = useI18n();
    const names = new Intl.DisplayNames([locale, 'en'], { type: 'region' });

    return (code: string | null) => (code ? (names.of(code) ?? code) : null);
}

/** One line of the details. An empty one says so. */
export function Detail({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: ReactNode;
}) {
    const { t } = useI18n();

    return (
        <div className={`min-w-0 ${wide ? 'sm:col-span-2' : ''}`}>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 break-words">
                {children || (
                    <span className="text-muted-foreground">
                        {t('platform.none')}
                    </span>
                )}
            </dd>
        </div>
    );
}
