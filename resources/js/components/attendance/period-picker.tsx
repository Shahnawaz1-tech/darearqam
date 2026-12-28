import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { ViewTabs } from '@/components/academics/view-tabs';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { monthName } from '@/components/finance/shared';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export const KINDS = ['week', 'month', 'year', 'custom'] as const;
export type Kind = (typeof KINDS)[number];
type Step = { kind: string; from: string; to: string };
export type Period = {
    kind: Kind;
    from: string;
    to: string;
    /** The last day that counts, today in a period that still runs. */
    until: string;
};

/** What a period is called: a month, a year, or its first and last day. */
export function usePeriodName() {
    const { locale } = useI18n();

    return (period: Period) =>
        period.kind === 'month'
            ? monthName(period.from.slice(0, 7), locale)
            : period.kind === 'year'
              ? period.from.slice(0, 4)
              : period.from === period.to
                ? formatDate(period.from, locale)
                : `${formatDate(period.from, locale)} – ${formatDate(period.to, locale)}`;
}

/** A week, a month, a year or own dates, and the way to the one before and after. */
export function PeriodPicker({
    period,
    before,
    after,
    today,
    url,
    keep = {},
    only,
    children,
}: {
    period: Period;
    before: Step;
    after: Step | null;
    today: string;
    url: string;
    /** What stays in the address. */
    keep?: Record<string, string>;
    /** The part of the page that changes, where it is not all of it. */
    only?: string[];
    children?: ReactNode;
}) {
    const { t } = useI18n();
    const name = usePeriodName();
    const to = (step: Step) =>
        address(url, {
            ...keep,
            kind: step.kind,
            from: step.from,
            to: step.kind === 'custom' ? step.to : '',
        });
    const go = (from: string, until: string) => {
        if (from !== '' && until !== '')
            router.get(
                to({ kind: 'custom', from, to: until }),
                {},
                { preserveScroll: true, preserveState: true, only },
            );
    };
    const step = (
        target: Step | null,
        label: string,
        Icon: typeof ChevronLeft,
    ) =>
        target ? (
            <Button asChild size="icon" variant="outline">
                <Link
                    href={to(target)}
                    preserveScroll
                    preserveState
                    only={only}
                    aria-label={label}
                >
                    <Icon className="rtl:rotate-180" aria-hidden="true" />
                </Link>
            </Button>
        ) : (
            <Button size="icon" variant="outline" disabled aria-label={label}>
                <Icon className="rtl:rotate-180" aria-hidden="true" />
            </Button>
        );

    return (
        <section
            aria-label={t('parentReports.period')}
            className={`${cardClass} flex flex-wrap items-center justify-between gap-3 !p-3`}
        >
            <ViewTabs
                label={t('parentReports.period')}
                items={KINDS.map((kind) => ({
                    key: kind,
                    label: t(`parentReports.${kind}`),
                    // Own dates begin with those that are open.
                    href: to({
                        kind,
                        from: kind === 'custom' ? period.from : period.until,
                        to: period.until,
                    }),
                    active: period.kind === kind,
                }))}
            />
            <div className="flex min-w-0 flex-wrap items-center gap-2 max-sm:w-full max-sm:justify-between">
                {step(before, t('parentReports.before'), ChevronLeft)}
                {period.kind === 'custom' ? (
                    <div className="flex min-w-0 flex-1 items-center gap-2">
                        <input
                            key={`from-${period.from}`}
                            type="date"
                            aria-label={t('academics.from')}
                            className={`${inputClass} min-w-0`}
                            max={period.to}
                            defaultValue={period.from}
                            onBlur={(event) =>
                                event.target.value !== period.from &&
                                go(event.target.value, period.to)
                            }
                            onKeyDown={(event) =>
                                event.key === 'Enter' &&
                                event.currentTarget.blur()
                            }
                        />
                        <span aria-hidden="true">–</span>
                        <input
                            key={`to-${period.to}`}
                            type="date"
                            aria-label={t('academics.to')}
                            className={`${inputClass} min-w-0`}
                            min={period.from}
                            max={today}
                            defaultValue={period.to}
                            onBlur={(event) =>
                                event.target.value !== period.to &&
                                go(period.from, event.target.value)
                            }
                            onKeyDown={(event) =>
                                event.key === 'Enter' &&
                                event.currentTarget.blur()
                            }
                        />
                    </div>
                ) : (
                    <p className="text-center font-semibold" aria-live="polite">
                        <bdi>{name(period)}</bdi>
                        {period.until < period.to && (
                            <span className="block text-xs font-normal text-muted-foreground">
                                {t('parentReports.running')}
                            </span>
                        )}
                    </p>
                )}
                {step(after, t('parentReports.after'), ChevronRight)}
            </div>
            {children}
        </section>
    );
}
