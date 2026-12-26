import { Link } from '@inertiajs/react';
import { ArrowRight, Mail, Phone, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { isolate } from '@/components/admissions/isolate';
import { formatDateTime } from '@/components/classwork/shared';
import type { Event, Tab } from '@/components/students/profile/types';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { cn } from '@/lib/utils';

export const tabUrl = (studentId: number, tab: Tab) =>
    `/admin/students/${studentId}${tab === 'overview' ? '' : `?tab=${tab}`}`;

/** A titled part of the profile. */
export function Section({
    title,
    hint,
    icon: Icon,
    actions,
    children,
    className,
}: {
    title: string;
    hint?: string;
    icon?: LucideIcon;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'min-w-0 rounded-2xl border border-border bg-card shadow-sm',
                className,
            )}
        >
            <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-border px-4 py-3 sm:px-5">
                <div className="min-w-0">
                    <h2 className="flex items-center gap-2 text-base font-semibold text-brand-ink">
                        {Icon && (
                            <Icon
                                aria-hidden="true"
                                className="size-4.5 shrink-0"
                            />
                        )}
                        {title}
                    </h2>
                    {hint && (
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {hint}
                        </p>
                    )}
                </div>
                {actions && (
                    <div className="flex flex-wrap items-center gap-2">
                        {actions}
                    </div>
                )}
            </header>
            <div className="p-4 sm:p-5">{children}</div>
        </section>
    );
}

export type Fact = [label: string, value: ReactNode, wide?: boolean];

/** Label and value pairs. What is missing says so, or somebody has to guess. */
export function Facts({
    items,
    className,
}: {
    items: Fact[];
    className?: string;
}) {
    const { t } = useI18n();

    return (
        <dl
            className={cn(
                'grid gap-x-6 gap-y-4 sm:grid-cols-2 xl:grid-cols-3',
                className,
            )}
        >
            {items.map(([label, value, wide]) => {
                const missing =
                    value === null || value === undefined || value === '';

                return (
                    <div
                        key={label}
                        className={cn('min-w-0', wide && 'col-span-full')}
                    >
                        <dt className="text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd
                            className={cn(
                                'mt-0.5 text-sm break-words',
                                missing
                                    ? 'text-foreground-faint'
                                    : 'font-semibold text-foreground',
                            )}
                        >
                            {missing ? (
                                t('myProfile.notRecorded')
                            ) : typeof value === 'string' ? (
                                <bdi>{value}</bdi>
                            ) : (
                                value
                            )}
                        </dd>
                    </div>
                );
            })}
        </dl>
    );
}

/** Nothing here yet, and what fills it. */
export function Nothing({
    icon: Icon,
    title,
    hint,
    action,
}: {
    icon: LucideIcon;
    title: string;
    hint?: string;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-1 px-4 py-8 text-center">
            <span className="mb-2 flex size-11 items-center justify-center rounded-full bg-subtle text-muted-foreground">
                <Icon aria-hidden="true" className="size-5" />
            </span>
            <p className="font-semibold text-foreground">{title}</p>
            {hint && (
                <p className="max-w-md text-sm text-muted-foreground">{hint}</p>
            )}
            {action && <div className="mt-3">{action}</div>}
        </div>
    );
}

const contactClass =
    'inline-flex min-h-9 max-w-full items-center gap-2 text-sm font-semibold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/** A number that a phone can call. It reads from left to right in every language. */
export function PhoneLink({ number }: { number: string }) {
    return (
        <a
            href={`tel:${number.replace(/[^\d+]/g, '')}`}
            className={contactClass}
        >
            <Phone aria-hidden="true" className="size-4 shrink-0" />
            <bdi dir="ltr">{number}</bdi>
        </a>
    );
}

export function MailLink({ address }: { address: string }) {
    return (
        <a href={`mailto:${address}`} className={cn(contactClass, 'break-all')}>
            <Mail aria-hidden="true" className="size-4 shrink-0" />
            <bdi dir="ltr">{address}</bdi>
        </a>
    );
}

/** To the part of the profile that tells more. */
export function MoreLink({
    studentId,
    tab,
    children,
}: {
    studentId: number;
    tab: Tab;
    children: ReactNode;
}) {
    return (
        <Link
            href={tabUrl(studentId, tab)}
            preserveScroll
            className="inline-flex min-h-9 items-center gap-1 text-sm font-semibold text-brand-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        >
            {children}
            <ArrowRight
                aria-hidden="true"
                className="size-3.5 rtl:rotate-180"
            />
        </Link>
    );
}

const RELATIONS: Record<string, TranslationKey> = {
    father: 'admission.form.father',
    mother: 'mobileStudentProfile.mother',
    guardian: 'studentProfile.guardian',
};

/** The usual relations in the reader's language, any other as it was typed. */
export function useRelation() {
    const { t } = useI18n();

    return (relation: string | null) => {
        const known = RELATIONS[relation?.trim().toLowerCase() ?? ''];

        return known ? t(known) : relation;
    };
}

/** What happened with the record, the latest first. */
export function Timeline({ items }: { items: Event[] }) {
    const { t, locale } = useI18n();
    const word = useStatusWords();

    return (
        <ol className="relative grid gap-4 border-s border-border ps-5">
            {items.map((item) => (
                <li key={item.id} className="relative min-w-0 text-sm">
                    <span
                        aria-hidden="true"
                        className={cn(
                            'absolute -start-[1.6rem] top-1.5 size-2.5 rounded-full ring-4 ring-card',
                            item.action === null ? 'bg-info-ink' : 'bg-brand',
                        )}
                    />
                    <p className="font-medium break-words">
                        {item.action === null
                            ? item.from === null
                                ? t('studentProfile.statusSet', {
                                      status: word(item.to),
                                  })
                                : t('studentProfile.statusChanged', {
                                      from: isolate(word(item.from)),
                                      to: isolate(word(item.to)),
                                  })
                            : word(item.action)}
                        {item.detail && (
                            <span className="font-normal text-muted-foreground">
                                {' '}
                                — <bdi>{item.detail}</bdi>
                            </span>
                        )}
                    </p>
                    {item.reason && (
                        <p className="break-words text-foreground-secondary">
                            <bdi>{item.reason}</bdi>
                        </p>
                    )}
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        {item.at && formatDateTime(item.at, locale)}
                        {item.by && (
                            <>
                                {' · '}
                                <bdi>{item.by}</bdi>
                            </>
                        )}
                    </p>
                </li>
            ))}
        </ol>
    );
}
