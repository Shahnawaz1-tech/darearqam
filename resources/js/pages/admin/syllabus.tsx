import { Head, Link, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import {
    BookOpen,
    Copy,
    Download,
    Lock,
    Pencil,
    Plus,
    Printer,
    Send,
    Unlock,
} from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';

type Coverage = {
    completed_from: string | null;
    completed_to: string | null;
    status: 'completed' | 'partial' | 'not_started';
    remarks: string | null;
    submitted_at: string | null;
    source: string;
} | null;
type Target = {
    id: number;
    teacher_id: number;
    teacher: string;
    academic_year: string;
    academic_year_id: number;
    term: string;
    class: string;
    class_id: number;
    subject: string;
    subject_id: number;
    unit_type: string;
    total_units: number | null;
    from_unit: string;
    to_unit: string;
    description: string | null;
    locked: boolean;
    coverage: Coverage;
    progress: { percent: number | null; remaining: number | null };
};
type Option = {
    id: number;
    name: string;
    class_id?: number;
    unit_type?: string;
    total_units?: number | null;
};
type Props = {
    targets: {
        data: Target[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    summary: {
        teachers: number;
        submitted: number;
        pending: number;
        completed: number;
        partial: number;
    };
    filters: Record<string, string | number>;
    years: Option[];
    classes: Option[];
    subjects: Option[];
    teachers: Option[];
};
const input =
    'h-11 min-w-0 w-full rounded-xl border border-input bg-background px-3 text-sm';
const terms = [
    { value: 'quarterly', label: 'Quarterly / سہ ماہی' },
    { value: 'half_yearly', label: 'Half-yearly / ششماہی' },
    { value: 'annual', label: 'Annual / سالانہ' },
];
const statuses: Record<string, string> = {
    completed: 'Completed fully',
    partial: 'Partially completed',
    not_started: 'Not started',
};
const safePageLabel = (label: string) =>
    label
        .replace(/<[^>]*>/g, '')
        .replaceAll('&laquo;', '«')
        .replaceAll('&raquo;', '»');

export default function SyllabusAdminPage({
    targets,
    summary,
    filters,
    years,
    classes,
    subjects,
    teachers,
}: Props) {
    const { t, i18n } = useTranslation();
    const [editing, setEditing] = useState<Target | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [form, setForm] = useState({
        academic_year_id: '',
        term: 'quarterly',
        class_id: '',
        subject_id: '',
        from_unit: '',
        to_unit: '',
        description: '',
    });
    const [copyForm, setCopyForm] = useState({
        source_year_id: '',
        source_term: 'quarterly',
        target_year_id: '',
        target_term: 'quarterly',
    });
    const filteredSubjects = useMemo(
        () =>
            subjects.filter(
                (subject) =>
                    !form.class_id ||
                    subject.class_id === Number(form.class_id),
            ),
        [subjects, form.class_id],
    );
    const exportQuery = new URLSearchParams(
        Object.entries(filters)
            .filter(
                ([, value]) =>
                    value !== '' && value !== null && value !== undefined,
            )
            .map(([key, value]) => [key, String(value)]),
    ).toString();

    function startCreate() {
        setEditing(null);
        setErrors({});
        setForm({
            academic_year_id: String(years[0]?.id ?? ''),
            term: String(filters.term || 'quarterly'),
            class_id: String(classes[0]?.id ?? ''),
            subject_id: '',
            from_unit: '',
            to_unit: '',
            description: '',
        });
    }

    function save(event: FormEvent) {
        event.preventDefault();
        setSaving(true);
        const done = {
            preserveScroll: true,
            onError: (issue: Record<string, string>) => setErrors(issue),
            onSuccess: () => {
                setErrors({});
                toast.success('Syllabus target saved.');
            },
            onFinish: () => setSaving(false),
        };
        if (editing)
            router.patch(`/admin/syllabus/targets/${editing.id}`, form, done);
        else router.post('/admin/syllabus/targets', form, done);
    }

    function edit(row: Target) {
        if (row.locked) return;
        setEditing(row);
        setErrors({});
        setForm({
            academic_year_id: String(row.academic_year_id),
            term: row.term,
            class_id: String(row.class_id),
            subject_id: String(row.subject_id),
            from_unit: row.from_unit,
            to_unit: row.to_unit,
            description: row.description ?? '',
        });
        document
            .getElementById('target-form')
            ?.scrollIntoView({ behavior: 'smooth' });
    }

    function toggleLock(row: Target) {
        router.patch(
            `/admin/syllabus/targets/${row.id}/${row.locked ? 'unlock' : 'lock'}`,
            {},
            {
                preserveScroll: true,
                onSuccess: () =>
                    toast.success(
                        row.locked ? 'Term unlocked.' : 'Term locked.',
                    ),
            },
        );
    }
    function remind(row: Target) {
        router.post(
            `/admin/syllabus/targets/${row.id}/remind`,
            {},
            {
                preserveScroll: true,
                onSuccess: () =>
                    toast.success('Pending teachers were reminded.'),
            },
        );
    }
    function remove(row: Target) {
        if (!window.confirm(`Delete target for ${row.subject} — ${row.class}?`))
            return;
        router.delete(`/admin/syllabus/targets/${row.id}`, {
            preserveScroll: true,
            onSuccess: () => toast.success('Target deleted.'),
        });
    }
    function applyFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        router.get('/admin/syllabus', Object.fromEntries(data.entries()), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <>
            <Head title={t('syllabus.pageTitle')} />
            <main
                className="min-w-0 space-y-5 p-3 sm:p-5 lg:p-7"
                dir={i18n.dir()}
            >
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-brand-ink">
                            {t('syllabus.pageTitle')}{' '}
                            <span className="text-base font-normal">
                                نصاب کی تکمیل
                            </span>
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Set teaching targets and track each teacher before
                            paper setting.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <button
                            onClick={() => window.print()}
                            className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border bg-card px-4 text-sm font-medium"
                        >
                            <Printer className="size-4" />
                            Print / Save PDF
                        </button>
                        <a
                            href={`/admin/syllabus/export${exportQuery ? `?${exportQuery}` : ''}`}
                            className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border bg-card px-4 text-sm font-medium"
                        >
                            <Download className="size-4" />
                            Export CSV / Excel
                        </a>
                    </div>
                </header>
                <section className="grid grid-cols-2 gap-3 md:grid-cols-5">
                    {[
                        ['Teachers', summary.teachers],
                        ['Submitted', summary.submitted],
                        ['Pending', summary.pending],
                        ['Completed', summary.completed],
                        ['Partial', summary.partial],
                    ].map(([label, value]) => (
                        <article
                            key={label}
                            className="rounded-2xl border border-border bg-card p-4"
                        >
                            <p className="text-xs text-muted-foreground">
                                {label}
                            </p>
                            <p className="mt-1 text-2xl font-bold">{value}</p>
                        </article>
                    ))}
                </section>
                <form
                    onSubmit={applyFilters}
                    className="grid gap-3 rounded-2xl border border-border bg-card p-4 sm:grid-cols-2 lg:grid-cols-6 print:hidden"
                >
                    <select
                        name="academic_year_id"
                        defaultValue={filters.academic_year_id ?? ''}
                        className={input}
                    >
                        <option value="">All academic years</option>
                        {years.map((x) => (
                            <option key={x.id} value={x.id}>
                                {x.name}
                            </option>
                        ))}
                    </select>
                    <select
                        name="term"
                        defaultValue={filters.term ?? ''}
                        className={input}
                    >
                        <option value="">All terms</option>
                        {terms.map((x) => (
                            <option key={x.value} value={x.value}>
                                {x.label}
                            </option>
                        ))}
                    </select>
                    <select
                        name="class_id"
                        defaultValue={filters.class_id ?? ''}
                        className={input}
                    >
                        <option value="">All classes</option>
                        {classes.map((x) => (
                            <option key={x.id} value={x.id}>
                                {x.name}
                            </option>
                        ))}
                    </select>
                    <select
                        name="teacher_id"
                        defaultValue={filters.teacher_id ?? ''}
                        className={input}
                    >
                        <option value="">All teachers</option>
                        {teachers.map((x) => (
                            <option key={x.id} value={x.id}>
                                {x.name}
                            </option>
                        ))}
                    </select>
                    <select
                        name="subject_id"
                        defaultValue={filters.subject_id ?? ''}
                        className={input}
                    >
                        <option value="">All books</option>
                        {subjects.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                    <select
                        name="status"
                        defaultValue={filters.status ?? ''}
                        className={input}
                    >
                        <option value="">Submitted & pending</option>
                        <option value="submitted">Submitted</option>
                        <option value="pending">Pending</option>
                        <option value="completed">Completed</option>
                        <option value="partial">Partial</option>
                        <option value="not_started">Not started</option>
                    </select>
                    <button className="min-h-11 rounded-xl bg-brand px-4 text-sm font-semibold text-white">
                        Apply filters
                    </button>
                </form>
                {filters.academic_year_id && filters.term && (
                    <div className="border-warning/30 flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-warning-soft p-4 text-sm">
                        <span>
                            Paper setting control · lock or reopen all books for
                            the selected year and term.
                        </span>
                        <div className="flex gap-2">
                            <button
                                onClick={() =>
                                    router.patch(
                                        `/admin/syllabus/terms/${filters.academic_year_id}/${filters.term}/lock`,
                                        {},
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                toast.success(
                                                    'All targets in this term were locked.',
                                                ),
                                        },
                                    )
                                }
                                className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-brand px-4 text-white"
                            >
                                <Lock className="size-4" />
                                Lock term
                            </button>
                            <button
                                onClick={() =>
                                    router.patch(
                                        `/admin/syllabus/terms/${filters.academic_year_id}/${filters.term}/unlock`,
                                        {},
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                toast.success(
                                                    'All targets in this term were unlocked.',
                                                ),
                                        },
                                    )
                                }
                                className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-border bg-card px-4"
                            >
                                <Unlock className="size-4" />
                                Unlock term
                            </button>
                        </div>
                    </div>
                )}
                <div className="grid gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(300px,0.8fr)]">
                    <section className="space-y-3">
                        <div className="flex items-center justify-between">
                            <h2 className="text-lg font-semibold">
                                {t('syllabus.submissions')}
                            </h2>
                            <button
                                onClick={() => {
                                    startCreate();
                                    document
                                        .getElementById('target-form')
                                        ?.scrollIntoView({
                                            behavior: 'smooth',
                                        });
                                }}
                                className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-brand px-4 text-sm font-semibold text-white"
                            >
                                <Plus className="size-4" />
                                Add target
                            </button>
                        </div>
                        {targets.data.length === 0 ? (
                            <div className="rounded-2xl border border-dashed border-border-strong p-10 text-center text-sm text-muted-foreground">
                                No syllabus targets match these filters.
                            </div>
                        ) : (
                            targets.data.map((row, index) => (
                                <article
                                    key={`${row.id}-${row.teacher_id}-${index}`}
                                    className="rounded-2xl border border-border bg-card p-4 shadow-sm"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="font-semibold">
                                                {row.subject}{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    · {row.class}
                                                </span>
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {row.teacher} ·{' '}
                                                {row.academic_year} ·{' '}
                                                {terms.find(
                                                    (x) => x.value === row.term,
                                                )?.label ?? row.term}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {row.locked && (
                                                <span className="rounded-full bg-warning-soft px-2.5 py-1 text-xs">
                                                    Locked
                                                </span>
                                            )}
                                            {row.coverage && (
                                                <span className="rounded-full bg-success-soft px-2.5 py-1 text-xs">
                                                    {
                                                        statuses[
                                                            row.coverage.status
                                                        ]
                                                    }
                                                </span>
                                            )}
                                            {!row.coverage && (
                                                <span className="rounded-full bg-warning-soft px-2.5 py-1 text-xs">
                                                    Pending
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                    <p className="mt-3 text-sm">
                                        Target:{' '}
                                        <b>
                                            {row.from_unit} – {row.to_unit}
                                        </b>{' '}
                                        <span className="text-muted-foreground">
                                            ({row.unit_type})
                                        </span>
                                        {row.description && (
                                            <span className="block text-xs text-muted-foreground">
                                                {row.description}
                                            </span>
                                        )}
                                    </p>
                                    {row.coverage && (
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            Actual:{' '}
                                            {row.coverage.completed_from || '—'}{' '}
                                            – {row.coverage.completed_to || '—'}
                                            {row.coverage.remarks
                                                ? ` · ${row.coverage.remarks}`
                                                : ''}
                                        </p>
                                    )}
                                    {row.progress.percent !== null && (
                                        <div className="mt-3">
                                            <div className="mb-1 flex justify-between text-xs">
                                                <span>
                                                    {row.progress.percent}%
                                                    covered
                                                </span>
                                                <span>
                                                    {row.progress.remaining}{' '}
                                                    units remaining
                                                </span>
                                            </div>
                                            <div className="h-2 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className="h-full rounded-full bg-brand"
                                                    style={{
                                                        width: `${row.progress.percent}%`,
                                                    }}
                                                />
                                            </div>
                                        </div>
                                    )}
                                    <p className="mt-2 text-sm font-semibold text-brand-ink">
                                        Paper should be set up to:{' '}
                                        {!row.coverage
                                            ? 'pending teacher submission'
                                            : row.coverage.status ===
                                                'completed'
                                              ? row.to_unit
                                              : row.coverage.status ===
                                                  'partial'
                                                ? (row.coverage.completed_to ??
                                                  'not entered')
                                                : row.coverage.status ===
                                                    'not_started'
                                                  ? 'no units taught yet'
                                                  : 'no units taught yet'}
                                    </p>
                                    <div className="mt-3 flex flex-wrap gap-2 border-t border-border pt-3">
                                        {!row.locked && (
                                            <button
                                                onClick={() => edit(row)}
                                                className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border px-3 text-xs"
                                            >
                                                <Pencil className="size-4" />
                                                Edit
                                            </button>
                                        )}
                                        <button
                                            onClick={() => toggleLock(row)}
                                            className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border px-3 text-xs"
                                        >
                                            {row.locked ? (
                                                <Unlock className="size-4" />
                                            ) : (
                                                <Lock className="size-4" />
                                            )}
                                            {row.locked
                                                ? 'Unlock term'
                                                : 'Lock term'}
                                        </button>
                                        {!row.coverage && (
                                            <button
                                                onClick={() => remind(row)}
                                                className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border px-3 text-xs"
                                            >
                                                <Send className="size-4" />
                                                Remind
                                            </button>
                                        )}
                                        {!row.locked && (
                                            <button
                                                onClick={() => remove(row)}
                                                className="border-danger/30 text-danger min-h-11 rounded-lg border px-3 text-xs"
                                            >
                                                Delete
                                            </button>
                                        )}
                                    </div>
                                </article>
                            ))
                        )}
                        <nav
                            aria-label="Pagination"
                            className="flex flex-wrap justify-center gap-2"
                        >
                            {targets.links.map((link, i) => (
                                <Link
                                    key={i}
                                    href={link.url ?? '#'}
                                    className={`rounded-lg border px-3 py-2 text-sm ${link.active ? 'bg-brand text-white' : 'bg-card'} ${!link.url ? 'pointer-events-none opacity-40' : ''}`}
                                >
                                    {safePageLabel(link.label)}
                                </Link>
                            ))}
                        </nav>
                    </section>
                    <aside className="space-y-5 print:hidden">
                        <form
                            id="target-form"
                            onSubmit={save}
                            className="space-y-3 rounded-2xl border border-border bg-card p-4"
                        >
                            <h2 className="text-lg font-semibold">
                                {editing
                                    ? 'Edit syllabus target'
                                    : 'Define syllabus target'}
                            </h2>
                            <label className="grid gap-1 text-sm">
                                Academic year
                                <select
                                    className={input}
                                    value={form.academic_year_id}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            academic_year_id: e.target.value,
                                        })
                                    }
                                >
                                    <option value="">Select year</option>
                                    {years.map((x) => (
                                        <option key={x.id} value={x.id}>
                                            {x.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.academic_year_id} />
                            </label>
                            <label className="grid gap-1 text-sm">
                                Term
                                <select
                                    className={input}
                                    value={form.term}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            term: e.target.value,
                                        })
                                    }
                                >
                                    {terms.map((x) => (
                                        <option key={x.value} value={x.value}>
                                            {x.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.term} />
                            </label>
                            <label className="grid gap-1 text-sm">
                                Class
                                <select
                                    className={input}
                                    value={form.class_id}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            class_id: e.target.value,
                                            subject_id: '',
                                        })
                                    }
                                >
                                    <option value="">Select class</option>
                                    {classes.map((x) => (
                                        <option key={x.id} value={x.id}>
                                            {x.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.class_id} />
                            </label>
                            <label className="grid gap-1 text-sm">
                                Book / subject
                                <select
                                    className={input}
                                    value={form.subject_id}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            subject_id: e.target.value,
                                        })
                                    }
                                >
                                    <option value="">Select book</option>
                                    {filteredSubjects.map((x) => (
                                        <option key={x.id} value={x.id}>
                                            {x.name} · {x.unit_type}
                                            {x.total_units
                                                ? ` (${x.total_units} units)`
                                                : ''}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.subject_id} />
                            </label>
                            <div className="grid grid-cols-2 gap-3">
                                <label className="grid gap-1 text-sm">
                                    From unit
                                    <input
                                        className={input}
                                        value={form.from_unit}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                from_unit: e.target.value,
                                            })
                                        }
                                        required
                                    />
                                    <InputError message={errors.from_unit} />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    To unit
                                    <input
                                        className={input}
                                        value={form.to_unit}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                to_unit: e.target.value,
                                            })
                                        }
                                        required
                                    />
                                    <InputError message={errors.to_unit} />
                                </label>
                            </div>
                            <label className="grid gap-1 text-sm">
                                Description
                                <textarea
                                    className="min-h-20 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm"
                                    value={form.description}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            description: e.target.value,
                                        })
                                    }
                                    placeholder="Para 1 to Para 5 up to page 12"
                                />
                                <InputError message={errors.description} />
                            </label>
                            <div className="flex gap-2">
                                <button
                                    disabled={saving}
                                    className="min-h-11 flex-1 rounded-xl bg-brand px-4 text-sm font-semibold text-white"
                                >
                                    {saving
                                        ? 'Saving…'
                                        : editing
                                          ? 'Update target'
                                          : 'Save target'}
                                </button>
                                {editing && (
                                    <button
                                        type="button"
                                        onClick={startCreate}
                                        className="min-h-11 rounded-xl border px-4 text-sm"
                                    >
                                        Cancel
                                    </button>
                                )}
                            </div>
                        </form>
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                router.post('/admin/syllabus/copy', copyForm, {
                                    preserveScroll: true,
                                    onSuccess: () =>
                                        toast.success('Targets copied.'),
                                });
                            }}
                            className="space-y-3 rounded-2xl border border-border bg-card p-4"
                        >
                            <h2 className="flex items-center gap-2 text-lg font-semibold">
                                <Copy className="size-4" />
                                Copy from previous term/year
                            </h2>
                            <select
                                className={input}
                                aria-label="Source year"
                                value={copyForm.source_year_id}
                                onChange={(e) =>
                                    setCopyForm({
                                        ...copyForm,
                                        source_year_id: e.target.value,
                                    })
                                }
                            >
                                <option value="">Source year</option>
                                {years.map((x) => (
                                    <option key={x.id} value={x.id}>
                                        {x.name}
                                    </option>
                                ))}
                            </select>
                            <select
                                className={input}
                                aria-label="Target year"
                                value={copyForm.target_year_id}
                                onChange={(e) =>
                                    setCopyForm({
                                        ...copyForm,
                                        target_year_id: e.target.value,
                                    })
                                }
                            >
                                <option value="">Target year</option>
                                {years.map((x) => (
                                    <option key={x.id} value={x.id}>
                                        {x.name}
                                    </option>
                                ))}
                            </select>
                            <div className="grid grid-cols-2 gap-2">
                                {(['source_term', 'target_term'] as const).map(
                                    (key) => (
                                        <select
                                            key={key}
                                            className={input}
                                            value={copyForm[key]}
                                            onChange={(e) =>
                                                setCopyForm({
                                                    ...copyForm,
                                                    [key]: e.target.value,
                                                })
                                            }
                                        >
                                            {terms.map((x) => (
                                                <option
                                                    key={x.value}
                                                    value={x.value}
                                                >
                                                    {x.label.split(' / ')[0]}
                                                </option>
                                            ))}
                                        </select>
                                    ),
                                )}
                            </div>
                            <button className="min-h-11 w-full rounded-xl border px-4 text-sm font-medium">
                                Copy syllabus targets
                            </button>
                        </form>
                        <div className="rounded-2xl border border-border bg-card p-4 text-sm text-muted-foreground">
                            <BookOpen className="mb-2 size-5 text-brand" />
                            Books use their unit type and optional total units
                            from Academic Management → Subjects.
                        </div>
                    </aside>
                </div>
            </main>
        </>
    );
}
