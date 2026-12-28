import { Head, Link, router } from '@inertiajs/react';
import { Check, PenLine, X } from 'lucide-react';
import { useState } from 'react';
import { Filters } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
import { ViewTabs } from '@/components/academics/view-tabs';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    EmptyCard,
    Field,
    FormButtons,
    formatDateTime,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { RecheckChange } from '@/components/exams/mark-history';
import { CorrectMark } from '@/components/exams/recheck-dialogs';
import {
    cardClass,
    inputClass,
    RecheckPill,
    type RecheckRow,
} from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';

type Row = RecheckRow & {
    student: string | null;
    number: string | null;
    place: string;
    exam: { id: number; title: string | null; published: boolean };
    subject: string | null;
    total: number | null;
    canDecide: boolean;
    canCorrect: boolean;
    canWithdraw: boolean;
};
const VIEWS = ['pending', 'approved', 'corrected', 'rejected', 'all'] as const;
type View = (typeof VIEWS)[number];

/** Teachers ask to correct a locked mark, the office answers, and the teacher corrects it once. */
export default function ExamRechecks({
    rechecks,
    counts,
    filters,
    exams,
    isOffice,
    base,
}: {
    rechecks: Paginated<Row>;
    counts: Record<View, number>;
    filters: { status: string; exam_id: string; search: string };
    exams: Option[];
    isOffice: boolean;
    base: string;
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const { ask, dialog } = useQuestion();
    const [answer, setAnswer] = useState<{
        row: Row;
        approve: boolean;
        note: string;
    } | null>(null);
    const [correcting, setCorrecting] = useState<Row | null>(null);
    const url = `${base}/rechecks`;
    const nameOf = (row: Row) =>
        `${isolate(row.student ?? '—')} · ${isolate(row.subject ?? '—')} · ${isolate(row.exam.title ?? '—')}`;
    useRefresh(60000, ['rechecks', 'counts']);

    return (
        <AdminPageContent className="exam-page space-y-4">
            <Head title={t('exams.rechecks')} />
            <AdminPageHeader
                title={t('exams.rechecks')}
                description={t(
                    isOffice
                        ? 'exams.recheck.officeHint'
                        : 'exams.recheck.teacherHint',
                )}
                actions={
                    <Button asChild variant="outline">
                        <Link href={`${base}/exams`}>{t('exams.back')}</Link>
                    </Button>
                }
            />
            <ViewTabs
                label={t('exams.stage')}
                items={VIEWS.map((view) => ({
                    key: view,
                    label: `${view === 'all' ? t('exams.all') : t(`exams.recheck.${view}`)} (${n(counts[view])})`,
                    href: address(url, { ...filters, status: view }),
                    active: filters.status === view,
                }))}
            />
            <Filters
                url={url}
                values={filters}
                search={t('exams.findStudent')}
                keep={{ status: filters.status }}
                fields={[
                    {
                        name: 'exam_id',
                        label: t('exams.field.title'),
                        options: exams.map((exam) => ({
                            value: exam.id,
                            label: exam.name,
                        })),
                    },
                ]}
            />
            {rechecks.data.length === 0 ? (
                <EmptyCard>
                    {t(
                        filters.search || filters.exam_id
                            ? 'classwork.noMatches'
                            : counts.all === 0 && !isOffice
                              ? 'exams.recheck.howToAsk'
                              : 'exams.recheck.none',
                    )}
                </EmptyCard>
            ) : (
                <ul className="grid gap-3 lg:grid-cols-2">
                    {rechecks.data.map((row) => (
                        <li
                            key={row.id}
                            className={`${cardClass} flex flex-col gap-2`}
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <h2 className="font-semibold break-words">
                                        <bdi>{row.student ?? '—'}</bdi>
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        <bdi>
                                            {[row.number, row.place]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
                                    </p>
                                </div>
                                <RecheckPill status={row.status} />
                            </div>
                            <p className="flex flex-wrap items-center gap-x-2 text-sm">
                                <bdi className="font-medium">{row.subject}</bdi>
                                ·
                                <Link
                                    href={`${base}/exams/${row.exam.id}?tab=marks`}
                                    className="text-brand-ink hover:underline"
                                >
                                    <bdi>{row.exam.title}</bdi>
                                </Link>
                                {row.exam.published && (
                                    <span className="text-xs text-muted-foreground">
                                        ({t('exams.stage.published')})
                                    </span>
                                )}
                            </p>
                            <p className="text-sm">
                                {t('exams.tab.marks')}:{' '}
                                <RecheckChange row={row} />{' '}
                                {row.total !== null && (
                                    <span className="text-muted-foreground">
                                        {t('exams.outOf', {
                                            total: n(row.total),
                                        })}
                                    </span>
                                )}
                            </p>
                            <p className="rounded-xl bg-subtle px-3 py-2 text-sm break-words whitespace-pre-line">
                                <bdi>{row.reason}</bdi>
                            </p>
                            <dl className="grid gap-0.5 text-xs text-muted-foreground">
                                <When
                                    label={t('leave.askedBy')}
                                    by={row.requestedBy}
                                    at={row.requestedAt}
                                />
                                {row.decidedAt && (
                                    <When
                                        label={t('leave.answeredBy')}
                                        by={row.decidedBy}
                                        at={row.decidedAt}
                                        note={row.note}
                                    />
                                )}
                                {row.correctedAt && (
                                    <When
                                        label={t('exams.recheck.correctedBy')}
                                        by={row.correctedBy}
                                        at={row.correctedAt}
                                    />
                                )}
                            </dl>
                            <div className="mt-auto flex flex-wrap gap-2 pt-1">
                                {row.canDecide && row.status === 'pending' && (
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
                                        <Check aria-hidden="true" />
                                        {t('leave.approve')}
                                    </Button>
                                )}
                                {row.canDecide && (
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
                                        <X aria-hidden="true" />
                                        {t(
                                            row.status === 'approved'
                                                ? 'exams.recheck.takeBack'
                                                : 'leave.refuse',
                                        )}
                                    </Button>
                                )}
                                {row.canCorrect && (
                                    <Button
                                        size="sm"
                                        onClick={() => setCorrecting(row)}
                                    >
                                        <PenLine aria-hidden="true" />
                                        {t('exams.recheck.correct')}
                                    </Button>
                                )}
                                {row.canWithdraw && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            ask({
                                                title: t('leave.withdraw'),
                                                text: t(
                                                    'exams.recheck.withdrawText',
                                                    { name: nameOf(row) },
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
            <Pager links={rechecks.links} />

            {answer && (
                <FormDialog
                    title={t(
                        answer.approve
                            ? 'exams.recheck.approveTitle'
                            : 'exams.recheck.refuseTitle',
                    )}
                    text={nameOf(answer.row)}
                    onClose={() => setAnswer(null)}
                    onSubmit={() =>
                        !processing &&
                        router.patch(
                            `${url}/${answer.row.id}`,
                            { approve: answer.approve, note: answer.note },
                            options(() => setAnswer(null)),
                        )
                    }
                >
                    <p className="text-sm">
                        {t(
                            answer.approve
                                ? 'exams.recheck.approveText'
                                : 'exams.recheck.refuseText',
                        )}
                    </p>
                    <Field
                        label={t('leave.note')}
                        error={errors.note ?? errors.message ?? errors.exam}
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
            {correcting && (
                <CorrectMark
                    url={`${url}/${correcting.id}/correct`}
                    name={nameOf(correcting)}
                    original={correcting.original}
                    total={correcting.total}
                    onClose={() => setCorrecting(null)}
                />
            )}
            {dialog}
        </AdminPageContent>
    );
}

function When({
    label,
    by,
    at,
    note,
}: {
    label: string;
    by: string | null;
    at: string | null;
    note?: string | null;
}) {
    const { locale } = useI18n();

    return (
        <div className="flex flex-wrap gap-x-1">
            <dt>{label}:</dt>
            <dd className="break-words">
                <bdi>{by ?? '—'}</bdi>
                {at && ` · ${formatDateTime(at, locale)}`}
                {note && (
                    <>
                        {' · '}
                        <bdi>{note}</bdi>
                    </>
                )}
            </dd>
        </div>
    );
}
