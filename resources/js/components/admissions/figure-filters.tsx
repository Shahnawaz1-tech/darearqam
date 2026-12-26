import { RotateCcw, SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import { Segments } from '@/components/admissions/segments';
import type { Option } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export type FigureFilters = {
    academic_session_id: string;
    department_id: string;
    branch_id: string;
    from: string;
    to: string;
};
export const NO_FIGURE_FILTERS: FigureFilters = {
    academic_session_id: '',
    department_id: '',
    branch_id: '',
    from: '',
    to: '',
};
export type FigureChoices = {
    sessions: Option[];
    departments: Option[];
    branches: Option[];
};

/** Only the ones that are set, for an address. */
export const chosenOnly = <T extends Record<string, string>>(filters: T) =>
    Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== ''),
    );

const day = (date: Date) =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

type Span = 'any' | 'today' | 'week' | 'month' | 'own';

/** One row of filters above everything they count. */
export function FigureFilterBar({
    filters,
    choices,
    onApply,
}: {
    filters: FigureFilters;
    choices: FigureChoices;
    onApply: (filters: FigureFilters) => void;
}) {
    const { t, n } = useI18n();
    const [days, setDays] = useState({ from: filters.from, to: filters.to });
    const [choosing, setChoosing] = useState(false);
    const [open, setOpen] = useState(false);
    const now = new Date();
    const ago = (count: number) =>
        day(new Date(now.getFullYear(), now.getMonth(), now.getDate() - count));
    const starts = { today: ago(0), week: ago(6), month: ago(29) };
    const dated = filters.from !== '' || filters.to !== '';
    const span: Span =
        choosing || (dated && filters.to !== ago(0))
            ? 'own'
            : !dated
              ? 'any'
              : ((['today', 'week', 'month'] as const).find(
                    (key) => starts[key] === filters.from,
                ) ?? 'own');
    const turned = days.from !== '' && days.to !== '' && days.from > days.to;

    function choose(next: Span) {
        setChoosing(next === 'own');
        if (next === 'own') return;
        const dates =
            next === 'any'
                ? { from: '', to: '' }
                : { from: starts[next], to: ago(0) };
        setDays(dates);
        onApply({ ...filters, ...dates });
    }

    const lists = (
        [
            [
                'academic_session_id',
                t('applications.session'),
                choices.sessions,
            ],
            ['department_id', t('apply.department_id'), choices.departments],
            ['branch_id', t('apply.branch_id'), choices.branches],
        ] as const
    ).filter(([, , items]) => items.length > 1);
    const narrowed = lists.filter(([key]) => filters[key] !== '').length;

    return (
        <section
            className={`${cardClass} flex flex-col gap-3 sm:p-4 xl:flex-row xl:flex-wrap xl:items-end`}
            aria-label={t('admissions.filters')}
        >
            <div className="flex min-w-0 items-end gap-2">
                <div className="min-w-0 flex-1 xl:flex-none">
                    <span className="mb-1 block text-xs font-medium text-muted-foreground">
                        {t('admissions.period')}
                    </span>
                    <Segments<Span>
                        label={t('admissions.period')}
                        value={span}
                        onChange={choose}
                        items={[
                            { value: 'any', label: t('admissions.anyTime') },
                            { value: 'today', label: t('admissions.today') },
                            {
                                value: 'week',
                                label: t('admissions.lastDays', { days: 7 }),
                            },
                            {
                                value: 'month',
                                label: t('admissions.lastDays', { days: 30 }),
                            },
                            {
                                value: 'own',
                                label: t('admissions.chooseDates'),
                            },
                        ]}
                    />
                </div>
                {lists.length > 0 && (
                    <Button
                        variant="outline"
                        className="relative h-10 sm:hidden"
                        aria-expanded={open}
                        aria-label={t('admissions.filters')}
                        onClick={() => setOpen(!open)}
                    >
                        <SlidersHorizontal aria-hidden="true" />
                        {narrowed > 0 && (
                            <span className="absolute -end-1.5 -top-1.5 flex size-5 items-center justify-center rounded-full bg-brand text-xs text-brand-foreground">
                                {n(narrowed)}
                            </span>
                        )}
                    </Button>
                )}
            </div>
            {span === 'own' && (
                <div className="grid grid-cols-2 gap-3 sm:max-w-sm">
                    {(['from', 'to'] as const).map((key) => (
                        <label
                            key={key}
                            className="min-w-0 text-xs font-medium"
                        >
                            <span className="mb-1 block text-muted-foreground">
                                {t(
                                    key === 'from'
                                        ? 'applications.dateFrom'
                                        : 'applications.dateTo',
                                )}
                            </span>
                            <input
                                type="date"
                                className={inputClass}
                                max={key === 'from' ? days.to : undefined}
                                min={key === 'to' ? days.from : undefined}
                                value={days[key]}
                                aria-invalid={turned}
                                // A day typed digit by digit is asked for once, at the end.
                                onChange={(event) =>
                                    setDays({
                                        ...days,
                                        [key]: event.target.value,
                                    })
                                }
                                onBlur={() =>
                                    !turned &&
                                    days[key] !== filters[key] &&
                                    onApply({ ...filters, ...days })
                                }
                            />
                        </label>
                    ))}
                    {turned && (
                        <p
                            role="alert"
                            className="col-span-2 text-xs text-danger-ink"
                        >
                            {t('admissions.datesTurned')}
                        </p>
                    )}
                </div>
            )}
            {lists.length > 0 && (
                <div
                    className={`${open ? 'grid' : 'hidden'} gap-3 sm:grid sm:grid-cols-3 xl:flex`}
                >
                    {lists.map(([key, label, items]) => (
                        <label
                            key={key}
                            className="min-w-0 text-xs font-medium xl:w-44"
                        >
                            <span className="mb-1 block text-muted-foreground">
                                {label}
                            </span>
                            <select
                                className={inputClass}
                                value={filters[key]}
                                onChange={(event) =>
                                    onApply({
                                        ...filters,
                                        [key]: event.target.value,
                                    })
                                }
                            >
                                <option value="">
                                    {t('applications.all')}
                                </option>
                                {items.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    ))}
                </div>
            )}
            {(dated || narrowed > 0) && (
                <Button
                    variant="ghost"
                    className="h-10 self-start xl:self-end"
                    onClick={() => {
                        setChoosing(false);
                        setDays({ from: '', to: '' });
                        onApply(NO_FIGURE_FILTERS);
                    }}
                >
                    <RotateCcw aria-hidden="true" />
                    {t('applications.reset')}
                </Button>
            )}
        </section>
    );
}
