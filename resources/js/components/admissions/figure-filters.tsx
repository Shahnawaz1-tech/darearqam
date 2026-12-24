import { useState } from 'react';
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
    const { t } = useI18n();
    const [draft, setDraft] = useState(filters);
    const set = (change: Partial<FigureFilters>, now = true) => {
        const next = { ...draft, ...change };
        setDraft(next);
        if (now) onApply(next);
    };
    const today = new Date();
    const ago = (days: number) =>
        day(
            new Date(
                today.getFullYear(),
                today.getMonth(),
                today.getDate() - days,
            ),
        );
    const spans = [
        { label: t('admissions.today'), from: ago(0) },
        { label: t('admissions.lastDays', { days: 7 }), from: ago(6) },
        { label: t('admissions.lastDays', { days: 30 }), from: ago(29) },
    ];
    const lists = [
        ['academic_session_id', t('applications.session'), choices.sessions],
        ['department_id', t('apply.department_id'), choices.departments],
        ['branch_id', t('apply.branch_id'), choices.branches],
    ] as const;

    return (
        <section
            className={`${cardClass} grid gap-3`}
            aria-label={t('admissions.filters')}
        >
            <div className="flex flex-wrap gap-2">
                {spans.map((span) => {
                    const on =
                        filters.from === span.from && filters.to === day(today);

                    return (
                        <Button
                            key={span.from}
                            size="sm"
                            variant={on ? 'default' : 'outline'}
                            aria-pressed={on}
                            onClick={() =>
                                set({ from: span.from, to: day(today) })
                            }
                        >
                            {span.label}
                        </Button>
                    );
                })}
                {Object.values(filters).some(Boolean) && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => set(NO_FIGURE_FILTERS)}
                    >
                        {t('applications.reset')}
                    </Button>
                )}
            </div>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                {(['from', 'to'] as const).map((key) => (
                    <label key={key} className="text-sm font-medium">
                        <span className="mb-1 block">
                            {t(
                                key === 'from'
                                    ? 'applications.dateFrom'
                                    : 'applications.dateTo',
                            )}
                        </span>
                        <input
                            type="date"
                            className={inputClass}
                            min={key === 'to' ? draft.from : undefined}
                            max={key === 'from' ? draft.to : undefined}
                            value={draft[key]}
                            // A day typed digit by digit is asked for once, at the end.
                            onChange={(event) =>
                                set({ [key]: event.target.value }, false)
                            }
                            onBlur={() =>
                                draft[key] !== filters[key] && onApply(draft)
                            }
                        />
                    </label>
                ))}
                {lists.map(
                    ([key, label, items]) =>
                        items.length > 1 && (
                            <label key={key} className="text-sm font-medium">
                                <span className="mb-1 block">{label}</span>
                                <select
                                    className={inputClass}
                                    value={draft[key]}
                                    onChange={(event) =>
                                        set({ [key]: event.target.value })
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
                        ),
                )}
            </div>
        </section>
    );
}
