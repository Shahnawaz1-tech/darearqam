import { useEffect, useMemo, useRef, useState, type ElementType } from 'react';
import { TellParents } from '@/components/attendance/tell-parents';
import { MobileAttendance } from '@/components/mobile/screens/MobileAttendance';
import { useIsMobile } from '@/hooks/use-mobile';
import { useTranslation } from 'react-i18next';
import { Head, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CalendarDays,
    Check,
    CheckCheck,
    CheckCircle2,
    ChevronDown,
    Clock3,
    Download,
    GraduationCap,
    Info,
    Loader2,
    SaveAll,
    Search,
    Trash2,
    UserCheck,
    Users,
    UsersRound,
    XCircle,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    destroy as destroyStudentAttendance,
    exportReport as exportAttendance,
    index as attendanceIndex,
    store as storeStudentAttendance,
} from '@/actions/App/Http/Controllers/Admin/AttendanceController';
import {
    destroy as destroyStaffAttendance,
    store as storeStaffAttendance,
} from '@/actions/App/Http/Controllers/Admin/StaffAttendanceController';

/* ── Types ──────────────────────────────────────────────────────────────── */
type AttendanceStatus = 'present' | 'absent' | 'late' | 'half_day' | 'leave' | 'excused';
type View = 'students' | 'staff';

interface StudentRow extends Record<string, unknown> {
    id: number;
    name: string;
    father_name: string | null;
    roll_number: string | null;
    admission_number: string | null;
    class_id: number;
    class_name: string | null;
    section_id: number | null;
    section_name: string | null;
    photo_url: string | null;
    status: AttendanceStatus | null;
    attendance_id: number | null;
    note: string | null;
    whatsapp: string | null;
}

interface StaffRow extends Record<string, unknown> {
    id: number;
    name: string;
    email: string;
    role: 'staff' | 'member';
    avatar_url: string | null;
    status: AttendanceStatus | null;
    attendance_id: number | null;
    note: string | null;
    check_in: string | null;
    check_out: string | null;
    marked_at: string | null;
}

interface ClassOption {
    id: number;
    name: string;
}

interface SectionOption {
    id: number;
    name: string;
    class_id: number;
}

interface ReportStudentOption {
    id: number;
    name: string;
    roll_number: string | null;
    admission_number: string | null;
    class_id: number;
}

interface AttendanceSummary {
    total: number;
    marked: number;
    unmarked: number;
    present: number;
    absent: number;
    late: number;
    half_day: number;
    leave: number;
    excused: number;
    percentage: number;
}

interface MonthlyDay {
    working: number;
    present: number;
    percentage: number;
}

interface Props extends Record<string, unknown> {
    students: StudentRow[];
    staff: StaffRow[];
    classes: ClassOption[];
    sections: SectionOption[];
    reportStudents: ReportStudentOption[];
    date: string;
    studentSummary: AttendanceSummary;
    staffSummary: AttendanceSummary;
    monthlySummary: Record<string, MonthlyDay>;
    filters: {
        date: string;
        class_id: string;
        section_id: string;
        view: View;
        session: string;
        role: string;
        search: string;
        date_from: string;
        date_to: string;
    };
}

/* ── Status config ───────────────────────────────────────────────────────── */
const STATUS_OPTIONS: {
    value: AttendanceStatus;
    label: string;
    selectedClass: string;
    idleClass: string;
}[] = [
    {
        value: 'present',
        label: 'Present',
        selectedClass: 'border-emerald-600 bg-emerald-600 text-white shadow-sm',
        idleClass: 'border-success-border bg-success-soft text-success-ink hover:border-emerald-400',
    },
    {
        value: 'absent',
        label: 'Absent',
        selectedClass: 'border-rose-600 bg-rose-600 text-white shadow-sm',
        idleClass: 'border-danger-border bg-danger-soft text-danger-ink hover:border-rose-400',
    },
    {
        value: 'late',
        label: 'Late',
        selectedClass: 'border-amber-500 bg-amber-500 text-amber-950 shadow-sm',
        idleClass: 'border-warning-border bg-warning-soft text-warning-ink hover:border-amber-400',
    },
    {
        value: 'half_day',
        label: 'Half Day',
        selectedClass: 'border-sky-600 bg-sky-600 text-white shadow-sm',
        idleClass: 'border-info-border bg-info-soft text-info-ink hover:border-sky-400',
    },
    {
        value: 'leave',
        label: 'Leave',
        selectedClass: 'border-violet-600 bg-violet-600 text-white shadow-sm',
        idleClass: 'border-iris-border bg-iris-soft text-iris-ink hover:border-violet-400',
    },
    {
        value: 'excused',
        label: 'Excused',
        selectedClass: 'border-slate-500 bg-slate-500 text-white shadow-sm',
        idleClass: 'border-border bg-muted text-foreground-secondary hover:border-border-strong',
    },
];

function statusBadgeClass(status: AttendanceStatus | null): string {
    switch (status) {
        case 'present':  return 'bg-success-soft text-success-ink ring-1 ring-success-border';
        case 'absent':   return 'bg-danger-soft text-danger-ink ring-1 ring-danger-border';
        case 'late':     return 'bg-warning-soft text-warning-ink ring-1 ring-warning-border';
        case 'half_day': return 'bg-info-soft text-info-ink ring-1 ring-info-border';
        case 'leave':    return 'bg-iris-soft text-iris-ink ring-1 ring-iris-border';
        case 'excused':  return 'bg-muted text-foreground-secondary ring-1 ring-border';
        default:         return 'bg-muted/50 text-foreground-faint ring-1 ring-border-subtle';
    }
}

/* ── Helpers ─────────────────────────────────────────────────────────────── */
function makeStatusMap<T extends { id: number; status: AttendanceStatus | null }>(
    people: T[],
): Record<number, AttendanceStatus | null> {
    return people.reduce<Record<number, AttendanceStatus | null>>((acc, p) => {
        acc[p.id] = p.status;
        return acc;
    }, {});
}

function initials(name: string): string {
    return name.trim().split(/\s+/).slice(0, 2).map(w => w[0] ?? '').join('').toLocaleUpperCase();
}

function collectErrorMessages(errors: object): string[] {
    return Object.values(errors).flatMap((v) => {
        if (typeof v === 'string') return [v];
        if (Array.isArray(v)) return v.filter((m): m is string => typeof m === 'string');
        if (typeof v === 'object' && v !== null) return collectErrorMessages(v);
        return [];
    });
}

function formatTime(iso: string | null): string {
    if (!iso) return '';
    try {
        return new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
    } catch {
        return iso;
    }
}

/* ── Sub-components ──────────────────────────────────────────────────────── */
function SummaryCard({
    label, count, icon: Icon, colorClass,
}: { label: string; count: number; icon: ElementType; colorClass: string }) {
    return (
        <div className="flex min-w-0 items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-sm sm:px-5 sm:py-4">
            <span className={`flex size-10 shrink-0 items-center justify-center rounded-xl bg-muted ${colorClass}`}>
                <Icon className="size-5" aria-hidden="true" />
            </span>
            <div className="min-w-0">
                <p className="truncate text-xs font-medium text-muted-foreground">{label}</p>
                <p className={`text-xl font-bold tabular-nums sm:text-2xl ${colorClass}`}>{count}</p>
            </div>
        </div>
    );
}

function PercentageRing({ pct }: { pct: number }) {
    const r = 20;
    const C = 2 * Math.PI * r;
    const dash = (pct / 100) * C;
    return (
        <svg width="52" height="52" viewBox="0 0 52 52" className="shrink-0 -rotate-90">
            <circle cx="26" cy="26" r={r} fill="none" stroke="currentColor" strokeWidth="4" className="text-muted" />
            <circle
                cx="26" cy="26" r={r} fill="none"
                stroke="currentColor" strokeWidth="4"
                strokeDasharray={`${dash} ${C}`}
                strokeLinecap="round"
                className={pct >= 75 ? 'text-success-ink' : pct >= 50 ? 'text-warning-ink' : 'text-danger-ink'}
            />
        </svg>
    );
}

function StatusPicker({
    name, value, onChange, disabled,
}: { name: string; value: AttendanceStatus | null; onChange: (s: AttendanceStatus) => void; disabled: boolean }) {
    return (
        <div className="grid grid-cols-3 gap-1 sm:flex sm:flex-wrap" role="group" aria-label={`Attendance status for ${name}`}>
            {STATUS_OPTIONS.map((opt) => (
                <button
                    key={opt.value}
                    type="button"
                    onClick={() => onChange(opt.value)}
                    disabled={disabled}
                    aria-pressed={value === opt.value}
                    className={`rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 ${
                        value === opt.value ? opt.selectedClass : opt.idleClass
                    }`}
                >
                    {opt.label}
                </button>
            ))}
        </div>
    );
}

function EmptyState({ title, detail }: { title: string; detail: string }) {
    return (
        <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
            <CheckCheck className="size-10 text-muted-foreground/30" aria-hidden="true" />
            <p className="text-sm font-semibold text-foreground-secondary">{title}</p>
            <p className="max-w-xs text-xs text-muted-foreground">{detail}</p>
        </div>
    );
}

/* ── Monthly heatmap ─────────────────────────────────────────────────────── */
function MonthlyHeatmap({
    summary, date,
}: { summary: Record<string, MonthlyDay>; date: string }) {
    const d       = new Date(date + 'T00:00:00');
    const year    = d.getFullYear();
    const month   = d.getMonth();
    const days    = new Date(year, month + 1, 0).getDate();
    const days_   = Array.from({ length: days }, (_, i) => {
        const dayStr = `${year}-${String(month + 1).padStart(2, '0')}-${String(i + 1).padStart(2, '0')}`;
        const info   = summary[dayStr];
        return { day: i + 1, dayStr, info };
    });

    function cellClass(info: MonthlyDay | undefined): string {
        if (!info) return 'bg-muted/40';
        if (info.percentage >= 90) return 'bg-spring-green-600';
        if (info.percentage >= 70) return 'bg-emerald-300';
        if (info.percentage >= 50) return 'bg-amber-400';
        if (info.percentage > 0)   return 'bg-rose-400';
        return 'bg-muted';
    }

    const monthName = d.toLocaleString('default', { month: 'long', year: 'numeric' });

    return (
        <div className="rounded-2xl border border-border bg-card p-4 shadow-sm">
            <p className="mb-3 text-sm font-semibold text-foreground">{monthName} Attendance Heat</p>
            <div className="grid grid-cols-7 gap-1">
                {['Su','Mo','Tu','We','Th','Fr','Sa'].map(d => (
                    <div key={d} className="text-center text-[10px] font-semibold text-muted-foreground pb-0.5">{d}</div>
                ))}
                {/* offset for first day */}
                {Array.from({ length: new Date(year, month, 1).getDay() }).map((_, i) => (
                    <div key={`pad-${i}`} />
                ))}
                {days_.map(({ day, dayStr, info }) => (
                    <div
                        key={dayStr}
                        title={info ? `${dayStr}: ${info.percentage}% (${info.present}/${info.working})` : dayStr}
                        className={`aspect-square rounded-sm ${cellClass(info)} cursor-default transition-transform hover:scale-110`}
                    >
                        <span className="flex h-full items-center justify-center text-[9px] font-bold text-white/80">{day}</span>
                    </div>
                ))}
            </div>
            <div className="mt-3 flex items-center gap-3 text-[10px] text-muted-foreground flex-wrap">
                <span className="flex items-center gap-1"><span className="size-2.5 rounded-sm bg-spring-green-600" /> ≥90%</span>
                <span className="flex items-center gap-1"><span className="size-2.5 rounded-sm bg-emerald-300" /> ≥70%</span>
                <span className="flex items-center gap-1"><span className="size-2.5 rounded-sm bg-amber-400" /> ≥50%</span>
                <span className="flex items-center gap-1"><span className="size-2.5 rounded-sm bg-rose-400" /> &lt;50%</span>
                <span className="flex items-center gap-1"><span className="size-2.5 rounded-sm bg-muted" /> No data</span>
            </div>
        </div>
    );
}

/* ── Main page ───────────────────────────────────────────────────────────── */
function AttendanceDesktop({
    students, staff, classes, sections, reportStudents, date,
    studentSummary, staffSummary, monthlySummary, filters,
}: Props) {
    const { errors } = usePage().props as unknown as { errors: Record<string, string> };
    const { t } = useTranslation();

    // ── Local state ───────────────────────────────────────────────────────
    const [view, setView]           = useState<View>(filters.view ?? 'students');
    const [session, setSession]     = useState(filters.session ?? 'morning');
    const [reportPeriod, setReportPeriod] = useState<'daily'|'weekly'|'monthly'>('daily');
    const [reportSession, setReportSession] = useState<'all'|'daily'|'morning'|'evening'>('all');
    const [reportStudentId, setReportStudentId] = useState('');
    const [search, setSearch]       = useState(filters.search ?? '');
    const [saving, setSaving]       = useState(false);
    const [deleting, setDeleting]   = useState(false);
    const [successMessage, setSuccessMessage] = useState<string | null>(null);
    const [studentStatus, setStudentStatus]   = useState<Record<number, AttendanceStatus | null>>(() => makeStatusMap(students));
    const [staffStatus, setStaffStatus]       = useState<Record<number, AttendanceStatus | null>>(() => makeStatusMap(staff));

    // Track original values so we know what changed
    const origStudentStatus = useRef<Record<number, AttendanceStatus | null>>(makeStatusMap(students));
    const origStaffStatus   = useRef<Record<number, AttendanceStatus | null>>(makeStatusMap(staff));

    // Re-sync when server data changes (after save)
    useEffect(() => {
        const newMap = makeStatusMap(students);
        setStudentStatus(newMap);
        origStudentStatus.current = newMap;
    }, [students]);

    useEffect(() => {
        const newMap = makeStatusMap(staff);
        setStaffStatus(newMap);
        origStaffStatus.current = newMap;
    }, [staff]);

    const busy = saving || deleting;

    const errorMessages = useMemo(() => collectErrorMessages(errors), [errors]);

    const studentHasChanges = useMemo(() =>
        students.some(s => studentStatus[s.id] !== origStudentStatus.current[s.id]),
    [students, studentStatus]);

    const staffHasChanges = useMemo(() =>
        staff.some(m => staffStatus[m.id] !== origStaffStatus.current[m.id]),
    [staff, staffStatus]);

    // ── Filtered lists ────────────────────────────────────────────────────
    const filteredStudents = useMemo(() => {
        if (!search.trim()) return students;
        const q = search.toLowerCase();
        return students.filter(s =>
            s.name.toLowerCase().includes(q) ||
            (s.roll_number ?? '').toLowerCase().includes(q) ||
            (s.admission_number ?? '').toLowerCase().includes(q) ||
            (s.class_name ?? '').toLowerCase().includes(q),
        );
    }, [students, search]);

    const filteredStaff = useMemo(() => {
        if (!search.trim()) return staff;
        const q = search.toLowerCase();
        return staff.filter(m =>
            m.name.toLowerCase().includes(q) ||
            m.email.toLowerCase().includes(q),
        );
    }, [staff, search]);

    const summary = view === 'students' ? studentSummary : staffSummary;

    // ── Navigation helper ─────────────────────────────────────────────────
    function visitAttendance(overrides: Record<string, string | number | undefined>) {
        router.get(
            attendanceIndex.url(),
            {
                date:       overrides.date       ?? filters.date,
                class_id:   overrides.class_id   ?? filters.class_id,
                section_id: overrides.section_id ?? filters.section_id,
                view:       overrides.view        ?? view,
                session:    overrides.session     ?? session,
                role:       overrides.role        ?? filters.role,
                search:     overrides.search      ?? '',
            } as Record<string, string>,
            { preserveScroll: true },
        );
    }

    // ── Save student attendance ───────────────────────────────────────────
    function saveStudents() {
        setSaving(true);
        setSuccessMessage(null);
        const attendance = students.map(s => ({
            student_id: s.id,
            class_id:   s.class_id,
            section_id: s.section_id ?? undefined,
            status:     studentStatus[s.id] ?? null,
            note:       undefined as string | undefined,
        }));
        router.post(
            storeStudentAttendance.url(),
            { date, session, attendance },
            {
                preserveScroll: true,
                onSuccess: () => setSuccessMessage('Attendance saved successfully.'),
                onFinish: () => setSaving(false),
            },
        );
    }

    // ── Save staff attendance ─────────────────────────────────────────────
    function saveStaff() {
        setSaving(true);
        setSuccessMessage(null);
        const attendance = staff.map(m => ({
            user_id:       m.id,
            status:        staffStatus[m.id] ?? null,
            role_snapshot: m.role,
            note:          undefined as string | undefined,
        }));
        router.post(
            storeStaffAttendance.url(),
            { date, session, attendance },
            {
                preserveScroll: true,
                onSuccess: () => setSuccessMessage('Staff attendance saved successfully.'),
                onFinish: () => setSaving(false),
            },
        );
    }

    // ── Delete helpers ────────────────────────────────────────────────────
    function deleteStudentAttendance(student: StudentRow) {
        if (student.attendance_id !== null && window.confirm(`Delete ${student.name}'s attendance for ${date}?`)) {
            setDeleting(true);
            setSuccessMessage(null);
            router.delete(
                destroyStudentAttendance.url({ attendance: student.attendance_id }),
                {
                    preserveScroll: true,
                    onSuccess: () => setSuccessMessage('Student attendance record deleted.'),
                    onFinish: () => setDeleting(false),
                },
            );
        }
    }

    function deleteStaffAttendance(member: StaffRow) {
        if (member.attendance_id !== null && window.confirm(`Delete ${member.name}'s attendance for ${date}?`)) {
            setDeleting(true);
            setSuccessMessage(null);
            router.delete(
                destroyStaffAttendance.url({ staffAttendance: member.attendance_id }),
                {
                    preserveScroll: true,
                    onSuccess: () => setSuccessMessage('Staff attendance record deleted.'),
                    onFinish: () => setDeleting(false),
                },
            );
        }
    }

    // ── Mark all helpers ──────────────────────────────────────────────────
    function markAllStudents(status: AttendanceStatus) {
        setStudentStatus(makeStatusMap(students.map(s => ({ ...s, status }))));
    }

    function markAllStaff(status: AttendanceStatus) {
        setStaffStatus(makeStatusMap(staff.map(m => ({ ...m, status }))));
    }

    // ── Export ────────────────────────────────────────────────────────────
    function reportRange(): { from: string; to: string } {
        const selected = new Date(`${date}T00:00:00`);
        const format = (value: Date) => `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}`;
        if (reportPeriod === 'daily') return { from: date, to: date };
        if (reportPeriod === 'monthly') return { from: format(new Date(selected.getFullYear(), selected.getMonth(), 1)), to: format(new Date(selected.getFullYear(), selected.getMonth() + 1, 0)) };
        const start = new Date(selected);
        start.setDate(start.getDate() - ((start.getDay() + 6) % 7));
        const end = new Date(start);
        end.setDate(end.getDate() + 6);
        return { from: format(start), to: format(end) };
    }

    function exportReport(format: 'csv'|'pdf') {
        const range = reportRange();
        const params = new URLSearchParams({
            date_from: range.from,
            date_to: range.to,
            session: reportSession,
            view: view === 'staff' ? 'staff' : 'students',
            format,
        });
        if (filters.class_id)   params.set('class_id', filters.class_id);
        if (filters.section_id) params.set('section_id', filters.section_id);
        if (view === 'students' && reportStudentId) params.set('student_id', reportStudentId);
        window.location.href = `${exportAttendance.url()}?${params.toString()}`;
    }

    return (
        <>
            <Head title="Attendance Management" />
            <main className="min-h-[calc(100svh-72px)] w-full bg-muted p-3 sm:p-4 lg:p-5">
                <div className="w-full space-y-5">

                    {/* ── Hero banner ─────────────────────────────────────── */}
                    <section className="overflow-hidden rounded-2xl bg-gradient-to-br from-plum-800 via-plum-700 to-plum-600 px-5 py-6 text-white shadow-lg sm:px-7 sm:py-7">
                        <div className="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                            <div>
                                <div className="mb-3 inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold text-emerald-50">
                                    <CheckCheck className="size-3.5" aria-hidden="true" />
                                    Morning & evening attendance
                                </div>
                                <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">Attendance Management</h1>
                                <p className="mt-1 max-w-2xl text-sm text-emerald-50/85">
                                    Mark morning and evening attendance separately for students, teachers, and staff.
                                </p>
                            </div>

                            {/* Controls */}
                            <div className="flex flex-wrap items-center gap-3">
                                {/* Date picker */}
                                <label className="flex h-11 items-center gap-2 rounded-xl border border-white/20 bg-white/10 px-3 focus-within:ring-2 focus-within:ring-white/60">
                                    <CalendarDays className="size-4 shrink-0 text-emerald-50" aria-hidden="true" />
                                    <Input
                                        type="date"
                                        value={date}
                                        onChange={(e) => { if (e.target.value) visitAttendance({ date: e.target.value }); }}
                                        aria-label="Select attendance date"
                                        disabled={busy}
                                        className="h-8 w-[145px] border-0 bg-transparent p-0 text-sm text-white scheme-dark shadow-none focus-visible:ring-0"
                                    />
                                </label>

                                {/* Attendance period */}
                                <select
                                    value={session}
                                    disabled={busy}
                                    onChange={(e) => { setSession(e.target.value); visitAttendance({ session: e.target.value }); }}
                                    aria-label="Attendance session"
                                    className="h-11 min-w-32 rounded-xl border border-white/20 bg-white/10 px-3 text-sm text-white"
                                >
                                    <option value="morning" className="text-foreground">Morning</option>
                                    <option value="evening" className="text-foreground">Evening</option>
                                    <option value="daily" className="text-foreground">Daily (legacy)</option>
                                </select>

                                {/* Class filter (students only) */}
                                {view === 'students' && (
                                    <select
                                        value={filters.class_id}
                                        disabled={busy}
                                        onChange={(e) => { setReportStudentId(''); visitAttendance({ class_id: e.target.value, section_id: '' }); }}
                                        aria-label="Filter by class"
                                        className="h-11 min-w-36 rounded-xl border border-white/20 bg-white/10 px-3 text-sm text-white"
                                    >
                                        <option value="" className="text-foreground">All classes</option>
                                        {classes.map(c => (
                                            <option key={c.id} value={c.id} className="text-foreground">{c.name}</option>
                                        ))}
                                    </select>
                                )}

                                {/* Section filter (students only, only when class selected) */}
                                {view === 'students' && sections.length > 0 && (
                                    <select
                                        value={filters.section_id}
                                        disabled={busy}
                                        onChange={(e) => visitAttendance({ section_id: e.target.value })}
                                        aria-label="Filter by section"
                                        className="h-11 min-w-32 rounded-xl border border-white/20 bg-white/10 px-3 text-sm text-white"
                                    >
                                        <option value="" className="text-foreground">All sections</option>
                                        {sections.map(s => (
                                            <option key={s.id} value={s.id} className="text-foreground">{s.name}</option>
                                        ))}
                                    </select>
                                )}

                                {/* Role filter (staff only) */}
                                {view === 'staff' && (
                                    <select
                                        value={filters.role}
                                        disabled={busy}
                                        onChange={(e) => visitAttendance({ role: e.target.value })}
                                        aria-label="Filter by role"
                                        className="h-11 min-w-36 rounded-xl border border-white/20 bg-white/10 px-3 text-sm text-white"
                                    >
                                        <option value="all" className="text-foreground">All roles</option>
                                        <option value="staff" className="text-foreground">Teachers</option>
                                        <option value="member" className="text-foreground">Admin staff</option>
                                    </select>
                                )}

                                {/* Export CSV */}
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="h-11 border-white/20 bg-white/10 text-white hover:bg-white/20"
                                    onClick={() => exportReport('csv')}
                                >
                                    <Download className="size-4" aria-hidden="true" />
                                    Export CSV
                                </Button>
                            </div>
                        </div>
                    </section>

                    {/* ── Error / success notifications ──────────────────── */}
                    {errorMessages.length > 0 && (
                        <div role="alert" className="flex items-start gap-3 rounded-xl border border-danger-border bg-danger-soft px-4 py-3 text-sm text-danger-ink">
                            <AlertCircle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                            <ul className="space-y-1">
                                {errorMessages.map((msg, i) => <li key={i}>{msg}</li>)}
                            </ul>
                        </div>
                    )}
                    {successMessage && (
                        <p role="status" aria-live="polite" className="rounded-xl border border-success-border bg-success-soft px-4 py-3 text-sm font-medium text-success-ink">
                            {successMessage}
                        </p>
                    )}

                    <section aria-labelledby="attendance-report-title" className="rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-5">
                        <div className="mb-4">
                            <h2 id="attendance-report-title" className="text-base font-bold text-foreground">{t('attendance.reports.title')}</h2>
                            <p className="mt-1 text-xs text-muted-foreground">{t('attendance.reports.description')}</p>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                            <label className="grid gap-1 text-xs font-semibold text-foreground-secondary">{t('attendance.reports.period')}
                                <select value={reportPeriod} onChange={(event) => setReportPeriod(event.target.value as 'daily'|'weekly'|'monthly')} className="h-10 rounded-lg border border-border bg-background px-3 text-sm font-normal">
                                    <option value="daily">{t('attendance.reports.daily')}</option><option value="weekly">{t('attendance.reports.weekly')}</option><option value="monthly">{t('attendance.reports.monthly')}</option>
                                </select>
                            </label>
                            <label className="grid gap-1 text-xs font-semibold text-foreground-secondary">{t('attendance.reports.session')}
                                <select value={reportSession} onChange={(event) => setReportSession(event.target.value as 'all'|'daily'|'morning'|'evening')} className="h-10 rounded-lg border border-border bg-background px-3 text-sm font-normal">
                                    <option value="all">{t('attendance.reports.allSessions')}</option><option value="morning">{t('attendance.reports.morning')}</option><option value="evening">{t('attendance.reports.evening')}</option><option value="daily">{t('attendance.reports.legacyDaily')}</option>
                                </select>
                            </label>
                            {view === 'students' && <label className="grid gap-1 text-xs font-semibold text-foreground-secondary">{t('attendance.reports.student')}
                                <select value={reportStudentId} onChange={(event) => setReportStudentId(event.target.value)} className="h-10 rounded-lg border border-border bg-background px-3 text-sm font-normal">
                                    <option value="">{t('attendance.reports.allStudents')}</option>
                                    {reportStudents.map((student) => <option key={student.id} value={student.id}>{student.name} · {student.roll_number ?? student.admission_number ?? '—'}</option>)}
                                </select>
                            </label>}
                            <div className="flex flex-wrap items-end gap-2 sm:col-span-2 xl:col-span-2">
                                <Button type="button" variant="outline" className="h-10 flex-1" onClick={() => exportReport('csv')}>
                                    <Download className="size-4" aria-hidden="true" /> {t('attendance.reports.excel')}
                                </Button>
                                <Button type="button" className="h-10 flex-1 bg-emerald-800 text-white hover:bg-emerald-900" onClick={() => exportReport('pdf')}>
                                    <Download className="size-4" aria-hidden="true" /> {t('attendance.reports.pdf')}
                                </Button>
                            </div>
                        </div>
                    </section>

                    {/* ── KPI summary cards ───────────────────────────────── */}
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                        <div className="col-span-2 sm:col-span-3 lg:col-span-2 rounded-2xl border border-border bg-card p-4 shadow-sm flex items-center gap-4">
                            <PercentageRing pct={summary.percentage} />
                            <div>
                                <p className="text-xs font-semibold text-muted-foreground">Attendance Rate</p>
                                <p className="text-3xl font-black text-foreground">{summary.percentage.toFixed(1)}%</p>
                                <p className="text-xs text-muted-foreground">{summary.marked} of {summary.total} marked</p>
                            </div>
                        </div>
                        <SummaryCard label="Present"  count={summary.present}  icon={CheckCircle2} colorClass="text-success-ink" />
                        <SummaryCard label="Absent"   count={summary.absent}   icon={XCircle}      colorClass="text-danger-ink" />
                        <SummaryCard label="Late"     count={summary.late}     icon={Clock3}       colorClass="text-warning-ink" />
                        <SummaryCard label="Unmarked" count={summary.unmarked} icon={Info}         colorClass="text-muted-foreground" />
                    </div>

                    {/* ── Main content area: roster + heatmap ─────────────── */}
                    <div className="grid grid-cols-1 gap-5 xl:grid-cols-4">
                        {/* Left: roster */}
                        <div className="xl:col-span-3 space-y-4">
                            {/* Tab switcher + search */}
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div className="inline-flex w-full rounded-xl border border-border bg-card p-1 shadow-sm sm:w-auto">
                                    <button
                                        type="button"
                                        onClick={() => { setView('students'); visitAttendance({ view: 'students' }); }}
                                        disabled={busy}
                                        aria-pressed={view === 'students'}
                                        className={`flex flex-1 items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition sm:flex-none ${
                                            view === 'students' ? 'bg-emerald-800 text-white shadow-sm' : 'text-foreground-tertiary hover:bg-muted'
                                        }`}
                                    >
                                        <GraduationCap className="size-4" aria-hidden="true" />
                                        Students
                                        <span className={`rounded-full px-2 py-0.5 text-xs ${view === 'students' ? 'bg-white/15 text-white' : 'bg-subtle text-foreground-tertiary'}`}>
                                            {students.length}
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => { setView('staff'); visitAttendance({ view: 'staff' }); }}
                                        disabled={busy}
                                        aria-pressed={view === 'staff'}
                                        className={`flex flex-1 items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition sm:flex-none ${
                                            view === 'staff' ? 'bg-emerald-800 text-white shadow-sm' : 'text-foreground-tertiary hover:bg-muted'
                                        }`}
                                    >
                                        <UsersRound className="size-4" aria-hidden="true" />
                                        Teachers &amp; Staff
                                        <span className={`rounded-full px-2 py-0.5 text-xs ${view === 'staff' ? 'bg-white/15 text-white' : 'bg-subtle text-foreground-tertiary'}`}>
                                            {staff.length}
                                        </span>
                                    </button>
                                </div>

                                <div className="flex items-center gap-2">
                                    <label className="relative block flex-1 sm:flex-none">
                                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-foreground-faint" aria-hidden="true" />
                                        <Input
                                            value={search}
                                            onChange={(e) => setSearch(e.target.value)}
                                            onKeyDown={(e) => { if (e.key === 'Enter') visitAttendance({ search }); }}
                                            placeholder={view === 'students' ? 'Name, roll no, class…' : 'Name or email…'}
                                            aria-label="Search"
                                            className="h-10 w-full pl-9 sm:w-56"
                                        />
                                    </label>
                                    {search && (
                                        <Button variant="ghost" size="sm" onClick={() => { setSearch(''); visitAttendance({ search: '' }); }}>
                                            Clear
                                        </Button>
                                    )}
                                </div>
                            </div>

                            {/* Roster card */}
                            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-sm">
                                {/* Quick mark toolbar */}
                                <div className="flex flex-col gap-3 border-b border-border-subtle p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="text-sm font-semibold text-foreground-secondary">Quick mark</span>
                                        <Button
                                            type="button" variant="outline" size="sm"
                                            disabled={busy || summary.total === 0}
                                            onClick={() => view === 'students' ? markAllStudents('present') : markAllStaff('present')}
                                            className="h-8 border-success-border bg-card text-success-ink hover:bg-success-soft"
                                        >
                                            <Check className="size-3.5" aria-hidden="true" />
                                            Mark all present
                                        </Button>
                                        <Button
                                            type="button" variant="outline" size="sm"
                                            disabled={busy || summary.total === 0}
                                            onClick={() => {
                                                if (window.confirm('Mark everyone absent? This will overwrite any existing marks.')) {
                                                    view === 'students' ? markAllStudents('absent') : markAllStaff('absent');
                                                }
                                            }}
                                            className="h-8 border-danger-border bg-card text-danger-ink hover:bg-danger-soft"
                                        >
                                            <XCircle className="size-3.5" aria-hidden="true" />
                                            Mark all absent
                                        </Button>
                                        {view === 'students' && (
                                            <TellParents students={students} date={date} session={filters.session ?? 'morning'} />
                                        )}
                                    </div>
                                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 px-1 text-xs text-muted-foreground">
                                        <span className="inline-flex items-center gap-1.5">
                                            <CheckCircle2 className="size-3.5 text-success-ink" aria-hidden="true" />
                                            {summary.marked} of {summary.total} marked
                                        </span>
                                        {summary.unmarked > 0 && (
                                            <span className="inline-flex items-center gap-1.5">
                                                <Info className="size-3.5 text-amber-500" aria-hidden="true" />
                                                {summary.unmarked} unmarked
                                            </span>
                                        )}
                                    </div>
                                </div>

                                {/* Roster rows */}
                                {view === 'students' ? (
                                    students.length === 0 ? (
                                        <EmptyState
                                            title="No students in this roster"
                                            detail="Choose a class or add active students."
                                        />
                                    ) : filteredStudents.length === 0 ? (
                                        <EmptyState title="No matching students" detail="Try a different name, roll number, or class." />
                                    ) : (
                                        <div className="divide-y divide-border-subtle">
                                            {filteredStudents.map((student) => (
                                                <div
                                                    key={student.id}
                                                    className="flex flex-col gap-3 p-4 transition-colors hover:bg-muted/40 sm:px-5 lg:flex-row lg:items-center lg:justify-between"
                                                >
                                                    {/* Identity */}
                                                    <div className="flex min-w-0 items-center gap-3">
                                                        {student.photo_url ? (
                                                            <img
                                                                src={student.photo_url}
                                                                alt={student.name}
                                                                className="size-11 shrink-0 rounded-xl object-cover"
                                                            />
                                                        ) : (
                                                            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-success-soft text-sm font-bold text-success-ink">
                                                                {initials(student.name)}
                                                            </span>
                                                        )}
                                                        <div className="min-w-0">
                                                            <p className="truncate font-semibold text-foreground">{student.name}</p>
                                                            <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                                                {student.roll_number ? `Roll ${student.roll_number}` : student.admission_number ? `Adm ${student.admission_number}` : 'No roll'}
                                                                {student.class_name ? ` · ${student.class_name}` : ''}
                                                                {student.section_name ? ` · ${student.section_name}` : ''}
                                                                {student.father_name ? ` · S/O ${student.father_name}` : ''}
                                                            </p>
                                                        </div>
                                                    </div>

                                                    {/* Status picker + delete */}
                                                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
                                                        {student.attendance_id !== null && studentStatus[student.id] !== null && (
                                                            <span className={`hidden lg:inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold ${statusBadgeClass(studentStatus[student.id] ?? null)}`}>
                                                                {STATUS_OPTIONS.find(o => o.value === studentStatus[student.id])?.label ?? 'Marked'}
                                                            </span>
                                                        )}
                                                        <StatusPicker
                                                            name={student.name}
                                                            value={studentStatus[student.id] ?? null}
                                                            onChange={(s) => setStudentStatus(cur => ({ ...cur, [student.id]: s }))}
                                                            disabled={busy}
                                                        />
                                                        {student.attendance_id !== null && (
                                                            <button
                                                                type="button"
                                                                onClick={() => deleteStudentAttendance(student)}
                                                                disabled={busy}
                                                                aria-label={`Delete ${student.name}'s attendance`}
                                                                className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-border px-3 text-xs font-semibold text-muted-foreground transition hover:border-danger-border hover:bg-danger-soft hover:text-danger-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-600"
                                                            >
                                                                <Trash2 className="size-3.5" aria-hidden="true" />
                                                                <span className="sm:hidden">Delete</span>
                                                            </button>
                                                        )}
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    )
                                ) : (
                                    // ── Staff view ──────────────────────────────
                                    staff.length === 0 ? (
                                        <EmptyState
                                            title="No teachers or staff found"
                                            detail="Add members with the staff or member role to manage their attendance here."
                                        />
                                    ) : filteredStaff.length === 0 ? (
                                        <EmptyState title="No matching team members" detail="Try another name or email address." />
                                    ) : (
                                        <div className="divide-y divide-border-subtle">
                                            {filteredStaff.map((member) => (
                                                <div
                                                    key={member.id}
                                                    className="flex flex-col gap-3 p-4 transition-colors hover:bg-muted/40 sm:px-5 lg:flex-row lg:items-center lg:justify-between"
                                                >
                                                    {/* Identity */}
                                                    <div className="flex min-w-0 items-center gap-3">
                                                        {member.avatar_url ? (
                                                            <img src={member.avatar_url} alt={member.name} className="size-11 shrink-0 rounded-xl object-cover" />
                                                        ) : (
                                                            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-iris-soft text-sm font-bold text-iris-ink">
                                                                {initials(member.name)}
                                                            </span>
                                                        )}
                                                        <div className="min-w-0">
                                                            <p className="truncate font-semibold text-foreground">{member.name}</p>
                                                            <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                                                {member.email}
                                                                <span className="px-1">·</span>
                                                                {member.role === 'staff' ? 'Teacher' : 'Admin staff'}
                                                                {member.check_in ? ` · In ${member.check_in}` : ''}
                                                                {member.check_out ? ` · Out ${member.check_out}` : ''}
                                                                {member.marked_at ? ` · Updated ${formatTime(member.marked_at)}` : ''}
                                                            </p>
                                                        </div>
                                                    </div>

                                                    {/* Status picker + delete */}
                                                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
                                                        <StatusPicker
                                                            name={member.name}
                                                            value={staffStatus[member.id] ?? null}
                                                            onChange={(s) => setStaffStatus(cur => ({ ...cur, [member.id]: s }))}
                                                            disabled={busy}
                                                        />
                                                        {member.attendance_id !== null && (
                                                            <button
                                                                type="button"
                                                                onClick={() => deleteStaffAttendance(member)}
                                                                disabled={busy}
                                                                aria-label={`Delete ${member.name}'s attendance`}
                                                                className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-border px-3 text-xs font-semibold text-muted-foreground transition hover:border-danger-border hover:bg-danger-soft hover:text-danger-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-600"
                                                            >
                                                                <Trash2 className="size-3.5" aria-hidden="true" />
                                                                <span className="sm:hidden">Delete</span>
                                                            </button>
                                                        )}
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    )
                                )}

                                {/* Footer / save button */}
                                <div className="flex flex-col gap-3 border-t border-border-subtle bg-muted/80 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                                    <p className="text-xs text-muted-foreground" aria-live="polite">
                                        {summary.marked} marked, {summary.unmarked} still need attendance for {date}.
                                    </p>
                                    <Button
                                        type="button"
                                        onClick={view === 'students' ? saveStudents : saveStaff}
                                        disabled={
                                            busy ||
                                            summary.total === 0 ||
                                            !(view === 'students' ? studentHasChanges : staffHasChanges)
                                        }
                                        className="h-10 w-full bg-emerald-800 text-white hover:bg-emerald-900 sm:w-auto"
                                    >
                                        {saving ? (
                                            <Loader2 className="size-4 animate-spin" aria-hidden="true" />
                                        ) : (
                                            <SaveAll className="size-4" aria-hidden="true" />
                                        )}
                                        {saving ? 'Saving…' : 'Save changes'}
                                    </Button>
                                </div>
                            </section>
                        </div>

                        {/* Right sidebar: heatmap + extra stats */}
                        <div className="space-y-5">
                            {/* Monthly heatmap */}
                            {view === 'students' && (
                                <MonthlyHeatmap summary={monthlySummary} date={date} />
                            )}

                            {/* Stats breakdown card */}
                            <div className="rounded-2xl border border-border bg-card p-4 shadow-sm">
                                <p className="mb-3 text-sm font-semibold text-foreground">Today's Breakdown</p>
                                <div className="space-y-2">
                                    {[
                                        { label: 'Present',  val: summary.present,  color: 'bg-spring-green-600' },
                                        { label: 'Absent',   val: summary.absent,   color: 'bg-rose-500' },
                                        { label: 'Late',     val: summary.late,     color: 'bg-amber-500' },
                                        { label: 'Half Day', val: summary.half_day, color: 'bg-sky-500' },
                                        { label: 'Leave',    val: summary.leave,    color: 'bg-violet-500' },
                                        { label: 'Excused',  val: summary.excused,  color: 'bg-slate-400' },
                                        { label: 'Unmarked', val: summary.unmarked, color: 'bg-muted-foreground/30' },
                                    ].map(({ label, val, color }) => (
                                        <div key={label} className="flex items-center gap-2">
                                            <span className={`size-2.5 shrink-0 rounded-full ${color}`} />
                                            <span className="flex-1 text-xs text-foreground-secondary">{label}</span>
                                            <span className="text-xs font-bold tabular-nums text-foreground">{val}</span>
                                            <span className="w-10 text-right text-xs text-muted-foreground">
                                                {summary.total > 0 ? `${Math.round((val / summary.total) * 100)}%` : '—'}
                                            </span>
                                        </div>
                                    ))}
                                </div>

                                {/* Progress bar */}
                                {summary.total > 0 && (
                                    <div className="mt-4 overflow-hidden rounded-full bg-muted" style={{ height: 8 }}>
                                        {[
                                            { val: summary.present,  color: 'bg-spring-green-600' },
                                            { val: summary.late,     color: 'bg-amber-500' },
                                            { val: summary.half_day, color: 'bg-sky-500' },
                                            { val: summary.leave,    color: 'bg-violet-500' },
                                            { val: summary.excused,  color: 'bg-slate-400' },
                                            { val: summary.absent,   color: 'bg-rose-500' },
                                        ].filter(x => x.val > 0).map(({ val, color }, i) => (
                                            <div
                                                key={i}
                                                className={`inline-block h-full ${color}`}
                                                style={{ width: `${(val / summary.total) * 100}%` }}
                                            />
                                        ))}
                                    </div>
                                )}
                            </div>

                            {/* Quick navigation */}
                            <div className="rounded-2xl border border-border bg-card p-4 shadow-sm">
                                <p className="mb-3 text-sm font-semibold text-foreground">Quick Links</p>
                                <div className="space-y-2">
                                    <a
                                        href={`/admin/attendance?date=${date}&view=students`}
                                        className="flex items-center gap-2 rounded-lg p-2 text-xs font-medium text-foreground-secondary transition hover:bg-muted"
                                    >
                                        <GraduationCap className="size-4 text-success-ink" /> Student Attendance
                                    </a>
                                    <a
                                        href={`/admin/attendance?date=${date}&view=staff&role=staff`}
                                        className="flex items-center gap-2 rounded-lg p-2 text-xs font-medium text-foreground-secondary transition hover:bg-muted"
                                    >
                                        <UserCheck className="size-4 text-iris-ink" /> Teacher Attendance
                                    </a>
                                    <a
                                        href={`/admin/attendance?date=${date}&view=staff&role=member`}
                                        className="flex items-center gap-2 rounded-lg p-2 text-xs font-medium text-foreground-secondary transition hover:bg-muted"
                                    >
                                        <Users className="size-4 text-warning-ink" /> Admin Staff Attendance
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </>
    );
}

export default function AttendancePage(props: Props) {
    const isMobile = useIsMobile();

    if (isMobile && props.filters.view !== 'staff') {
        return (
            <MobileAttendance
                students={props.students}
                classes={props.classes}
                date={props.date}
                summary={props.studentSummary}
                filters={props.filters}
            />
        );
    }

    return <AttendanceDesktop {...props} />;
}
