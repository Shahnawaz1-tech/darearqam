import { Head, router } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { useState } from 'react';
import { Filters } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
import { ViewTabs } from '@/components/academics/view-tabs';
import { Change } from '@/components/attendance/change';
import {
    AttendancePage,
    useAttendanceWords,
} from '@/components/attendance/shared';
import { LeaveStatus } from '@/components/classwork/leave-panel';
import {
    EmptyCard,
    Field,
    FormButtons,
    formatDateTime,
    Pager,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';

type Row = {
    id: number;
    kind: 'student' | 'staff';
    name: string | null;
    number: string | null;
    place: string;
    date: string;
    session: string;
    from: string | null;
    to: string;
    check_in: string | null;
    check_out: string | null;
    reason: string;
    status: 'pending' | 'approved' | 'rejected';
    requested_by: string | null;
    requested_at: string | null;
    decided_by: string | null;
    decided_at: string | null;
    note: string | null;
    can_decide: boolean;
    can_withdraw: boolean;
};

/** Teachers ask, the office answers. An approved correction changes the record. */
export default function AttendanceCorrections({
    corrections,
    waiting,
    filters,
    isOffice,
    base,
}: {
    corrections: Paginated<Row>;
    waiting: number;
    filters: { status: string; people: string; search: string };
    isOffice: boolean;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const errors = useErrors();
    const { processing, options } = useSave();
    const { ask, dialog } = useQuestion();
    const [answer, setAnswer] = useState<{
        row: Row;
        approve: boolean;
        note: string;
    } | null>(null);
    const url = `${base}/corrections`;
    useRefresh(60000, ['corrections', 'waiting']);

    return (
        <AttendancePage
            title={t('attendance.corrections')}
            hint={t(
                isOffice
                    ? 'attendance.correctionsHint'
                    : 'attendance.ownCorrectionsHint',
            )}
        >
            <Head title={t('attendance.corrections')} />
            <ViewTabs
                label={t('attendance.stateOf')}
                items={(
                    ['pending', 'approved', 'rejected', 'all'] as const
                ).map((status) => ({
                    key: status,
                    label:
                        status === 'pending'
                            ? `${t('leave.status.pending')} (${n(waiting)})`
                            : t(`leave.status.${status}`),
                    href: address(url, { ...filters, status }),
                    active: filters.status === status,
                }))}
            />
            <Filters
                url={url}
                values={filters}
                search={t('attendance.searchPeople')}
                keep={{ status: filters.status }}
                fields={
                    isOffice
                        ? [
                              {
                                  name: 'people',
                                  label: t('attendance.whose'),
                                  options: [
                                      {
                                          value: 'students',
                                          label: t('attendance.view.students'),
                                      },
                                      {
                                          value: 'staff',
                                          label: t('attendance.view.team'),
                                      },
                                  ],
                              },
                          ]
                        : []
                }
            />
            {corrections.data.length === 0 ? (
                <EmptyCard>
                    {t(
                        filters.status === 'pending' && !filters.search
                            ? 'attendance.noCorrections'
                            : 'classwork.noMatches',
                    )}
                </EmptyCard>
            ) : (
                <ul className="grid gap-3 lg:grid-cols-2">
                    {corrections.data.map((row) => (
                        <li
                            key={row.id}
                            className={`${cardClass} flex flex-col gap-2`}
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <h2 className="font-semibold break-words">
                                        <bdi>{row.name ?? '—'}</bdi>{' '}
                                        {row.kind === 'staff' && (
                                            <Pill tone="quiet">
                                                {t('attendance.staffMember')}
                                            </Pill>
                                        )}
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        <bdi>
                                            {[row.number, row.place]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
                                    </p>
                                </div>
                                <LeaveStatus status={row.status} />
                            </div>
                            <p className="text-sm font-medium">
                                {formatDate(row.date, locale)} ·{' '}
                                <bdi>{row.session}</bdi>
                            </p>
                            <p className="flex flex-wrap items-center gap-2 text-sm">
                                <Change from={row.from ?? ''} to={row.to} />
                                <span className="text-muted-foreground">
                                    {words.times(row.check_in, row.check_out)}
                                </span>
                            </p>
                            <p className="text-sm break-words whitespace-pre-line">
                                <bdi>{row.reason}</bdi>
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {t('leave.askedBy')}:{' '}
                                <bdi>{row.requested_by ?? '—'}</bdi>
                                {row.requested_at &&
                                    ` · ${formatDateTime(row.requested_at, locale)}`}
                            </p>
                            {row.status !== 'pending' && (
                                <p className="text-xs break-words text-muted-foreground">
                                    {t('leave.answeredBy')}:{' '}
                                    <bdi>{row.decided_by ?? '—'}</bdi>
                                    {row.decided_at &&
                                        ` · ${formatDateTime(row.decided_at, locale)}`}
                                    {row.note && (
                                        <>
                                            {' · '}
                                            <bdi>{row.note}</bdi>
                                        </>
                                    )}
                                </p>
                            )}
                            <div className="mt-auto flex flex-wrap gap-2 pt-1">
                                {row.can_decide && (
                                    <>
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                setAnswer({
                                                    row,
                                                    approve: true,
                                                    note: '',
                                                })
                                            }
                                        >
                                            <Check
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            {t('leave.approve')}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setAnswer({
                                                    row,
                                                    approve: false,
                                                    note: '',
                                                })
                                            }
                                        >
                                            <X
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            {t('leave.refuse')}
                                        </Button>
                                    </>
                                )}
                                {row.can_withdraw && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            ask({
                                                title: t('leave.withdraw'),
                                                text: t(
                                                    'attendance.withdrawText',
                                                    { name: row.name ?? '' },
                                                ),
                                                action: t('leave.withdraw'),
                                                url: `${url}/${row.id}`,
                                                method: 'delete',
                                            })
                                        }
                                    >
                                        {t('leave.withdraw')}
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <Pager links={corrections.links} />
            {answer && (
                <FormDialog
                    title={t(answer.approve ? 'leave.approve' : 'leave.refuse')}
                    text={`${isolate(answer.row.name ?? '')} · ${formatDate(answer.row.date, locale)} · ${answer.row.session}`}
                    onClose={() => setAnswer(null)}
                    onSubmit={() =>
                        !processing &&
                        router.patch(
                            `/admin/attendance/corrections/${answer.row.id}`,
                            { approve: answer.approve, note: answer.note },
                            options(() => setAnswer(null)),
                        )
                    }
                >
                    <p className="text-sm">
                        {t(
                            answer.approve
                                ? 'attendance.approveText'
                                : 'attendance.refuseText',
                        )}
                    </p>
                    <Field
                        label={t('leave.note')}
                        error={errors.note ?? errors.message}
                    >
                        <textarea
                            rows={3}
                            maxLength={1000}
                            dir="auto"
                            className={`${inputClass} h-auto py-2`}
                            value={answer.note}
                            onChange={(event) =>
                                setAnswer({
                                    ...answer,
                                    note: event.target.value,
                                })
                            }
                        />
                    </Field>
                    <FormButtons
                        label={t(
                            answer.approve ? 'leave.approve' : 'leave.refuse',
                        )}
                        destructive={!answer.approve}
                        processing={processing}
                        onCancel={() => setAnswer(null)}
                    />
                </FormDialog>
            )}
            {dialog}
        </AttendancePage>
    );
}
