import { Head, router } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { ViewTabs } from '@/components/academics/view-tabs';
import { isolate } from '@/components/admissions/isolate';
import {
    AttendanceFilters,
    AttendancePage,
    useAttendanceWords,
    type FilterName,
} from '@/components/attendance/shared';
import {
    STATUSES,
    type Choices,
    type FilterValues,
    type Session,
} from '@/components/attendance/types';
import {
    EmptyCard,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { Table } from '@/components/finance/shared';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type Cell = string | number | null;
type Column = {
    label: string;
    type: 'text' | 'number' | 'percent' | 'date';
};

const PLACES: FilterName[] = [
    'year',
    'department',
    'branch',
    'class',
    'section',
    'session',
    'teacher',
];

/** One press away; the list has the rest. */
const OFTEN = ['daily', 'weekly', 'monthly', 'percentage', 'absence'];

/** All reports of the module. The page, the file and the print show the same rows. */
export default function AttendanceReports({
    report,
    reports,
    columns,
    rows,
    left,
    filters,
    sessions,
    choices,
    base,
}: {
    report: string;
    reports: Record<'students' | 'staff' | 'office', string[]>;
    columns: Column[];
    rows: Paginated<Cell[]>;
    /** Rows that did not fit; above zero the file is refused. */
    left: number;
    filters: FilterValues;
    sessions: Session[];
    choices: Choices;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const url = `${base}/reports`;
    const query = { ...filters, report };
    const ofStaff = reports.staff.includes(report);
    const name = (item: string) =>
        t(`attendance.report.${item}` as TranslationKey);
    const show = (value: Cell, type: Column['type']) => {
        if (value === null || value === '') return '—';
        if (type === 'date') return formatDate(String(value), locale);
        if (type === 'number') return n(Number(value));
        if (type === 'percent') return isolate(`${n(Number(value))}%`);

        // "08:00–12:30" keeps its order beside an Urdu word.
        return String(value).replace(/\d[\d:]*–\d[\d:]*/g, isolate);
    };

    return (
        <AttendancePage
            title={t('attendance.reportsTitle')}
            hint={t('academics.reportsHint')}
            actions={
                <>
                    <Button asChild variant="outline">
                        <a
                            href={address(`${url}/print`, query)}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Printer className="size-4" aria-hidden="true" />
                            {t('attendance.printPdf')}
                        </a>
                    </Button>
                    {left === 0 && (
                        <Button asChild>
                            <a href={address(`${url}/export`, query)}>
                                <Download
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t('attendance.excel')}
                            </a>
                        </Button>
                    )}
                </>
            }
        >
            <Head title={t('attendance.reportsTitle')} />
            <section
                className={`${cardClass} flex flex-wrap items-end gap-3 !p-3`}
            >
                <label className="min-w-0 basis-72 text-sm font-medium max-sm:flex-1">
                    <span className="mb-1 block">
                        {t('attendance.whichReport')}
                    </span>
                    <select
                        className={inputClass}
                        value={report}
                        onChange={(event) =>
                            router.get(
                                address(url, {
                                    ...filters,
                                    report: event.target.value,
                                }),
                            )
                        }
                    >
                        {(['students', 'staff', 'office'] as const)
                            .filter((group) => reports[group].length > 0)
                            .map((group) => (
                                <optgroup
                                    key={group}
                                    label={t(`attendance.reportGroup.${group}`)}
                                >
                                    {reports[group].map((item) => (
                                        <option key={item} value={item}>
                                            {name(item)}
                                        </option>
                                    ))}
                                </optgroup>
                            ))}
                    </select>
                </label>
                <ViewTabs
                    label={t('attendance.oftenUsed')}
                    items={reports.students
                        .filter((item) => OFTEN.includes(item))
                        .map((item) => ({
                            key: item,
                            label: name(item),
                            href: address(url, { ...filters, report: item }),
                            active: item === report,
                        }))}
                />
            </section>
            <AttendanceFilters
                key={report}
                url={url}
                values={filters}
                choices={choices}
                sessions={sessions}
                day={['daily', 'weekly'].includes(report)}
                only={ofStaff ? ['branch', 'session', 'staff'] : PLACES}
                keep={{ report }}
                more={
                    report === 'history' || report === 'staff_history'
                        ? [
                              {
                                  name: 'status',
                                  label: t('attendance.stateOf'),
                                  options: STATUSES.map((status) => ({
                                      value: status,
                                      label: words.status(status),
                                  })),
                              },
                          ]
                        : []
                }
            />
            {report === 'weekly' && (
                <p className="text-sm text-muted-foreground">
                    {t('attendance.weekHint')}
                </p>
            )}
            {left > 0 && (
                <p
                    role="status"
                    className="rounded-2xl border border-warning-border bg-warning-soft p-3 text-sm text-warning-ink"
                >
                    {t('attendance.tooLong', { count: n(left) })}
                </p>
            )}
            {rows.data.length === 0 ? (
                <EmptyCard>{t('miqdar.reportEmpty')}</EmptyCard>
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {t('academics.found', { count: n(rows.total) })}
                    </p>
                    <Table
                        label={name(report)}
                        rows={rows.data.map((cells, id) => ({ id, cells }))}
                        columns={columns.map((column, at) => ({
                            label: column.label,
                            amount: ['number', 'percent'].includes(column.type),
                            main: at === 0,
                            cell: (row: { cells: Cell[] }) => (
                                <bdi
                                    className={
                                        column.type === 'text'
                                            ? undefined
                                            : 'whitespace-nowrap'
                                    }
                                >
                                    {show(row.cells[at], column.type)}
                                </bdi>
                            ),
                        }))}
                    />
                    <Pager links={rows.links} />
                </>
            )}
        </AttendancePage>
    );
}
