import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { Panel } from '@/components/finance/shared';
import { inputClass } from '@/components/exams/shared';
import { hijriMonths } from '@/lib/hijri';
import { useI18n } from '@/lib/i18n';

export type HijriPreviewPeriod = {
    calendar: string;
    key: string;
    starts_on: string;
    ends_before: string;
};

export function HijriPreview({ periods }: { periods: HijriPreviewPeriod[] | null }) {
    const { t, locale } = useI18n();
    const [year, setYear] = useState(periods?.[0]?.key.slice(0, 4) ?? '');
    const [month, setMonth] = useState('01');
    const years = [...new Set((periods ?? []).map((period) => period.key.slice(0, 4)))];
    const period = periods?.find((item) => item.key === `${year}-${month}`);
    const months = hijriMonths(locale);
    const format = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeZone: 'UTC', calendar: 'gregory' });
    const lastDay = period ? new Date(Date.parse(`${period.ends_before}T00:00:00Z`) - 86400000) : null;

    return (
        <Panel title={t('finance.hijriPreview.title')} hint={t('finance.hijriPreview.hint')}>
            {!period ? (
                <p className="text-sm text-muted-foreground">{t('finance.hijriPreview.unavailable')}</p>
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <label className="grid gap-1 text-sm font-medium">
                        {t('finance.hijriPreview.year')}
                        <select className={inputClass} value={year} onChange={(event) => setYear(event.target.value)}>
                            {years.map((value) => <option key={value} value={value}>{value}</option>)}
                        </select>
                    </label>
                    <label className="grid gap-1 text-sm font-medium">
                        {t('finance.hijriPreview.month')}
                        <select className={inputClass} value={month} onChange={(event) => setMonth(event.target.value)}>
                            {months.map((name, index) => {
                                const value = String(index + 1).padStart(2, '0');
                                return <option key={value} value={value}>{name}</option>;
                            })}
                        </select>
                    </label>
                    <div aria-live="polite" className="flex items-center gap-3 rounded-lg border border-border bg-muted/30 p-3 sm:col-span-2 lg:col-span-1">
                        <CalendarDays className="size-5 shrink-0 text-brand-ink" aria-hidden="true" />
                        <div className="min-w-0">
                            <p className="text-xs text-muted-foreground">{t('finance.hijriPreview.range')}</p>
                            <p className="text-sm font-semibold"><bdi>{format.format(new Date(`${period.starts_on}T00:00:00Z`))} – {format.format(lastDay!)}</bdi></p>
                        </div>
                    </div>
                </div>
            )}
        </Panel>
    );
}
