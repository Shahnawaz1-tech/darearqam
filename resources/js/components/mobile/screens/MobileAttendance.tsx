import { Head, router } from '@inertiajs/react';
import { CalendarDays, Check, ChevronDown, Search } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import {
    index as attendanceIndex,
    store as storeStudentAttendance,
} from '@/actions/App/Http/Controllers/Admin/AttendanceController';
import { TellParents } from '@/components/attendance/tell-parents';
import { MobileAttendanceRow } from '@/components/mobile/MobileAttendanceRow';
import { MobilePageHeader } from '@/components/mobile/MobilePageHeader';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Status = 'present' | 'absent' | 'late' | 'half_day' | 'leave' | 'excused';

export interface MobileAttendanceStudent {
    id: number;
    name: string;
    roll_number: string | null;
    class_id: number;
    section_id: number | null;
    photo_url: string | null;
    status: Status | null;
    father_name: string | null;
    class_name: string | null;
    section_name: string | null;
    whatsapp: string | null;
}

type Props = {
    students: MobileAttendanceStudent[];
    classes: { id: number; name: string }[];
    date: string;
    summary: { total: number; present: number; absent: number; unmarked: number; percentage: number };
    filters: { date: string; class_id: string; section_id: string; session: string };
};

const toMap = (rows: MobileAttendanceStudent[]) =>
    Object.fromEntries(rows.map((row) => [row.id, row.status])) as Record<number, Status | null>;

export function MobileAttendance({ students, classes, date, summary, filters }: Props) {
    const { t, n } = useI18n();
    const [tab, setTab] = useState<'students' | 'summary'>('students');
    const [search, setSearch] = useState('');
    const [saving, setSaving] = useState(false);
    const [statuses, setStatuses] = useState(() => toMap(students));
    const original = useRef(toMap(students));
    const session = filters.session || 'morning';

    // Re-sync after a save or when filters change the student list.
    useEffect(() => {
        const next = toMap(students);
        setStatuses(next);
        original.current = next;
    }, [students]);

    const visible = useMemo(() => {
        const q = search.trim().toLowerCase();

        return q
            ? students.filter((s) => s.name.toLowerCase().includes(q) || (s.roll_number ?? '').toLowerCase().includes(q))
            : students;
    }, [students, search]);

    const dirty = students.some((s) => statuses[s.id] !== original.current[s.id]);

    function visit(overrides: Record<string, string>) {
        router.get(
            attendanceIndex.url(),
            { date, class_id: filters.class_id, section_id: filters.section_id, session, view: 'students', ...overrides },
            { preserveScroll: true, preserveState: false },
        );
    }

    function save() {
        setSaving(true);
        // Same payload and endpoint as the desktop page, so server-side
        // duplicate prevention (one record per student/date/session) applies.
        router.post(
            storeStudentAttendance.url(),
            {
                date,
                session,
                attendance: students.map((s) => ({
                    student_id: s.id,
                    class_id: s.class_id,
                    section_id: s.section_id ?? undefined,
                    status: statuses[s.id] ?? null,
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => toast.success(t('mobile.attendanceSaved')),
                onError: () => toast.error(t('mobile.attendanceFailed')),
                onFinish: () => setSaving(false),
            },
        );
    }

    const field =
        'relative flex h-12 items-center gap-3 rounded-xl border border-border bg-card px-3 shadow-sm';

    return (
        <>
            <Head title={t('mobile.attendance')} />
            <MobilePageHeader
                title={t('mobile.attendance')}
                leading="history"
                action={<CalendarDays className="size-6" aria-hidden />}
            />
            <div className="space-y-3 p-4 pb-28">
                <div className="grid grid-cols-2 gap-2" role="tablist">
                    {(['students', 'summary'] as const).map((key) => (
                        <button
                            key={key}
                            type="button"
                            role="tab"
                            aria-selected={tab === key}
                            onClick={() => setTab(key)}
                            className={cn(
                                'h-11 rounded-xl text-sm font-semibold',
                                tab === key ? 'bg-plum text-white' : 'bg-plum-50 text-foreground-secondary',
                            )}
                        >
                            {key === 'students' ? t('mobile.students') : t('mobile.summary')}
                        </button>
                    ))}
                </div>

                <label className={field}>
                    <CalendarDays className="size-5 text-plum" aria-hidden />
                    <span className="sr-only">{t('mobile.date')}</span>
                    <input
                        type="date"
                        value={date}
                        onChange={(event) => event.target.value && visit({ date: event.target.value })}
                        className="min-w-0 flex-1 bg-transparent text-sm font-medium outline-none"
                    />
                </label>
                <label className={field}>
                    <span className="sr-only">{t('mobile.selectClass')}</span>
                    <select
                        value={filters.class_id}
                        onChange={(event) => visit({ class_id: event.target.value, section_id: '' })}
                        className="min-w-0 flex-1 appearance-none bg-transparent text-sm font-medium outline-none"
                    >
                        <option value="">{t('mobile.selectClass')}</option>
                        {classes.map((c) => (
                            <option key={c.id} value={c.id}>{c.name}</option>
                        ))}
                    </select>
                    <ChevronDown className="pointer-events-none size-4 text-foreground-faint" aria-hidden />
                </label>
                <div className="flex gap-2">
                    {(['morning', 'evening'] as const).map((s) => (
                        <button
                            key={s}
                            type="button"
                            onClick={() => visit({ session: s })}
                            className={cn(
                                'flex-1 rounded-xl border px-3 py-2 text-sm font-semibold',
                                session === s ? 'border-plum bg-plum-100 text-plum' : 'border-border bg-card',
                            )}
                        >
                            {t(s === 'morning' ? 'attendance.reports.morning' : 'attendance.reports.evening')}
                        </button>
                    ))}
                </div>

                {tab === 'summary' ? (
                    <div className="grid grid-cols-2 gap-3">
                        {[
                            { label: t('mobile.presentCount'), value: summary.present, tone: 'bg-spring-green-100 text-spring-green-600' },
                            { label: t('mobile.absentCount'), value: summary.absent, tone: 'bg-danger-soft text-danger-ink' },
                            { label: t('mobile.unmarked'), value: summary.unmarked, tone: 'bg-plum-100 text-plum' },
                            { label: t('mobile.attendance'), value: `${n(Math.round(summary.percentage))}%`, tone: 'bg-plum-100 text-plum' },
                        ].map((item) => (
                            <div key={item.label} className={cn('rounded-2xl p-4 text-center shadow-sm', item.tone)}>
                                <p className="text-2xl font-bold">{typeof item.value === 'number' ? n(item.value) : item.value}</p>
                                <p className="text-xs font-medium">{item.label}</p>
                            </div>
                        ))}
                    </div>
                ) : (
                    <>
                        <label className={cn(field, 'h-11')}>
                            <Search className="size-4 text-foreground-faint" aria-hidden />
                            <input
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder={t('mobile.searchStudents')}
                                className="min-w-0 flex-1 bg-transparent text-sm outline-none"
                            />
                        </label>
                        <TellParents students={students} date={date} session={session} className="h-11 w-full" />
                        {visible.length === 0 ? (
                            <p className="rounded-xl bg-card p-6 text-center text-sm text-foreground-tertiary shadow-sm">
                                {students.length === 0 && !filters.class_id ? t('mobile.noClassSelected') : t('mobile.noStudents')}
                            </p>
                        ) : (
                            <div className="space-y-2">
                                {visible.map((student) => (
                                    <MobileAttendanceRow
                                        key={student.id}
                                        name={student.name}
                                        roll={student.roll_number}
                                        photo={student.photo_url}
                                        value={statuses[student.id] === 'present' || statuses[student.id] === 'absent' ? (statuses[student.id] as 'present' | 'absent') : null}
                                        disabled={saving}
                                        onChange={(value) => setStatuses((current) => ({ ...current, [student.id]: value }))}
                                    />
                                ))}
                            </div>
                        )}
                    </>
                )}
            </div>

            {tab === 'students' && students.length > 0 && (
                <div className="fixed inset-x-0 bottom-[calc(4.25rem+env(safe-area-inset-bottom))] z-30 bg-gradient-to-t from-butter-cream-100 via-butter-cream-100 to-transparent px-4 pt-4 pb-2">
                    <button
                        type="button"
                        onClick={save}
                        disabled={saving || !dirty}
                        className="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-plum font-semibold text-white shadow-lg disabled:opacity-60"
                    >
                        <Check className="size-5" aria-hidden />
                        {saving ? t('mobile.saving') : t('mobile.saveAttendance')}
                    </button>
                </div>
            )}
        </>
    );
}
