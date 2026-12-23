import { Head, router, usePage } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { RemarkList, type Remark } from '@/components/classwork/remark-list';
import { RowActions } from '@/components/classwork/row-actions';
import {
    ConfirmDialog,
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import {
    StudentPicker,
    type StudentChoice,
} from '@/components/classwork/student-picker';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type Row = Remark & {
    student: string | null;
    className: string | null;
    canChange: boolean;
};
type Filters = { search: string; class_id: string; category: string };
type Props = {
    remarks: Paginated<Row>;
    classes: Option[];
    students?: StudentChoice[];
    categories: string[];
    filters: Filters;
    today: string;
    base: string;
};
type Form = {
    id: number | null;
    student: string | null;
    student_id: string;
    category: string;
    body: string;
    date: string;
};

export default function RemarksIndex({
    remarks,
    classes,
    students,
    categories,
    filters,
    today,
    base,
}: Props) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const [query, setQuery] = useState(filters);
    const [form, setForm] = useState<Form | null>(null);
    const [removing, setRemoving] = useState<number | null>(null);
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

    function save(event: FormEvent) {
        event.preventDefault();
        if (!form) return;
        const { id, student: _, student_id, ...data } = form;
        const done = options(() => setForm(null));
        if (id === null) router.post(base, { ...data, student_id }, done);
        else router.patch(`${base}/${id}`, data, done);
    }

    return (
        <>
            <Head title={t('remarks.title')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('remarks.title')}
                    description={t('remarks.description')}
                    actions={
                        classes.length > 0 ? (
                            <Button
                                onClick={() =>
                                    setForm({
                                        id: null,
                                        student: null,
                                        student_id: '',
                                        category: '',
                                        body: '',
                                        date: today,
                                    })
                                }
                            >
                                <Plus className="size-4" />
                                {t('remarks.new')}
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
                        aria-label={t('classwork.searchStudents')}
                        placeholder={t('classwork.searchStudents')}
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
                        aria-label={t('remarks.kind')}
                        value={query.category}
                        onChange={(event) =>
                            setQuery({ ...query, category: event.target.value })
                        }
                    >
                        <option value="">{t('remarks.all')}</option>
                        {categories.map((item) => (
                            <option key={item} value={item}>
                                {t(
                                    `remarks.category.${item}` as TranslationKey,
                                )}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" variant="outline">
                        <Search className="size-4" />
                        {t('classwork.show')}
                    </Button>
                </form>

                {remarks.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            classes.length === 0
                                ? 'classwork.noClasses'
                                : filtered
                                  ? 'classwork.noMatches'
                                  : 'remarks.empty',
                        )}
                    </EmptyCard>
                ) : (
                    <section className={cardClass}>
                        <RemarkList
                            remarks={remarks.data}
                            actions={(id) => {
                                const item = remarks.data.find(
                                    (row) => row.id === id,
                                );
                                return item?.canChange ? (
                                    <RowActions
                                        onEdit={() =>
                                            setForm({
                                                id,
                                                student: item.student,
                                                student_id: '',
                                                category: categories.includes(
                                                    item.category,
                                                )
                                                    ? item.category
                                                    : '',
                                                body: item.body,
                                                date: item.date,
                                            })
                                        }
                                        onDelete={() => setRemoving(id)}
                                    />
                                ) : null;
                            }}
                        />
                    </section>
                )}
                <Pager links={remarks.links} />
            </AdminPageContent>

            {form && (
                <Dialog open onOpenChange={(open) => !open && setForm(null)}>
                    <DialogContent className="max-h-[90svh] overflow-y-auto">
                        <DialogHeader>
                            <DialogTitle>
                                {form.id === null
                                    ? t('remarks.new')
                                    : form.student}
                            </DialogTitle>
                            <DialogDescription>
                                {t('remarks.hint')}
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={save} className="grid gap-4">
                            {form.id === null && (
                                <StudentPicker
                                    classes={classes}
                                    students={students}
                                    value={form.student_id}
                                    error={errors.student_id}
                                    onChange={(student_id) =>
                                        setForm({ ...form, student_id })
                                    }
                                />
                            )}
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label={t('remarks.kind')}
                                    error={errors.category}
                                >
                                    <select
                                        required
                                        className={inputClass}
                                        value={form.category}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                category: event.target.value,
                                            })
                                        }
                                    >
                                        <option value="">
                                            {t('classwork.choose')}
                                        </option>
                                        {categories.map((item) => (
                                            <option key={item} value={item}>
                                                {t(
                                                    `remarks.category.${item}` as TranslationKey,
                                                )}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field
                                    label={t('classwork.date')}
                                    error={errors.date}
                                >
                                    <input
                                        type="date"
                                        required
                                        max={today}
                                        className={inputClass}
                                        value={form.date}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                date: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            </div>
                            <Field
                                label={t('remarks.body')}
                                error={errors.body}
                            >
                                <textarea
                                    required
                                    rows={4}
                                    maxLength={2000}
                                    className={`${inputClass} h-auto py-2`}
                                    value={form.body}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            body: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <FormButtons
                                label={t('classwork.save')}
                                processing={processing}
                                onCancel={() => setForm(null)}
                            />
                        </form>
                    </DialogContent>
                </Dialog>
            )}
            {removing !== null && (
                <ConfirmDialog
                    title={t('remarks.delete')}
                    text={t('remarks.deleteText')}
                    action={t('classwork.delete')}
                    processing={processing}
                    onClose={() => setRemoving(null)}
                    onConfirm={() =>
                        router.delete(
                            `${base}/${removing}`,
                            options(() => setRemoving(null)),
                        )
                    }
                />
            )}
        </>
    );
}
