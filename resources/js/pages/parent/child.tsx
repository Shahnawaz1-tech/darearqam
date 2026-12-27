import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, FileText, MessageCircle } from 'lucide-react';
import type { MouseEvent, ReactNode } from 'react';
import { ViewTabs } from '@/components/academics/view-tabs';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    AttendanceDays,
    type AttendanceDay,
} from '@/components/attendance/day-list';
import { Badge } from '@/components/classwork/conversation';
import { DiaryList, type DiaryEntry } from '@/components/classwork/diary-list';
import {
    HifzLessons,
    type HifzLesson,
} from '@/components/classwork/hifz-lessons';
import { LeavePanel, type Leave } from '@/components/classwork/leave-panel';
import { NoticeList } from '@/components/classwork/notice-list';
import { RemarkList, type Remark } from '@/components/classwork/remark-list';
import {
    WeekTimetable,
    type Period,
} from '@/components/classwork/week-timetable';
import { formatDate, typeKey } from '@/components/exams/shared';
import {
    WifaqResultList,
    type WifaqResult,
} from '@/components/exams/wifaq-results';
import { FamilyFees, type FamilyBill } from '@/components/finance/family-fees';
import type { PayAccount } from '@/components/finance/how-to-pay';
import { Money, Panel, Pill, Stat, Stats } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { ChildSummary } from '@/pages/parent/dashboard';

const VIEWS = [
    'overview',
    'attendance',
    'studies',
    'results',
    'fees',
    'notices',
] as const;

type View = (typeof VIEWS)[number];

const address = (base: string, view: View) =>
    view === 'overview' ? base : `${base}?view=${view}`;

/** Every view is on the page already: only the address and the tab change. */
function openView(event: MouseEvent, base: string, view: View) {
    // A new tab or window opens the usual way.
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey)
        return;
    event.preventDefault();
    router.push({
        url: address(base, view),
        props: (current) => ({ ...current, view, errors: {} }),
        preserveState: true,
        preserveScroll: true,
    });
}

type Work = {
    id: number;
    title: string;
    details: string | null;
    subject: string | null;
    due: string | null;
    status: 'pending' | 'submitted' | 'late' | 'graded';
    overdue: boolean;
    marks: number | null;
    total: number | null;
    feedback: string | null;
    file: string | null;
};

type Props = {
    view: View;
    child: ChildSummary;
    profile: {
        fatherName: string | null;
        motherName: string | null;
        dateOfBirth: string | null;
        gender: string | null;
        address: string | null;
        phone: string | null;
    };
    attendance: AttendanceDay[];
    homework: Work[];
    results: {
        id: number | null;
        exam: { id: number; title: string };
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
    bills: FamilyBill[];
    leave: Leave[];
    remarks: Remark[];
    diary: DiaryEntry[];
    timetable: Period[];
    hifz: HifzLesson[];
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

const GENDER: Record<string, TranslationKey> = {
    male: 'admission.form.copy.male',
    female: 'admission.form.copy.female',
};

export default function ParentChild(props: Props) {
    const { child, view } = props;
    const { t, n } = useI18n();
    const base = `/parent/children/${child.id}`;
    const Shown = {
        overview: Overview,
        attendance: AttendanceView,
        studies: Studies,
        results: Results,
        fees: Fees,
        notices: Notices,
    }[view];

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
                                    <ArrowLeft
                                        className="rtl:rotate-180"
                                        aria-hidden="true"
                                    />
                                    {t('parent.allChildren')}
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={`${base}/messages`}>
                                    <MessageCircle aria-hidden="true" />
                                    {t('messages.title')}
                                    {child.unreadMessages > 0 && (
                                        <Badge>
                                            {t('messages.new')}:{' '}
                                            {n(child.unreadMessages)}
                                        </Badge>
                                    )}
                                </Link>
                            </Button>
                        </div>
                    }
                />
                <ViewTabs
                    label={child.name}
                    items={VIEWS.map((key) => ({
                        key,
                        label: t(`parent.tab.${key}`),
                        href: address(base, key),
                        active: key === view,
                    }))}
                    onOpen={(event, key) => openView(event, base, key as View)}
                />
                <Shown {...props} base={base} />
            </AdminPageContent>
        </>
    );
}

type ViewProps = Props & { base: string };

/** What a parent wants to know first, each with the way to the rest of it. */
function Overview(props: ViewProps) {
    const { child, profile, base } = props;
    const { t, n, locale } = useI18n();
    const { percent, present, sessions } = child.attendance;
    const owed = child.fees.total - child.fees.paid;
    const waiting = props.homework.filter((work) => work.status === 'pending');
    const facts: [string, string | null][] = [
        [t('admission.form.copy.fatherName'), profile.fatherName],
        [t('parent.motherName'), profile.motherName],
        [
            t('admission.form.copy.dob'),
            profile.dateOfBirth && formatDate(profile.dateOfBirth, locale),
        ],
        [
            t('admission.form.copy.gender'),
            profile.gender &&
                (GENDER[profile.gender]
                    ? t(GENDER[profile.gender])
                    : profile.gender),
        ],
        [t('mobile.phone'), profile.phone],
        [t('mobile.address'), profile.address],
    ];

    return (
        <>
            <Stats>
                <Stat
                    label={t('parent.attendance30')}
                    value={percent === null ? '—' : <bdi>{n(percent)}%</bdi>}
                    hint={
                        sessions === 0
                            ? t('parent.noAttendance')
                            : t('parent.attended', {
                                  present: n(present),
                                  total: n(sessions),
                              })
                    }
                />
                <Stat
                    label={t('parent.feesLeft')}
                    value={<Money value={owed} />}
                    tone={
                        props.bills.some((bill) => bill.late) ? 'bad' : 'plain'
                    }
                    hint={
                        props.bills.some((bill) => bill.late)
                            ? t('finance.late')
                            : undefined
                    }
                />
                <Stat
                    label={t('parent.homeworkLeft')}
                    value={n(waiting.length)}
                    hint={
                        waiting.some((work) => work.overdue)
                            ? t('parent.homeworkLate', {
                                  count: n(
                                      waiting.filter((work) => work.overdue)
                                          .length,
                                  ),
                              })
                            : undefined
                    }
                />
                <Stat
                    label={t('parent.nextExams')}
                    value={
                        props.exams[0]
                            ? formatDate(props.exams[0].exam_date, locale)
                            : '—'
                    }
                    hint={props.exams[0] && <bdi>{props.exams[0].title}</bdi>}
                />
            </Stats>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Panel
                    title={t('homework.title')}
                    actions={<More base={base} view="studies" />}
                >
                    <HomeworkRows
                        works={waiting.slice(0, 4)}
                        empty={t('parent.homeworkDone')}
                    />
                </Panel>
                <Panel
                    title={t('nav.notices')}
                    actions={<More base={base} view="notices" />}
                >
                    <NoticeList short notices={notices(props).slice(0, 3)} />
                </Panel>
                <Panel
                    title={t('remarks.title')}
                    actions={<More base={base} view="studies" />}
                >
                    <RemarkList remarks={props.remarks.slice(0, 3)} />
                </Panel>
                <Panel title={t('parent.profile')}>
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
                </Panel>
            </div>
        </>
    );
}

function AttendanceView({ attendance, leave, base }: ViewProps) {
    const { t } = useI18n();

    return (
        <>
            <Panel
                title={t('nav.attendance')}
                actions={(['week', 'month'] as const).map((kind) => (
                    <Button key={kind} asChild size="sm" variant="outline">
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
            >
                <AttendanceDays days={attendance} />
            </Panel>
            <Panel title={t('leave.title')}>
                <LeavePanel leave={leave} url={`${base}/leave-requests`} />
            </Panel>
        </>
    );
}

function Studies(props: ViewProps) {
    const { t } = useI18n();

    return (
        <>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Panel title={t('homework.title')}>
                    <HomeworkRows
                        works={props.homework}
                        empty={t('studentProfile.noHomework')}
                    />
                </Panel>
                <Panel title={t('diary.title')}>
                    <DiaryList entries={props.diary} />
                </Panel>
                <Panel title={t('parent.hifzWeek')}>
                    <HifzLessons lessons={props.hifz} />
                </Panel>
                <Panel title={t('remarks.title')}>
                    <RemarkList remarks={props.remarks} />
                </Panel>
            </div>
            <Panel title={t('timetable.title')}>
                <WeekTimetable periods={props.timetable} />
            </Panel>
        </>
    );
}

function Results(props: ViewProps) {
    const { t, n, locale } = useI18n();
    const marksOf = (examId: number) =>
        props.results.filter((row) => row.exam.id === examId);
    // An exam can be announced before its cards are made.
    const others = [
        ...new Map(
            props.results
                .filter(
                    (row) =>
                        !props.resultCards.some(
                            (card) => card.examId === row.exam.id,
                        ),
                )
                .map((row) => [row.exam.id, row.exam.title]),
        ),
    ];

    return (
        <>
            <Panel title={t('parent.nextExams')}>
                {props.exams.length === 0 ? (
                    <Nothing />
                ) : (
                    <ul className="divide-y divide-border text-sm">
                        {props.exams.map((exam) => (
                            <li
                                key={exam.id}
                                className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1 py-2.5 first:pt-0"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium break-words">
                                        <bdi>{exam.title}</bdi>
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {t(typeKey(exam.type))}
                                        {exam.hall && (
                                            <>
                                                {' · '}
                                                <bdi>{exam.hall}</bdi>
                                            </>
                                        )}
                                    </p>
                                </div>
                                <p>{formatDate(exam.exam_date, locale)}</p>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
            <Panel title={t('nav.results')}>
                {props.resultCards.length === 0 && others.length === 0 && (
                    <Nothing />
                )}
                <ul className="grid items-start gap-3 lg:grid-cols-2">
                    {props.resultCards.map((card) => (
                        <li
                            key={card.examId}
                            className="min-w-0 rounded-xl border border-border p-3 text-sm"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="font-semibold break-words">
                                        <bdi>{card.title}</bdi>
                                    </p>
                                    <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                        <Pill
                                            tone={card.passed ? 'good' : 'bad'}
                                        >
                                            {t(
                                                card.passed
                                                    ? 'exams.pass'
                                                    : 'exams.fail',
                                            )}
                                        </Pill>
                                        <bdi>{n(card.percentage)}%</bdi>
                                        {card.grade && <bdi>{card.grade}</bdi>}
                                        {card.position && (
                                            <span>
                                                {t('exams.position')}{' '}
                                                {n(card.position)}
                                            </span>
                                        )}
                                    </p>
                                </div>
                                <Button asChild size="sm" variant="outline">
                                    <a
                                        href={`${props.base}/results/${card.examId}/print`}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <FileText aria-hidden="true" />
                                        {t('exams.card')}
                                    </a>
                                </Button>
                            </div>
                            <Marks rows={marksOf(card.examId)} />
                        </li>
                    ))}
                    {others.map(([id, title]) => (
                        <li
                            key={id}
                            className="min-w-0 rounded-xl border border-border p-3 text-sm"
                        >
                            <p className="font-semibold break-words">
                                <bdi>{title}</bdi>
                            </p>
                            <Marks rows={marksOf(id)} />
                        </li>
                    ))}
                </ul>
            </Panel>
            {props.wifaqResults.length > 0 && (
                <Panel title={t('wifaq.title')}>
                    <WifaqResultList results={props.wifaqResults} />
                </Panel>
            )}
        </>
    );
}

function Marks({ rows }: { rows: Props['results'] }) {
    const { n } = useI18n();

    if (rows.length === 0) return null;

    return (
        <dl className="mt-3 divide-y divide-border border-t border-border">
            {rows.map((row, index) => (
                <div key={index} className="flex justify-between gap-3 py-1.5">
                    <dt className="min-w-0 break-words">
                        <bdi>{row.subject.name}</bdi>
                    </dt>
                    <dd className="shrink-0">
                        {row.marks_obtained !== null && (
                            <bdi className="font-medium">
                                {n(row.marks_obtained)}
                            </bdi>
                        )}
                        {row.grade && (
                            <bdi className="ms-2 text-muted-foreground">
                                {row.grade}
                            </bdi>
                        )}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

function Fees({ child, bills, howToPay }: ViewProps) {
    return (
        <FamilyFees
            total={child.fees.total}
            paid={child.fees.paid}
            bills={bills}
            howToPay={howToPay}
        />
    );
}

function Notices(props: ViewProps) {
    const { t } = useI18n();

    return (
        <Panel title={t('nav.notices')}>
            <NoticeList notices={notices(props)} />
        </Panel>
    );
}

const notices = (props: Props) =>
    props.notices.map((notice) => ({ ...notice, date: notice.published_at }));

const TONES = {
    pending: 'wait',
    submitted: 'info',
    late: 'wait',
    graded: 'good',
} as const;

function HomeworkRows({ works, empty }: { works: Work[]; empty: string }) {
    const { t, n, locale } = useI18n();

    if (works.length === 0)
        return <p className="py-3 text-sm text-muted-foreground">{empty}</p>;

    return (
        <ul className="divide-y divide-border">
            {works.map((work) => (
                <li key={work.id} className="py-3 text-sm first:pt-0">
                    <div className="flex items-start justify-between gap-3">
                        <p className="min-w-0 font-medium break-words">
                            <bdi>{work.title}</bdi>
                        </p>
                        <Pill tone={work.overdue ? 'bad' : TONES[work.status]}>
                            {t(
                                work.overdue
                                    ? 'studentProfile.missed'
                                    : work.status === 'pending'
                                      ? 'parent.toDo'
                                      : `homework.status.${work.status}`,
                            )}
                        </Pill>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {work.subject && (
                            <>
                                <bdi>{work.subject}</bdi>
                                {' · '}
                            </>
                        )}
                        {work.due
                            ? t('homework.due', {
                                  date: formatDate(work.due, locale),
                              })
                            : t('homework.noDue')}
                        {work.marks !== null && (
                            <>
                                {' · '}
                                {t('studentProfile.marks')}{' '}
                                <bdi dir="ltr">
                                    {n(work.marks)}
                                    {work.total !== null &&
                                        ` / ${n(work.total)}`}
                                </bdi>
                            </>
                        )}
                    </p>
                    {work.details && (
                        <p className="mt-1 break-words whitespace-pre-line">
                            <bdi>{work.details}</bdi>
                        </p>
                    )}
                    {work.feedback && (
                        <p className="mt-1 break-words">
                            <span className="text-muted-foreground">
                                {t('parent.teacherNote')}:
                            </span>{' '}
                            <bdi>{work.feedback}</bdi>
                        </p>
                    )}
                    {work.file && (
                        <a
                            href={work.file}
                            target="_blank"
                            rel="noreferrer"
                            className="mt-1 inline-block font-medium text-brand-ink underline-offset-4 hover:underline"
                        >
                            {t('homework.openFile')}
                        </a>
                    )}
                </li>
            ))}
        </ul>
    );
}

function More({ base, view }: { base: string; view: View }) {
    const { t } = useI18n();

    return (
        <Button asChild size="sm" variant="outline">
            <Link
                href={address(base, view)}
                onClick={(event) => openView(event, base, view)}
            >
                {t('studentProfile.seeAll')}
            </Link>
        </Button>
    );
}

function Nothing(): ReactNode {
    const { t } = useI18n();

    return (
        <p className="py-3 text-sm text-muted-foreground">
            {t('parent.nothing')}
        </p>
    );
}
