import { useEffect, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { useI18n } from '@/lib/i18n';
import { Bell, BookOpen, CalendarDays, CheckSquare, ClipboardCheck, FileText, GraduationCap, Library, Mail, MessageCircle, Users } from 'lucide-react';
import type { Session } from '@/components/attendance/types';
import type { TeacherCopy } from './copy';

export const panel = 'rounded-xl border border-[var(--student-border)] bg-[var(--student-card)] p-4 shadow-[var(--student-shadow)] sm:p-5';

/** The page's own language, for dates and times. */
const pageDateTag = () => {
    const lang = typeof document === 'undefined' ? 'en' : document.documentElement.lang;

    return lang === 'ur' || lang === 'ar' ? `${lang}-PK` : 'en-PK';
};

export function SectionTitle({ children, href }: { children: string; href?: string }) {
    const { t } = useI18n();

    return (
        <div className="mb-4 flex items-start justify-between gap-2">
            <h2 className="text-base font-bold text-foreground sm:text-lg">{children}</h2>
            {href && <Link href={href} className="shrink-0 text-xs font-semibold text-[var(--brand)] underline">{t('classwork.openPage')}</Link>}
        </div>
    );
}

export function KpiCard({ label, value, detail, tone, Icon }: { label: string; value: string | number; detail: string; tone: 'brand'|'ok'|'warn'|'info'; Icon: typeof Users }) {
    const color = { brand: 'var(--brand)', ok: 'var(--ok)', warn: 'var(--warn)', info: 'var(--info)' }[tone];
    return <article className={`${panel} flex min-h-[104px] items-center gap-3`}>
        <span className="flex size-12 shrink-0 items-center justify-center rounded-full text-white sm:size-14" style={{ backgroundColor: color }}><Icon className="size-6" /></span>
        <div className="min-w-0"><p className="text-xs font-medium text-muted-foreground sm:text-sm">{label}</p><p className="text-xl font-bold leading-tight text-foreground sm:text-2xl" dir="ltr">{value}</p><p className="truncate text-[11px]" style={{ color }}>{detail}</p></div>
    </article>;
}

export function PerformanceChart({ items, top, low, t }: { items: { name: string; value: number }[]; top: number|null; low: number|null; t: TeacherCopy }) {
    if (!items.length) return <p className="py-10 text-center text-sm text-muted-foreground">{t.empty}</p>;
    const max = 100;
    return <div>
        <div className="flex h-52 items-end justify-around gap-2" role="img" aria-label={t.subjectPerformance}>
            {items.map((item) => <div key={item.name} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end">
                {item.value === top && <span className="mb-1 rounded-full bg-success-soft px-2 py-0.5 text-[9px] font-bold text-success-ink">{t.topPerformer}</span>}
                {item.value === low && item.value !== top && <span className="mb-1 rounded-full bg-danger-soft px-2 py-0.5 text-[9px] font-bold text-danger-ink">{t.needsAttention}</span>}
                <div className="relative flex w-full max-w-14 items-end justify-center rounded-t-md bg-brand" style={{ height: `${Math.max(3, item.value / max * 100)}%` }}>
                    <span className="pb-1 text-[10px] font-bold text-white" dir="ltr">{Math.round(item.value)}</span>
                </div>
                <span className="mt-2 max-w-full truncate text-[10px] text-muted-foreground">{item.name}</span>
            </div>)}
        </div>
        <table className="sr-only"><thead><tr><th>{t.subjectPerformance}</th><th>{t.percentage}</th></tr></thead><tbody>{items.map((item) => <tr key={item.name}><td>{item.name}</td><td>{item.value}%</td></tr>)}</tbody></table>
    </div>;
}

export function AnnouncementList({ items, t }: { items: {id:number; title:string; detail:string; date:string|null; isNew:boolean}[]; t: TeacherCopy }) {
    if (!items.length) return <p className="py-8 text-center text-sm text-muted-foreground">{t.noAnnouncements}</p>;
    return <ul className="max-h-64 space-y-3 overflow-y-auto">{items.map((item) => <li key={item.id} className="flex items-start gap-3">
        <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-[var(--brand-soft)] text-[var(--brand)]"><Bell className="size-4" /></span>
        <div className="min-w-0 flex-1"><div className="flex items-center gap-2"><p className="truncate text-xs font-semibold">{item.title}</p>{item.isNew && <span className="rounded-full bg-brand px-2 py-0.5 text-[9px] text-white">{t.new}</span>}</div><p className="line-clamp-1 text-[11px] text-muted-foreground">{item.detail}</p></div>
    </li>)}</ul>;
}

export function WeeklyTimetable({ items, currentWeekday, t }: { items: {id:number;weekday:number;subject:string;className:string;startsAt:string;endsAt:string;room:string;topic:string;liveUrl:string|null;isPast:boolean;isCurrent:boolean}[]; currentWeekday:number; t: TeacherCopy }) {
    const [selectedDay, setSelectedDay] = useState(currentWeekday);
    useEffect(() => setSelectedDay(currentWeekday), [currentWeekday]);
    const dayItems = items.filter((item) => item.weekday === selectedDay);
    return <div>
        <div className="mb-4 grid grid-cols-4 gap-2 sm:grid-cols-7" role="group" aria-label={t.selectDay}>
            {t.weekdays.split('|').map((day, weekday) => {
                const count = items.filter((item) => item.weekday === weekday).length;
                const selected = selectedDay === weekday;
                return <button key={day} type="button" aria-pressed={selected} onClick={() => setSelectedDay(weekday)} className={`rounded-lg border px-2 py-2 text-xs font-semibold transition-colors ${selected ? 'border-[var(--brand)] bg-brand text-white' : 'border-border bg-card text-foreground/80 hover:border-[var(--brand)]'}`}>
                    <span className="block">{day}</span><span className={`mt-1 block text-[10px] ${selected ? 'text-white/80' : 'text-muted-foreground'}`}>{count} {t.classesCount}</span>
                </button>;
            })}
        </div>
        {!dayItems.length ? <p className="rounded-xl border border-dashed border-border py-8 text-center text-sm text-muted-foreground">{selectedDay === currentWeekday ? t.noClasses : t.noClassesThisDay}</p> :
            <ul className="divide-y divide-border">{dayItems.map((item) => <li key={item.id} className={`flex flex-wrap items-center gap-3 py-3 ${item.isCurrent ? 'rounded-lg bg-success-soft px-3' : item.isPast ? 'opacity-60' : ''}`}>
                <span className="flex size-9 items-center justify-center rounded-lg bg-[var(--brand-soft)] text-[var(--brand)]"><BookOpen className="size-4" /></span>
                <div className="min-w-0 flex-1"><p className="text-sm font-semibold">{item.subject || item.className}</p><p className="text-[11px] text-muted-foreground" dir="ltr">{item.startsAt.slice(0, 5)}–{item.endsAt.slice(0, 5)} · {item.room || t.roomNotSet} · {item.className}</p>
                    {item.topic && <p className="mt-1 text-xs text-foreground/80">{t.topic}: {item.topic}</p>}
                </div>
                {item.isCurrent && <span className="rounded-full bg-success-soft px-2 py-1 text-[10px] font-semibold text-success-ink">{t.inProgress}</span>}
                {item.liveUrl ? <a href={item.liveUrl} target="_blank" rel="noopener noreferrer" className="rounded-md bg-brand px-2.5 py-1.5 text-center text-[10px] font-semibold text-white">{t.joinClass}</a> : <span className="text-[10px] text-muted-foreground">{t.noOnlineLink}</span>}
                <details className="basis-full rounded-lg bg-muted px-3 py-2 text-xs sm:basis-auto">
                    <summary className="cursor-pointer font-medium text-foreground/80">{t.viewDetails}</summary>
                    <dl className="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-[11px] text-muted-foreground"><dt>{t.day}</dt><dd>{t.weekdays.split('|')[item.weekday]}</dd><dt>{t.time}</dt><dd dir="ltr">{item.startsAt.slice(0, 5)}–{item.endsAt.slice(0, 5)}</dd><dt>{t.room}</dt><dd>{item.room || t.roomNotSet}</dd><dt>{t.topic}</dt><dd>{item.topic || t.empty}</dd></dl>
                </details>
            </li>)}</ul>}
    </div>;
}

export function HomeworkStatus({ items, t }: { items: {id:number;title:string;className:string;status:string;submitted:number;total:number}[]; t: TeacherCopy }) {
    if (!items.length) return <p className="py-8 text-center text-sm text-muted-foreground">{t.noHomework}</p>;
    return <ul className="divide-y divide-border">{items.map((item) => <li key={item.id} className="flex items-center gap-3 py-3">
        <span className="flex size-9 items-center justify-center rounded-lg bg-warning-soft text-warning-ink"><CheckSquare className="size-4" /></span>
        <div className="min-w-0 flex-1"><p className="truncate text-sm font-semibold">{item.title}</p><p className="text-[11px] text-muted-foreground">{item.className} · {t.submitted} {item.submitted}/{item.total}</p></div>
        <span className={`rounded-full px-2 py-1 text-[9px] ${item.status === 'submitted' ? 'bg-success-soft text-success-ink' : item.status === 'overdue' ? 'bg-danger-soft text-danger-ink' : 'bg-warning-soft text-warning-ink'}`}>{t[item.status as 'submitted'|'pending'|'overdue']}</span>
    </li>)}</ul>;
}

export type RosterStudent = {id:number;name:string;rollNumber:string|null;classId:number;sectionId:number|null;statuses:Record<string,string|null>};
export type AttendanceDay = {day:string;total:number;present:number;absent:number;late:number;percent:number|null};

export function AttendanceTracker({ classes, rows, roster, sessions, current, date, t }: { classes: {id:number;name:string}[]; rows: AttendanceDay[]; roster: RosterStudent[]; sessions: Session[]; current: string|null; date:string; t: TeacherCopy }) {
    const { t: i18n } = useI18n();
    const [selectedClassId, setSelectedClassId] = useState(classes[0]?.id ?? 0);
    const offered = sessions.filter((item) => item.class_ids.length === 0 || item.class_ids.includes(selectedClassId));
    const [chosenSession, setSession] = useState(current ?? '');
    const session = offered.some((item) => item.key === chosenSession) ? chosenSession : (offered[0]?.key ?? '');
    const [statuses, setStatuses] = useState<Record<number, string>>({});
    const [saving, setSaving] = useState(false);
    const [message, setMessage] = useState('');
    const [failed, setFailed] = useState(false);
    const classRoster = roster.filter((student) => student.classId === selectedClassId);

    useEffect(() => {
        setStatuses(Object.fromEntries(classRoster.map((student) => [student.id, student.statuses[session] ?? ''])));
        setMessage('');
    }, [selectedClassId, session, roster]);

    function saveAttendance() {
        setSaving(true);
        setMessage('');
        router.post('/teacher/attendance', {
            class_id: selectedClassId,
            date,
            session,
            entries: classRoster.map((student) => ({ student_id: student.id, status: statuses[student.id] })),
        }, {
            preserveScroll: true,
            onSuccess: () => { setFailed(false); setMessage(t.attendanceSaved); },
            onError: (errors) => { setFailed(true); setMessage(Object.values(errors)[0] ?? t.attendanceSaveFailed); },
            onFinish: () => setSaving(false),
        });
    }

    return <div className="space-y-5">
        <div className="flex flex-wrap items-end gap-3 rounded-xl border border-border bg-muted p-3">
            <label className="grid min-w-48 flex-1 gap-1 text-xs font-semibold text-foreground/80">{t.selectClass}
                <select value={selectedClassId || ''} onChange={(event) => setSelectedClassId(Number(event.target.value))} disabled={!classes.length} className="h-10 rounded-lg border border-border bg-card px-3 text-sm">
                    {classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
                </select>
            </label>
            <label className="grid min-w-36 gap-1 text-xs font-semibold text-foreground/80">{t.selectSession}
                <select value={session} onChange={(event) => setSession(event.target.value)} className="h-10 rounded-lg border border-border bg-card px-3 text-sm">
                    {offered.map((item) => <option key={item.key} value={item.key}>{item.name}</option>)}
                </select>
            </label>
            <p className="h-10 content-center text-xs text-muted-foreground">{date}</p>
            {selectedClassId > 0 && <Link href={`/teacher/attendance?class_id=${selectedClassId}&date=${date}&session=${session}`} className="flex h-10 items-center rounded-lg border border-border bg-card px-3 text-xs font-semibold">{i18n('attendance.openRegister')}</Link>}
            {selectedClassId > 0 && <a href={`/teacher/export/attendance?class_id=${selectedClassId}`} className="flex h-10 items-center rounded-lg border border-border bg-card px-3 text-xs font-semibold">{i18n('classwork.downloadAttendance')}</a>}
            <button type="button" disabled={!classRoster.length} onClick={() => setStatuses(Object.fromEntries(classRoster.map((student) => [student.id, 'present'])))} className="h-10 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-success-ink disabled:opacity-50">{t.markAllPresent}</button>
            <button type="button" disabled={saving || !session || !classRoster.length || classRoster.some((student) => !statuses[student.id])} onClick={saveAttendance} className="h-10 rounded-lg bg-brand px-4 text-xs font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">{saving ? t.saving : t.saveAttendance}</button>
        </div>
        {message && <p role={failed ? 'alert' : 'status'} className={`rounded-lg px-3 py-2 text-xs font-medium ${failed ? 'bg-danger-soft text-danger-ink' : 'bg-success-soft text-success-ink'}`}>{message}</p>}
        {!classes.length ? <p className="py-8 text-center text-sm text-muted-foreground">{t.noAssignedClasses}</p> : !classRoster.length ? <p className="py-8 text-center text-sm text-muted-foreground">{t.noStudentsToMark}</p> :
            <div className="overflow-x-auto rounded-xl border border-border"><table className="w-full min-w-[640px] text-start text-xs"><thead><tr className="bg-brand text-white"><th className="px-3 py-2">{t.studentName}</th><th className="px-3 py-2">{t.rollNumber}</th><th className="px-3 py-2">{t.attendanceStatus}</th></tr></thead><tbody>{classRoster.map((student) => <tr key={student.id} className="border-b border-border last:border-0"><td className="px-3 py-2 font-medium">{student.name}</td><td className="px-3 py-2" dir="ltr">{student.rollNumber ?? '—'}</td><td className="px-3 py-2"><select aria-label={`${t.attendanceStatus}: ${student.name}`} value={statuses[student.id] ?? ''} onChange={(event) => setStatuses((current) => ({...current, [student.id]:event.target.value}))} className="h-9 w-full max-w-48 rounded-md border border-border bg-card px-2"><option value="">{t.chooseStatus}</option><option value="present">{t.present}</option><option value="absent">{t.absent}</option><option value="late">{t.late}</option><option value="half_day">{t.halfDay}</option><option value="leave">{t.leave}</option><option value="excused">{t.excused}</option></select></td></tr>)}</tbody></table></div>}
        <div><h3 className="mb-2 text-sm font-semibold text-foreground">{t.thisWeek}</h3><div className="overflow-x-auto"><table className="w-full min-w-[620px] text-start text-xs"><thead><tr className="bg-muted text-foreground"><th className="px-3 py-2">{t.day}</th><th className="px-3 py-2">{t.total}</th><th className="px-3 py-2">{t.present}</th><th className="px-3 py-2">{t.absent}</th><th className="px-3 py-2">{t.late}</th><th className="px-3 py-2">{t.percentage}</th></tr></thead><tbody>{rows.length ? rows.map((row) => <tr key={row.day} className="border-b border-border"><td className="px-3 py-2">{new Date(`${row.day}T00:00:00`).toLocaleDateString(pageDateTag(), { weekday:'long' })}</td><td className="px-3 py-2" dir="ltr">{row.total}</td><td className="px-3 py-2 text-success-ink" dir="ltr">{row.present}</td><td className="px-3 py-2 text-danger-ink" dir="ltr">{row.absent}</td><td className="px-3 py-2 text-warning-ink" dir="ltr">{row.late}</td><td className="px-3 py-2" dir="ltr">{row.percent === null ? '—' : `${row.percent}%`}</td></tr>) : <tr><td colSpan={6} className="py-8 text-center text-muted-foreground">{t.empty}</td></tr>}</tbody></table></div></div>
    </div>;
}

export function TopStudents({ items }: { items: {id:number;name:string;percent:number}[] }) {
    const { t } = useI18n();
    if (!items.length) return null;
    return <div className="flex h-44 items-end justify-around gap-2" role="img" aria-label={t('dashboardWidgets.topPerformingStudents')}>{items.map((item, index) => <div key={item.id} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end"><span className="mb-1 text-[10px] font-bold text-foreground" dir="ltr">{Math.round(item.percent)}%</span><div className="w-full max-w-10 rounded-t-md" style={{ height: `${Math.max(12,item.percent)}%`, background: index===0?'var(--ok)':'var(--info)' }} /><span className="mt-2 max-w-full truncate text-[9px] text-muted-foreground">{item.name}</span></div>)}</div>;
}

export function ParentComms({ items, t }: { items: {id:number;guardian:string;channel:string;subject:string;body:string;date:string|null}[]; t: TeacherCopy }) {
    if (!items.length) return <p className="py-8 text-center text-sm text-muted-foreground">{t.noMessages}</p>;
    return <ul className="space-y-3">{items.slice(0,3).map((item) => <li key={item.id} className="border-b border-border pb-3 last:border-0">
        <div className="flex items-center gap-2"><span className="flex size-8 items-center justify-center rounded-full bg-[var(--brand-soft)] text-[var(--brand)]">{item.channel==='email'?<Mail className="size-4"/>:<MessageCircle className="size-4"/>}</span><div className="min-w-0 flex-1"><p className="truncate text-xs font-semibold">{item.guardian}</p><p className="truncate text-[10px] text-muted-foreground">{item.subject}</p></div></div><p className="ms-10 mt-1 line-clamp-3 text-[11px] text-foreground/80">{item.body}</p>
    </li>)}</ul>;
}
