import { router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useEffect, useState } from 'react';
import { StatusPill, useAttendanceWords } from '@/components/attendance/shared';
import {
    STATUSES,
    type Counts,
    type Session,
} from '@/components/attendance/types';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

type Record_ = {
    date: string;
    session: string;
    session_name: string;
    status: string;
    note: string | null;
    marked_by: string | null;
    check_in: string | null;
    check_out: string | null;
};
type Month = { summary: Counts; history: Record_[] };

/** One month of one student, day by day. */
export function MonthDialog({
    base,
    person,
    month: first,
    onClose,
}: {
    base: string;
    person: { id: number; name: string };
    month: string;
    onClose: () => void;
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const [month, setMonth] = useState(first);
    const [answer, setAnswer] = useState<{
        month: string;
        data: Month | null;
    } | null>(null);
    const url = `${base}/students/${person.id}/history?month=${month}`;

    useEffect(() => {
        const stop = new AbortController();
        fetch(url, {
            headers: { Accept: 'application/json' },
            signal: stop.signal,
        })
            .then((response) =>
                response.ok ? response.json() : Promise.reject(),
            )
            .then((data: Month) => setAnswer({ month, data }))
            .catch(
                () => !stop.signal.aborted && setAnswer({ month, data: null }),
            );

        return () => stop.abort();
    }, [url, month]);

    const loaded = answer?.month === month ? answer : null;

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        <bdi>{person.name}</bdi>
                    </DialogTitle>
                    <DialogDescription>
                        {t('attendance.monthOf')}
                    </DialogDescription>
                </DialogHeader>
                <Field label={t('attendance.month')}>
                    <input
                        type="month"
                        className={inputClass}
                        value={month}
                        onChange={(event) =>
                            /^\d{4}-\d{2}$/.test(event.target.value) &&
                            setMonth(event.target.value)
                        }
                    />
                </Field>
                <div aria-live="polite" className="grid gap-3">
                    {!loaded && (
                        <p className="text-sm text-muted-foreground">
                            {t('common.loading')}
                        </p>
                    )}
                    {loaded && !loaded.data && (
                        <p role="alert" className="text-sm text-destructive">
                            {t('attendance.notLoaded')}
                        </p>
                    )}
                    {loaded?.data && (
                        <>
                            <p className="text-sm font-medium">
                                {t('attendance.monthSummary', {
                                    percent: words.percent(
                                        loaded.data.summary.percentage,
                                    ),
                                    absent: n(loaded.data.summary.absent),
                                    late: n(loaded.data.summary.late),
                                    leave: n(
                                        loaded.data.summary.leave +
                                            loaded.data.summary.excused,
                                    ),
                                })}
                            </p>
                            {loaded.data.history.length > 0 && (
                                <Button
                                    asChild
                                    size="sm"
                                    variant="outline"
                                    className="w-fit"
                                >
                                    <a
                                        href={`${base}/parent-reports/print?kind=month&from=${month}-01&student=${person.id}`}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <FileText aria-hidden="true" />
                                        {t('parentReports.month')}
                                    </a>
                                </Button>
                            )}
                            {loaded.data.history.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('attendance.noRecords')}
                                </p>
                            ) : (
                                <ul className="divide-y divide-border text-sm">
                                    {loaded.data.history.map((record) => (
                                        <li
                                            key={`${record.date}-${record.session}`}
                                            className="flex items-start justify-between gap-3 py-2"
                                        >
                                            <div className="min-w-0">
                                                <p className="font-medium">
                                                    {formatDate(
                                                        record.date,
                                                        locale,
                                                    )}{' '}
                                                    ·{' '}
                                                    <bdi>
                                                        {record.session_name}
                                                    </bdi>
                                                </p>
                                                <p className="text-xs break-words text-muted-foreground">
                                                    <bdi>
                                                        {[
                                                            words.times(
                                                                record.check_in,
                                                                record.check_out,
                                                            ),
                                                            record.note,
                                                            record.marked_by,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ')}
                                                    </bdi>
                                                </p>
                                            </div>
                                            <StatusPill
                                                status={record.status}
                                            />
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}

/** Asks the office to change a record that may no longer be changed directly. */
export function CorrectionDialog({
    url,
    person,
    sessions,
    values,
    onClose,
}: {
    url: string;
    /** Without a number it is about the own attendance. */
    person: { kind: 'student' | 'staff'; id: number; name: string } | null;
    sessions: Session[];
    values: {
        date: string;
        session: string;
        check_in?: string | null;
        check_out?: string | null;
    };
    onClose: () => void;
}) {
    const { t } = useI18n();
    const words = useAttendanceWords();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        date: values.date,
        session: values.session,
        requested_status: '',
        check_in: values.check_in ?? '',
        check_out: values.check_out ?? '',
        reason: '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('attendance.askCorrection')}
            text={person?.name ?? t('attendance.correctionHint')}
            onClose={onClose}
            onSubmit={() =>
                !processing &&
                router.post(
                    url,
                    {
                        ...form,
                        ...(person && {
                            [person.kind === 'student'
                                ? 'student_id'
                                : 'user_id']: person.id,
                        }),
                    },
                    options(onClose),
                )
            }
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('attendance.date')} error={errors.date}>
                    <input
                        type="date"
                        required
                        className={inputClass}
                        value={form.date}
                        onChange={(event) => set({ date: event.target.value })}
                    />
                </Field>
                <Field label={t('attendance.session')} error={errors.session}>
                    <select
                        className={inputClass}
                        value={form.session}
                        onChange={(event) =>
                            set({ session: event.target.value })
                        }
                    >
                        {!sessions.some(
                            (session) => session.key === form.session,
                        ) && (
                            <option value={form.session}>{form.session}</option>
                        )}
                        {sessions.map((session) => (
                            <option key={session.key} value={session.key}>
                                {session.name}
                            </option>
                        ))}
                    </select>
                </Field>
            </div>
            <Field
                label={t('attendance.rightStatus')}
                error={errors.requested_status}
            >
                <select
                    required
                    className={inputClass}
                    value={form.requested_status}
                    onChange={(event) =>
                        set({ requested_status: event.target.value })
                    }
                >
                    <option value="">{t('attendance.choose')}</option>
                    {STATUSES.map((status) => (
                        <option key={status} value={status}>
                            {words.status(status)}
                        </option>
                    ))}
                </select>
            </Field>
            {['present', 'late', 'half_day'].includes(
                form.requested_status,
            ) && (
                <div className="grid grid-cols-2 gap-3">
                    <Field
                        label={t('attendance.checkIn')}
                        error={errors.check_in}
                    >
                        <input
                            type="time"
                            className={inputClass}
                            value={form.check_in}
                            onChange={(event) =>
                                set({ check_in: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('attendance.checkOut')}
                        error={errors.check_out}
                    >
                        <input
                            type="time"
                            className={inputClass}
                            value={form.check_out}
                            onChange={(event) =>
                                set({ check_out: event.target.value })
                            }
                        />
                    </Field>
                </div>
            )}
            <Field label={t('attendance.reason')} error={errors.reason}>
                <textarea
                    required
                    rows={3}
                    minLength={5}
                    maxLength={1000}
                    dir="auto"
                    className={`${inputClass} h-auto py-2`}
                    value={form.reason}
                    onChange={(event) => set({ reason: event.target.value })}
                />
            </Field>
            <FormButtons
                label={t('attendance.send')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
