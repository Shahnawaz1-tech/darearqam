import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { Change } from '@/components/attendance/change';
import { CorrectionDialog } from '@/components/attendance/person-dialogs';
import { StatusPill, useAttendanceWords } from '@/components/attendance/shared';
import type { Counts, Session } from '@/components/attendance/types';
import {
    LeavePanel,
    LeaveStatus,
    type Leave,
} from '@/components/classwork/leave-panel';
import { Field } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { Panel, Stat, Stats, monthName } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

type Row = {
    id: number;
    date: string;
    session: string;
    session_name: string;
    status: string;
    note: string | null;
    check_in: string | null;
    check_out: string | null;
};
type Correction = {
    id: number;
    date: string;
    session: string;
    from: string | null;
    to: string;
    reason: string;
    status: 'pending' | 'approved' | 'rejected';
    note: string | null;
};

/** A teacher or staff member sees the own attendance, asks for leave and for corrections. */
export default function MyAttendance({
    month,
    thisMonth,
    today,
    summary,
    records,
    leave,
    corrections,
    sessions,
    mayAskCorrection,
}: {
    month: string;
    thisMonth: string;
    today: string;
    summary: Counts;
    records: Row[];
    leave: Leave[];
    corrections: Correction[];
    sessions: Session[];
    mayAskCorrection: boolean;
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const [correct, setCorrect] = useState<{
        date: string;
        session: string;
        check_in: string | null;
        check_out: string | null;
    } | null>(null);
    const url = '/staff/attendance';

    return (
        <AdminPageContent>
            <Head title={t('attendance.mine')} />
            <AdminPageHeader
                title={t('attendance.mine')}
                description={t('attendance.mineHint')}
                actions={
                    mayAskCorrection &&
                    sessions.length > 0 && (
                        <Button
                            variant="outline"
                            onClick={() =>
                                setCorrect({
                                    date: today,
                                    session: sessions[0].key,
                                    check_in: null,
                                    check_out: null,
                                })
                            }
                        >
                            {t('attendance.askCorrection')}
                        </Button>
                    )
                }
            />
            <Field label={t('attendance.month')} className="max-w-60">
                <input
                    type="month"
                    max={thisMonth}
                    className={inputClass}
                    value={month}
                    onChange={(event) =>
                        /^\d{4}-\d{2}$/.test(event.target.value) &&
                        router.get(
                            url,
                            { month: event.target.value },
                            { preserveScroll: true, replace: true },
                        )
                    }
                />
            </Field>
            <Stats>
                <Stat
                    label={t('attendance.rate')}
                    value={words.percent(summary.percentage)}
                    hint={monthName(month, locale)}
                />
                <Stat
                    label={words.status('present')}
                    value={n(summary.present + summary.half_day)}
                />
                <Stat
                    label={words.status('late')}
                    value={n(summary.late)}
                    tone={summary.late > 0 ? 'plain' : undefined}
                />
                <Stat
                    label={words.status('absent')}
                    value={n(summary.absent)}
                    tone={summary.absent > 0 ? 'bad' : undefined}
                />
            </Stats>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Panel title={monthName(month, locale)}>
                    {records.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('attendance.noRecords')}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border text-sm">
                            {records.map((record) => (
                                <li
                                    key={record.id}
                                    className="flex flex-wrap items-center justify-between gap-2 py-2"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium">
                                            {formatDate(record.date, locale)} ·{' '}
                                            <bdi>{record.session_name}</bdi>
                                        </p>
                                        <p className="text-xs break-words text-muted-foreground">
                                            <bdi>
                                                {[
                                                    words.times(
                                                        record.check_in,
                                                        record.check_out,
                                                    ),
                                                    record.note,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </bdi>
                                        </p>
                                    </div>
                                    <span className="flex items-center gap-2">
                                        <StatusPill status={record.status} />
                                        {mayAskCorrection && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    setCorrect(record)
                                                }
                                            >
                                                {t('attendance.correct')}
                                            </Button>
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
                <div className="grid gap-4">
                    <Panel title={t('attendance.myLeave')}>
                        <LeavePanel
                            leave={leave}
                            url={`${url}/leave`}
                            compact
                        />
                    </Panel>
                    <Panel title={t('attendance.myCorrections')}>
                        {corrections.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('attendance.noOwnCorrections')}
                            </p>
                        ) : (
                            <ul className="divide-y divide-border text-sm">
                                {corrections.map((item) => (
                                    <li
                                        key={item.id}
                                        className="grid gap-1 py-2"
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <p className="font-medium">
                                                {formatDate(item.date, locale)}{' '}
                                                · <bdi>{item.session}</bdi>
                                            </p>
                                            <LeaveStatus status={item.status} />
                                        </div>
                                        <Change
                                            from={item.from ?? ''}
                                            to={item.to}
                                        />
                                        <p className="break-words text-muted-foreground">
                                            <bdi>{item.reason}</bdi>
                                        </p>
                                        {item.note && (
                                            <p className="break-words">
                                                {t('leave.answer')}:{' '}
                                                <bdi>{item.note}</bdi>
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>
            </div>
            {correct && (
                <CorrectionDialog
                    url="/teacher/attendance/corrections"
                    person={null}
                    sessions={sessions}
                    values={correct}
                    onClose={() => setCorrect(null)}
                />
            )}
        </AdminPageContent>
    );
}
