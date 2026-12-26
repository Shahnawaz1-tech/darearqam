import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import {
    runningYear,
    sessionYear,
    takenBy,
    type Known,
    type YearKind,
} from '@/components/academics/session-year';
import { isolate } from '@/components/admissions/isolate';
import { formatDate } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

const SHOWN = 4;

/** The years of one kind as cards. One press chooses the year with all its dates. */
export function YearPicker({
    kind,
    year,
    others,
    today,
    offset,
    onChange,
}: {
    kind: YearKind;
    year: number | null;
    others: Known[];
    today: string;
    offset: number;
    onChange: (year: number) => void;
}) {
    const { t, n, locale } = useI18n();
    const running = runningYear(kind, today, offset);
    const [first, setFirst] = useState(Math.min(year ?? running, running));
    const move = (by: number, label: string, Icon: typeof ChevronLeft) => (
        <Button
            type="button"
            size="sm"
            variant="outline"
            onClick={() => setFirst(first + by)}
        >
            {by < 0 && <Icon className="rtl:rotate-180" aria-hidden="true" />}
            {label}
            {by > 0 && <Icon className="rtl:rotate-180" aria-hidden="true" />}
        </Button>
    );

    return (
        <div
            role="radiogroup"
            aria-label={t('academics.year.which')}
            className="grid gap-3 sm:col-span-2"
        >
            <div className="grid grid-cols-2 gap-3 @2xl:grid-cols-4">
                {Array.from({ length: SHOWN }, (_, index) =>
                    sessionYear(kind, first + index, offset),
                ).map((item) => {
                    const taken = takenBy(item, others);
                    const chosen = item.year === year;
                    const since = item.year - running;

                    return (
                        <label
                            key={item.year}
                            className={`relative flex flex-col gap-1.5 rounded-xl border p-3 transition-colors has-focus-visible:ring-2 has-focus-visible:ring-ring/40 ${chosen ? 'border-brand-ink bg-brand/10' : 'border-border'} ${taken ? 'opacity-60' : 'cursor-pointer hover:bg-subtle'}`}
                        >
                            <input
                                type="radio"
                                name="hijri-year"
                                className="sr-only"
                                disabled={taken !== undefined}
                                checked={chosen}
                                onChange={() => onChange(item.year)}
                            />
                            <span
                                dir="ltr"
                                className="text-base font-bold tabular-nums rtl:text-right"
                            >
                                {item.name.replace(' AH', '')}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                <span className="whitespace-nowrap">
                                    {isolate(
                                        formatDate(item.starts_at, locale),
                                    )}{' '}
                                    –
                                </span>{' '}
                                <span className="whitespace-nowrap">
                                    {isolate(formatDate(item.ends_at, locale))}
                                </span>
                            </span>
                            <span className="mt-auto min-h-5">
                                {taken ? (
                                    <Pill tone="quiet">
                                        {t('academics.year.taken')}
                                    </Pill>
                                ) : item.starts_at <= today &&
                                  today <= item.ends_at ? (
                                    <Pill tone="good">
                                        {t('academics.year.running')}
                                    </Pill>
                                ) : since === 1 ||
                                  (since === 0 && item.starts_at > today) ? (
                                    <Pill tone="info">
                                        {t('academics.year.next')}
                                    </Pill>
                                ) : null}
                            </span>
                        </label>
                    );
                })}
            </div>
            <div className="flex flex-wrap items-center justify-between gap-2">
                {move(-SHOWN, t('academics.year.earlier'), ChevronLeft)}
                <span className="sr-only" role="status">
                    {t('academics.year.shown', {
                        from: n(first),
                        until: n(first + SHOWN - 1),
                    })}
                </span>
                {move(SHOWN, t('academics.year.later'), ChevronRight)}
            </div>
        </div>
    );
}
