import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    BookOpen,
    CalendarClock,
    Pencil,
    Plus,
    School,
    Trash2,
    Video,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Empty } from '@/components/academics/empty';
import { RowMenu } from '@/components/academics/row-menu';
import { AcademicTabs } from '@/components/admin/academic-tabs';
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
import { WeekGrid } from '@/components/timetable/week-grid';
import { useSessionLabel } from '@/components/academics/class-picker';
import type { SessionOption } from '@/components/academics/types';
import { WatchDuties, type Duty } from '@/components/exams/watch-duties';
import { useI18n } from '@/lib/i18n';
import { create as addClass } from '@/routes/admin/classes';
import { create as addSubject } from '@/routes/admin/subjects';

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
type SubjectChoice = Option & {
    teacher_id: number | null;
    /** The sections that learn it. Null: all of them. */
    sections: number[] | null;
    /** Section => its own teacher for this subject. */
    section_teachers: Record<string, number>;
};
type Props = {
    classes: (Option & {
        session_ids: number[];
        other_session: string | null;
    })[];
    academicSessions: SessionOption[];
    sessionId: number | null;
    classId: number | null;
    sectionId: number | null;
    duties: Duty[];
    slots: Slot[];
    sections: Option[];
    subjects: SubjectChoice[];
    teachers: Option[];
    canManage: boolean;
    /** Whether this person may also add classes and subjects. */
    canSetUp: boolean;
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
    academicSessions,
    sessionId,
    classId,
    sectionId,
    duties,
    slots,
    sections,
    subjects,
    teachers,
    canManage,
    canSetUp,
}: Props) {
    const { t, locale } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const sessionLabel = useSessionLabel();
    const { processing, options } = useSave();
    const [form, setForm] = useState<Form | null>(null);
    const [removing, setRemoving] = useState<Slot | null>(null);
    const days = WEEK.map((weekday) => ({
        weekday,
        slots: slots.filter((slot) => slot.weekday === weekday),
    })).filter((day) => day.slots.length > 0);

    const offered = classes.filter(
        (item) =>
            sessionId === null ||
            item.id === classId ||
            item.session_ids.includes(sessionId),
    );
    const place = sections.find((item) => item.id === sectionId);
    // Only the subjects that the chosen section learns, and only the sections that learn the chosen subject.
    const chosen = subjects.find(
        (item) => String(item.id) === form?.subject_id,
    );
    const learnt = subjects.filter(
        (item) =>
            !form?.section_id ||
            item.sections === null ||
            item.sections.includes(Number(form.section_id)) ||
            item === chosen,
    );
    const learning = sections.filter(
        (item) =>
            !chosen?.sections ||
            chosen.sections.includes(item.id) ||
            String(item.id) === form?.section_id,
    );

    /** Shows another session, class or section. */
    function show(query: {
        academic_session_id?: string | number | null;
        class_id?: string | number | null;
        section_id?: string;
    }) {
        router.get(
            base,
            Object.fromEntries(
                Object.entries(query).filter(([, value]) => value != null),
            ) as Record<string, string | number>,
            { preserveState: true, preserveScroll: true },
        );
    }

    /** Who teaches this subject in this section, if that person is on the list. */
    function usualTeacher(subjectId: string, section: string): string {
        const subject = subjects.find((item) => String(item.id) === subjectId);
        const teacher =
            subject?.section_teachers[section] ?? subject?.teacher_id;

        return teachers.some((item) => item.id === teacher)
            ? String(teacher)
            : '';
    }

    function openCreate(place?: {
        weekday: number;
        startsAt: string;
        endsAt: string;
    }) {
        // Periods usually follow one another, so start where the last one ended.
        const last = slots.at(-1);
        setForm({
            id: null,
            weekdays: place ? [place.weekday] : [],
            section_id: String(sectionId ?? ''),
            subject_id: '',
            teacher_id: '',
            starts_at: place?.startsAt ?? last?.endsAt ?? '08:00',
            ends_at: place?.endsAt ?? '',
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

    /** The usual teacher comes along, unless somebody else was chosen by hand. */
    function choose(change: { subject_id?: string; section_id?: string }) {
        if (!form) return;
        const next = { ...form, ...change };
        const byHand =
            form.teacher_id !== '' &&
            form.teacher_id !== usualTeacher(form.subject_id, form.section_id);
        setForm({
            ...next,
            teacher_id: byHand
                ? form.teacher_id
                : usualTeacher(next.subject_id, next.section_id),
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
            <AdminPageContent className="max-w-7xl">
                {canManage && <AcademicTabs />}
                <AdminPageHeader
                    eyebrow={
                        canManage ? t('nav.group.administration') : undefined
                    }
                    title={t(canManage ? 'timetable.title' : 'timetable.mine')}
                    description={t(
                        canManage
                            ? 'timetable.description'
                            : 'timetable.mineDescription',
                    )}
                    actions={
                        canManage && classId !== null ? (
                            <Button
                                onClick={() => openCreate()}
                                disabled={subjects.length === 0}
                            >
                                <Plus className="size-4" />
                                {t('timetable.add')}
                            </Button>
                        ) : undefined
                    }
                />

                {canManage && academicSessions.length > 0 && (
                    <section
                        className={`${cardClass} grid gap-3 sm:grid-cols-3`}
                    >
                        <Field label={t('academics.session')}>
                            <select
                                className={inputClass}
                                value={sessionId ?? ''}
                                onChange={(event) =>
                                    show({
                                        academic_session_id: event.target.value,
                                    })
                                }
                            >
                                {academicSessions.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {sessionLabel(item)}
                                    </option>
                                ))}
                                <option value="">
                                    {t('academics.form.allSessions')}
                                </option>
                            </select>
                        </Field>
                        <Field label={t('classwork.class')}>
                            <select
                                className={inputClass}
                                disabled={offered.length === 0}
                                value={classId ?? ''}
                                onChange={(event) =>
                                    show({
                                        academic_session_id: sessionId ?? '',
                                        class_id: event.target.value,
                                    })
                                }
                            >
                                {offered.length === 0 && (
                                    <option value="">
                                        {t('academics.noClassForChoice')}
                                    </option>
                                )}
                                {offered.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {sessionId === null &&
                                        item.other_session
                                            ? `${item.name} — ${item.other_session}`
                                            : item.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        {sections.length > 0 && (
                            <Field label={t('classwork.section')}>
                                <select
                                    className={inputClass}
                                    value={sectionId ?? ''}
                                    onChange={(event) =>
                                        show({
                                            academic_session_id:
                                                sessionId ?? '',
                                            class_id: classId,
                                            section_id: event.target.value,
                                        })
                                    }
                                >
                                    <option value="">
                                        {t('academics.allSections')}
                                    </option>
                                    {sections.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        )}
                    </section>
                )}

                {duties.length > 0 && <WatchDuties duties={duties} />}

                {canManage && classId === null ? (
                    <Empty
                        icon={School}
                        title={t('academics.empty.classes')}
                        text={t('academics.empty.classFirst')}
                    >
                        {canSetUp && (
                            <Button asChild>
                                <Link href={addClass.url()}>
                                    <Plus aria-hidden="true" />
                                    {t('classes.addClass')}
                                </Link>
                            </Button>
                        )}
                    </Empty>
                ) : canManage && subjects.length === 0 ? (
                    <Empty
                        icon={BookOpen}
                        title={t('academics.empty.subjects')}
                        text={t('timetable.noSubjects')}
                    >
                        {canSetUp && (
                            <Button asChild>
                                <Link
                                    href={addSubject.url({
                                        query: {
                                            class_id: classId ?? undefined,
                                        },
                                    })}
                                >
                                    <Plus aria-hidden="true" />
                                    {t('subjects.addSubject')}
                                </Link>
                            </Button>
                        )}
                    </Empty>
                ) : days.length === 0 ? (
                    canManage ? (
                        <Empty
                            icon={CalendarClock}
                            title={t('timetable.emptyTitle')}
                            text={t('timetable.emptyText')}
                        >
                            <Button onClick={() => openCreate()}>
                                <Plus aria-hidden="true" />
                                {t('timetable.add')}
                            </Button>
                        </Empty>
                    ) : (
                        <EmptyCard>{t('timetable.mineEmpty')}</EmptyCard>
                    )
                ) : (
                    <div className="@container">
                        <div className="hidden @4xl:block">
                            <WeekGrid
                                slots={slots}
                                onAdd={canManage ? openCreate : undefined}
                                cell={(slot) => (
                                    <GridPeriod
                                        slot={slot}
                                        canManage={canManage}
                                        onEdit={() => openEdit(slot)}
                                        onRemove={() => setRemoving(slot)}
                                    />
                                )}
                            />
                        </div>
                        <div className="grid gap-4 @2xl:grid-cols-2 @4xl:hidden">
                            {days.map((day) => (
                                <section
                                    key={day.weekday}
                                    className={cardClass}
                                >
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
                                                        <bdi dir="ltr">
                                                            {formatClock(
                                                                slot.startsAt,
                                                                locale,
                                                            )}
                                                            {' – '}
                                                            {formatClock(
                                                                slot.endsAt,
                                                                locale,
                                                            )}
                                                        </bdi>
                                                    </p>
                                                    <p className="font-semibold break-words">
                                                        <bdi>
                                                            {slot.subject ??
                                                                '—'}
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
                                                            .map(
                                                                (
                                                                    text,
                                                                    index,
                                                                ) => (
                                                                    <span
                                                                        key={
                                                                            index
                                                                        }
                                                                    >
                                                                        {index >
                                                                            0 &&
                                                                            ' · '}
                                                                        <bdi>
                                                                            {
                                                                                text
                                                                            }
                                                                        </bdi>
                                                                    </span>
                                                                ),
                                                            )}
                                                    </p>
                                                    {slot.liveUrl && (
                                                        <a
                                                            href={slot.liveUrl}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            className="mt-1 inline-flex items-center gap-1 text-sm font-medium text-brand-ink underline"
                                                        >
                                                            <Video className="size-4" />
                                                            {t(
                                                                'timetable.online',
                                                            )}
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
                                                                setRemoving(
                                                                    slot,
                                                                )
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
                                {[
                                    classes.find((item) => item.id === classId)
                                        ?.name,
                                    place?.name,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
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
                                {sections.length > 0 && (
                                    <Field
                                        label={t('classwork.section')}
                                        error={errors.section_id}
                                    >
                                        <select
                                            className={inputClass}
                                            required={Boolean(chosen?.sections)}
                                            value={form.section_id}
                                            onChange={(event) =>
                                                choose({
                                                    section_id:
                                                        event.target.value,
                                                })
                                            }
                                        >
                                            <option value="">
                                                {t(
                                                    chosen?.sections
                                                        ? 'classwork.choose'
                                                        : 'classwork.wholeClass',
                                                )}
                                            </option>
                                            {learning.map((item) => (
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
                                    label={t('classwork.subject')}
                                    error={errors.subject_id}
                                >
                                    <select
                                        required
                                        className={inputClass}
                                        value={form.subject_id}
                                        onChange={(event) =>
                                            choose({
                                                subject_id: event.target.value,
                                            })
                                        }
                                    >
                                        <option value="">
                                            {t('classwork.choose')}
                                        </option>
                                        {learnt.map((item) => (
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

/** One period in the table of the week. */
function GridPeriod({
    slot,
    canManage,
    onEdit,
    onRemove,
}: {
    slot: Slot;
    canManage: boolean;
    onEdit: () => void;
    onRemove: () => void;
}) {
    const { t } = useI18n();
    const lines = [
        canManage ? null : slot.className,
        slot.section,
        canManage ? (slot.teacher ?? t('timetable.noTeacher')) : null,
        slot.room,
    ].filter(Boolean);

    return (
        <div className="flex min-w-0 items-start rounded-lg border-s-4 border-brand bg-brand/10 py-1.5 ps-2">
            <div className="min-w-0 flex-1">
                <p className="font-semibold break-words">
                    <bdi>{slot.subject ?? '—'}</bdi>
                </p>
                {lines.map((line) => (
                    <p
                        key={line}
                        className="text-xs break-words text-muted-foreground"
                    >
                        <bdi>{line}</bdi>
                    </p>
                ))}
                {slot.liveUrl && (
                    <a
                        href={slot.liveUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="mt-0.5 inline-flex items-center gap-1 text-xs font-medium text-brand-ink underline"
                    >
                        <Video className="size-3.5" aria-hidden="true" />
                        {t('timetable.online')}
                    </a>
                )}
            </div>
            {canManage && (
                <div className="-my-1 shrink-0">
                    <RowMenu
                        name={slot.subject ?? ''}
                        items={[
                            {
                                label: t('timetable.edit'),
                                icon: Pencil,
                                onSelect: onEdit,
                            },
                            {
                                label: t('timetable.remove'),
                                icon: Trash2,
                                destructive: true,
                                onSelect: onRemove,
                            },
                        ]}
                    />
                </div>
            )}
        </div>
    );
}
