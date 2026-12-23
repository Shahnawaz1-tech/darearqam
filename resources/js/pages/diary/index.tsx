import { Head, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { SelectField } from '@/components/classwork/class-fields';
import { DiaryList, type DiaryEntry } from '@/components/classwork/diary-list';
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
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

type Entry = DiaryEntry & { classId: number; canChange: boolean };
type Filters = { class_id: string; date: string };
type Props = {
    entries: Paginated<Entry>;
    classes: Option[];
    filters: Filters;
    today: string;
    base: string;
};
type Form = {
    id: number | null;
    class_id: string;
    date: string;
    topic: string;
    homework_note: string;
};

export default function DiaryIndex({
    entries,
    classes,
    filters,
    today,
    base,
}: Props) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const [form, setForm] = useState<Form | null>(null);
    const [removing, setRemoving] = useState<number | null>(null);

    function show(change: Partial<Filters>) {
        router.get(
            base,
            Object.fromEntries(
                Object.entries({ ...filters, ...change }).filter(
                    ([, value]) => value !== '',
                ),
            ),
            { preserveState: true, replace: true },
        );
    }

    function save(event: FormEvent) {
        event.preventDefault();
        if (!form) return;
        const { id, ...data } = form;
        const done = options(() => setForm(null));
        if (id === null) router.post(base, data, done);
        else router.patch(`${base}/${id}`, data, done);
    }

    return (
        <>
            <Head title={t('diary.title')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('diary.title')}
                    description={t('diary.description')}
                    actions={
                        classes.length > 0 ? (
                            <Button
                                onClick={() =>
                                    setForm({
                                        id: null,
                                        class_id:
                                            filters.class_id ||
                                            (classes.length === 1
                                                ? String(classes[0].id)
                                                : ''),
                                        date: today,
                                        topic: '',
                                        homework_note: '',
                                    })
                                }
                            >
                                <Plus className="size-4" />
                                {t('diary.new')}
                            </Button>
                        ) : undefined
                    }
                />
                <section
                    className={`${cardClass} grid items-end gap-3 sm:grid-cols-[1fr_1fr_auto]`}
                >
                    <Field label={t('classwork.class')}>
                        <select
                            className={inputClass}
                            value={filters.class_id}
                            onChange={(event) =>
                                show({ class_id: event.target.value })
                            }
                        >
                            <option value="">
                                {t('classwork.allClasses')}
                            </option>
                            {classes.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label={t('classwork.date')}>
                        <input
                            type="date"
                            max={today}
                            className={inputClass}
                            value={filters.date}
                            onChange={(event) =>
                                show({ date: event.target.value })
                            }
                        />
                    </Field>
                    <Button
                        variant="outline"
                        disabled={!filters.class_id && !filters.date}
                        onClick={() => show({ class_id: '', date: '' })}
                    >
                        {t('classwork.clear')}
                    </Button>
                </section>

                {entries.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            classes.length === 0
                                ? 'classwork.noClasses'
                                : filters.class_id || filters.date
                                  ? 'classwork.noMatches'
                                  : 'diary.empty',
                        )}
                    </EmptyCard>
                ) : (
                    <section className={cardClass}>
                        <DiaryList
                            entries={entries.data}
                            actions={(id) => {
                                const item = entries.data.find(
                                    (entry) => entry.id === id,
                                );
                                return item?.canChange ? (
                                    <RowActions
                                        onEdit={() =>
                                            setForm({
                                                id,
                                                class_id: String(item.classId),
                                                date: item.date,
                                                topic: item.topic ?? '',
                                                homework_note:
                                                    item.homework ?? '',
                                            })
                                        }
                                        onDelete={() => setRemoving(id)}
                                    />
                                ) : null;
                            }}
                        />
                    </section>
                )}
                <Pager links={entries.links} />
            </AdminPageContent>

            {form && (
                <Dialog open onOpenChange={(open) => !open && setForm(null)}>
                    <DialogContent className="max-h-[90svh] overflow-y-auto">
                        <DialogHeader>
                            <DialogTitle>
                                {t(
                                    form.id === null
                                        ? 'diary.new'
                                        : 'diary.edit',
                                )}
                            </DialogTitle>
                            <DialogDescription>
                                {t('diary.hint')}
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={save} className="grid gap-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <SelectField
                                    label={t('classwork.class')}
                                    value={form.class_id}
                                    options={classes}
                                    required
                                    error={errors.class_id}
                                    onChange={(class_id) =>
                                        setForm({ ...form, class_id })
                                    }
                                />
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
                                label={t('diary.topic')}
                                error={errors.topic}
                            >
                                <input
                                    maxLength={200}
                                    className={inputClass}
                                    value={form.topic}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            topic: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <Field
                                label={t('diary.homework')}
                                error={errors.homework_note}
                            >
                                <textarea
                                    rows={3}
                                    maxLength={2000}
                                    className={`${inputClass} h-auto py-2`}
                                    value={form.homework_note}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            homework_note: event.target.value,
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
                    title={t('diary.delete')}
                    text={t('diary.deleteText')}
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
