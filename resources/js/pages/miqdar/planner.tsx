import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    MoreHorizontal,
    Plus,
    Sparkles,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { useQuestion } from '@/components/academics/form';
import {
    EmptyCard,
    Field,
    FormButtons,
    useSave,
    weekdayName,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Panel, Pill } from '@/components/finance/shared';
import { MiqdarFilters } from '@/components/miqdar/filters';
import { MiqdarPage, PlanLines } from '@/components/miqdar/shared';
import type {
    Choices,
    FilterValues,
    Plan,
    TrackRow,
} from '@/components/miqdar/types';
import {
    addDays,
    address,
    placeName,
    useWords,
} from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type PlanTrack = TrackRow & {
    can_plan: boolean;
    teacher_options: { id: number; name: string }[];
    has_timetable: boolean;
    /** The teaching days of the shown week. */
    days: string[];
    topics: { id: number; name: string; percent: number }[];
};
type Open =
    | { type: 'add'; day: string }
    | { type: 'move' | 'missed'; plan: Plan }
    | null;

/** The lessons of a week. A planned lesson is taught only once it is recorded. */
export default function MiqdarPlanner({
    plans,
    delayed,
    tracks,
    days,
    reasons,
    today,
    week,
    filters,
    choices,
    base,
}: {
    plans: Plan[];
    delayed: Plan[];
    tracks: PlanTrack[];
    days: { date: string; holiday: string | null }[];
    reasons: string[];
    today: string;
    week: { from: string; to: string; before: string; after: string };
    filters: FilterValues;
    choices: Choices;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const { ask, dialog } = useQuestion();
    const [open, setOpen] = useState<Open>(null);
    const url = `${base}/planner`;
    const at = (day: string) =>
        address(url, { ...filters, from: '', to: '', week: day });
    const plannable = tracks.filter((track) => track.can_plan);
    const mayPlan = (plan: Plan) =>
        plannable.some((track) => track.key === plan.track);
    const lessons = (date: string) =>
        plans.filter((plan) => plan.planned_on === date);
    const tomorrow = addDays(today, 1);

    const menu = (plan: Plan) =>
        mayPlan(plan) &&
        plan.status !== 'taught' && (
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        size="icon"
                        variant="ghost"
                        aria-label={t('miqdar.lessonActions', {
                            topic: plan.topic,
                        })}
                    >
                        <MoreHorizontal className="size-4" aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    {plan.status === 'planned' && plan.planned_on <= today && (
                        <>
                            <DropdownMenuItem asChild>
                                <Link href={`${base}/teach?plan=${plan.id}`}>
                                    {t('miqdar.recordLesson')}
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onSelect={() =>
                                    setOpen({ type: 'missed', plan })
                                }
                            >
                                {t('miqdar.notHeld')}
                            </DropdownMenuItem>
                        </>
                    )}
                    <DropdownMenuItem
                        onSelect={() => setOpen({ type: 'move', plan })}
                    >
                        {t('miqdar.otherDay')}
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        variant="destructive"
                        onSelect={() =>
                            ask({
                                title: t('miqdar.removePlan'),
                                text: t('miqdar.removePlanText', {
                                    topic: plan.topic,
                                }),
                                action: t('miqdar.remove'),
                                url: `${base}/plans/${plan.id}`,
                                method: 'delete',
                                destructive: true,
                            })
                        }
                    >
                        {t('miqdar.remove')}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        );

    return (
        <MiqdarPage
            base={base}
            title={t('miqdar.planner')}
            hint={t('miqdar.plannerHint')}
            actions={
                plannable.length > 0 &&
                week.to >= today && (
                    <Button
                        variant="outline"
                        onClick={() =>
                            ask({
                                title: t('miqdar.fillWeek'),
                                text: t('miqdar.fillWeekText', {
                                    count: n(plannable.length),
                                }),
                                action: t('miqdar.fillWeek'),
                                url: `${base}/plans/fill`,
                                data: {
                                    week: week.from,
                                    tracks: plannable.map((track) => track.key),
                                },
                            })
                        }
                    >
                        <Sparkles className="size-4" aria-hidden="true" />
                        {t('miqdar.fillWeek')}
                    </Button>
                )
            }
        >
            <Head title={t('miqdar.planner')} />
            <MiqdarFilters
                url={url}
                values={{ ...filters, from: '', to: '' }}
                choices={choices}
                keep={{ week: week.from }}
            />
            {delayed.length > 0 && (
                <Panel
                    title={t('miqdar.delayed', { count: n(delayed.length) })}
                    hint={t('miqdar.delayedHint')}
                >
                    <PlanLines plans={delayed} empty="" action={menu} />
                </Panel>
            )}
            <nav
                aria-label={t('miqdar.week')}
                className="flex flex-wrap items-center justify-between gap-2"
            >
                <Button asChild size="sm" variant="outline">
                    <Link href={at(week.before)} preserveScroll>
                        <ChevronLeft
                            className="size-4 rtl:rotate-180"
                            aria-hidden="true"
                        />
                        {t('classwork.previous')}
                    </Link>
                </Button>
                <span className="text-center font-semibold">
                    {t('academics.fromUntil', {
                        from: formatDate(week.from, locale),
                        until: formatDate(week.to, locale),
                    })}
                    {(today < week.from || today > week.to) && (
                        <Link
                            href={at(today)}
                            preserveScroll
                            className="ms-2 text-sm font-medium text-brand-ink underline"
                        >
                            {t('miqdar.thisWeek')}
                        </Link>
                    )}
                </span>
                <Button asChild size="sm" variant="outline">
                    <Link href={at(week.after)} preserveScroll>
                        {t('classwork.next')}
                        <ChevronRight
                            className="size-4 rtl:rotate-180"
                            aria-hidden="true"
                        />
                    </Link>
                </Button>
            </nav>
            {tracks.length === 0 ? (
                <EmptyCard>
                    {t(
                        choices.classes.length > 0
                            ? 'miqdar.noMatch'
                            : 'miqdar.noSyllabus',
                    )}
                </EmptyCard>
            ) : (
                <ol className="grid items-start gap-3 md:grid-cols-2 xl:grid-cols-3">
                    {days.map(({ date, holiday }) => (
                        <li
                            key={date}
                            aria-current={date === today ? 'date' : undefined}
                            className={`${cardClass} grid gap-3 ${date === today ? 'border-brand' : ''}`}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-semibold">
                                    {weekdayName(
                                        new Date(
                                            `${date}T00:00:00Z`,
                                        ).getUTCDay(),
                                        locale,
                                    )}{' '}
                                    <span className="text-sm font-normal text-muted-foreground">
                                        {formatDate(date, locale)}
                                    </span>
                                </h2>
                                {date === today && (
                                    <Pill tone="info">{t('miqdar.today')}</Pill>
                                )}
                                {date === tomorrow && (
                                    <Pill tone="quiet">
                                        {t('miqdar.tomorrow')}
                                    </Pill>
                                )}
                            </div>
                            {holiday && (
                                <p className="text-sm text-info-ink">
                                    {t('miqdar.holidayNamed', {
                                        name: holiday,
                                    })}
                                </p>
                            )}
                            {lessons(date).length === 0 && !holiday && (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        tracks.some((track) =>
                                            track.days.includes(date),
                                        )
                                            ? 'miqdar.nothingPlanned'
                                            : 'miqdar.noTeaching',
                                    )}
                                </p>
                            )}
                            <ul className="grid gap-2 text-sm empty:hidden">
                                {lessons(date).map((plan) => (
                                    <Lesson
                                        key={plan.id}
                                        plan={plan}
                                        menu={menu(plan)}
                                    />
                                ))}
                            </ul>
                            {plannable.length > 0 &&
                                date >= today &&
                                !holiday && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        className="w-fit"
                                        onClick={() =>
                                            setOpen({ type: 'add', day: date })
                                        }
                                    >
                                        <Plus
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        {t('miqdar.planLesson')}
                                    </Button>
                                )}
                        </li>
                    ))}
                </ol>
            )}
            <p className="text-sm text-muted-foreground">
                {t(
                    tracks.some((track) => !track.has_timetable)
                        ? 'miqdar.daysBySettings'
                        : 'miqdar.daysByTimetable',
                )}
            </p>
            {open?.type === 'add' && (
                <AddDialog
                    tracks={plannable}
                    day={open.day}
                    today={today}
                    base={base}
                    onClose={() => setOpen(null)}
                />
            )}
            {open?.type === 'move' && (
                <MoveDialog
                    plan={open.plan}
                    today={today}
                    base={base}
                    onClose={() => setOpen(null)}
                />
            )}
            {open?.type === 'missed' && (
                <MissedDialog
                    plan={open.plan}
                    reasons={reasons}
                    today={today}
                    base={base}
                    onClose={() => setOpen(null)}
                />
            )}
            {dialog}
        </MiqdarPage>
    );
}

function Lesson({ plan, menu }: { plan: Plan; menu: ReactNode }) {
    const { t, n, locale } = useI18n();
    const words = useWords();
    const tone = { planned: 'wait', taught: 'good', missed: 'bad' } as const;

    return (
        <li className="flex items-start justify-between gap-2 rounded-lg border border-border p-3">
            <div className="min-w-0">
                <p className="font-medium break-words">
                    <bdi>{plan.topic}</bdi>
                </p>
                <p className="text-xs break-words text-muted-foreground">
                    <bdi>{plan.class}</bdi>
                    {' · '}
                    <bdi>{plan.subject}</bdi>
                    {plan.teacher && (
                        <>
                            {' · '}
                            <bdi>{plan.teacher}</bdi>
                        </>
                    )}
                </p>
                <p className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                    <Pill tone={tone[plan.status]}>
                        {t(`miqdar.plan.${plan.status}`)}
                    </Pill>
                    {plan.quantity !== null && (
                        <bdi>
                            {words.amount(
                                plan.quantity,
                                plan.measure,
                                plan.unit_label,
                            )}
                        </bdi>
                    )}
                    {plan.periods !== null &&
                        t('miqdar.periodCount', { count: n(plan.periods) })}
                    {plan.missed_reason && (
                        <span>
                            {t(
                                `miqdar.why.${plan.missed_reason}` as TranslationKey,
                            )}
                            {plan.missed_note && (
                                <>
                                    {' — '}
                                    <bdi>{plan.missed_note}</bdi>
                                </>
                            )}
                        </span>
                    )}
                    {plan.first_planned_on &&
                        t('miqdar.movedFrom', {
                            date: formatDate(plan.first_planned_on, locale),
                        })}
                </p>
                {plan.note && (
                    <p className="mt-1 text-xs break-words">
                        <bdi>{plan.note}</bdi>
                    </p>
                )}
            </div>
            <div className="shrink-0">{menu}</div>
        </li>
    );
}

function AddDialog({
    tracks,
    day,
    today,
    base,
    onClose,
}: {
    tracks: PlanTrack[];
    day: string;
    today: string;
    base: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const words = useWords();
    const errors = useErrors();
    const { processing, options } = useSave();
    const first = (track: PlanTrack | undefined) => ({
        item_id: String(
            track?.topics.find((topic) => topic.id === track.current?.id)?.id ??
                track?.topics[0]?.id ??
                '',
        ),
        teacher_id: String(track?.teacher_options[0]?.id ?? ''),
    });
    const [key, setKey] = useState(tracks[0].key);
    const [form, setForm] = useState({
        planned_on: day,
        periods: '',
        note: '',
        ...first(tracks[0]),
    });
    const track = tracks.find((item) => item.key === key);

    return (
        <FormDialog
            title={t('miqdar.planLesson')}
            text={t('miqdar.planLessonHint')}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    `${base}/plans`,
                    {
                        ...form,
                        assignment_id: track?.assignment_id ?? '',
                        section_id: track?.section_id ?? '',
                    },
                    options(onClose),
                )
            }
        >
            <Field label={t('miqdar.classAndSubject')}>
                <select
                    className={inputClass}
                    value={key}
                    onChange={(event) => {
                        setKey(event.target.value);
                        setForm({
                            ...form,
                            ...first(
                                tracks.find(
                                    (item) => item.key === event.target.value,
                                ),
                            ),
                        });
                    }}
                >
                    {tracks.map((item) => (
                        <option key={item.key} value={item.key}>
                            {placeName(item)} · {item.subject}
                        </option>
                    ))}
                </select>
            </Field>
            <Field
                label={t('miqdar.topic')}
                error={errors.item_id}
                hint={
                    track?.topics.length === 0 ? t('miqdar.allDone') : undefined
                }
            >
                <select
                    required
                    className={inputClass}
                    value={form.item_id}
                    onChange={(event) =>
                        setForm({ ...form, item_id: event.target.value })
                    }
                >
                    {track?.topics.map((topic) => (
                        <option key={topic.id} value={topic.id}>
                            {topic.name}
                            {topic.percent > 0
                                ? ` — ${words.percent(topic.percent)}`
                                : ''}
                        </option>
                    ))}
                </select>
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('miqdar.date')} error={errors.planned_on}>
                    <input
                        type="date"
                        required
                        min={today}
                        className={inputClass}
                        value={form.planned_on}
                        onChange={(event) =>
                            setForm({ ...form, planned_on: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('miqdar.periods')} error={errors.periods}>
                    <input
                        type="number"
                        inputMode="numeric"
                        dir="ltr"
                        min={1}
                        max={20}
                        className={`${inputClass} text-start`}
                        value={form.periods}
                        onChange={(event) =>
                            setForm({ ...form, periods: event.target.value })
                        }
                    />
                </Field>
            </div>
            {(track?.teacher_options.length ?? 0) > 1 && (
                <Field label={t('academics.teacher')} error={errors.teacher_id}>
                    <select
                        className={inputClass}
                        value={form.teacher_id}
                        onChange={(event) =>
                            setForm({ ...form, teacher_id: event.target.value })
                        }
                    >
                        {track?.teacher_options.map((teacher) => (
                            <option key={teacher.id} value={teacher.id}>
                                {teacher.name}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
            <Field label={t('miqdar.note')} error={errors.note}>
                <input
                    className={inputClass}
                    maxLength={500}
                    dir="auto"
                    value={form.note}
                    onChange={(event) =>
                        setForm({ ...form, note: event.target.value })
                    }
                />
            </Field>
            <FormButtons
                label={t('miqdar.planLesson')}
                processing={processing}
                disabled={form.item_id === ''}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function MoveDialog({
    plan,
    today,
    base,
    onClose,
}: {
    plan: Plan;
    today: string;
    base: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [day, setDay] = useState(
        plan.planned_on >= today ? plan.planned_on : today,
    );

    return (
        <FormDialog
            title={t('miqdar.otherDay')}
            text={`${plan.topic} · ${plan.class} · ${plan.subject}`}
            onClose={onClose}
            onSubmit={() =>
                router.patch(
                    `${base}/plans/${plan.id}`,
                    { planned_on: day },
                    options(onClose),
                )
            }
        >
            <Field label={t('miqdar.date')} error={errors.planned_on}>
                <input
                    type="date"
                    required
                    min={today}
                    className={inputClass}
                    value={day}
                    onChange={(event) => setDay(event.target.value)}
                />
            </Field>
            <FormButtons
                label={t('miqdar.move')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function MissedDialog({
    plan,
    reasons,
    today,
    base,
    onClose,
}: {
    plan: Plan;
    reasons: string[];
    today: string;
    base: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        reason: reasons[0],
        note: '',
        move_to: '',
    });

    return (
        <FormDialog
            title={t('miqdar.notHeld')}
            text={`${plan.topic} · ${plan.class} · ${plan.subject}`}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    `${base}/plans/${plan.id}/missed`,
                    form,
                    options(onClose),
                )
            }
        >
            <Field label={t('miqdar.reason')} error={errors.reason}>
                <select
                    className={inputClass}
                    value={form.reason}
                    onChange={(event) =>
                        setForm({ ...form, reason: event.target.value })
                    }
                >
                    {reasons.map((reason) => (
                        <option key={reason} value={reason}>
                            {t(`miqdar.why.${reason}` as TranslationKey)}
                        </option>
                    ))}
                </select>
            </Field>
            <Field label={t('miqdar.note')} error={errors.note}>
                <input
                    className={inputClass}
                    maxLength={255}
                    dir="auto"
                    required={form.reason === 'other'}
                    value={form.note}
                    onChange={(event) =>
                        setForm({ ...form, note: event.target.value })
                    }
                />
            </Field>
            <Field
                label={t('miqdar.newDay')}
                hint={t('miqdar.newDayHint')}
                error={errors.move_to ?? errors.planned_on}
            >
                <input
                    type="date"
                    min={today}
                    className={inputClass}
                    value={form.move_to}
                    onChange={(event) =>
                        setForm({ ...form, move_to: event.target.value })
                    }
                />
            </Field>
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
