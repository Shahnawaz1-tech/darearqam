import { router } from '@inertiajs/react';
import {
    BookOpen,
    CalendarDays,
    CheckCircle2,
    Download,
    FileText,
    GraduationCap,
    MessageCircle,
    Send,
    Users,
    Wallet,
    BookMarked,
    Hash,
    User,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import type { StudentCopy } from '@/components/student/copy';
import { timetable } from '@/routes/student';
import { useI18n } from '@/lib/i18n';

type Course = {
    id: number;
    title: string;
    teacher: string;
    progress: number;
    tags: string[];
    cover: string | null;
};
type Slot = {
    id: number;
    subject: string;
    topic: string;
    teacher: string;
    startsAt: string;
    endsAt: string;
    room: string;
    liveUrl: string | null;
    isPast: boolean;
    minutesUntil: number;
};
type Homework = {
    id: number;
    title: string;
    description: string;
    course: string;
    dueAt: string | null;
    status: string;
    attachment: string | null;
    submissionText: string | null;
    submissionFile: string | null;
    feedback: string | null;
    marks: number | null;
    totalMarks: number | null;
    overdue: boolean;
};
type ThreadItem = {
    id: number;
    title: string;
    tag: string;
    author: string;
    createdAt: string;
    messages: {
        id: number;
        author: string;
        body: string;
        tag: string;
        createdAt: string;
    }[];
};
type ExamResult = {
    exam: string;
    date: string | null;
    marks: number;
    total: number;
    percent: number;
    grade: string;
    examId: number;
    subjects: { name: string; marks: number; total: number }[];
} | null;
type ExamItem = {
    id: number;
    title: string;
    date: string | null;
    subject: string | null;
    time: string | null;
    hall: string | null;
};
type HifzItem = {
    id: number;
    date: string;
    type: string;
    from: string;
    to: string;
    rating: string | null;
    remarks: string | null;
    teacher: string;
};
type ResourceItem = {
    id: number;
    category: string;
    title: string;
    url: string;
};
type WeeklySlot = {
    id: number;
    weekday: number;
    subject: string;
    teacher: string;
    startsAt: string;
    endsAt: string;
    room: string;
    liveUrl: string | null;
};

const panel =
    'rounded-xl border border-[var(--student-border)] bg-[var(--student-card)] p-4 shadow-[var(--student-shadow)] sm:p-5';
/** The page's own language, for dates and times. */
const pageDateTag = () => {
    const lang = typeof document === 'undefined' ? 'en' : document.documentElement.lang;

    return lang === 'ur' || lang === 'ar' ? `${lang}-PK` : 'en-PK';
};
const dateText = (value: string | null, locale = pageDateTag()) =>
    value
        ? new Intl.DateTimeFormat(locale, {
              day: 'numeric',
              month: 'short',
              numberingSystem: 'latn',
          }).format(new Date(value))
        : '—';
const timeText = (value: string) =>
    new Intl.DateTimeFormat(pageDateTag(), {
        hour: 'numeric',
        minute: '2-digit',
        numberingSystem: 'latn',
    }).format(new Date(value));

export function SectionTitle({
    children,
    action,
}: {
    children: string;
    action?: React.ReactNode;
}) {
    return (
        <div className="mb-4 flex items-center justify-between gap-3">
            <h2 className="text-base font-bold text-foreground sm:text-lg">
                {children}
            </h2>
            {action}
        </div>
    );
}

export function KpiCard({
    label,
    value,
    detail,
    Icon,
    tone,
    trend,
}: {
    label: string;
    value: string | number;
    detail: string;
    Icon: typeof GraduationCap;
    tone: 'brand' | 'ok' | 'warn' | 'info';
    trend?: string;
}) {
    const color = {
        brand: 'var(--brand)',
        ok: 'var(--ok)',
        warn: 'var(--warn)',
        info: 'var(--info)',
    }[tone];
    return (
        <article className={`${panel} flex min-h-[104px] items-center gap-3`}>
            <span
                className="flex size-12 shrink-0 items-center justify-center rounded-full text-white sm:size-14"
                style={{ backgroundColor: color }}
            >
                <Icon className="size-6 sm:size-7" aria-hidden="true" />
            </span>
            <div className="min-w-0">
                <p className="text-xs font-medium text-muted-foreground sm:text-sm">
                    {label}
                </p>
                <p
                    className="text-xl leading-tight font-bold text-foreground sm:text-2xl"
                    dir="ltr"
                >
                    {value}
                </p>
                <p className="truncate text-[11px]" style={{ color }}>
                    {trend ?? detail}
                </p>
            </div>
        </article>
    );
}

export function CourseGrid({ items, t }: { items: Course[]; t: StudentCopy }) {
    if (!items.length)
        return (
            <p className="py-12 text-center text-sm text-muted-foreground">
                {t.emptyCourses}
            </p>
        );
    return (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {items.map((course) => (
                <article
                    key={course.id}
                    className="overflow-hidden rounded-xl border border-[var(--student-border)] bg-card"
                >
                    <div
                        className="relative flex h-32 items-center justify-center overflow-hidden bg-[var(--brand-soft)]"
                        style={{
                            background: course.cover
                                ? undefined
                                : `linear-gradient(135deg, var(--brand-soft), #fff)`,
                        }}
                    >
                        {course.cover ? (
                            <img
                                src={course.cover}
                                alt=""
                                className="size-full object-cover"
                            />
                        ) : (
                            <div className="flex size-16 items-center justify-center rounded-2xl bg-brand text-white">
                                <BookOpen className="size-8" />
                            </div>
                        )}
                        <span
                            className="absolute end-0 top-3 rounded-s-full bg-brand px-3 py-1 text-xs font-bold text-white"
                            dir="ltr"
                        >
                            {course.progress}%
                        </span>
                        <span className="absolute inset-x-3 bottom-0 h-1.5 overflow-hidden rounded-full bg-white/60">
                            <span
                                className="block h-full rounded-full bg-[var(--ok)]"
                                style={{
                                    width: `${Math.min(100, course.progress)}%`,
                                }}
                            />
                        </span>
                    </div>
                    <div className="p-3.5">
                        <h3 className="line-clamp-2 min-h-10 text-sm font-semibold text-foreground">
                            {course.title}
                        </h3>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {t.teacher}: {course.teacher || '—'}
                        </p>
                        <div className="mt-3 flex min-h-6 flex-wrap gap-1.5">
                            {course.tags.slice(0, 3).map((tag, i) => (
                                <span
                                    key={`${tag}-${i}`}
                                    className={`rounded-full px-2 py-0.5 text-[10px] ${i % 2 ? 'bg-success-soft text-success-ink' : 'bg-[var(--brand-soft)] text-[var(--brand)]'}`}
                                >
                                    {tag}
                                </span>
                            ))}
                        </div>
                        <a
                            href={timetable.url()}
                            className="mt-3 flex h-9 w-full items-center justify-center rounded-md border border-[var(--brand)] text-xs font-semibold text-[var(--brand)] hover:bg-brand hover:text-white"
                        >
                            {t.continue}
                        </a>
                    </div>
                </article>
            ))}
        </div>
    );
}

// ─── SubjectGrid ─────────────────────────────────────────────────────────────

type SubjectItem = {
    id: number;
    name: string;
    code: string;
    description: string;
    status: string;
    totalMarks: number;
    passingMarks: number;
    teacher: string;
};

export function SubjectGrid({
    items,
    className: darjaName,
    t,
}: {
    items: SubjectItem[];
    className: string;
    t: StudentCopy;
}) {
    const [expanded, setExpanded] = useState<number | null>(null);

    if (!darjaName) {
        return (
            <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-muted py-16 text-center">
                <span className="mb-4 flex size-14 items-center justify-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
                    <BookMarked className="size-7" aria-hidden="true" />
                </span>
                <p className="text-sm font-semibold text-foreground">
                    {t.noClass}
                </p>
            </div>
        );
    }

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-center gap-3 rounded-xl border border-[var(--student-border)] bg-[var(--brand-soft)] px-4 py-3">
                <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand text-white">
                    <GraduationCap className="size-5" aria-hidden="true" />
                </span>
                <div className="min-w-0 flex-1">
                    <p className="text-xs font-medium text-muted-foreground">
                        {t.learningPath}
                    </p>
                    <p className="text-sm font-bold text-foreground">
                        {darjaName}
                    </p>
                </div>
                <span className="rounded-full bg-brand px-3 py-1 text-xs font-bold text-white">
                    {items.length} {t.totalSubjects}
                </span>
            </div>

            {items.length ? (
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    {items.map((subject) => (
                        <article
                            key={subject.id}
                            className="flex flex-col rounded-xl border border-[var(--student-border)] bg-card shadow-[var(--student-shadow)] transition-shadow hover:shadow-md"
                        >
                            <div className="flex items-start gap-3 p-4">
                                <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[var(--brand-soft)] text-[var(--brand)]">
                                    <BookOpen
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                </span>
                                <div className="min-w-0 flex-1">
                                    <h3 className="text-sm font-semibold text-foreground">
                                        {subject.name}
                                    </h3>
                                    {subject.code && (
                                        <span className="mt-1 inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[10px] font-medium text-foreground/80">
                                            <Hash
                                                className="size-2.5"
                                                aria-hidden="true"
                                            />
                                            {subject.code}
                                        </span>
                                    )}
                                    <span className="mt-1 inline-flex rounded-full bg-success-soft px-2 py-0.5 text-[10px] font-medium text-success-ink">
                                        {subject.status === 'active'
                                            ? t.subjectActive
                                            : subject.status}
                                    </span>
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-px border-t border-border bg-muted">
                                <div className="bg-card px-4 py-2">
                                    <p className="text-[10px] text-muted-foreground">
                                        {t.teacher}
                                    </p>
                                    <p className="flex items-center gap-1 truncate text-xs font-medium text-foreground">
                                        <User
                                            className="size-3 shrink-0 text-muted-foreground"
                                            aria-hidden="true"
                                        />
                                        {subject.teacher || '—'}
                                    </p>
                                </div>
                                <div className="bg-card px-4 py-2">
                                    <p className="text-[10px] text-muted-foreground">
                                        {t.subjectMarks}
                                    </p>
                                    <p
                                        className="text-xs font-medium text-foreground"
                                        dir="ltr"
                                    >
                                        {subject.totalMarks} /{' '}
                                        {subject.passingMarks}
                                    </p>
                                </div>
                            </div>

                            {subject.description && (
                                <div className="border-t border-border px-4 py-3">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setExpanded(
                                                expanded === subject.id
                                                    ? null
                                                    : subject.id,
                                            )
                                        }
                                        className="text-[11px] font-semibold text-[var(--brand)] hover:underline"
                                    >
                                        {expanded === subject.id
                                            ? '▲ ' + t.subjectDesc
                                            : '▼ ' + t.subjectDesc}
                                    </button>
                                    {expanded === subject.id && (
                                        <p className="mt-2 text-xs leading-relaxed text-foreground/80">
                                            {subject.description}
                                        </p>
                                    )}
                                </div>
                            )}
                        </article>
                    ))}
                </div>
            ) : (
                <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-muted py-12 text-center">
                    <BookMarked
                        className="mb-3 size-8 text-[var(--brand)]"
                        aria-hidden="true"
                    />
                    <p className="text-sm font-semibold text-foreground">
                        {t.noSubjects}
                    </p>
                </div>
            )}
        </div>
    );
}

export function UpcomingClasses({
    items,
    t,
}: {
    items: Slot[];
    t: StudentCopy;
}) {
    if (!items.length)
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                {t.noClasses}
            </p>
        );
    return (
        <ul className="divide-y divide-border">
            {items.map((item) => (
                <li
                    key={item.id}
                    className="flex items-center gap-3 py-3 first:pt-0 last:pb-0"
                >
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[var(--brand-soft)] text-[var(--brand)]">
                        <BookOpen className="size-4" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-semibold">
                            {item.subject || '—'}
                        </p>
                        <p className="truncate text-[11px] text-muted-foreground">
                            {item.topic || item.teacher || '—'}
                        </p>
                        <p
                            className="mt-0.5 text-[10px] text-muted-foreground"
                            dir="ltr"
                        >
                            {timeText(item.startsAt)} – {timeText(item.endsAt)}
                        </p>
                    </div>
                    {item.isPast ? (
                        <span className="text-[10px] text-muted-foreground">
                            {t.past}
                        </span>
                    ) : item.liveUrl ? (
                        <a
                            href={item.liveUrl}
                            target="_blank"
                            rel="noreferrer"
                            className="rounded-md bg-brand px-2.5 py-1.5 text-[10px] font-semibold text-white"
                        >
                            {t.join}
                        </a>
                    ) : (
                        <span className="rounded-full bg-muted px-2 py-1 text-[10px] text-foreground/80">
                            {t.room} {item.room || '—'}
                        </span>
                    )}
                </li>
            ))}
        </ul>
    );
}

export function WeeklyTimetable({
    items,
    lang,
    t,
}: {
    items: WeeklySlot[];
    lang: 'ur' | 'en' | 'ar';
    t: StudentCopy;
}) {
    if (!items.length)
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                {t.noClasses}
            </p>
        );

    const locale = lang === 'ur' ? 'ur-PK' : lang === 'ar' ? 'ar-SA' : 'en-PK';
    const days = new Map<number, typeof items>();

    for (const item of items) {
        days.set(item.weekday, [...(days.get(item.weekday) ?? []), item]);
    }

    return (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            {Array.from(days.entries()).map(([weekday, slots]) => {
                const day = new Intl.DateTimeFormat(locale, {
                    weekday: 'long',
                    timeZone: 'UTC',
                }).format(new Date(Date.UTC(2024, 0, 7 + weekday)));

                return (
                    <section
                        key={weekday}
                        className="rounded-xl border border-border bg-card p-4"
                    >
                        <h3 className="mb-2 border-b border-border pb-2 text-sm font-bold text-foreground">
                            {day}
                        </h3>
                        <ul className="divide-y divide-border">
                            {slots.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center gap-3 py-3 last:pb-0"
                                >
                                    <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-[var(--brand-soft)] text-[var(--brand)]">
                                        <BookOpen className="size-4" />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-sm font-semibold">
                                            {item.subject || '—'}
                                        </p>
                                        <p className="truncate text-[11px] text-muted-foreground">
                                            {item.teacher || '—'} · {t.room}{' '}
                                            {item.room || '—'}
                                        </p>
                                        <p
                                            className="mt-0.5 text-[10px] text-muted-foreground"
                                            dir="ltr"
                                        >
                                            {timeText(item.startsAt)} –{' '}
                                            {timeText(item.endsAt)}
                                        </p>
                                    </div>
                                    {item.liveUrl && (
                                        <a
                                            href={item.liveUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="rounded-md bg-brand px-2.5 py-1.5 text-[10px] font-semibold text-white"
                                        >
                                            {t.join}
                                        </a>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                );
            })}
        </div>
    );
}

export function HomeworkList({
    items,
    t,
}: {
    items: Homework[];
    t: StudentCopy;
}) {
    const [selected, setSelected] = useState<Homework | null>(null);
    const [text, setText] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [busy, setBusy] = useState(false);
    const [refused, setRefused] = useState<string>();
    const statusLabel = (status: string) =>
        ({
            pending: t.pending,
            submitted: t.submitted,
            late: t.late,
            graded: t.graded,
        })[status] ?? status;
    function submit(event: FormEvent) {
        event.preventDefault();
        if (!selected || (!text.trim() && !file)) return;
        setBusy(true);
        router.post(
            `/student/homework/${selected.id}/submit`,
            { text, file },
            {
                forceFormData: true,
                preserveScroll: true,
                // Refused: the window stays open, so that nothing written is lost.
                onError: (errors) => setRefused(Object.values(errors)[0]),
                onSuccess: () => {
                    setSelected(null);
                    setText('');
                    setFile(null);
                },
                onFinish: () => setBusy(false),
            },
        );
    }
    return (
        <>
            {!items.length ? (
                <p className="py-8 text-center text-sm text-muted-foreground">
                    {t.noHomework}
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {items.map((item) => (
                        <li
                            key={item.id}
                            className="flex items-start gap-3 py-3 first:pt-0 last:pb-0"
                        >
                            <span
                                className={`mt-0.5 flex size-5 shrink-0 items-center justify-center rounded border ${item.status === 'graded' ? 'border-[var(--ok)] bg-[var(--ok)] text-white' : 'border-border'}`}
                            >
                                {item.status === 'graded' && (
                                    <CheckCircle2 className="size-4" />
                                )}
                            </span>
                            <div className="min-w-0 flex-1">
                                <p
                                    className={`text-sm font-medium ${item.status === 'graded' ? 'text-muted-foreground line-through' : 'text-foreground'}`}
                                >
                                    {item.title}
                                </p>
                                <p className="text-[11px] text-muted-foreground">
                                    {item.course || '—'} · {t.due}:{' '}
                                    {dateText(item.dueAt)}
                                </p>
                                {item.description && (
                                    <p className="mt-1 line-clamp-3 text-xs break-words whitespace-pre-line text-foreground/80">
                                        {item.description}
                                    </p>
                                )}
                                {item.marks !== null && (
                                    <p className="mt-1 text-xs font-semibold text-[var(--ok)]">
                                        {t.graded}:{' '}
                                        <bdi>
                                            {item.marks}
                                            {item.totalMarks !== null &&
                                                ` / ${item.totalMarks}`}
                                        </bdi>
                                    </p>
                                )}
                                {item.feedback && (
                                    <p className="mt-1 text-xs break-words text-foreground/80">
                                        {t.teacherNote}:{' '}
                                        <bdi>{item.feedback}</bdi>
                                    </p>
                                )}
                                <p className="flex flex-wrap gap-x-4">
                                    {item.attachment && (
                                        <a
                                            href={item.attachment}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="mt-1 text-xs font-medium text-[var(--brand)] underline"
                                        >
                                            {t.openFile}
                                        </a>
                                    )}
                                    {item.submissionFile && (
                                        <a
                                            href={item.submissionFile}
                                            className="mt-1 text-xs font-medium text-[var(--brand)] underline"
                                        >
                                            {t.myFile}
                                        </a>
                                    )}
                                </p>
                            </div>
                            <span
                                className={`shrink-0 rounded-full px-2 py-1 text-[10px] ${item.status === 'graded' || item.status === 'submitted' ? 'bg-success-soft text-success-ink' : item.status === 'late' || item.overdue ? 'bg-danger-soft text-danger-ink' : 'bg-warning-soft text-warning-ink'}`}
                            >
                                {statusLabel(item.status)}
                            </span>
                            {item.status !== 'graded' && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSelected(item);
                                        setText(item.submissionText ?? '');
                                        setFile(null);
                                        setRefused(undefined);
                                    }}
                                    className="rounded-md p-1 text-[var(--brand)] hover:bg-[var(--brand-soft)]"
                                >
                                    {t.submit}
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {selected && (
                <div
                    className="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/40 p-4"
                    role="presentation"
                    onMouseDown={(e) => {
                        if (e.target === e.currentTarget) setSelected(null);
                    }}
                >
                    <form
                        onSubmit={submit}
                        className="w-full max-w-lg rounded-2xl bg-card p-5 shadow-xl"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="homework-dialog-title"
                    >
                        <div className="flex items-start justify-between gap-4">
                            <div>
                                <h2
                                    id="homework-dialog-title"
                                    className="text-lg font-bold"
                                >
                                    {selected.title}
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    {selected.description}
                                </p>
                            </div>
                            <button
                                type="button"
                                aria-label={t.close}
                                onClick={() => setSelected(null)}
                                className="text-muted-foreground"
                            >
                                ×
                            </button>
                        </div>
                        {selected.attachment && (
                            <a
                                href={selected.attachment}
                                target="_blank"
                                rel="noreferrer"
                                className="mt-4 inline-flex items-center gap-2 text-sm text-[var(--brand)]"
                            >
                                <Download className="size-4" />
                                {t.openFile}
                            </a>
                        )}
                        <label className="mt-4 block text-sm font-medium">
                            {t.writeWork}
                            <textarea
                                value={text}
                                onChange={(e) => setText(e.target.value)}
                                rows={4}
                                maxLength={5000}
                                className="mt-1 w-full rounded-lg border border-border p-3 text-sm focus:border-[var(--brand)] focus:outline-none"
                            />
                        </label>
                        <label className="mt-3 block text-sm font-medium">
                            {t.chooseFile}
                            <input
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png,.docx"
                                onChange={(e) =>
                                    setFile(e.target.files?.[0] ?? null)
                                }
                                className="mt-1 block w-full rounded-lg border border-border p-2 text-xs"
                            />
                        </label>
                        <InputError message={refused} className="mt-2" />
                        <div className="mt-5 flex justify-end gap-2">
                            <button
                                type="button"
                                onClick={() => setSelected(null)}
                                className="rounded-lg border px-4 py-2 text-sm"
                            >
                                {t.close}
                            </button>
                            <button
                                type="submit"
                                disabled={busy || (!text.trim() && !file)}
                                className="rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                            >
                                {busy ? '…' : t.submit}
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </>
    );
}

export function HoursChart({
    data,
    thisWeek,
    lastWeek,
    t,
}: {
    data: {
        label: string;
        date: string;
        hours: number;
        lastWeekHours: number;
    }[];
    thisWeek: number;
    lastWeek: number;
    t: StudentCopy;
}) {
    const max = Math.max(
        1,
        ...data.flatMap((day) => [day.hours, day.lastWeekHours]),
    );
    return (
        <div>
            <div className="mb-4 flex flex-wrap gap-2">
                <span className="rounded-full bg-[var(--brand-soft)] px-3 py-1 text-xs text-[var(--brand)]">
                    {t.thisWeek}: {thisWeek}h
                </span>
                <span className="rounded-full bg-muted px-3 py-1 text-xs text-foreground/80">
                    {t.lastWeek}: {lastWeek}h
                </span>
            </div>
            {data.length ? (
                <div
                    className="flex h-40 items-end justify-around gap-1"
                    role="img"
                    aria-label={`${t.hours}: ${thisWeek} ${t.thisWeek}, ${lastWeek} ${t.lastWeek}`}
                >
                    {data.map((day) => (
                        <div
                            key={day.date}
                            className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-2"
                        >
                            <div className="flex h-[85%] w-full max-w-9 items-end gap-1">
                                <span
                                    className="w-1/2 rounded-t bg-border"
                                    style={{
                                        height: `${Math.max(3, (day.lastWeekHours / max) * 100)}%`,
                                    }}
                                    title={`${day.lastWeekHours}h`}
                                />
                                <span
                                    className="w-1/2 rounded-t bg-[var(--brand)]"
                                    style={{
                                        height: `${Math.max(3, (day.hours / max) * 100)}%`,
                                    }}
                                    title={`${day.hours}h`}
                                />
                            </div>
                            <span className="text-[10px] text-muted-foreground">
                                {day.label}
                            </span>
                        </div>
                    ))}
                </div>
            ) : (
                <p className="py-10 text-center text-sm text-muted-foreground">—</p>
            )}
        </div>
    );
}

export function Discussion({
    items,
    t,
}: {
    items: ThreadItem[];
    t: StudentCopy;
}) {
    const [reply, setReply] = useState<Record<number, string>>({});
    function submit(event: FormEvent, id: number) {
        event.preventDefault();
        const body = reply[id]?.trim();
        if (!body) return;
        router.post(
            `/student/threads/${id}/reply`,
            { body },
            {
                preserveScroll: true,
                onSuccess: () => setReply((old) => ({ ...old, [id]: '' })),
            },
        );
    }
    if (!items.length)
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                {t.noMessages}
            </p>
        );
    return (
        <ul className="space-y-4">
            {items.map((item) => (
                <li
                    key={item.id}
                    className="border-b border-border pb-4 last:border-0 last:pb-0"
                >
                    <div className="flex items-center gap-2">
                        <span className="flex size-8 items-center justify-center rounded-full bg-[var(--brand-soft)] text-[var(--brand)]">
                            <Users className="size-4" />
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-xs font-semibold">
                                {item.author || item.title}
                            </p>
                            <p className="text-[10px] text-muted-foreground">
                                <bdi>{item.title}</bdi>
                            </p>
                        </div>
                        <span className="rounded-full bg-muted px-2 py-0.5 text-[10px]">
                            {t[
                                item.tag as 'question' | 'answer' | 'noticeTag'
                            ] ?? item.tag}
                        </span>
                    </div>
                    {item.messages.slice(0, 1).map((message) => (
                        <p
                            key={message.id}
                            className="ms-10 mt-2 text-xs leading-6 text-foreground/80"
                        >
                            <bdi>{message.body}</bdi>
                        </p>
                    ))}
                    <form
                        onSubmit={(event) => submit(event, item.id)}
                        className="ms-10 mt-2 flex gap-2"
                    >
                        <input
                            value={reply[item.id] ?? ''}
                            onChange={(e) =>
                                setReply((old) => ({
                                    ...old,
                                    [item.id]: e.target.value,
                                }))
                            }
                            aria-label={t.writeReply}
                            placeholder={t.writeReply}
                            maxLength={2000}
                            className="min-w-0 flex-1 rounded-lg border border-border px-3 py-1.5 text-xs focus:border-[var(--brand)] focus:outline-none"
                        />
                        <button
                            type="submit"
                            aria-label={t.reply}
                            className="rounded-lg bg-[var(--brand-soft)] p-2 text-[var(--brand)]"
                        >
                            <Send className="size-4" />
                        </button>
                    </form>
                </li>
            ))}
        </ul>
    );
}

export function AttendanceGauge({
    value,
    present,
    absent,
    other,
    total,
    trend,
    t,
}: {
    value: number | null;
    present: number;
    absent: number;
    /** Half days, leave and excused. */
    other: number;
    total: number;
    /** Only when the madrasa has set a limit. */
    trend: 'steady' | 'dropping' | null;
    t: StudentCopy;
}) {
    const pct = Math.max(0, Math.min(value ?? 0, 100));
    const shown = value === null ? '—' : `${pct}%`;
    const color =
        trend === null
            ? 'var(--brand)'
            : trend === 'steady'
              ? 'var(--ok)'
              : 'var(--danger)';
    return (
        <div className="text-center">
            <div
                className="relative mx-auto w-56 max-w-full"
                role="img"
                aria-label={`${t.attendance}: ${shown}`}
            >
                <svg
                    viewBox="0 0 200 104"
                    fill="none"
                    strokeWidth={16}
                    aria-hidden="true"
                    className="block w-full rtl:-scale-x-100"
                >
                    <path
                        d="M 10 100 A 90 90 0 0 1 190 100"
                        stroke="var(--border)"
                    />
                    {pct > 0 && (
                        <path
                            d="M 10 100 A 90 90 0 0 1 190 100"
                            stroke={color}
                            pathLength={100}
                            strokeDasharray={`${pct} 100`}
                        />
                    )}
                </svg>
                <span
                    className="absolute inset-x-0 bottom-0 text-2xl font-bold text-foreground"
                    dir="ltr"
                >
                    {shown}
                </span>
            </div>
            <div className="mt-4 grid grid-cols-2 gap-2">
                {[
                    [t.present, present],
                    [t.absent, absent],
                    [t.halfOrLeave, other],
                    [t.totalDays, total],
                ].map(([labelText, n], i) => (
                    <div
                        key={i}
                        className="rounded-lg border border-border px-2 py-2"
                    >
                        <p className="text-sm font-bold" dir="ltr">
                            {n}
                        </p>
                        <p className="text-[10px] text-muted-foreground">
                            {labelText}
                        </p>
                    </div>
                ))}
            </div>
            {trend !== null && (
                <span
                    className="mt-3 inline-flex rounded-full px-3 py-1 text-xs font-medium"
                    style={{
                        color,
                        background: `color-mix(in srgb, ${color} 12%, transparent)`,
                    }}
                >
                    {trend === 'steady' ? t.steady : t.dropping}
                </span>
            )}
        </div>
    );
}

export function QuickActions({ t }: { t: StudentCopy }) {
    const actions = [
        [BookOpen, t.viewTimetable, 'timetable'],
        [GraduationCap, t.viewResults, 'results'],
        [Wallet, t.feeStatus, 'fees'],
        [CalendarDays, t.applyLeave, '/student/leave-requests'],
        [FileText, t.idCard, '/student/id-card'],
        [MessageCircle, t.contactTeacher, '/student/discussions'],
    ] as const;
    return (
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
            {actions.map(([Icon, label, href]) => (
                <a
                    key={label}
                    href={href.startsWith('/') ? href : `#${href}`}
                    className="rounded-lg border border-border p-3 transition hover:border-[var(--brand)] hover:bg-[var(--brand-soft)]"
                >
                    <span className="mb-2 flex size-8 items-center justify-center rounded-lg bg-[var(--brand-soft)] text-[var(--brand)]">
                        <Icon className="size-4" />
                    </span>
                    <span className="block text-xs font-semibold">{label}</span>
                </a>
            ))}
        </div>
    );
}

export function ResourceTiles({
    items,
    t,
}: {
    items: ResourceItem[];
    t: StudentCopy;
}) {
    const categories = [
        'notes',
        'books',
        'shared',
        'papers',
        'audio',
        'forms',
    ] as const;
    const icons = [
        FileText,
        BookOpen,
        Download,
        FileText,
        MessageCircle,
        CalendarDays,
    ];
    return (
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
            {categories.map((category, index) => {
                const Icon = icons[index];
                const resources = items.filter(
                    (item) => item.category === category,
                );
                return resources.length ? (
                    resources.map((resource) => (
                        <a
                            key={resource.id}
                            href={resource.url}
                            target="_blank"
                            rel="noreferrer"
                            className="flex min-h-24 flex-col items-center justify-center gap-2 rounded-lg border border-transparent px-2 py-3 text-center transition hover:border-[var(--student-border)] hover:bg-[var(--page)]"
                        >
                            <span className="flex size-10 items-center justify-center rounded-xl bg-[var(--brand-soft)] text-[var(--brand)]">
                                <Icon className="size-5" />
                            </span>
                            <span className="text-xs font-medium">
                                {resource.title || t[category]}
                            </span>
                        </a>
                    ))
                ) : (
                    <div
                        key={category}
                        className="flex min-h-24 flex-col items-center justify-center gap-2 rounded-lg px-2 py-3 text-center text-muted-foreground"
                    >
                        <span className="flex size-10 items-center justify-center rounded-xl bg-muted">
                            <Icon className="size-5" />
                        </span>
                        <span className="text-xs">{t[category]}</span>
                    </div>
                );
            })}
        </div>
    );
}

export function FeeWidget({
    fees,
    t,
    full = false,
}: {
    /** Every bill with its receipts, on the fee page. */
    full?: boolean;
    fees: {
        month: string;
        amount: number;
        paid: number;
        balance: number;
        dueDate: string | null;
        overdue: boolean;
        history: {
            id: number;
            title: string;
            amount: number;
            paid: number;
            dueDate: string | null;
            status: string;
            receipts: { number: string; amount: number; paidOn: string }[];
        }[];
    };
    t: StudentCopy;
}) {
    const money = (amount: number) =>
        new Intl.NumberFormat('en-PK', {
            style: 'currency',
            currency: 'PKR',
            maximumFractionDigits: 0,
        }).format(amount);
    return (
        <div>
            <div className="grid grid-cols-1 gap-2 text-center min-[420px]:grid-cols-3">
                <div className="rounded-lg bg-muted p-2">
                    <p className="text-[10px] text-muted-foreground">{t.amount}</p>
                    <p className="text-sm font-bold" dir="ltr">
                        {money(fees.amount)}
                    </p>
                </div>
                <div className="rounded-lg bg-success-soft p-2">
                    <p className="text-[10px] text-muted-foreground">{t.paid}</p>
                    <p className="text-sm font-bold text-success-ink" dir="ltr">
                        {money(fees.paid)}
                    </p>
                </div>
                <div className="rounded-lg bg-warning-soft p-2">
                    <p className="text-[10px] text-muted-foreground">{t.balance}</p>
                    <p className="text-sm font-bold text-warning-ink" dir="ltr">
                        {money(fees.balance)}
                    </p>
                </div>
            </div>
            {fees.overdue && (
                <p className="mt-3 rounded-lg bg-danger-soft px-3 py-2 text-xs font-semibold text-danger-ink">
                    {t.overdueBadge}
                </p>
            )}
            <p className="mt-3 text-xs text-muted-foreground">
                {t.dueDate}: {dateText(fees.dueDate)}
            </p>
            {fees.history.length > 0 && (
                <div className="mt-3 border-t border-border pt-2">
                    <p className="mb-1 text-xs font-semibold">{t.feeHistory}</p>
                    {fees.history.slice(0, full ? undefined : 3).map((item) => (
                        <div
                            key={item.id}
                            className={`py-1 text-muted-foreground ${full ? 'border-b border-border text-sm last:border-0' : 'text-[10px]'}`}
                        >
                            <div className="flex justify-between gap-2">
                                <span
                                    className={
                                        full ? 'break-words' : 'truncate'
                                    }
                                >
                                    <bdi>{item.title}</bdi>
                                </span>
                                <span dir="ltr" className="shrink-0">
                                    {money(item.paid)} / {money(item.amount)}
                                </span>
                            </div>
                            {full &&
                                item.receipts.map((receipt) => (
                                    <p key={receipt.number} className="text-xs">
                                        <bdi dir="ltr">{receipt.number}</bdi> ·{' '}
                                        {dateText(receipt.paidOn)} ·{' '}
                                        <bdi dir="ltr">
                                            {money(receipt.amount)}
                                        </bdi>
                                    </p>
                                ))}
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}

export function HifzDiary({
    hifz,
    t,
}: {
    hifz: { parasDone: number; today: HifzItem[]; recent: HifzItem[] };
    t: StudentCopy;
}) {
    const label = (type: string) =>
        type === 'sabaq' ? t.sabaq : type === 'sabqi' ? t.sabqi : t.manzil;
    const entries = hifz.today.length ? hifz.today : hifz.recent.slice(0, 4);
    return (
        <div>
            <div className="mb-4 flex items-center gap-3">
                <span
                    className="flex size-12 items-center justify-center rounded-full bg-[var(--brand-soft)] text-sm font-bold text-[var(--brand)]"
                    dir="ltr"
                >
                    {hifz.parasDone}/30
                </span>
                <div>
                    <p className="text-sm font-semibold">{t.paras}</p>
                    <div className="mt-1 h-1.5 w-40 max-w-full overflow-hidden rounded-full bg-muted">
                        <div
                            className="h-full rounded-full bg-[var(--ok)]"
                            style={{
                                width: `${Math.min(100, (hifz.parasDone / 30) * 100)}%`,
                            }}
                        />
                    </div>
                </div>
            </div>
            {!entries.length ? (
                <p className="py-4 text-center text-sm text-muted-foreground">
                    {t.noHifz}
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {entries.map((entry) => (
                        <li
                            key={entry.id}
                            className="flex flex-wrap items-center gap-2 py-2 text-xs"
                        >
                            <span className="rounded-full bg-[var(--brand-soft)] px-2 py-1 text-[var(--brand)]">
                                {label(entry.type)}
                            </span>
                            <span className="min-w-0 flex-1">
                                {entry.from} — {entry.to}
                            </span>
                            <span className="text-muted-foreground">
                                {entry.rating
                                    ? t[
                                          entry.rating as
                                              | 'excellent'
                                              | 'good'
                                              | 'needs_work'
                                      ]
                                    : '—'}
                            </span>
                            {entry.remarks && (
                                <p className="w-full text-muted-foreground">
                                    {entry.remarks}
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

export function ExamResult({
    result,
    exams,
    t,
}: {
    result: ExamResult;
    exams: ExamItem[];
    t: StudentCopy;
}) {
    return (
        <div>
            {!result ? (
                <p className="py-4 text-center text-sm text-muted-foreground">
                    {t.noResult}
                </p>
            ) : (
                <div>
                    <div className="flex items-start justify-between gap-2">
                        <div>
                            <p className="text-sm font-semibold">
                                {result.exam}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {dateText(result.date)}
                            </p>
                        </div>
                        <span className="rounded-lg bg-[var(--brand-soft)] px-3 py-1 text-lg font-bold text-[var(--brand)]">
                            {result.grade}
                        </span>
                    </div>
                    <div className="mt-2 text-2xl font-bold" dir="ltr">
                        {result.percent}%{' '}
                        <span className="text-sm font-medium text-muted-foreground">
                            {result.marks}/{result.total}
                        </span>
                    </div>
                    <a
                        href={`/student/result/${result.examId}/print`}
                        target="_blank"
                        rel="noreferrer"
                        className="mt-2 inline-flex items-center gap-1 text-xs text-[var(--brand)]"
                    >
                        <Download className="size-3.5" />
                        {t.viewResults}
                    </a>
                </div>
            )}
            {exams.length > 0 && (
                <div className="mt-4 border-t border-border pt-3">
                    <h3 className="mb-2 text-xs font-bold">{t.exams}</h3>
                    {exams.slice(0, 4).map((exam, index) => (
                        <div
                            key={`${exam.id}-${exam.subject ?? index}`}
                            className="flex items-center justify-between gap-2 py-1.5 text-[11px]"
                        >
                            <span className="truncate">
                                {exam.subject || exam.title}
                            </span>
                            <span className="shrink-0 text-muted-foreground">
                                {dateText(exam.date)}
                            </span>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}

export function ExamHistory({
    items,
    lang,
    t,
}: {
    items: {
        exam: string;
        date: string | null;
        marks: number;
        total: number;
        percent: number;
        grade: string;
        examId: number;
    }[];
    lang: 'ur' | 'en' | 'ar';
    t: StudentCopy;
}) {
    if (!items.length)
        return (
            <p className="py-6 text-center text-sm text-muted-foreground">
                {t.noResult}
            </p>
        );

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[32rem] text-start text-sm">
                <thead className="border-b border-border text-xs text-muted-foreground">
                    <tr>
                        <th className="px-3 py-3 font-semibold">
                            {t.examName}
                        </th>
                        <th className="px-3 py-3 font-semibold">
                            {t.examDate}
                        </th>
                        <th className="px-3 py-3 font-semibold">{t.results}</th>
                        <th className="px-3 py-3 font-semibold">
                            {t.gradeLabel}
                        </th>
                        <th className="px-3 py-3 font-semibold"></th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-border">
                    {items.map((item) => (
                        <tr key={item.examId}>
                            <td className="px-3 py-3 font-medium text-foreground">
                                {item.exam}
                            </td>
                            <td className="px-3 py-3 text-muted-foreground">
                                {dateText(
                                    item.date,
                                    lang === 'ur'
                                        ? 'ur-PK'
                                        : lang === 'ar'
                                          ? 'ar-SA'
                                          : 'en-PK',
                                )}
                            </td>
                            <td className="px-3 py-3 text-foreground" dir="ltr">
                                {item.marks}/{item.total} · {item.percent}%
                            </td>
                            <td className="px-3 py-3">
                                <span className="rounded-md bg-[var(--brand-soft)] px-2 py-1 font-bold text-[var(--brand)]">
                                    {item.grade}
                                </span>
                            </td>
                            <td className="px-3 py-3">
                                <a
                                    href={`/student/result/${item.examId}/print`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="text-xs font-semibold text-[var(--brand)] hover:underline"
                                >
                                    {t.viewResults}
                                </a>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function Notices({
    items,
    t,
}: {
    items: {
        id: number;
        title: string;
        body: string;
        type: string;
        date: string | null;
        isNew: boolean;
    }[];
    t: StudentCopy;
}) {
    const { t: translate } = useI18n();

    if (!items.length)
        return (
            <p className="py-6 text-center text-sm text-muted-foreground">
                {t.noNotices}
            </p>
        );
    return (
        <ul className="divide-y divide-border">
            {items.map((item) => (
                <li key={item.id} className="py-3 first:pt-0 last:pb-0">
                    <div className="flex items-start gap-2">
                        <span className="mt-1 size-2 shrink-0 rounded-full bg-[var(--brand)]" />
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <p className="text-sm font-semibold">
                                    {item.title}
                                </p>
                                {item.isNew && (
                                    <span className="rounded-full bg-danger-soft px-2 py-0.5 text-[9px] text-danger-ink">
                                        {translate('platform.demo.status.new')}
                                    </span>
                                )}
                            </div>
                            <p className="mt-1 line-clamp-2 text-xs text-muted-foreground">
                                {item.body}
                            </p>
                            <p className="mt-1 text-[10px] text-muted-foreground">
                                {dateText(item.date)}
                            </p>
                        </div>
                    </div>
                </li>
            ))}
        </ul>
    );
}

export function PrayerStrip({
    prayer,
    t,
}: {
    prayer: {
        city: string | null;
        hijri: string | null;
        times: { name: string; time: string }[];
    };
    t: StudentCopy;
}) {
    return (
        <section className="rounded-xl border border-[var(--student-border)] bg-card px-4 py-3 shadow-[var(--student-shadow)]">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="text-xs font-semibold text-foreground">
                        {t.prayer}
                        {prayer.city ? ` · ${prayer.city}` : ''}
                    </p>
                    <p className="text-[10px] text-muted-foreground">
                        {t.hijri}: {prayer.hijri ?? '—'}
                    </p>
                </div>
                {prayer.times.length ? (
                    <div className="flex flex-wrap gap-2">
                        {prayer.times.map((item) => (
                            <span
                                key={item.name}
                                className="rounded-full bg-[var(--brand-soft)] px-2.5 py-1 text-[10px] text-[var(--brand)]"
                            >
                                {item.name} <b dir="ltr">{item.time}</b>
                            </span>
                        ))}
                    </div>
                ) : (
                    <p className="text-[10px] text-muted-foreground">
                        {t.prayerUnavailable}
                    </p>
                )}
            </div>
        </section>
    );
}
