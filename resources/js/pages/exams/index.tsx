import { Head, Link, router, usePage } from '@inertiajs/react';
import { FileText, Plus, Settings2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import {
    cardClass,
    formatDate,
    inputClass,
    StatusBadge,
    typeKey,
    type ExamHeader,
} from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

type Exam = ExamHeader & { canEdit: boolean };
type ClassOption = { id: number; name: string; canCreate: boolean };
type Props = {
    exams: {
        data: Exam[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    classes: ClassOption[];
    filters: { search: string; class_id: string; status: string };
    types: string[];
    canManageRules: boolean;
    base: string;
};

type Form = {
    class_id: string;
    title: string;
    type: string;
    exam_date: string;
    academic_year: string;
    hall: string;
};

export default function ExamsIndex({
    exams,
    classes,
    filters,
    types,
    canManageRules,
    base,
}: Props) {
    const { t, locale } = useI18n();
    const [query, setQuery] = useState(filters);
    const [form, setForm] = useState<Form | null>(null);
    const [editing, setEditing] = useState<number | null>(null);
    const [processing, setProcessing] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const creatable = classes.filter((item) => item.canCreate);
    const filtered = Boolean(
        filters.search || filters.class_id || filters.status,
    );

    function applyFilters(event: FormEvent) {
        event.preventDefault();
        router.get(
            base,
            Object.fromEntries(
                Object.entries(query).filter(([, value]) => value !== ''),
            ),
            { preserveState: true, replace: true },
        );
    }

    function openCreate() {
        setEditing(null);
        setForm({
            class_id: String(creatable[0]?.id ?? ''),
            title: '',
            type: 'midterm',
            exam_date: '',
            academic_year: '',
            hall: '',
        });
    }

    function openEdit(exam: Exam) {
        setEditing(exam.id);
        setForm({
            class_id: String(exam.classId),
            title: exam.title,
            type: exam.type,
            exam_date: exam.examDate ?? '',
            academic_year: exam.academicYear ?? '',
            hall: exam.hall ?? '',
        });
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        if (!form) return;
        setProcessing(true);
        const options = {
            preserveScroll: true,
            preserveState: 'errors' as const,
            onSuccess: (page: { props: Record<string, unknown> }) => {
                const flash = page.props.flash as { success?: string };
                if (flash?.success) toast.success(flash.success);
                setForm(null);
            },
            onFinish: () => setProcessing(false),
        };

        if (editing === null) router.post(base, form, options);
        else router.patch(`${base}/${editing}`, form, options);
    }

    return (
        <>
            <Head title={t('exams.title')} />
            <main className="w-full min-w-0 p-3 sm:p-5 xl:p-6">
                <div className="mx-auto flex max-w-6xl flex-col gap-4">
                    <header
                        className={`${cardClass} flex flex-col justify-between gap-4 sm:flex-row sm:items-center`}
                    >
                        <div>
                            <h1 className="text-2xl font-bold">
                                {t('exams.title')}
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('exams.description')}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {canManageRules && (
                                <Button asChild variant="outline">
                                    <Link href={`${base}/rules`}>
                                        <Settings2 className="size-4" />
                                        {t('exams.rules')}
                                    </Link>
                                </Button>
                            )}
                            {creatable.length > 0 && (
                                <Button onClick={openCreate}>
                                    <Plus className="size-4" />
                                    {t('exams.new')}
                                </Button>
                            )}
                        </div>
                    </header>

                    <form
                        onSubmit={applyFilters}
                        className={`${cardClass} grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto]`}
                    >
                        <input
                            className={inputClass}
                            aria-label={t('exams.search')}
                            placeholder={t('exams.search')}
                            value={query.search}
                            onChange={(event) =>
                                setQuery({
                                    ...query,
                                    search: event.target.value,
                                })
                            }
                        />
                        <select
                            className={inputClass}
                            aria-label={t('exams.field.class')}
                            value={query.class_id}
                            onChange={(event) =>
                                setQuery({
                                    ...query,
                                    class_id: event.target.value,
                                })
                            }
                        >
                            <option value="">{t('exams.allClasses')}</option>
                            {classes.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                        <select
                            className={inputClass}
                            aria-label={t('exams.allStatuses')}
                            value={query.status}
                            onChange={(event) =>
                                setQuery({
                                    ...query,
                                    status: event.target.value,
                                })
                            }
                        >
                            <option value="">{t('exams.allStatuses')}</option>
                            {['draft', 'published', 'cancelled'].map(
                                (value) => (
                                    <option key={value} value={value}>
                                        {t(
                                            `exams.status.${value}` as 'exams.title',
                                        )}
                                    </option>
                                ),
                            )}
                        </select>
                        <Button type="submit" variant="outline">
                            {t('exams.filter')}
                        </Button>
                    </form>

                    {exams.data.length === 0 ? (
                        <section className={`${cardClass} py-12 text-center`}>
                            <FileText className="mx-auto size-8 text-muted-foreground" />
                            <p className="mt-3 font-semibold">
                                {t('exams.empty')}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {filtered
                                    ? t('exams.emptyFiltered')
                                    : creatable.length > 0
                                      ? t('exams.emptyHint')
                                      : t('exams.emptyNoClass')}
                            </p>
                        </section>
                    ) : (
                        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {exams.data.map((exam) => (
                                <li
                                    key={exam.id}
                                    className={`${cardClass} flex flex-col gap-3`}
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <h2 className="min-w-0 font-semibold break-words">
                                            <bdi>{exam.title}</bdi>
                                        </h2>
                                        <StatusBadge status={exam.status} />
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        <bdi>{exam.className}</bdi> ·{' '}
                                        {t(typeKey(exam.type))} ·{' '}
                                        {formatDate(exam.examDate, locale)}
                                    </p>
                                    <div className="mt-auto flex flex-wrap gap-2">
                                        <Button asChild size="sm">
                                            <Link href={`${base}/${exam.id}`}>
                                                {t('exams.open')}
                                            </Link>
                                        </Button>
                                        {exam.canEdit &&
                                            exam.status !== 'cancelled' && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        openEdit(exam)
                                                    }
                                                >
                                                    {t('exams.edit')}
                                                </Button>
                                            )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}

                    {exams.links.length > 3 && (
                        <nav className="flex flex-wrap justify-center gap-1">
                            {exams.links.map((link) => (
                                <Button
                                    key={link.label}
                                    size="sm"
                                    variant={
                                        link.active ? 'default' : 'outline'
                                    }
                                    disabled={!link.url}
                                    onClick={() =>
                                        link.url && router.get(link.url)
                                    }
                                >
                                    {link.label
                                        .replace(/&laquo;.*/, '‹')
                                        .replace(/.*&raquo;/, '›')}
                                </Button>
                            ))}
                        </nav>
                    )}
                </div>
            </main>

            <Dialog
                open={form !== null}
                onOpenChange={(open) => !open && setForm(null)}
            >
                <DialogContent className="max-h-[90dvh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>
                            {editing === null
                                ? t('exams.new')
                                : t('exams.edit')}
                        </DialogTitle>
                        <DialogDescription>
                            {t('exams.formHint')}
                        </DialogDescription>
                    </DialogHeader>
                    {form && (
                        <form onSubmit={submit} className="grid gap-3">
                            {editing === null && (
                                <Field
                                    label={t('exams.field.class')}
                                    error={errors.class_id}
                                >
                                    <select
                                        className={inputClass}
                                        required
                                        value={form.class_id}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                class_id: event.target.value,
                                            })
                                        }
                                    >
                                        {creatable.map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                            )}
                            <Field
                                label={t('exams.field.title')}
                                error={errors.title}
                            >
                                <input
                                    className={inputClass}
                                    required
                                    maxLength={120}
                                    value={form.title}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            title: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Field
                                    label={t('exams.field.type')}
                                    error={errors.type}
                                >
                                    <select
                                        className={inputClass}
                                        value={form.type}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                type: event.target.value,
                                            })
                                        }
                                    >
                                        {types.map((type) => (
                                            <option key={type} value={type}>
                                                {t(typeKey(type))}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field
                                    label={t('exams.field.date')}
                                    error={errors.exam_date}
                                >
                                    <input
                                        type="date"
                                        className={inputClass}
                                        value={form.exam_date}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                exam_date: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('exams.field.year')}
                                    error={errors.academic_year}
                                >
                                    <input
                                        className={inputClass}
                                        maxLength={20}
                                        value={form.academic_year}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                academic_year:
                                                    event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('exams.field.hall')}
                                    error={errors.hall}
                                >
                                    <input
                                        className={inputClass}
                                        maxLength={80}
                                        value={form.hall}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                hall: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            </div>
                            <InputError message={errors.exam} />
                            <div className="flex flex-wrap justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setForm(null)}
                                >
                                    {t('exams.close')}
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {editing === null
                                        ? t('exams.create')
                                        : t('exams.save')}
                                </Button>
                            </div>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: React.ReactNode;
}) {
    return (
        <label className="grid gap-1 text-sm font-medium">
            {label}
            {children}
            <InputError message={error} />
        </label>
    );
}
