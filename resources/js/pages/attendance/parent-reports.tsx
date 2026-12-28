import { Head, Link, router } from '@inertiajs/react';
import { Download, FileText, Printer, Send } from 'lucide-react';
import { useState } from 'react';
import { Filters } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
import { CountBar, Tiles } from '@/components/attendance/figures';
import {
    PeriodPicker,
    usePeriodName,
    type Period,
} from '@/components/attendance/period-picker';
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
import { cardClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { Pill, Table } from '@/components/finance/shared';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { WhatsAppButton } from '@/components/whatsapp-button';
import { useI18n } from '@/lib/i18n';

type Step = { kind: string; from: string; to: string };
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
    /** The words to send along, with the figures. */
    share: string | null;
    link: string | null;
    status: 'pending' | 'sent' | 'partial' | 'failed' | 'skipped' | null;
    why: string | null;
};
type Channel = 'app' | 'email' | 'whatsapp' | 'sms';

/** The weekly or monthly report of each student: to read, print and send to the parents. */
export default function ParentReports({
    period,
    steps,
    today,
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
    period: Period;
    steps: { before: Step; after: Step | null };
    today: string;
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
        to: string;
        class: string;
        section: string;
        search: string;
    };
    choices: Choices;
    canSend: boolean;
    canChoose: boolean;
    channels: { key: Channel; ready: boolean }[];
    automatic: Record<'week' | 'month', boolean>;
    base: string;
}) {
    const { t, n } = useI18n();
    const words = useAttendanceWords();
    const nameOf = usePeriodName();
    const errors = useErrors();
    const { processing, options } = useSave();
    const { ask, dialog } = useQuestion();
    const [sending, setSending] = useState<number | null>(null);
    const url = `${base}/parent-reports`;
    const running = period.until < period.to;
    const when = nameOf(period);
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
            <PeriodPicker
                period={period}
                before={steps.before}
                after={steps.after}
                today={today}
                url={url}
                keep={{
                    class: filters.class,
                    section: filters.section,
                    search: filters.search,
                }}
            />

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
                keep={{
                    kind: filters.kind,
                    from: filters.from,
                    ...(filters.to ? { to: filters.to } : {}),
                }}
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
                                    <Button asChild size="sm" variant="outline">
                                        <a
                                            href={address(`${url}/print`, {
                                                ...filters,
                                                student: String(row.id),
                                                format: 'pdf',
                                            })}
                                            aria-label={t('attendance.pdfOf', {
                                                name: row.name,
                                            })}
                                        >
                                            <Download aria-hidden="true" />
                                            {t('attendance.pdf')}
                                        </a>
                                    </Button>
                                    {row.whatsapp && row.link && (
                                        <WhatsAppButton
                                            number={row.whatsapp}
                                            name={row.name}
                                            message={[row.share, row.link]
                                                .filter(Boolean)
                                                .join('\n\n')}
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
