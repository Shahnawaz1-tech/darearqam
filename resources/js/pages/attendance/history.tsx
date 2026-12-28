import { Head } from '@inertiajs/react';
import { ViewTabs } from '@/components/academics/view-tabs';
import { Change } from '@/components/attendance/change';
import {
    AttendanceFilters,
    AttendancePage,
    useAttendanceWords,
} from '@/components/attendance/shared';
import {
    STATUSES,
    type Choices,
    type FilterValues,
    type Session,
} from '@/components/attendance/types';
import {
    EmptyCard,
    formatClock,
    formatDateTime,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Table } from '@/components/finance/shared';
import { address } from '@/components/miqdar/words';
import { useI18n } from '@/lib/i18n';

type Row = {
    id: number;
    name: string | null;
    number: string | null;
    place: string | null;
    date: string;
    session: string;
    from: string | null;
    to: string;
    details: Record<string, [string | null, string | null]> | null;
    reason: string | null;
    source: string | null;
    by: string | null;
    at: string | null;
};

/** Every change of attendance, the newest first. */
export default function AttendanceHistory({
    changes,
    filters,
    sources,
    sessions,
    choices,
    seesStaff,
    base,
}: {
    changes: Paginated<Row>;
    filters: FilterValues & { people: string; source: string };
    sources: string[];
    sessions: Session[];
    choices: Choices;
    seesStaff: boolean;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const url = `${base}/history`;
    const isStaff = filters.people === 'staff';
    const FIELDS = {
        check_in: t('attendance.checkIn'),
        check_out: t('attendance.checkOut'),
        note: t('attendance.note'),
    };
    const value = (field: string, text: string | null) =>
        text === null || text === ''
            ? '—'
            : field === 'note'
              ? text
              : formatClock(text.slice(0, 5), locale);

    return (
        <AttendancePage
            title={t('attendance.history')}
            hint={t('attendance.historyHint')}
        >
            <Head title={t('attendance.history')} />
            {seesStaff && (
                <ViewTabs
                    label={t('attendance.whose')}
                    items={(['students', 'staff'] as const).map((people) => ({
                        key: people,
                        label: t(
                            people === 'staff'
                                ? 'attendance.view.team'
                                : 'attendance.view.students',
                        ),
                        href: address(url, {
                            people,
                            from: filters.from,
                            to: filters.to,
                        }),
                        active: filters.people === people,
                    }))}
                />
            )}
            <AttendanceFilters
                key={filters.people}
                url={url}
                values={filters}
                choices={choices}
                sessions={sessions}
                only={
                    isStaff
                        ? ['session', 'staff']
                        : [
                              'year',
                              'department',
                              'branch',
                              'class',
                              'section',
                              'session',
                              'teacher',
                          ]
                }
                keep={{ people: filters.people }}
                more={[
                    {
                        name: 'status',
                        label: t('attendance.stateOf'),
                        options: STATUSES.map((status) => ({
                            value: status,
                            label: words.status(status),
                        })),
                    },
                    {
                        name: 'source',
                        label: t('attendance.sourceLabel'),
                        options: sources.map((source) => ({
                            value: source,
                            label: words.source(source),
                        })),
                    },
                ]}
            />
            {changes.data.length === 0 ? (
                <EmptyCard>{t('attendance.noChanges')}</EmptyCard>
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {t('academics.found', { count: n(changes.total) })}
                    </p>
                    <Table
                        label={t('attendance.history')}
                        rows={changes.data}
                        columns={[
                            {
                                label: t('attendance.person'),
                                main: true,
                                cell: (row) => (
                                    <>
                                        <bdi>{row.name ?? '—'}</bdi>
                                        <bdi className="block text-xs font-normal text-muted-foreground">
                                            {[row.number, row.place]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
                                    </>
                                ),
                            },
                            {
                                label: t('attendance.date'),
                                cell: (row) => (
                                    <>
                                        {formatDate(row.date, locale)}
                                        <bdi className="block text-xs text-muted-foreground">
                                            {row.session}
                                        </bdi>
                                    </>
                                ),
                            },
                            {
                                label: t('attendance.changeOf'),
                                cell: (row) => (
                                    <>
                                        <Change from={row.from} to={row.to} />
                                        {Object.entries(row.details ?? {}).map(
                                            ([field, [was, is]]) => (
                                                <span
                                                    key={field}
                                                    className="mt-1 block text-xs text-muted-foreground"
                                                >
                                                    {FIELDS[
                                                        field as keyof typeof FIELDS
                                                    ] ?? field}
                                                    :{' '}
                                                    <bdi>
                                                        {value(field, was)}
                                                    </bdi>{' '}
                                                    <span
                                                        aria-hidden="true"
                                                        className="inline-block rtl:rotate-180"
                                                    >
                                                        →
                                                    </span>{' '}
                                                    <bdi>
                                                        {value(field, is)}
                                                    </bdi>
                                                </span>
                                            ),
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: t('attendance.sourceLabel'),
                                cell: (row) => (
                                    <>
                                        {words.source(row.source)}
                                        {row.reason && (
                                            <bdi className="block text-xs break-words text-muted-foreground">
                                                {row.reason}
                                            </bdi>
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: t('attendance.changedBy'),
                                cell: (row) => (
                                    <>
                                        <bdi>{row.by ?? '—'}</bdi>
                                        <span className="block text-xs text-muted-foreground">
                                            {row.at &&
                                                formatDateTime(row.at, locale)}
                                        </span>
                                    </>
                                ),
                            },
                        ]}
                    />
                    <Pager links={changes.links} />
                </>
            )}
        </AttendancePage>
    );
}
