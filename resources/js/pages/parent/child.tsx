import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, FileText, MessageCircle } from 'lucide-react';
import type { ReactNode } from 'react';
import {
    WifaqResultList,
    type WifaqResult,
} from '@/components/exams/wifaq-results';
import { HowToPay, type PayAccount } from '@/components/finance/how-to-pay';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { Badge } from '@/components/classwork/conversation';
import { DiaryList, type DiaryEntry } from '@/components/classwork/diary-list';
import { useAttendanceWords } from '@/components/attendance/shared';
import { LeavePanel, type Leave } from '@/components/classwork/leave-panel';
import { RemarkList, type Remark } from '@/components/classwork/remark-list';
import {
    WeekTimetable,
    type Period,
} from '@/components/classwork/week-timetable';
import { cardClass, formatDate, typeKey } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { ChildSummary } from '@/pages/parent/dashboard';

type Props = {
    child: ChildSummary;
    profile: {
        fatherName: string | null;
        motherName: string | null;
        dateOfBirth: string | null;
        gender: string | null;
        address: string | null;
        phone: string | null;
    };
    attendance: {
        date: string;
        session: string;
        status: string;
        check_in: string | null;
        check_out: string | null;
    }[];
    results: {
        exam: { title: string };
        subject: { name: string };
        marks_obtained: number | null;
        grade: string | null;
    }[];
    exams: {
        id: number;
        title: string;
        type: string;
        exam_date: string | null;
        hall: string | null;
    }[];
    bills: {
        id: number;
        number: string;
        title: string;
        amount: number;
        balance: number;
        late: boolean;
        dueDate: string | null;
        receipts: { number: string; amount: number; paidOn: string }[];
    }[];
    leave: Leave[];
    remarks: Remark[];
    diary: DiaryEntry[];
    timetable: Period[];
    hifz: {
        date: string;
        type: string;
        surah: string | null;
        sabaq_para: string | null;
        sabaq_revision: string | null;
        remarks: string | null;
    }[];
    notices: {
        id: number;
        title: string;
        body: string | null;
        published_at: string | null;
    }[];
    wifaqResults: WifaqResult[];
    howToPay: PayAccount | null;
    resultCards: {
        examId: number;
        title: string | null;
        percentage: number;
        grade: string | null;
        passed: boolean;
        position: number | null;
    }[];
};

const STATUS: Record<string, TranslationKey> = {
    present: 'offline.present',
    absent: 'offline.absent',
    late: 'offline.late',
    half_day: 'offline.halfDay',
    leave: 'offline.leave',
    excused: 'offline.excused',
};
const GENDER: Record<string, TranslationKey> = {
    male: 'admission.form.copy.male',
    female: 'admission.form.copy.female',
};
const HIFZ: Record<string, TranslationKey> = {
    sabaq: 'parent.sabaq',
    sabqi: 'parent.sabqi',
    manzil: 'parent.manzil',
};

export default function ParentChild(props: Props) {
    const { child, profile } = props;
    const { t, locale } = useI18n();
    const words = useAttendanceWords();
    /** A known value in the user's language, anything else as it is stored. */
    const say = (keys: Record<string, TranslationKey>, value: string | null) =>
        value ? (keys[value] ? t(keys[value]) : value) : '';
    const day = (value: string | null) =>
        formatDate(value ? value.slice(0, 10) : null, locale);
    const money = (value: number) => Number(value).toLocaleString('en-PK');
    const base = `/parent/children/${child.id}`;

    const facts: [string, string | null][] = [
        [t('admission.form.copy.fatherName'), profile.fatherName],
        [t('parent.motherName'), profile.motherName],
        [
            t('admission.form.copy.dob'),
            profile.dateOfBirth && day(profile.dateOfBirth),
        ],
        [t('admission.form.copy.gender'), say(GENDER, profile.gender)],
        [t('mobile.phone'), profile.phone],
        [t('mobile.address'), profile.address],
    ];

    return (
        <>
            <Head title={child.name} />
            <AdminPageContent>
                <AdminPageHeader
                    title={child.name}
                    description={
                        [
                            child.admissionNumber,
                            child.class,
                            child.section,
                            child.session,
                        ]
                            .filter(Boolean)
                            .join(' · ') || t('parent.noClass')
                    }
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href="/parent/dashboard">
                                    <ArrowLeft className="size-4 rtl:rotate-180" />
                                    {t('parent.allChildren')}
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={`${base}/messages`}>
                                    <MessageCircle className="size-4" />
                                    {t('messages.title')}
                                    {child.unreadMessages > 0 && (
                                        <Badge>
                                            {t('messages.new')}:{' '}
                                            {child.unreadMessages}
                                        </Badge>
                                    )}
                                </Link>
                            </Button>
                        </div>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <Figure
                        label={t('parent.attendance30')}
                        value={
                            child.attendance.percent === null
                                ? '—'
                                : `${child.attendance.percent}%`
                        }
                        detail={
                            child.attendance.sessions === 0
                                ? t('parent.noAttendance')
                                : t('parent.attended', {
                                      present: child.attendance.present,
                                      total: child.attendance.sessions,
                                  })
                        }
                    />
                    <Figure
                        label={t('parent.feesPaid')}
                        value={money(child.fees.paid)}
                        detail={t('parent.ofTotal', {
                            total: money(child.fees.total),
                        })}
                    />
                    <Figure
                        label={t('parent.feesLeft')}
                        value={money(child.fees.total - child.fees.paid)}
                        detail={t('parent.feesLeftHint')}
                    />
                </div>

                {props.howToPay && <HowToPay account={props.howToPay} />}

                <Section title={t('timetable.title')}>
                    <WeekTimetable periods={props.timetable} />
                </Section>

                <Section title={t('leave.title')}>
                    <LeavePanel
                        leave={props.leave}
                        url={`${base}/leave-requests`}
                    />
                </Section>

                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <Section title={t('diary.title')}>
                        <DiaryList entries={props.diary} />
                    </Section>
                    <Section title={t('remarks.title')}>
                        <RemarkList remarks={props.remarks} />
                    </Section>
                    <Section title={t('nav.attendance')}>
                        <div className="mb-3 flex flex-wrap gap-2">
                            {(['week', 'month'] as const).map((kind) => (
                                <Button
                                    key={kind}
                                    asChild
                                    size="sm"
                                    variant="outline"
                                >
                                    <a
                                        href={`${base}/attendance-report?kind=${kind}`}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <FileText aria-hidden="true" />
                                        {t(`parentReports.${kind}`)}
                                    </a>
                                </Button>
                            ))}
                        </div>
                        <Rows
                            rows={props.attendance.map((row) => [
                                day(row.date),
                                row.session,
                                [
                                    say(STATUS, row.status),
                                    words.times(row.check_in, row.check_out),
                                ]
                                    .filter(Boolean)
                                    .join(' · '),
                            ])}
                        />
                    </Section>
                    <Section title={t('parent.hifzWeek')}>
                        <Rows
                            rows={props.hifz.map((row) => [
                                say(HIFZ, row.type),
                                day(row.date),
                                [
                                    row.surah,
                                    row.sabaq_para,
                                    row.sabaq_revision,
                                    row.remarks,
                                ]
                                    .filter(Boolean)
                                    .join(' · '),
                            ])}
                        />
                    </Section>
                    <Section title={t('parent.nextExams')}>
                        <Rows
                            rows={props.exams.map((exam) => [
                                exam.title,
                                [t(typeKey(exam.type)), exam.hall]
                                    .filter(Boolean)
                                    .join(' · '),
                                day(exam.exam_date),
                            ])}
                        />
                    </Section>
                    <Section title={t('exams.resultCards')}>
                        {props.resultCards.length === 0 ? (
                            <Nothing />
                        ) : (
                            <ul className="divide-y divide-border">
                                {props.resultCards.map((card) => (
                                    <li
                                        key={card.examId}
                                        className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm first:pt-0"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                <bdi>{card.title}</bdi>
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                <bdi>{card.percentage}%</bdi>
                                                {' · '}
                                                <bdi>{card.grade}</bdi>
                                                {' · '}
                                                {card.passed
                                                    ? t('exams.pass')
                                                    : t('exams.fail')}
                                                {card.position
                                                    ? ` · ${t('exams.position')} ${card.position}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a
                                                href={`${base}/results/${card.examId}/print`}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                {t('exams.card')}
                                            </a>
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Section>
                    {props.wifaqResults.length > 0 && (
                        <Section title={t('wifaq.title')}>
                            <WifaqResultList results={props.wifaqResults} />
                        </Section>
                    )}
                    <Section title={t('nav.results')}>
                        <Rows
                            rows={props.results.map((row) => [
                                row.subject.name,
                                row.exam.title,
                                [row.marks_obtained, row.grade]
                                    .filter((value) => value !== null)
                                    .join(' · '),
                            ])}
                        />
                    </Section>
                    <Section title={t('nav.fees')}>
                        <Rows
                            rows={props.bills.map((bill) => [
                                bill.title,
                                [
                                    money(bill.amount),
                                    bill.dueDate
                                        ? t('homework.due', {
                                              date: day(bill.dueDate),
                                          })
                                        : '',
                                    bill.late ? t('finance.late') : '',
                                ]
                                    .filter(Boolean)
                                    .join(' · '),
                                t('parent.balance', {
                                    amount: money(bill.balance),
                                }),
                            ])}
                        />
                    </Section>
                    <Section title={t('parent.receipts')}>
                        <Rows
                            rows={props.bills.flatMap((bill) =>
                                bill.receipts.map((receipt): Row => [
                                    receipt.number,
                                    `${bill.title} · ${day(receipt.paidOn)}`,
                                    money(receipt.amount),
                                ]),
                            )}
                        />
                    </Section>
                    <Section title={t('nav.notices')}>
                        {props.notices.length === 0 ? (
                            <Nothing />
                        ) : (
                            <ul className="divide-y divide-border">
                                {props.notices.map((notice) => (
                                    <li
                                        key={notice.id}
                                        className="py-3 text-sm first:pt-0"
                                    >
                                        <p className="font-medium break-words">
                                            <bdi>{notice.title}</bdi>
                                        </p>
                                        {notice.body && (
                                            <p className="mt-1 break-words whitespace-pre-line">
                                                <bdi>{notice.body}</bdi>
                                            </p>
                                        )}
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {day(notice.published_at)}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Section>
                    <Section title={t('parent.profile')}>
                        <dl className="grid gap-3 text-sm sm:grid-cols-2">
                            {facts.map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-xs text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="mt-0.5 break-words">
                                        <bdi>{value || '—'}</bdi>
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </Section>
                </div>
            </AdminPageContent>
        </>
    );
}

function Figure({
    label,
    value,
    detail,
}: {
    label: string;
    value: string;
    detail: string;
}) {
    return (
        <section className={cardClass}>
            <h2 className="text-sm text-muted-foreground">{label}</h2>
            <p className="mt-2 text-2xl font-semibold">
                <bdi>{value}</bdi>
            </p>
            <p className="mt-1 text-xs text-muted-foreground">{detail}</p>
        </section>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className={cardClass}>
            <h2 className="mb-3 font-semibold">{title}</h2>
            {children}
        </section>
    );
}

function Nothing() {
    const { t } = useI18n();

    return (
        <p className="py-3 text-sm text-muted-foreground">
            {t('parent.nothing')}
        </p>
    );
}

/** What it is, a detail, and the value at the end of the line. */
type Row = [string, string, string];

function Rows({ rows }: { rows: Row[] }) {
    if (rows.length === 0) return <Nothing />;

    return (
        <ul className="max-h-96 divide-y divide-border overflow-y-auto">
            {rows.map(([label, detail, value], index) => (
                <li
                    key={index}
                    className="flex items-start justify-between gap-3 py-2.5 text-sm first:pt-0"
                >
                    <div className="min-w-0">
                        <p className="font-medium break-words">
                            <bdi>{label}</bdi>
                        </p>
                        {detail && (
                            <p className="text-xs break-words text-muted-foreground">
                                <bdi>{detail}</bdi>
                            </p>
                        )}
                    </div>
                    <p className="max-w-[60%] text-end break-words">
                        <bdi>{value}</bdi>
                    </p>
                </li>
            ))}
        </ul>
    );
}
