import { Head, router, usePoll } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { BookOpenCheck, LockKeyhole, Save } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

type Item = {
    id: number;
    academic_year: string;
    term: string;
    class: string;
    subject: string;
    unit_type: string;
    total_units: number | null;
    from_unit: string;
    to_unit: string;
    description: string | null;
    locked: boolean;
    teacher_id: number;
    teacher_name: string;
    coverage: {
        completed_from: string | null;
        completed_to: string | null;
        status: string;
        remarks: string | null;
        submitted_at: string | null;
        source: string;
    } | null;
    progress: { percent: number | null; remaining: number | null };
};
type Props = {
    targets: Item[];
    operatorMode: boolean;
    teacherOptions?: { id: number; name: string }[];
    selectedTeacherId?: number | null;
};
const input =
    'h-11 min-w-0 w-full rounded-xl border border-input bg-background px-3 text-sm';
export default function TeacherSyllabusPage({
    targets,
    operatorMode,
    teacherOptions = [],
    selectedTeacherId = null,
}: Props) {
    const { t, i18n } = useTranslation();
    usePoll(30000, { only: ['targets'] }, { background: 'pause' });
    const [busyId, setBusyId] = useState<number | null>(null);
    const [errors, setErrors] = useState<
        Record<number, Record<string, string>>
    >({});
    function updateTeacher(teacherId: string) {
        router.get(
            '/operator/syllabus',
            { teacher_id: teacherId || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }
    function save(item: Item, form: HTMLFormElement) {
        const data = new FormData(form);
        setBusyId(item.id);
        setErrors((current) => ({ ...current, [item.id]: {} }));
        const url = operatorMode
            ? `/operator/syllabus/targets/${item.id}/teachers/${item.teacher_id}/coverage`
            : `/teacher/syllabus/targets/${item.id}/coverage`;
        router.post(url, Object.fromEntries(data.entries()), {
            preserveScroll: true,
            onError: (issue) =>
                setErrors((current) => ({ ...current, [item.id]: issue })),
            onSuccess: () => toast.success('Coverage محفوظ ہو گئی۔'),
            onFinish: () => setBusyId(null),
        });
    }
    return (
        <>
            <Head
                title={
                    operatorMode
                        ? t('syllabus.operatorTitle')
                        : t('syllabus.myTitle')
                }
            />
            <main
                dir={i18n.dir()}
                className="mx-auto max-w-7xl min-w-0 space-y-5 p-3 sm:p-5 lg:p-7"
            >
                <header>
                    <h1 className="text-2xl font-bold text-brand-ink">
                        {operatorMode
                            ? `${t('syllabus.operatorTitle')} · نصاب کا اندراج`
                            : `${t('syllabus.myTitle')} · میرا نصاب`}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Compare each term target with the teaching completed
                        before exams.
                    </p>
                </header>
                {operatorMode && (
                    <label className="grid max-w-xl gap-1.5 text-sm font-medium">
                        Select teacher
                        <select
                            className={input}
                            value={selectedTeacherId ?? ''}
                            onChange={(event) =>
                                updateTeacher(event.target.value)
                            }
                        >
                            <option value="">Select teacher</option>
                            {teacherOptions.map((teacher) => (
                                <option key={teacher.id} value={teacher.id}>
                                    {teacher.name}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
                {operatorMode && !selectedTeacherId ? (
                    <section className="rounded-2xl border border-dashed border-border-strong bg-card p-10 text-center text-sm text-muted-foreground">
                        Choose a teacher to enter their assigned syllabus
                        coverage.
                    </section>
                ) : targets.length === 0 ? (
                    <section className="rounded-2xl border border-dashed border-border-strong bg-card p-10 text-center text-sm text-muted-foreground">
                        No syllabus targets are assigned to you for this term.
                    </section>
                ) : (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {targets.map((item) => {
                            const actual = item.coverage;
                            const rowErrors = errors[item.id] ?? {};
                            return (
                                <article
                                    key={`${item.id}-${item.teacher_id}`}
                                    className="min-w-0 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-5"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <h2 className="text-lg font-semibold">
                                                {item.subject}
                                            </h2>
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                {item.class} ·{' '}
                                                {item.academic_year} ·{' '}
                                                {item.term.replace('_', ' ')}
                                            </p>
                                            {operatorMode && (
                                                <p className="mt-1 text-sm font-medium">
                                                    Teacher: {item.teacher_name}
                                                </p>
                                            )}
                                        </div>
                                        {item.locked && (
                                            <span className="inline-flex items-center gap-1 rounded-full bg-warning-soft px-2.5 py-1 text-xs">
                                                <LockKeyhole className="size-3.5" />
                                                Locked
                                            </span>
                                        )}
                                    </div>
                                    <div className="mt-4 rounded-xl bg-muted/50 p-3 text-sm">
                                        <p className="font-semibold">
                                            Target: {item.from_unit} –{' '}
                                            {item.to_unit}{' '}
                                            <span className="font-normal text-muted-foreground">
                                                ({item.unit_type})
                                            </span>
                                        </p>
                                        {item.description && (
                                            <p className="mt-1 text-muted-foreground">
                                                {item.description}
                                            </p>
                                        )}
                                    </div>
                                    {item.progress.percent !== null && (
                                        <div className="mt-3">
                                            <div className="mb-1 flex justify-between text-xs">
                                                <span>
                                                    Progress{' '}
                                                    {item.progress.percent}%
                                                </span>
                                                <span>
                                                    {item.progress.remaining}{' '}
                                                    units remaining
                                                </span>
                                            </div>
                                            <div className="h-2 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className="h-full rounded-full bg-brand transition-all"
                                                    style={{
                                                        width: `${item.progress.percent}%`,
                                                    }}
                                                />
                                            </div>
                                        </div>
                                    )}
                                    <form
                                        className="mt-4 grid gap-3 sm:grid-cols-2"
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            save(item, event.currentTarget);
                                        }}
                                    >
                                        <label className="grid gap-1 text-sm">
                                            مکمل شدہ ابتدا
                                            <input
                                                name="completed_from"
                                                className={input}
                                                defaultValue={
                                                    actual?.completed_from ?? ''
                                                }
                                                disabled={item.locked}
                                            />
                                        </label>
                                        <label className="grid gap-1 text-sm">
                                            مکمل شدہ اختتام
                                            <input
                                                name="completed_to"
                                                className={input}
                                                defaultValue={
                                                    actual?.completed_to ?? ''
                                                }
                                                disabled={item.locked}
                                            />
                                        </label>
                                        <p className="text-danger text-xs sm:col-span-2">
                                            {rowErrors.completed_from ||
                                                rowErrors.completed_to ||
                                                ''}
                                        </p>
                                        <label className="grid gap-1 text-sm sm:col-span-2">
                                            حیثیت
                                            <select
                                                name="status"
                                                className={input}
                                                defaultValue={
                                                    actual?.status ??
                                                    'not_started'
                                                }
                                                disabled={item.locked}
                                            >
                                                <option value="completed">
                                                    مکمل نصاب پڑھا دیا
                                                </option>
                                                <option value="partial">
                                                    جزوی نصاب پڑھایا
                                                </option>
                                                <option value="not_started">
                                                    شروع نہیں کیا
                                                </option>
                                            </select>
                                        </label>
                                        <p className="text-danger text-xs sm:col-span-2">
                                            {rowErrors.status || ''}
                                        </p>
                                        <label className="grid gap-1 text-sm sm:col-span-2">
                                            تبصرہ / باقی نصاب
                                            <textarea
                                                name="remarks"
                                                maxLength={2000}
                                                className="min-h-20 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm"
                                                defaultValue={
                                                    actual?.remarks ?? ''
                                                }
                                                disabled={item.locked}
                                            />
                                        </label>
                                        {actual?.submitted_at && (
                                            <p className="text-xs text-muted-foreground sm:col-span-2">
                                                Submitted{' '}
                                                {new Date(
                                                    actual.submitted_at,
                                                ).toLocaleString()}{' '}
                                                ·{' '}
                                                {actual.source === 'operator'
                                                    ? 'Entered by operator'
                                                    : 'Entered by teacher'}
                                            </p>
                                        )}
                                        <button
                                            disabled={
                                                item.locked ||
                                                busyId === item.id
                                            }
                                            className="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand px-4 text-sm font-semibold text-white disabled:opacity-50 sm:col-span-2"
                                        >
                                            <Save className="size-4" />
                                            {busyId === item.id
                                                ? 'محفوظ ہو رہا ہے…'
                                                : actual
                                                  ? 'اندراج اپڈیٹ کریں'
                                                  : 'اندراج جمع کریں'}
                                        </button>
                                    </form>
                                    {item.progress.percent === null && (
                                        <p className="mt-3 inline-flex items-center gap-1 text-xs text-muted-foreground">
                                            <BookOpenCheck className="size-3.5" />
                                            Custom units use the written
                                            description; numeric progress is not
                                            available.
                                        </p>
                                    )}
                                </article>
                            );
                        })}
                    </div>
                )}
            </main>
        </>
    );
}
