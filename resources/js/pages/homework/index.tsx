import { Head, Link, router, usePage } from '@inertiajs/react';
import { Paperclip, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    SelectField,
    type ClassChoice,
} from '@/components/classwork/class-fields';
import {
    ConfirmDialog,
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

export type HomeworkHeader = {
    id: number;
    title: string;
    description: string | null;
    classId: number;
    className: string | null;
    sectionId: number | null;
    section: string | null;
    subjectId: number | null;
    subject: string | null;
    dueDate: string | null;
    past: boolean;
    totalMarks: number | null;
    hasAttachment: boolean;
};
type Homework = HomeworkHeader & {
    students: number;
    waiting: number;
    checked: number;
};
type Filters = { search: string; class_id: string; state: string };
type Props = {
    homework: Paginated<Homework>;
    classes: ClassChoice[];
    filters: Filters;
    today: string;
    base: string;
};
type Form = {
    id: number | null;
    class_id: string;
    section_id: string;
    subject_id: string;
    title: string;
    description: string;
    due_date: string;
    total_marks: string;
    attachment: File | null;
    remove_attachment: boolean;
    hasAttachment: boolean;
};

export default function HomeworkIndex({
    homework,
    classes,
    filters,
    today,
    base,
}: Props) {
    const { t, locale } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const [query, setQuery] = useState(filters);
    const [form, setForm] = useState<Form | null>(null);
    const [removing, setRemoving] = useState<Homework | null>(null);
    const chosen = classes.find((item) => String(item.id) === form?.class_id);
    const filtered = Object.values(filters).some(Boolean);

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
        setForm({
            id: null,
            class_id:
                filters.class_id ||
                (classes.length === 1 ? String(classes[0].id) : ''),
            section_id: '',
            subject_id: '',
            title: '',
            description: '',
            due_date: '',
            total_marks: '',
            attachment: null,
            remove_attachment: false,
            hasAttachment: false,
        });
    }

    function openEdit(item: Homework) {
        setForm({
            id: item.id,
            class_id: String(item.classId),
            section_id: String(item.sectionId ?? ''),
            subject_id: String(item.subjectId ?? ''),
            title: item.title,
            description: item.description ?? '',
            due_date: item.dueDate ?? '',
            total_marks: String(item.totalMarks ?? ''),
            attachment: null,
            remove_attachment: false,
            hasAttachment: item.hasAttachment,
        });
    }

    function save(event: FormEvent) {
        event.preventDefault();
        if (!form) return;
        const { id, hasAttachment: _, attachment, ...fields } = form;
        const data = {
            ...fields,
            remove_attachment: form.remove_attachment ? 1 : 0,
            ...(attachment ? { attachment } : {}),
            // A file can only be sent with POST.
            ...(id === null ? {} : { _method: 'patch' }),
        };
        router.post(id === null ? base : `${base}/${id}`, data, {
            ...options(() => setForm(null)),
            forceFormData: true,
        });
    }

    return (
        <>
            <Head title={t('homework.title')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('homework.title')}
                    description={t('homework.description')}
                    actions={
                        classes.length > 0 ? (
                            <Button onClick={openCreate}>
                                <Plus className="size-4" />
                                {t('homework.new')}
                            </Button>
                        ) : undefined
                    }
                />

                <form
                    onSubmit={applyFilters}
                    className={`${cardClass} grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto]`}
                >
                    <input
                        type="search"
                        className={inputClass}
                        aria-label={t('homework.search')}
                        placeholder={t('homework.search')}
                        value={query.search}
                        onChange={(event) =>
                            setQuery({ ...query, search: event.target.value })
                        }
                    />
                    <select
                        className={inputClass}
                        aria-label={t('classwork.class')}
                        value={query.class_id}
                        onChange={(event) =>
                            setQuery({ ...query, class_id: event.target.value })
                        }
                    >
                        <option value="">{t('classwork.allClasses')}</option>
                        {classes.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                    <select
                        className={inputClass}
                        aria-label={t('homework.dueDate')}
                        value={query.state}
                        onChange={(event) =>
                            setQuery({ ...query, state: event.target.value })
                        }
                    >
                        <option value="">{t('homework.all')}</option>
                        <option value="open">{t('homework.open')}</option>
                        <option value="past">{t('homework.past')}</option>
                    </select>
                    <Button type="submit" variant="outline">
                        <Search className="size-4" />
                        {t('classwork.show')}
                    </Button>
                </form>

                {classes.length === 0 ? (
                    <EmptyCard>{t('classwork.noClasses')}</EmptyCard>
                ) : homework.data.length === 0 ? (
                    <EmptyCard>
                        {t(filtered ? 'classwork.noMatches' : 'homework.empty')}
                    </EmptyCard>
                ) : (
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {homework.data.map((item) => (
                            <li
                                key={item.id}
                                className={`${cardClass} flex flex-col gap-3`}
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <h2 className="text-lg font-semibold break-words">
                                            <Link
                                                href={`${base}/${item.id}`}
                                                className="hover:underline"
                                            >
                                                <bdi>{item.title}</bdi>
                                            </Link>
                                        </h2>
                                        <HomeworkMeta item={item} />
                                    </div>
                                    {item.waiting > 0 && (
                                        <span className="shrink-0 rounded-md bg-warning-soft px-2 py-0.5 text-xs font-semibold text-warning-ink">
                                            {t('homework.waiting', {
                                                count: item.waiting,
                                            })}
                                        </span>
                                    )}
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    {item.dueDate
                                        ? t(
                                              item.past
                                                  ? 'homework.wasDue'
                                                  : 'homework.due',
                                              {
                                                  date: formatDate(
                                                      item.dueDate,
                                                      locale,
                                                  ),
                                              },
                                          )
                                        : t('homework.noDue')}
                                    {' · '}
                                    {t('homework.checkedOf', {
                                        checked: item.checked,
                                        students: item.students,
                                    })}
                                </p>
                                <div className="mt-auto flex flex-wrap gap-2">
                                    <Button asChild size="sm">
                                        <Link href={`${base}/${item.id}`}>
                                            {t('homework.openWork')}
                                        </Link>
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => openEdit(item)}
                                    >
                                        <Pencil className="size-4" />
                                        {t('classwork.edit')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={
                                            item.waiting + item.checked > 0
                                        }
                                        title={
                                            item.waiting + item.checked > 0
                                                ? t('homework.deleteBlocked')
                                                : undefined
                                        }
                                        onClick={() => setRemoving(item)}
                                    >
                                        <Trash2 className="size-4" />
                                        {t('classwork.delete')}
                                    </Button>
                                </div>
                                {item.waiting + item.checked > 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        {t('homework.deleteBlocked')}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <Pager links={homework.links} />
            </AdminPageContent>

            {form && (
                <Dialog open onOpenChange={(open) => !open && setForm(null)}>
                    <DialogContent className="max-h-[90svh] overflow-y-auto">
                        <DialogHeader>
                            <DialogTitle>
                                {t(
                                    form.id === null
                                        ? 'homework.new'
                                        : 'homework.edit',
                                )}
                            </DialogTitle>
                            <DialogDescription>
                                {t(
                                    form.id === null
                                        ? 'homework.formHint'
                                        : 'homework.editHint',
                                )}
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={save} className="grid gap-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <SelectField
                                    label={t('classwork.class')}
                                    value={form.class_id}
                                    options={classes}
                                    required
                                    disabled={form.id !== null}
                                    error={errors.class_id}
                                    onChange={(class_id) =>
                                        setForm({
                                            ...form,
                                            class_id,
                                            section_id: '',
                                            subject_id: '',
                                        })
                                    }
                                />
                                {(chosen?.sections.length ?? 0) > 0 && (
                                    <SelectField
                                        label={t('classwork.section')}
                                        value={form.section_id}
                                        options={chosen?.sections ?? []}
                                        empty={t('classwork.wholeClass')}
                                        disabled={form.id !== null}
                                        error={errors.section_id}
                                        onChange={(section_id) =>
                                            setForm({ ...form, section_id })
                                        }
                                    />
                                )}
                                <SelectField
                                    label={t('classwork.subject')}
                                    value={form.subject_id}
                                    options={chosen?.subjects ?? []}
                                    empty={t('homework.noSubject')}
                                    error={errors.subject_id}
                                    onChange={(subject_id) =>
                                        setForm({ ...form, subject_id })
                                    }
                                />
                            </div>
                            <Field
                                label={t('homework.name')}
                                error={errors.title}
                            >
                                <input
                                    required
                                    maxLength={180}
                                    className={inputClass}
                                    value={form.title}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            title: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <Field
                                label={t('homework.details')}
                                error={errors.description}
                            >
                                <textarea
                                    rows={4}
                                    maxLength={5000}
                                    className={`${inputClass} h-auto py-2`}
                                    value={form.description}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            description: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label={t('homework.dueDate')}
                                    error={errors.due_date}
                                >
                                    <input
                                        type="date"
                                        min={
                                            form.id === null ? today : undefined
                                        }
                                        className={inputClass}
                                        value={form.due_date}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                due_date: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('homework.totalMarks')}
                                    hint={t('homework.totalMarksHint')}
                                    error={errors.total_marks}
                                >
                                    <input
                                        type="number"
                                        min={1}
                                        max={1000}
                                        className={inputClass}
                                        value={form.total_marks}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                total_marks: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            </div>
                            <Field
                                label={t(
                                    form.hasAttachment
                                        ? 'homework.replaceFile'
                                        : 'homework.file',
                                )}
                                hint={t('homework.fileHint')}
                                error={errors.attachment}
                            >
                                <input
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png,.docx"
                                    className="block w-full rounded-lg border border-input p-2 text-sm"
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            attachment:
                                                event.target.files?.[0] ?? null,
                                        })
                                    }
                                />
                            </Field>
                            {form.hasAttachment && !form.attachment && (
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="size-4"
                                        checked={form.remove_attachment}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                remove_attachment:
                                                    event.target.checked,
                                            })
                                        }
                                    />
                                    {t('homework.removeFile')}
                                </label>
                            )}
                            <FormButtons
                                label={t('classwork.save')}
                                processing={processing}
                                onCancel={() => setForm(null)}
                            />
                        </form>
                    </DialogContent>
                </Dialog>
            )}

            {removing && (
                <ConfirmDialog
                    title={t('homework.delete')}
                    text={t('homework.deleteText', { name: removing.title })}
                    action={t('classwork.delete')}
                    processing={processing}
                    onClose={() => setRemoving(null)}
                    onConfirm={() =>
                        router.delete(
                            `${base}/${removing.id}`,
                            options(() => setRemoving(null)),
                        )
                    }
                />
            )}
        </>
    );
}

export function HomeworkMeta({ item }: { item: HomeworkHeader }) {
    return (
        <p className="flex flex-wrap items-center gap-x-1 text-sm text-muted-foreground">
            {[item.className, item.section, item.subject]
                .filter(Boolean)
                .map((text, index) => (
                    <span key={index}>
                        {index > 0 && '· '}
                        <bdi>{text}</bdi>
                    </span>
                ))}
            {item.hasAttachment && (
                <Paperclip className="size-3.5" aria-hidden />
            )}
        </p>
    );
}
