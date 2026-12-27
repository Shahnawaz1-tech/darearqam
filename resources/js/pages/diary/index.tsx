import { Head, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    movedTo,
    WorkFields,
    WorkFilters,
    type WorkClass,
    type WorkPlace,
} from '@/components/classwork/class-fields';
import { DiaryList, type DiaryEntry } from '@/components/classwork/diary-list';
import { RowActions } from '@/components/classwork/row-actions';
import {
    ConfirmDialog,
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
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

type Entry = DiaryEntry & {
    classId: number;
    sectionId: number | null;
    subjectId: number | null;
    canChange: boolean;
};
type Filters = WorkPlace & { date: string };
type Props = {
    entries: Paginated<Entry>;
    classes: WorkClass[];
    filters: Filters;
    today: string;
    base: string;
};
type Form = WorkPlace & {
    id: number | null;
    date: string;
    topic: string;
    classwork: string;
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
    const filtered = Object.values(filters).some(Boolean);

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
                                        ...movedTo(
                                            classes,
                                            {
                                                class_id: '',
                                                section_id: '',
                                                subject_id: '',
                                            },
                                            {
                                                class_id:
                                                    filters.class_id ||
                                                    (classes.length === 1
                                                        ? String(classes[0].id)
                                                        : ''),
                                                section_id: filters.section_id,
                                                subject_id: filters.subject_id,
                                            },
                                        ),
                                        id: null,
                                        date: today,
                                        topic: '',
                                        classwork: '',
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
                    className={`${cardClass} grid grid-cols-2 items-end gap-3 lg:grid-cols-[1fr_1fr_1fr_1fr_auto] [&>*]:min-w-0`}
                >
                    <WorkFilters
                        classes={classes}
                        value={filters}
                        onChange={show}
                    />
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
                        className="col-span-2 lg:col-span-1"
                        disabled={!filtered}
                        onClick={() =>
                            show({
                                class_id: '',
                                section_id: '',
                                subject_id: '',
                                date: '',
                            })
                        }
                    >
                        {t('classwork.clear')}
                    </Button>
                </section>

                {entries.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            classes.length === 0
                                ? 'classwork.noClasses'
                                : filtered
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
                                                section_id: String(
                                                    item.sectionId ?? '',
                                                ),
                                                subject_id: String(
                                                    item.subjectId ?? '',
                                                ),
                                                classwork: item.classwork ?? '',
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
                                <WorkFields
                                    classes={classes}
                                    value={form}
                                    errors={errors}
                                    noSubject={t('diary.noSubject')}
                                    onChange={(place) =>
                                        setForm({ ...form, ...place })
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
                                label={t('diary.classwork')}
                                error={errors.classwork}
                            >
                                <textarea
                                    rows={3}
                                    maxLength={2000}
                                    className={`${inputClass} h-auto py-2`}
                                    value={form.classwork}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            classwork: event.target.value,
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
