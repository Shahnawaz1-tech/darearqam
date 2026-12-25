import { RemarkCategory } from '@/components/classwork/remark-list';
import { formatDate, typeKey } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';
import { Head, Link, usePage } from '@inertiajs/react';
import { Bell, BookOpen, CalendarDays, CheckSquare, ClipboardCheck, Search, Users } from 'lucide-react';
import { index as teacherHifz } from '@/routes/teacher/hifz';
import { useTeacherShell } from '@/layouts/teacher-layout';
import { AnnouncementList, AttendanceTracker, HomeworkStatus, KpiCard, panel, ParentComms, PerformanceChart, SectionTitle, TopStudents, WeeklyTimetable, type AttendanceDay, type RosterStudent } from '@/components/teacher/dashboard-widgets';
import type { Session } from '@/components/attendance/types';
import { useRefresh } from '@/hooks/use-refresh';

type Props = {
    kpis: { totalStudents:number; studentsTrend:number; classesToday:number; nextClass:string|null; nextClassTime:string|null; pendingHomework:number; attendanceToday:number|null };
    performance: { exams:{id:number;title:string}[]; bySubject:{name:string;value:number}[]; byClass:{name:string;value:number}[]; top:number|null; low:number|null };
    announcements:{id:number;title:string;detail:string;date:string|null;isNew:boolean}[];
    upcoming:{id:number;subject:string;className:string;startsAt:string;endsAt:string;room:string;isPast:boolean;isCurrent:boolean}[];
    weeklyTimetable:{id:number;weekday:number;subject:string;className:string;startsAt:string;endsAt:string;room:string;topic:string;liveUrl:string|null;isPast:boolean;isCurrent:boolean}[];
    currentWeekday:number;
    homeworkStatus:{id:number;title:string;className:string;status:string;submitted:number;total:number}[];
    exams:{id:number;title:string;type:string;className:string|null;date:string|null;held:boolean}[];
    attendanceWeek:{classes:{id:number;name:string;studentCount:number}[];rows:AttendanceDay[]};
    attendanceRoster:RosterStudent[];
    attendanceSessions:Session[];
    attendanceSession:string|null;
    attendanceDate:string;
    topStudents:{id:number;name:string;percent:number}[];
    parentMessages:{id:number;guardian:string;channel:string;subject:string;body:string;date:string|null}[];
    notifications:{id:string;type:string;title:string;detail:string;date:string|null}[];
    hifzPending:{id:number;name:string}[];
    leavePending:{id:number;studentName:string;reason:string;fromDate:string;toDate:string}[];
    studentRemarks:{id:number;studentName:string;category:string;body:string;date:string}[];
    atRisk:{id:number;name:string;reason:string;percent:number}[];
};

export default function TeacherDashboard(props: Props) {
    const { t, search, setSearch } = useTeacherShell();
    const { t: i18n, locale } = useI18n();
    const { auth, tenancy } = usePage<{ auth: { user: { name: string } | null } }>().props;
    useRefresh(30000, ['kpis', 'performance', 'announcements', 'upcoming', 'weeklyTimetable', 'currentWeekday', 'homeworkStatus', 'exams', 'attendanceWeek', 'topStudents', 'parentMessages', 'notifications', 'hifzPending', 'leavePending', 'studentRemarks', 'atRisk'], { background: 'pause' });
    const query = search.trim().toLocaleLowerCase();
    const matches = (values: (string | null | undefined)[]) => !query || values.some((value) => value?.toLocaleLowerCase().includes(query));
    const announcements = props.announcements.filter((item) => matches([item.title, item.detail]));
    const homeworkStatus = props.homeworkStatus.filter((item) => matches([item.title, item.className, item.status]));
    const exams = props.exams.filter((item) => matches([item.title, item.className]));
    const parentMessages = props.parentMessages.filter((item) => matches([item.guardian, item.subject, item.body]));
    const studentRemarks = props.studentRemarks.filter((item) => matches([item.studentName, item.category, item.body]));
    const quickActions = [[ClipboardCheck,t.markAttendance,'#attendance'],[Users,t.hifzEntry,teacherHifz.url()]] as const;
    return <>
        <Head title={t.dashboardTitle} />
        <main id="dashboard" className="w-full min-w-0 overflow-x-clip bg-[var(--page)] p-3 sm:p-5 xl:p-6">
            <div className="mx-auto flex w-full max-w-[1680px] flex-col gap-4">
                <section className="flex flex-col justify-between gap-5 rounded-2xl bg-brand px-5 py-5 text-white shadow-sm sm:flex-row sm:items-center sm:px-6 sm:py-6">
                    <div className="min-w-0">
                        <p className="text-[11px] font-semibold tracking-[0.16em] text-white/75 uppercase">{tenancy.current?.name}</p>
                        <h1 className="mt-1 text-xl font-bold sm:text-2xl">{t.welcomeBack}, {auth.user?.name ?? t.dashboardTitle}</h1>
                        <p className="mt-1 text-sm text-white/80">{t.dashboardSummary}</p>
                        <div className="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-xs text-white/90">
                            <span><strong className="text-base text-white">{props.kpis.totalStudents}</strong> {t.totalStudents}</span>
                            <span><strong className="text-base text-white">{props.attendanceWeek.classes.length}</strong> {t.myClasses}</span>
                            <span><strong className="text-base text-white">{props.kpis.classesToday}</strong> {t.classesToday}</span>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <a href="/staff/id-card" className="inline-flex h-9 items-center rounded-full border border-white/30 bg-white/10 px-3 text-xs font-semibold text-white hover:bg-white/20">{i18n('nav.myIdCard')}</a>
                        <a href="/attendance/scan" className="inline-flex h-9 items-center rounded-full border border-white/30 bg-white/10 px-3 text-xs font-semibold text-white hover:bg-white/20">{i18n('nav.attendanceScan')}</a>
                        <span className="me-1 inline-flex h-9 items-center gap-2 rounded-full border border-white/25 bg-white/15 px-3 text-xs font-semibold">
                            <span className="size-2 rounded-full bg-emerald-300" />{t.live}
                        </span>
                        {quickActions.map(([Icon,label,href],i) => <a key={label} href={href} title={label} aria-label={label} className="flex size-10 items-center justify-center rounded-full border border-white/30 bg-white/10 text-white transition-colors hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white" style={{boxShadow:i===0?'inset 0 0 0 1px rgba(255,255,255,.1)':undefined}}><Icon className="size-4"/></a>)}
                    </div>
                </section>

                <label className="flex h-10 min-w-0 items-center gap-2 rounded-xl border border-[var(--student-border)] bg-card px-3 text-muted-foreground shadow-sm sm:max-w-md">
                    <Search className="size-4 shrink-0" aria-hidden="true" />
                    <input value={search} onChange={(event) => setSearch(event.target.value)} placeholder={t.search} aria-label={t.search} className="min-w-0 flex-1 bg-transparent text-xs outline-none placeholder:text-muted-foreground" />
                </label>

                <section aria-label={t.dashboardTitle}><div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <KpiCard label={t.totalStudents} value={props.kpis.totalStudents} detail={`+${props.kpis.studentsTrend} ${t.trend}`} tone="brand" Icon={Users}/>
                    <KpiCard label={t.classesToday} value={props.kpis.classesToday} detail={props.kpis.nextClass ? `${t.nextClass}: ${props.kpis.nextClass}` : t.noClasses} tone="ok" Icon={CalendarDays}/>
                    <KpiCard label={t.pendingHomework} value={props.kpis.pendingHomework} detail={props.kpis.pendingHomework ? t.pending : t.noHomework} tone="warn" Icon={CheckSquare}/>
                    <KpiCard label={t.attendanceToday} value={props.kpis.attendanceToday===null ? t.notMarked : `${props.kpis.attendanceToday}%`} detail={props.kpis.attendanceToday===null?t.notMarked:t.attendanceToday} tone="info" Icon={ClipboardCheck}/>
                </div></section>

                <section id="classes" className={`${panel} scroll-mt-20`}>
                    <SectionTitle>{t.myClasses}</SectionTitle>
                    {props.attendanceWeek.classes.length ? (
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            {props.attendanceWeek.classes.map((item) => <article key={item.id} className="flex items-center gap-3 rounded-xl border border-border bg-card p-3">
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-[var(--brand-soft)] text-[var(--brand)]"><BookOpen className="size-5" /></span>
                                <div className="min-w-0 flex-1"><h3 className="truncate text-sm font-semibold text-foreground">{item.name}</h3><p className="text-xs text-muted-foreground" dir="auto">{item.studentCount} {t.assignedStudents}</p></div>
                            </article>)}
                        </div>
                    ) : <p className="rounded-xl border border-dashed border-border py-8 text-center text-sm text-muted-foreground">{t.noAssignedClasses}</p>}
                </section>

                <div className="grid gap-4 xl:grid-cols-[2fr_1fr]">
                    <section id="performance" className={panel}><SectionTitle>{t.subjectPerformance}</SectionTitle><PerformanceChart items={props.performance.bySubject} top={props.performance.top} low={props.performance.low} t={t}/></section>
                    <section id="announcements" className={panel}><SectionTitle>{t.announcements}</SectionTitle><AnnouncementList items={announcements} t={t}/></section>
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                    <section id="timetable" className={panel}><SectionTitle href="/teacher/timetable">{t.weeklyTimetable}</SectionTitle><WeeklyTimetable items={props.weeklyTimetable.filter((item) => matches([item.subject, item.className, item.room, item.topic]))} currentWeekday={props.currentWeekday} t={t}/></section>
                    <section id="homework" className={panel}><SectionTitle href="/teacher/homework">{t.homeworkStatus}</SectionTitle><HomeworkStatus items={homeworkStatus} t={t}/></section>
                </div>
                    <section id="exams" className={`${panel} scroll-mt-20`}>
                        <SectionTitle href="/teacher/exams">{i18n('exams.title')}</SectionTitle>
                        {exams.length ? <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">{exams.map((exam) => <li key={exam.id}>
                            <Link href={`/teacher/exams/${exam.id}`} className="block h-full rounded-xl border border-border bg-card p-3 hover:border-[var(--brand)] focus-visible:outline-2 focus-visible:outline-[var(--brand)]">
                                <p className="text-sm font-semibold break-words"><bdi>{exam.title}</bdi></p>
                                <p className="mt-1 text-xs break-words text-muted-foreground"><bdi>{exam.className}</bdi> · {i18n(typeKey(exam.type))} · <bdi>{formatDate(exam.date, locale)}</bdi></p>
                                {exam.held && <p className="mt-2 w-fit rounded-md bg-warning-soft px-2 py-0.5 text-xs font-semibold text-warning-ink">{i18n('exams.waitingResults')}</p>}
                            </Link>
                        </li>)}</ul> : <p className="py-6 text-center text-sm text-muted-foreground">{i18n('exams.noneAhead')}</p>}
                    </section>
                    <section id="attendance" className={panel}><SectionTitle>{t.attendanceTracker}</SectionTitle><AttendanceTracker classes={props.attendanceWeek.classes} rows={props.attendanceWeek.rows} roster={props.attendanceRoster} sessions={props.attendanceSessions} current={props.attendanceSession} date={props.attendanceDate} t={t}/></section>
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <section className={panel}><SectionTitle>{t.topStudents}</SectionTitle><TopStudents items={props.topStudents}/></section>
                    <section id="messages" className={panel}><SectionTitle href="/teacher/messages">{t.parentCommunication}</SectionTitle><ParentComms items={parentMessages} t={t}/></section>
                    <section className={panel}><SectionTitle>{t.notificationFeed}</SectionTitle>{props.notifications.length?<ul className="space-y-3">{props.notifications.map((item)=><li key={item.id} className="flex gap-3"><span className="flex size-8 items-center justify-center rounded-full bg-[var(--brand-soft)] text-[var(--brand)]"><Bell className="size-4"/></span><div><p className="text-xs font-semibold">{item.title}</p><p className="text-[11px] text-muted-foreground">{item.detail||t.noNotifications}</p></div></li>)}</ul>:<p className="py-8 text-center text-sm text-muted-foreground">{t.noNotifications}</p>}</section>
                </div>
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <section id="hifz" className={panel}><SectionTitle>{t.hifzQuickEntry}</SectionTitle>{props.hifzPending.length ? <ul className="space-y-2">{props.hifzPending.slice(0,5).map((student) => <li key={student.id} className="flex items-center justify-between rounded-lg bg-[var(--page)] px-3 py-2 text-xs"><span>{student.name}</span><a href={teacherHifz.url()} className="rounded-md border border-[var(--brand)] px-2 py-1 text-[10px] text-[var(--brand)]">{t.hifzEntry}</a></li>)}</ul> : <p className="py-6 text-center text-sm text-muted-foreground">{t.empty}</p>}</section>
                    <section id="leave" className={panel}><SectionTitle href="/teacher/leave-requests">{t.leavePendingTitle}</SectionTitle>{props.leavePending.length ? <ul className="space-y-2">{props.leavePending.slice(0,5).map((leave) => <li key={leave.id} className="rounded-lg bg-[var(--page)] px-3 py-2"><p className="text-xs font-semibold">{leave.studentName}</p><p className="mt-1 line-clamp-1 text-[10px] text-muted-foreground">{leave.reason}</p></li>)}</ul> : <p className="py-6 text-center text-sm text-muted-foreground">{t.empty}</p>}</section>
                    <section className={panel}><SectionTitle>{t.atRisk}</SectionTitle>{props.atRisk.length ? <ul className="space-y-2">{props.atRisk.map((student) => <li key={student.id} className="flex items-center justify-between rounded-lg bg-danger-soft px-3 py-2"><span className="text-xs font-semibold text-danger-ink">{student.name}</span><span className="text-xs font-bold text-danger-ink" dir="ltr">{student.percent}%</span></li>)}</ul> : <p className="py-6 text-center text-sm text-muted-foreground">{t.empty}</p>}</section>
                    <section id="remarks" className={`${panel} scroll-mt-20`}><SectionTitle href="/teacher/remarks">{t.recentRemarks}</SectionTitle>{studentRemarks.length ? <ul className="space-y-3">{studentRemarks.map((remark) => <li key={remark.id} className="border-b border-border pb-3 last:border-0"><div className="flex items-center justify-between gap-2"><p className="truncate text-xs font-semibold">{remark.studentName}</p><span className="shrink-0 rounded-full bg-[var(--brand-soft)] px-2 py-0.5 text-[10px] text-[var(--brand)]"><RemarkCategory value={remark.category} /></span></div><p className="mt-1 line-clamp-2 text-xs text-foreground/80">{remark.body}</p></li>)}</ul> : <p className="py-6 text-center text-sm text-muted-foreground">{t.empty}</p>}</section>
                </div>
                <footer className="flex flex-col justify-between gap-1 border-t border-[var(--student-border)] px-1 py-4 text-[11px] text-muted-foreground sm:flex-row"><span>{tenancy.current?.name}</span><span>© {new Date().getFullYear()}</span></footer>
            </div>
        </main>
    </>;
}
