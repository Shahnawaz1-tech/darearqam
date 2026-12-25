import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    FileText,
    Printer,
    Send,
} from 'lucide-react';
import { useState } from 'react';
import { Filters } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
import { ViewTabs } from '@/components/academics/view-tabs';
import { CountBar, Tiles } from '@/components/attendance/figures';
import {
    AttendancePage,
    Face,
    named,
    useAttendanceWords,
} from '@/components/attendance/shared';
import type { Choices, Status } from '@/components/attendance/types';
import { why } from '@/components/attendance/why';
import {
    EmptyCard,
    Pager,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, formatDate } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { monthName, Pill, Table } from '@/components/finance/shared';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { WhatsAppButton } from '@/components/whatsapp-button';
import { useI18n } from '@/lib/i18n';

type Kind = 'week' | 'month';
type Row = {
    id: number;
    name: string;
    father_name: string | null;
    number: string | null;
    class: string | null;
    section: string | null;
    photo: string | null;
    counts: Partial<Record<Status, number>>;
    marked: number;
    percentage: number | null;
    whatsapp: string | null;
    link: string | null;
    status: 'pending' | 'sent' | 'partial' | 'failed' | 'skipped' | null;
    why: string | null;
};
type Channel = 'app' | 'email' | 'whatsapp' | 'sms';

/** The weekly or monthly report of each student: to read, print and send to the parents. */
export default function ParentReports({
    period,
    students,
    summary,
    filters,
    choices,
    canSend,
    canChoose,
    channels,
    automatic,
    base,
}: {
    period: {
        kind: Kind;
        from: string;
        to: string;
        /** The last day that counts, today in a period that still runs. */
        until: string;
        before: string;
        after: string | null;
    };
    students: Paginated<Row>;
    summary: {
        students: number;
        withMarks: number;
        percentage: number | null;
        sent: number;
    };
    filters: {
        kind: string;
        from: string;
        class: string;
        section: string;
        search: string;
    };
    choices: Choices;
    canSend: boolean;
    canChoose: boolean;
    channels: { key: Channel; ready: boolean }[];
    automatic: Record<Kind, boolean>;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();
    const madrasa = usePage().props.tenancy?.current?.name ?? '';
    const errors = useErrors();
    const { processing, options } = useSave();
    const { ask, dialog } = useQuestion();
    const [sending, setSending] = useState<number | null>(null);
    const url = `${base}/parent-reports`;
    const running = period.until < period.to;
    const when =
        period.kind === 'month'
            ? monthName(period.from.slice(0, 7), locale)
            : `${formatDate(period.from, locale)} – ${formatDate(period.to, locale)}`;
    const waiting = summary.withMarks - summary.sent;
    const works = channels.some((channel) => channel.ready);

    function send(student: Row) {
        if (processing) return;
        setSending(student.id);
        router.post(
            address(`${url}/send`, filters),
            { student: student.id },
            options(() => setSending(null)),
        );
    }

    return (
        <AttendancePage
            title={t('parentReports.title')}
            hint={t(canSend ? 'parentReports.hint' : 'parentReports.readHint')}
            actions={
                summary.withMarks > 0 && (
                    <>
                        <Button asChild variant="outline">
                            <a
                                href={address(`${url}/print`, filters)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer aria-hidden="true" />
                                {t('parentReports.printAll')}
                            </a>
                        </Button>
                        {canSend && (
                            <Button
                                type="button"
                                disabled={!works || waiting <= 0}
                                onClick={() =>
                                    ask({
                                        title: t('parentReports.sendAll'),
                                        text: t(
                                            running
                                                ? 'parentReports.sendAllEarly'
                                                : 'parentReports.sendAllText',
                                            { period: when, count: n(waiting) },
                                        ),
                                        action: t('parentReports.send'),
                                        url: address(`${url}/send`, filters),
                                    })
                                }
                            >
                                <Send
                                    className="rtl:-scale-x-100"
                                    aria-hidden="true"
                                />
                                {t('parentReports.sendAll')}
                            </Button>
                        )}
                    </>
                )
            }
        >
            <Head title={t('parentReports.title')} />
            <section
                aria-label={t('parentReports.period')}
                className={`${cardClass} flex flex-wrap items-center justify-between gap-3 !p-3`}
            >
                <ViewTabs
                    label={t('parentReports.period')}
                    items={(['week', 'month'] as const).map((kind) => ({
                        key: kind,
                        label: t(`parentReports.${kind}`),
                        href: address(url, {
                            ...filters,
                            kind,
                            from: period.until,
                        }),
                        active: period.kind === kind,
                    }))}
                />
                <div className="flex items-center gap-2 max-sm:w-full max-sm:justify-between">
                    <Button asChild size="icon" variant="outline">
                        <Link
                            href={address(url, {
                                ...filters,
                                from: period.before,
                            })}
                            preserveScroll
                            aria-label={t('parentReports.before')}
                        >
                            <ChevronLeft
                                className="rtl:rotate-180"
                                aria-hidden="true"
                            />
                        </Link>
                    </Button>
                    <p className="text-center font-semibold" aria-live="polite">
                        {when}
                        {running && (
                            <span className="block text-xs font-normal text-muted-foreground">
                                {t('parentReports.running')}
                            </span>
                        )}
                    </p>
                    {period.after ? (
                        <Button asChild size="icon" variant="outline">
                            <Link
                                href={address(url, {
                                    ...filters,
                                    from: period.after,
                                })}
                                preserveScroll
                                aria-label={t('parentReports.after')}
                            >
                                <ChevronRight
                                    className="rtl:rotate-180"
                                    aria-hidden="true"
                                />
                            </Link>
                        </Button>
                    ) : (
                        <Button
                            size="icon"
                            variant="outline"
                            disabled
                            aria-label={t('parentReports.after')}
                        >
                            <ChevronRight
                                className="rtl:rotate-180"
                                aria-hidden="true"
                            />
                        </Button>
                    )}
                </div>
            </section>

            {canSend && (
                <section
                    aria-label={t('parentReports.how')}
                    className={`${cardClass} flex flex-wrap items-center justify-between gap-3 !p-3 text-sm`}
                >
                    <div className="grid gap-1.5">
                        <p className="flex flex-wrap items-center gap-1.5">
                            <span className="font-medium">
                                {t('parentReports.how')}
                            </span>
                            {channels.map((channel) => (
                                <Pill
                                    key={channel.key}
                                    tone={channel.ready ? 'good' : 'wait'}
                                >
                                    {t(
                                        `attendanceAlerts.channel.${channel.key}`,
                                    )}
                                    {!channel.ready &&
                                        ` – ${t('parentReports.notReady')}`}
                                </Pill>
                            ))}
                            {channels.length === 0 && (
                                <Pill tone="bad">
                                    {t('parentReports.noChannel')}
                                </Pill>
                            )}
                        </p>
                        <p className="flex flex-wrap items-center gap-1.5">
                            <span className="font-medium">
                                {t('parentReports.byItself')}
                            </span>
                            {(['week', 'month'] as const).map((kind) => (
                                <Pill
                                    key={kind}
                                    tone={automatic[kind] ? 'good' : 'quiet'}
                                >
                                    {t(`parentReports.every.${kind}`)}:{' '}
                                    {t(
                                        automatic[kind]
                                            ? 'parentReports.on'
                                            : 'parentReports.off',
                                    )}
                                </Pill>
                            ))}
                        </p>
                    </div>
                    {canChoose && (
                        <Button asChild size="sm" variant="outline">
                            <Link href="/admin/settings/attendance-alerts">
                                {t('parentReports.change')}
                            </Link>
                        </Button>
                    )}
                </section>
            )}
            {Object.values(errors).length > 0 && (
                <p
                    role="alert"
                    className="rounded-xl border border-danger-border bg-danger-soft p-3 text-sm text-danger-ink"
                >
                    {Object.values(errors).join(' ')}
                </p>
            )}

            <Tiles
                tiles={[
                    [t('attendance.view.students'), n(summary.students)],
                    [t('parentReports.withMarks'), n(summary.withMarks)],
                    [
                        t('parentReports.average'),
                        words.percent(summary.percentage),
                    ],
                    ...(canSend
                        ? ([[t('parentReports.sent'), n(summary.sent)]] as [
                              string,
                              string,
                          ][])
                        : []),
                ]}
            />

            <Filters
                url={url}
                values={filters}
                keep={{ kind: filters.kind, from: filters.from }}
                search={t('attendance.findStudent')}
                fields={[
                    {
                        name: 'class',
                        label: t('classwork.class'),
                        options: named(
                            choices.classes.filter(
                                (item) =>
                                    item.is_active ||
                                    String(item.id) === filters.class,
                            ),
                        ),
                        clears: ['section'],
                    },
                    {
                        name: 'section',
                        label: t('classwork.section'),
                        options: named(
                            choices.classes.find(
                                (item) => String(item.id) === filters.class,
                            )?.sections ?? [],
                        ),
                    },
                ]}
            />

            {students.data.length === 0 ? (
                <EmptyCard>{t('parentReports.empty')}</EmptyCard>
            ) : (
                <>
                    <Table
                        label={t('parentReports.title')}
                        rows={students.data}
                        columns={[
                            {
                                label: t('attendance.student'),
                                main: true,
                                cell: (row) => (
                                    <span className="flex items-center gap-3">
                                        <Face
                                            name={row.name}
                                            photo={row.photo}
                                        />
                                        <span className="min-w-0">
                                            <span className="block font-semibold break-words">
                                                <bdi>{row.name}</bdi>
                                            </span>
                                            <span className="block text-xs font-normal text-muted-foreground">
                                                <bdi>
                                                    {[
                                                        row.father_name,
                                                        row.class,
                                                        row.section,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </bdi>
                                            </span>
                                        </span>
                                    </span>
                                ),
                            },
                            {
                                label: t('nav.attendance'),
                                cell: (row) =>
                                    row.marked === 0 ? (
                                        <span className="text-muted-foreground">
                                            {t('parentReports.noMarks')}
                                        </span>
                                    ) : (
                                        <span className="block min-w-24">
                                            <span className="mb-1 block font-bold tabular-nums">
                                                {words.percent(row.percentage)}
                                            </span>
                                            <CountBar
                                                people={row.marked}
                                                counts={row.counts}
                                            />
                                        </span>
                                    ),
                            },
                            ...(
                                ['present', 'late', 'absent', 'leave'] as const
                            ).map((status) => ({
                                label: words.status(status),
                                amount: true,
                                cell: (row: Row) => (
                                    <span className="tabular-nums">
                                        {n(row.counts[status] ?? 0)}
                                    </span>
                                ),
                            })),
                            ...(canSend
                                ? [
                                      {
                                          label: t('parentReports.sent'),
                                          cell: (row: Row) =>
                                              row.status === null ? (
                                                  <span className="text-muted-foreground">
                                                      {t(
                                                          'parentReports.notSent',
                                                      )}
                                                  </span>
                                              ) : (
                                                  <>
                                                      <Pill
                                                          tone={
                                                              (
                                                                  {
                                                                      pending:
                                                                          'info',
                                                                      sent: 'good',
                                                                      partial:
                                                                          'wait',
                                                                      failed: 'bad',
                                                                      skipped:
                                                                          'quiet',
                                                                  } as const
                                                              )[row.status]
                                                          }
                                                      >
                                                          {t(
                                                              `attendanceAlerts.status.${row.status}`,
                                                          )}
                                                      </Pill>
                                                      {row.why && (
                                                          <bdi className="mt-1 block max-w-48 text-xs text-muted-foreground">
                                                              {why(t, row.why)}
                                                          </bdi>
                                                      )}
                                                  </>
                                              ),
                                      },
                                  ]
                                : []),
                        ]}
                        actions={(row) =>
                            row.marked > 0 && (
                                <>
                                    <Button asChild size="sm" variant="outline">
                                        <a
                                            href={address(`${url}/print`, {
                                                ...filters,
                                                student: String(row.id),
                                            })}
                                            target="_blank"
                                            rel="noreferrer"
                                            aria-label={t(
                                                'parentReports.openOf',
                                                { name: row.name },
                                            )}
                                        >
                                            <FileText aria-hidden="true" />
                                            {t('parentReports.open')}
                                        </a>
                                    </Button>
                                    {row.whatsapp && row.link && (
                                        <WhatsAppButton
                                            number={row.whatsapp}
                                            name={row.name}
                                            message={t('whatsapp.report', {
                                                madrasa,
                                                student: row.name,
                                                period: when,
                                                percent: words.percent(
                                                    row.percentage,
                                                ),
                                                absent: n(
                                                    row.counts.absent ?? 0,
                                                ),
                                                late: n(row.counts.late ?? 0),
                                                leave: n(
                                                    (row.counts.leave ?? 0) +
                                                        (row.counts.excused ??
                                                            0),
                                                ),
                                                link: row.link,
                                            })}
                                        />
                                    )}
                                    {canSend && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant={
                                                row.status === null
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            disabled={!works || processing}
                                            onClick={() => send(row)}
                                            aria-label={t(
                                                'parentReports.sendTo',
                                                { name: row.name },
                                            )}
                                        >
                                            {processing && sending === row.id
                                                ? t('classwork.saving')
                                                : t(
                                                      row.status === null
                                                          ? 'parentReports.send'
                                                          : 'parentReports.again',
                                                  )}
                                        </Button>
                                    )}
                                </>
                            )
                        }
                    />
                    <Pager links={students.links} />
                </>
            )}
            {dialog}
        </AttendancePage>
    );
}
