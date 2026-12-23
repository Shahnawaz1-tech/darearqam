import { Head, router, usePage } from '@inertiajs/react';
import { Pencil, Plus, Trash2, Video } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    ConfirmDialog,
    EmptyCard,
    Field,
    FormButtons,
    formatClock,
    useSave,
    WEEK,
    weekdayName,
    type Option,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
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

type Slot = {
    id: number;
    weekday: number;
    startsAt: string;
    endsAt: string;
    classId: number;
    className: string | null;
    sectionId: number | null;
    section: string | null;
    subjectId: number | null;
    subject: string | null;
    teacherId: number | null;
    teacher: string | null;
    room: string | null;
    liveUrl: string | null;
};
type Props = {
    classes: Option[];
    classId: number | null;
    slots: Slot[];
    sections: Option[];
    subjects: (Option & { teacher_id: number | null })[];
    teachers: Option[];
    canManage: boolean;
};
type Form = {
    id: number | null;
    weekdays: number[];
    section_id: string;
    subject_id: string;
    teacher_id: string;
    starts_at: string;
    ends_at: string;
    room: string;
    live_url: string;
};

const base = '/admin/timetable';

export default function Timetable({
    classes,
    classId,
    slots,
    sections,
    subjects,
    teachers,
    canManage,
}: Props) {
    const { t, locale } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const [form, setForm] = useState<Form | null>(null);
    const [removing, setRemoving] = useState<Slot | null>(null);
    const days = WEEK.map((weekday) => ({
        weekday,
        slots: slots.filter((slot) => slot.weekday === weekday),
    })).filter((day) => day.slots.length > 0);

    function openCreate() {
        // Periods usually follow one another, so start where the last one ended.
        const last = slots.at(-1);
        setForm({
            id: null,
            weekdays: [],
            section_id: '',
            subject_id: '',
            teacher_id: '',
            starts_at: last?.endsAt ?? '08:00',
            ends_at: '',
            room: last?.room ?? '',
            live_url: '',
        });
    }

    function openEdit(slot: Slot) {
        setForm({
            id: slot.id,
            weekdays: [slot.weekday],
            section_id: String(slot.sectionId ?? ''),
            subject_id: String(slot.subjectId ?? ''),
            teacher_id: String(slot.teacherId ?? ''),
            starts_at: slot.startsAt,
            ends_at: slot.endsAt,
            room: slot.room ?? '',
            live_url: slot.liveUrl ?? '',
        });
    }

    function toggleDay(weekday: number) {
        if (!form) return;
        const weekdays =
            form.id !== null
                ? [weekday]
                : form.weekdays.includes(weekday)
                  ? form.weekdays.filter((day) => day !== weekday)
                  : [...form.weekdays, weekday];
        setForm({ ...form, weekdays });
    }

    function chooseSubject(value: string) {
        if (!form) return;
        const teacher = subjects.find(
            (subject) => String(subject.id) === value,
        )?.teacher_id;
        const known = teachers.some((item) => item.id === teacher);
        setForm({
            ...form,
            subject_id: value,
            teacher_id:
                form.teacher_id || (known ? String(teacher) : form.teacher_id),
        });
    }

    function save(event: FormEvent) {
        event.preventDefault();
        if (!form) return;
        const { id, weekdays, ...rest } = form;
        const data = { ...rest, class_id: classId };
        const done = options(() => setForm(null));
        if (id === null) router.post(base, { ...data, weekdays }, done);
        else
            router.patch(
                `${base}/${id}`,
                { ...data, weekday: weekdays[0] },
                done,
            );
    }

    return (
        <>
            <Head title={t('timetable.title')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t(canManage ? 'timetable.title' : 'timetable.mine')}
                    description={t(
                        canManage
                            ? 'timetable.description'
                            : 'timetable.mineDescription',
                    )}
                    actions={
                        canManage && classId !== null ? (
                            <Button
                                onClick={openCreate}
                                disabled={subjects.length === 0}
                            >
                                <Plus className="size-4" />
                                {t('timetable.add')}
                            </Button>
                        ) : undefined
                    }
                />

                {canManage && classes.length > 0 && (
                    <section className={cardClass}>
                        <Field
                            label={t('classwork.class')}
                            className="max-w-md"
                        >
                            <select
                                className={inputClass}
                                value={classId ?? ''}
                                onChange={(event) =>
                                    router.get(
                                        base,
                                        { class_id: event.target.value },
                                        { preserveState: true },
                                    )
                                }
                            >
                                {classes.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </section>
                )}

                {canManage && classId === null ? (
                    <EmptyCard>{t('classwork.noClasses')}</EmptyCard>
                ) : canManage && subjects.length === 0 ? (
                    <EmptyCard>{t('timetable.noSubjects')}</EmptyCard>
                ) : days.length === 0 ? (
                    <EmptyCard>
                        {t(
                            canManage
                                ? 'timetable.empty'
                                : 'timetable.mineEmpty',
                        )}
                    </EmptyCard>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {days.map((day) => (
                            <section key={day.weekday} className={cardClass}>
                                <h2 className="border-b border-border pb-2 text-lg font-semibold">
                                    {weekdayName(day.weekday, locale)}
                                </h2>
                                <ul className="divide-y divide-border">
                                    {day.slots.map((slot) => (
                                        <li
                                            key={slot.id}
                                            className="flex items-start gap-3 py-3 last:pb-0"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <p className="text-xs text-muted-foreground">
                                                    <bdi>
                                                        {formatClock(
                                                            slot.startsAt,
                                                            locale,
                                                        )}
                                                    </bdi>
                                                    {' – '}
                                                    <bdi>
                                                        {formatClock(
                                                            slot.endsAt,
                                                            locale,
                                                        )}
                                                    </bdi>
                                                </p>
                                                <p className="font-semibold break-words">
                                                    <bdi>
                                                        {slot.subject ?? '—'}
                                                    </bdi>
                                                </p>
                                                <p className="text-sm break-words text-muted-foreground">
                                                    {[
                                                        canManage
                                                            ? null
                                                            : slot.className,
                                                        slot.section,
                                                        canManage
                                                            ? (slot.teacher ??
                                                              t(
                                                                  'timetable.noTeacher',
                                                              ))
                                                            : null,
                                                        slot.room,
                                                    ]
                                                        .filter(Boolean)
                                                        .map((text, index) => (
                                                            <span key={index}>
                                                                {index > 0 &&
                                                                    ' · '}
                                                                <bdi>
                                                                    {text}
                                                                </bdi>
                                                            </span>
                                                        ))}
                                                </p>
                                                {slot.liveUrl && (
                                                    <a
                                                        href={slot.liveUrl}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="mt-1 inline-flex items-center gap-1 text-sm font-medium text-brand-ink underline"
                                                    >
                                                        <Video className="size-4" />
                                                        {t('timetable.online')}
                                                    </a>
                                                )}
                                            </div>
                                            {canManage && (
                                                <div className="flex gap-1">
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label={t(
                                                            'timetable.editPeriod',
                                                            {
                                                                name:
                                                                    slot.subject ??
                                                                    '',
                                                            },
                                                        )}
                                                        onClick={() =>
                                                            openEdit(slot)
                                                        }
                                                    >
                                                        <Pencil className="size-4" />
                                                    </Button>
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label={t(
                                                            'timetable.removePeriod',
                                                            {
                                                                name:
                                                                    slot.subject ??
                                                                    '',
                                                            },
                                                        )}
                                                        onClick={() =>
                                                            setRemoving(slot)
                                                        }
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </div>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ))}
                    </div>
                )}
            </AdminPageContent>

            {form && (
                <Dialog open onOpenChange={(open) => !open && setForm(null)}>
                    <DialogContent className="max-h-[90svh] overflow-y-auto">
                        <DialogHeader>
                            <DialogTitle>
                                {t(
                                    form.id === null
                                        ? 'timetable.add'
                                        : 'timetable.edit',
                                )}
                            </DialogTitle>
                            <DialogDescription>
                                {classes.find((item) => item.id === classId)
                                    ?.name ?? ''}
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={save} className="grid gap-4">
                            <fieldset>
                                <legend className="mb-1 text-sm font-medium">
                                    {t(
                                        form.id === null
                                            ? 'timetable.days'
                                            : 'timetable.day',
                                    )}
                                </legend>
                                <div className="flex flex-wrap gap-2">
                                    {WEEK.map((weekday) => (
                                        <Button
                                            key={weekday}
                                            type="button"
                                            size="sm"
                                            variant={
                                                form.weekdays.includes(weekday)
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            aria-pressed={form.weekdays.includes(
                                                weekday,
                                            )}
                                            onClick={() => toggleDay(weekday)}
                                        >
                                            {weekdayName(weekday, locale)}
                                        </Button>
                                    ))}
                                </div>
                                <InputError
                                    message={errors.weekdays ?? errors.weekday}
                                    className="mt-1"
                                />
                            </fieldset>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label={t('timetable.from')}
                                    error={errors.starts_at}
                                >
                                    <input
                                        type="time"
                                        required
                                        className={inputClass}
                                        value={form.starts_at}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                starts_at: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('timetable.to')}
                                    error={errors.ends_at}
                                >
                                    <input
                                        type="time"
                                        required
                                        className={inputClass}
                                        value={form.ends_at}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                ends_at: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('classwork.subject')}
                                    error={errors.subject_id}
                                >
                                    <select
                                        required
                                        className={inputClass}
                                        value={form.subject_id}
                                        onChange={(event) =>
                                            chooseSubject(event.target.value)
                                        }
                                    >
                                        <option value="">
                                            {t('classwork.choose')}
                                        </option>
                                        {subjects.map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field
                                    label={t('timetable.teacher')}
                                    error={errors.teacher_id}
                                >
                                    <select
                                        className={inputClass}
                                        value={form.teacher_id}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                teacher_id: event.target.value,
                                            })
                                        }
                                    >
                                        <option value="">
                                            {t('timetable.noTeacher')}
                                        </option>
                                        {teachers.map((item) => (
                                            <option
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                {sections.length > 0 && (
                                    <Field
                                        label={t('classwork.section')}
                                        error={errors.section_id}
                                    >
                                        <select
                                            className={inputClass}
                                            value={form.section_id}
                                            onChange={(event) =>
                                                setForm({
                                                    ...form,
                                                    section_id:
                                                        event.target.value,
                                                })
                                            }
                                        >
                                            <option value="">
                                                {t('classwork.wholeClass')}
                                            </option>
                                            {sections.map((item) => (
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
                                    label={t('timetable.room')}
                                    error={errors.room}
                                >
                                    <input
                                        className={inputClass}
                                        maxLength={60}
                                        value={form.room}
                                        onChange={(event) =>
                                            setForm({
                                                ...form,
                                                room: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            </div>
                            <Field
                                label={t('timetable.link')}
                                error={errors.live_url}
                            >
                                <input
                                    type="url"
                                    dir="ltr"
                                    className={inputClass}
                                    placeholder="https://"
                                    value={form.live_url}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            live_url: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <p className="text-xs text-muted-foreground">
                                {t('timetable.accessHint')}
                            </p>
                            <InputError message={errors.class_id} />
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
                    title={t('timetable.remove')}
                    text={t('timetable.removeText', {
                        name: removing.subject ?? '',
                        day: weekdayName(removing.weekday, locale),
                    })}
                    action={t('timetable.remove')}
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
