import { Head, Link, usePoll } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Bell,
    BookOpen,
    CalendarCheck,
    CalendarDays,
    CalendarOff,
    FileText,
    GraduationCap,
    NotebookPen,
    Search,
    Wallet,
} from 'lucide-react';
import { WifaqResultList } from '@/components/exams/wifaq-results';
import { HowToPay } from '@/components/finance/how-to-pay';
import { useI18n } from '@/lib/i18n';
import {
    AttendanceGauge,
    ExamHistory,
    ExamResult,
    FeeWidget,
    HomeworkList,
    Notices,
    SectionTitle,
    SubjectGrid,
    WeeklyTimetable,
} from '@/components/student/dashboard-widgets';
import { DiaryList } from '@/components/classwork/diary-list';
import { LeavePanel } from '@/components/classwork/leave-panel';
import type { StudentCopy } from '@/components/student/copy';
import type { Props } from '@/pages/student/dashboard';
import { dashboard } from '@/routes/student';
import { useStudentShell } from '@/layouts/student-layout';

export type StudentSection =
    | 'courses'
    | 'timetable'
    | 'attendance'
    | 'homework'
    | 'results'
    | 'fees'
    | 'diary'
    | 'leave'
    | 'notices';

const sectionDetails: Record<
    StudentSection,
    { title: keyof StudentCopy; icon: typeof BookOpen }
> = {
    courses: { title: 'subjectsTitle', icon: BookOpen },
    timetable: {
        title: 'upcomingClasses',
        icon: CalendarDays,
    },
    attendance: { title: 'attendance', icon: CalendarCheck },
    homework: { title: 'assignments', icon: FileText },
    results: { title: 'results', icon: GraduationCap },
    fees: { title: 'fees', icon: Wallet },
    diary: { title: 'classDiary', icon: NotebookPen },
    leave: { title: 'leaveRequests', icon: CalendarOff },
    notices: { title: 'notices', icon: Bell },
};

const sectionPanel =
    'rounded-xl border border-[var(--student-border)] bg-[var(--student-card)] p-4 shadow-[var(--student-shadow)] sm:p-6';

export default function StudentSectionPage(
    props: Props & { section: StudentSection },
) {
    const { t, search, setSearch, lang } = useStudentShell();
    const { t: translate } = useI18n();
    const detail = sectionDetails[props.section];
    const Icon = detail.icon;
    const DirectionIcon = lang !== 'en' ? ArrowRight : ArrowLeft;
    const query = search.trim().toLocaleLowerCase();
    const matches = (values: (string | null | undefined)[]) =>
        !query ||
        values.some((value) => value?.toLocaleLowerCase().includes(query));
    const filteredSubjects = props.subjects.filter((item) =>
        matches([item.name, item.code, item.description, item.teacher]),
    );
    const filteredHomework = props.homework.filter((item) =>
        matches([item.title, item.description, item.course, item.status]),
    );
    const filteredNotices = props.notices.filter((item) =>
        matches([item.title, item.body, item.type]),
    );
    const filteredTimetable = props.timetable.filter((item) =>
        matches([item.subject, item.teacher, item.room]),
    );
    const filteredResults = props.resultsHistory.filter((item) =>
        matches([item.exam, item.grade]),
    );
    usePoll(
        30000,
        {
            only: [
                'student',
                'currentDarja',
                'kpis',
                'subjects',
                'upcoming',
                'timetable',
                'homework',
                'attendance',
                'fees',
                'latestResult',
                'resultsHistory',
                'wifaqResults',
                'howToPay',
                'upcomingExams',
                'diary',
                'leave',
                'notices',
            ],
        },
        { background: 'pause' },
    );

    function renderSection() {
        switch (props.section) {
            case 'courses':
                return (
                    <SubjectGrid
                        items={filteredSubjects}
                        className={props.currentDarja?.name ?? ''}
                        t={t}
                    />
                );
            case 'timetable':
                return (
                    <WeeklyTimetable
                        items={filteredTimetable}
                        lang={lang}
                        t={t}
                    />
                );
            case 'attendance':
                return (
                    <AttendanceGauge
                        value={props.attendance.percent}
                        present={props.attendance.present}
                        absent={props.attendance.absent}
                        other={props.attendance.other}
                        total={props.attendance.total}
                        trend={props.attendance.trend}
                        t={t}
                    />
                );
            case 'homework':
                return <HomeworkList items={filteredHomework} t={t} />;
            case 'results':
                return (
                    <div className="grid gap-6">
                        <ExamResult
                            result={props.latestResult}
                            exams={props.upcomingExams.filter((item) =>
                                matches([item.title, item.subject]),
                            )}
                            t={t}
                        />
                        <div className="border-t border-border pt-4">
                            <SectionTitle>{t.results}</SectionTitle>
                            <ExamHistory
                                items={filteredResults}
                                lang={lang}
                                t={t}
                            />
                        </div>
                        {props.wifaqResults.length > 0 && (
                            <div className="border-t border-border pt-4">
                                <SectionTitle>
                                    {translate('wifaq.title')}
                                </SectionTitle>
                                <WifaqResultList results={props.wifaqResults} />
                            </div>
                        )}
                    </div>
                );
            case 'fees':
                return (
                    <div className="flex flex-col gap-4">
                        <FeeWidget fees={props.fees} t={t} full />
                        {props.howToPay && (
                            <HowToPay account={props.howToPay} />
                        )}
                    </div>
                );
            case 'diary':
                return <DiaryList entries={props.diary} />;
            case 'leave':
                return (
                    <LeavePanel
                        leave={props.leave}
                        url="/student/leave-requests"
                    />
                );
            case 'notices':
                return <Notices items={filteredNotices} t={t} />;
        }
    }

    return (
        <>
            <Head title={t[detail.title]} />
            <main className="min-h-[calc(100svh-64px)] w-full bg-[var(--page)] p-3 sm:p-5 xl:p-6">
                <div className="mx-auto flex w-full max-w-7xl flex-col gap-5">
                    <header className="flex flex-col justify-between gap-4 rounded-2xl bg-gradient-to-br from-violet-700 via-violet-600 to-indigo-600 p-5 text-white shadow-md sm:flex-row sm:items-center sm:p-7">
                        <div className="flex items-center gap-4">
                            <span className="flex size-12 shrink-0 items-center justify-center rounded-xl border border-white/20 bg-white/10">
                                <Icon className="size-6" aria-hidden="true" />
                            </span>
                            <div>
                                <p className="text-sm font-medium text-violet-100">
                                    {props.student.name}
                                    {(
                                        props.section === 'courses'
                                            ? props.currentDarja?.name
                                            : props.student.class
                                    )
                                        ? ` · ${props.section === 'courses' ? props.currentDarja?.name : props.student.class}`
                                        : ''}
                                </p>
                                <h1 className="mt-1 text-xl font-bold sm:text-2xl">
                                    {t[detail.title]}
                                </h1>
                                <p className="mt-1 text-xs text-violet-100">
                                    {t.dashboardTitle}
                                    {props.student.roll
                                        ? ` · ${props.student.roll}`
                                        : ''}
                                </p>
                            </div>
                        </div>
                        <Link
                            href={dashboard()}
                            className="inline-flex h-10 w-fit items-center gap-2 rounded-lg border border-white/25 bg-white/10 px-4 text-sm font-semibold transition hover:bg-white/20"
                        >
                            <DirectionIcon
                                className="size-4"
                                aria-hidden="true"
                            />
                            {t.backToDashboard}
                        </Link>
                    </header>

                    <section className={sectionPanel}>
                        <div className="mb-5 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                            <SectionTitle>{t[detail.title]}</SectionTitle>
                            {[
                                'courses',
                                'timetable',
                                'homework',
                                'results',
                                'notices',
                            ].includes(props.section) && (
                                <label className="flex h-10 w-full items-center gap-2 rounded-lg border border-[var(--student-border)] bg-card px-3 text-muted-foreground sm:max-w-sm">
                                    <Search
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <input
                                        value={search}
                                        onChange={(event) =>
                                            setSearch(event.target.value)
                                        }
                                        placeholder={t.search}
                                        aria-label={t.search}
                                        className="min-w-0 flex-1 bg-transparent text-xs outline-none placeholder:text-muted-foreground"
                                    />
                                </label>
                            )}
                        </div>
                        {renderSection()}
                    </section>
                </div>
            </main>
        </>
    );
}
