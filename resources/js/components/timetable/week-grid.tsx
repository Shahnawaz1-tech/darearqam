import { Plus } from 'lucide-react';
import { Fragment, type ReactNode } from 'react';
import { WEEK, formatClock, weekdayName } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

type Period = {
    id: number;
    weekday: number;
    startsAt: string;
    endsAt: string;
};

/** The week as a table: a row for every time, a column for every day. For wide screens. */
export function WeekGrid<Slot extends Period>({
    slots,
    cell,
    onAdd,
}: {
    slots: Slot[];
    cell: (slot: Slot) => ReactNode;
    /** Adds a period at a free place; nothing for someone who may only read. */
    onAdd?: (place: Omit<Period, 'id'>) => void;
}) {
    const { t, locale } = useI18n();
    const times = [
        ...new Map(
            slots.map((slot) => [`${slot.startsAt}-${slot.endsAt}`, slot]),
        ).values(),
    ].sort((a, b) =>
        `${a.startsAt}${a.endsAt}`.localeCompare(`${b.startsAt}${b.endsAt}`),
    );
    // Friday is a holiday in most madrasas: an empty day at the end of the week is left out.
    const days = WEEK.filter(
        (day) => day !== 5 || slots.some((slot) => slot.weekday === 5),
    );

    return (
        <div className={`${cardClass} overflow-x-auto !p-0`}>
            <table className="w-full table-fixed border-collapse text-sm">
                <caption className="sr-only">{t('timetable.title')}</caption>
                <thead className="bg-muted/50">
                    <tr>
                        <th
                            scope="col"
                            className="w-24 px-3 py-2.5 text-start text-xs font-medium text-muted-foreground"
                        >
                            {t('timetable.time')}
                        </th>
                        {days.map((day) => (
                            <th
                                key={day}
                                scope="col"
                                className="border-s border-border px-2 py-2.5 text-center font-semibold"
                            >
                                {weekdayName(day, locale)}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {times.map((time) => (
                        <tr key={`${time.startsAt}-${time.endsAt}`}>
                            <th
                                scope="row"
                                className="border-t border-border px-3 py-2 text-start align-top text-xs font-medium text-muted-foreground"
                            >
                                <bdi className="block whitespace-nowrap">
                                    {formatClock(time.startsAt, locale)}
                                </bdi>
                                <bdi className="block whitespace-nowrap">
                                    {formatClock(time.endsAt, locale)}
                                </bdi>
                            </th>
                            {days.map((day) => {
                                const here = slots.filter(
                                    (slot) =>
                                        slot.weekday === day &&
                                        slot.startsAt === time.startsAt &&
                                        slot.endsAt === time.endsAt,
                                );

                                return (
                                    <td
                                        key={day}
                                        className="border-s border-t border-border p-1.5 align-top"
                                    >
                                        <div className="grid gap-1.5">
                                            {here.map((slot) => (
                                                <Fragment key={slot.id}>
                                                    {cell(slot)}
                                                </Fragment>
                                            ))}
                                            {here.length === 0 && onAdd && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        onAdd({
                                                            weekday: day,
                                                            startsAt:
                                                                time.startsAt,
                                                            endsAt: time.endsAt,
                                                        })
                                                    }
                                                    aria-label={t(
                                                        'timetable.addAt',
                                                        {
                                                            day: weekdayName(
                                                                day,
                                                                locale,
                                                            ),
                                                            time: formatClock(
                                                                time.startsAt,
                                                                locale,
                                                            ),
                                                        },
                                                    )}
                                                    className="flex min-h-14 w-full items-center justify-center rounded-lg border border-dashed border-border text-muted-foreground opacity-60 transition-opacity outline-none hover:bg-subtle hover:opacity-100 focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-ring"
                                                >
                                                    <Plus
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                </button>
                                            )}
                                        </div>
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
