import { Head, Link, router } from '@inertiajs/react';
import { BellRing, Check, ChevronLeft } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { linkClass } from '@/components/academics/shared';
import { EmptyCard, Field, useSave } from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { Panel, newKey } from '@/components/finance/shared';
import {
    AmountFields,
    DetailFields,
    KindField,
    NEW_KINDS,
    type EntryForm,
} from '@/components/miqdar/entry-fields';
import {
    EntryLines,
    Meter,
    MiqdarPage,
    PlanLines,
    StatusPill,
    TopicName,
} from '@/components/miqdar/shared';
import type {
    Choices,
    Entry,
    Plan,
    TopicRow,
    TrackRow,
} from '@/components/miqdar/types';
import { address, placeName, useWords } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

type Topic = TopicRow & {
    objectives: string | null;
    /** What was taught of it, as amounts from its start. */
    parts: [number, number][];
    prerequisite_id: number | null;
};
type Chosen = {
    key: string;
    kinds: string[];
    has_quality: boolean;
    revision_counts: boolean;
    topics: Topic[];
    teachers: { id: number; name: string }[];
    plan: Plan | null;
};
type Alert = { id: number; title: string; message: string };

/** The daily page of a teacher, made for a phone: choose the class, say what was taught, save. */
export default function MiqdarTeach({
    tracks,
    choices,
    filters,
    chosen,
    plannedToday,
    recordedToday,
    alerts,
    holiday,
    today,
    earliest,
    base,
}: {
    tracks: TrackRow[];
    choices: Choices;
    filters: { session: string };
    chosen: Chosen | null;
    plannedToday: Plan[];
    recordedToday: Entry[];
    alerts: Alert[];
    holiday: string | null;
    today: string;
    earliest: string | null;
    base: string;
}) {
    const { t, locale } = useI18n();
    const { options } = useSave();
    const [turn, setTurn] = useState(0);
    const track = tracks.find((row) => row.key === chosen?.key);
    const open = track !== undefined && chosen !== null;
    const notices = alerts.length > 0 && (
        <ul className="grid gap-2">
            {alerts.map((alert) => (
                <li
                    key={alert.id}
                    className="flex items-start gap-3 rounded-2xl border border-border bg-warning-soft p-4 text-sm text-warning-ink"
                >
                    <BellRing
                        className="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <div className="min-w-0 flex-1">
                        <p className="font-semibold">{alert.title}</p>
                        <p className="break-words">
                            <bdi>{alert.message}</bdi>
                        </p>
                    </div>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            router.post(
                                `${base}/alerts/${alert.id}/read`,
                                {},
                                options(),
                            )
                        }
                    >
                        {t('miqdar.seen')}
                    </Button>
                </li>
            ))}
        </ul>
    );

    return (
        <MiqdarPage
            base={base}
            title={t('miqdar.teach')}
            hint={t('miqdar.teachHint', { date: formatDate(today, locale) })}
        >
            <Head title={t('miqdar.teach')} />
            {!open && notices}
            {tracks.length === 0 ? (
                <EmptyCard>
                    {t(
                        base.startsWith('/teacher')
                            ? 'miqdar.noOwnSyllabus'
                            : 'miqdar.noSyllabus',
                    )}
                </EmptyCard>
            ) : (
                <div className="grid items-start gap-4 lg:grid-cols-[3fr_2fr]">
                    {track && chosen ? (
                        <RecordForm
                            // A saved lesson or another class begins a new form.
                            key={`${chosen.key}-${chosen.plan?.id ?? 0}-${turn}`}
                            track={track}
                            chosen={chosen}
                            holiday={holiday}
                            today={today}
                            earliest={earliest}
                            base={base}
                            back={
                                tracks.length > 1
                                    ? address(`${base}/teach`, filters)
                                    : null
                            }
                            onSaved={() => setTurn(turn + 1)}
                        />
                    ) : (
                        <TrackChooser
                            tracks={tracks}
                            choices={choices}
                            session={filters.session}
                            base={base}
                        />
                    )}
                    <div className="grid gap-4">
                        <Panel title={t('miqdar.plannedToday')}>
                            <PlanLines
                                plans={plannedToday}
                                empty={t('miqdar.nothingPlannedToday')}
                                action={(plan) => (
                                    <Button asChild size="sm" variant="outline">
                                        <Link
                                            href={`${base}/teach?plan=${plan.id}`}
                                        >
                                            {t('miqdar.recordIt')}
                                        </Link>
                                    </Button>
                                )}
                            />
                        </Panel>
                        <Panel
                            title={t('miqdar.recordedToday')}
                            actions={
                                <Link
                                    href={`${base}/history`}
                                    className={`text-sm ${linkClass}`}
                                >
                                    {t('miqdar.openHistory')}
                                </Link>
                            }
                        >
                            <EntryLines
                                entries={recordedToday}
                                empty={t('miqdar.nothingToday')}
                            />
                        </Panel>
                    </div>
                </div>
            )}
            {/* A lesson being recorded comes first on a small screen. */}
            {open && notices}
        </MiqdarPage>
    );
}

/** So few cards are seen at once; there is nothing to narrow. */
const FEW = 6;

/** Session, class, section and subject narrow the cards; a card opens its syllabus. */
function TrackChooser({
    tracks,
    choices,
    session,
    base,
}: {
    tracks: TrackRow[];
    choices: Choices;
    session: string;
    base: string;
}) {
    const { t } = useI18n();
    const [place, setPlace] = useState({ class: '', section: '', subject: '' });
    const sections =
        choices.classes.find((item) => String(item.id) === place.class)
            ?.sections ?? [];
    const subjects = choices.subjects.filter(
        (item) =>
            place.class === '' || item.class_ids.includes(Number(place.class)),
    );
    const shown = tracks.filter(
        (row) =>
            (place.class === '' || String(row.class_id) === place.class) &&
            (place.section === '' ||
                String(row.section_id) === place.section) &&
            (place.subject === '' ||
                choices.subjects
                    .find((item) => String(item.id) === place.subject)
                    ?.ids.includes(row.subject_id)),
    );
    const select = (
        label: string,
        value: string,
        items: { id: number; name: string }[],
        onChange: (value: string) => void,
        all = true,
    ) =>
        items.length > 0 && (
            <Field label={label}>
                <select
                    className={inputClass}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                >
                    {all && <option value="">{t('applications.all')}</option>}
                    {items.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}
                        </option>
                    ))}
                </select>
            </Field>
        );

    return (
        <section className="grid min-w-0 gap-4" aria-label={t('miqdar.choose')}>
            {(tracks.length > FEW || choices.sessions.length > 1) && (
                <div className={`${cardClass} grid gap-3 sm:grid-cols-2`}>
                    {select(
                        t('academics.session'),
                        session,
                        choices.sessions,
                        (value) =>
                            router.get(`${base}/teach`, { session: value }),
                        false,
                    )}
                    {select(
                        t('classwork.class'),
                        place.class,
                        choices.classes,
                        (value) =>
                            setPlace({
                                class: value,
                                section: '',
                                subject: '',
                            }),
                    )}
                    {select(
                        t('classwork.section'),
                        place.section,
                        sections,
                        (section) => setPlace({ ...place, section }),
                    )}
                    {select(
                        t('miqdar.subject'),
                        place.subject,
                        subjects,
                        (subject) => setPlace({ ...place, subject }),
                    )}
                </div>
            )}
            {shown.length === 0 && <EmptyCard>{t('miqdar.noMatch')}</EmptyCard>}
            <ul className="grid gap-3 sm:grid-cols-2">
                {shown.map((row) => (
                    <li key={row.key}>
                        <Link
                            href={address(`${base}/teach`, {
                                session,
                                track: row.key,
                            })}
                            className={`${cardClass} block h-full transition-colors hover:border-brand/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand`}
                        >
                            <span className="mb-2 flex flex-wrap items-start justify-between gap-2">
                                <span className="min-w-0 break-words">
                                    <bdi className="block font-semibold">
                                        {row.subject}
                                    </bdi>
                                    <bdi className="block text-sm text-muted-foreground">
                                        {placeName(row)}
                                    </bdi>
                                </span>
                                <StatusPill status={row.status} />
                            </span>
                            <Meter
                                wide
                                percent={row.percent}
                                planned={row.planned_percent}
                            />
                            <span className="mt-2 block text-sm">
                                <span className="text-muted-foreground">
                                    {t(
                                        row.current
                                            ? 'miqdar.currentTopic'
                                            : 'miqdar.nextTopic',
                                    )}
                                    {': '}
                                </span>
                                <TopicName topic={row.current ?? row.next} />
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function RecordForm({
    track,
    chosen,
    holiday,
    today,
    earliest,
    base,
    back,
    onSaved,
}: {
    track: TrackRow;
    chosen: Chosen;
    holiday: string | null;
    today: string;
    earliest: string | null;
    base: string;
    back: string | null;
    onSaved: () => void;
}) {
    const { t, n, locale } = useI18n();
    const words = useWords();
    const errors = useErrors();
    const { processing, options } = useSave();
    const { topics, plan } = chosen;
    const lastOf = (topic: Topic) => topic.first_unit + topic.quantity - 1;
    /** Where the lesson most likely was, for this topic and kind. */
    const amounts = (topic: Topic | undefined, kind: string) => {
        if (!topic || topic.quantity <= 1)
            return { from: '', to: '', part: '100' };
        const isNew = NEW_KINDS.includes(kind);
        const from = topic.first_unit + (isNew ? topic.next_from : 0);

        return {
            from: String(Math.min(from, lastOf(topic))),
            to: isNew
                ? plan?.quantity
                    ? String(Math.min(from + plan.quantity - 1, lastOf(topic)))
                    : ''
                : String(topic.first_unit + Math.max(1, topic.next_from) - 1),
            part: '100',
        };
    };
    const start =
        topics.find((topic) => topic.id === plan?.item_id) ??
        topics.find((topic) => topic.id === track.current?.id) ??
        topics.find((topic) => topic.id === track.next?.id) ??
        topics[0];
    const [itemId, setItemId] = useState(start?.id);
    const [teacherId, setTeacherId] = useState(
        String(chosen.teachers[0]?.id ?? ''),
    );
    const [more, setMore] = useState(chosen.has_quality);
    const [requestKey] = useState(newKey);
    const [form, setForm] = useState<EntryForm>({
        taught_on: today,
        kind: chosen.kinds[0],
        periods: String(plan?.periods ?? ''),
        minutes: '',
        reference: '',
        quality: '',
        remarks: '',
        ...amounts(start, chosen.kinds[0]),
    });
    const topic = topics.find((item) => item.id === itemId);
    const isNew = NEW_KINDS.includes(form.kind);
    const offered = isNew
        ? topics.filter((item) => item.status !== 'completed')
        : topics;
    const before = topics.find((item) => item.id === topic?.prerequisite_id);

    const set = (change: Partial<EntryForm>) => {
        if (change.kind && change.kind !== form.kind) {
            // Finished topics are not taught as new again.
            const list = NEW_KINDS.includes(change.kind)
                ? topics.filter((item) => item.status !== 'completed')
                : topics;
            const same = list.find((item) => item.id === itemId) ?? list[0];
            setItemId(same?.id);
            setForm({ ...form, ...change, ...amounts(same, change.kind) });
        } else setForm({ ...form, ...change });
    };

    // Only numbers of this topic that were not taught before add to it.
    // A part counts from 0 and ends before its second number.
    const isTaught = (at: number) =>
        topic?.parts.some(([from, to]) => at >= from && at < to);
    const total = !topic
        ? 0
        : topic.quantity > 1
          ? topic.done +
            Array.from({ length: topic.quantity }, (_, at) => at).filter(
                (at) =>
                    form.to !== '' &&
                    at >= Number(form.from) - topic.first_unit &&
                    at <= Number(form.to) - topic.first_unit &&
                    !isTaught(at),
            ).length
          : Math.max(topic.done, (Number(form.part) / 100) * topic.quantity);

    return (
        <form
            className={`${cardClass} grid min-w-0 gap-4`}
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                if (processing) return;
                router.post(
                    `${base}/entries`,
                    {
                        ...form,
                        ...(topic && topic.quantity > 1
                            ? { part: '' }
                            : { from: '', to: '' }),
                        assignment_id: track.assignment_id,
                        section_id: track.section_id,
                        item_id: itemId ?? '',
                        teacher_id: teacherId,
                        plan_id: plan && plan.item_id === itemId ? plan.id : '',
                        request_key: requestKey,
                    },
                    options(onSaved),
                );
            }}
        >
            <div>
                {back && (
                    <Link
                        href={back}
                        className={`mb-2 inline-flex items-center gap-1 text-sm ${linkClass}`}
                    >
                        <ChevronLeft
                            className="size-4 rtl:rotate-180"
                            aria-hidden="true"
                        />
                        {t('miqdar.otherClass')}
                    </Link>
                )}
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <h2 className="text-lg font-semibold break-words">
                        <Link
                            href={`${base}/progress/${track.assignment_id}${track.section_id ? `/${track.section_id}` : ''}`}
                            className="underline-offset-4 hover:underline"
                        >
                            <bdi>{track.subject}</bdi>
                            {' · '}
                            <bdi>{placeName(track)}</bdi>
                        </Link>
                    </h2>
                    <StatusPill status={track.status} />
                </div>
                <div className="mt-2">
                    <Meter
                        wide
                        percent={track.percent}
                        planned={track.planned_percent}
                    />
                </div>
                <p className="mt-1 text-xs text-muted-foreground">
                    {t('miqdar.remaining')}:{' '}
                    <bdi>{words.totals(track.totals, 'remaining')}</bdi>
                </p>
            </div>

            {holiday && (
                <p className="rounded-lg bg-info-soft p-3 text-sm text-info-ink">
                    {t('miqdar.todayHoliday', { name: holiday })}
                </p>
            )}
            {track.status === 'completed' && (
                <p className="rounded-lg bg-success-soft p-3 text-sm text-success-ink">
                    {t('miqdar.allDone')}
                </p>
            )}

            <Field
                label={t('miqdar.taughtOn')}
                error={errors.taught_on}
                hint={
                    earliest
                        ? t('miqdar.taughtOnHint', {
                              date: formatDate(earliest, locale),
                          })
                        : undefined
                }
            >
                <input
                    type="date"
                    required
                    max={today}
                    min={earliest ?? undefined}
                    className={inputClass}
                    value={form.taught_on}
                    onChange={(event) => set({ taught_on: event.target.value })}
                />
            </Field>
            <KindField
                form={form}
                set={set}
                errors={errors}
                kinds={chosen.kinds}
            />
            {!isNew && (
                <p className="text-xs text-muted-foreground">
                    {t(
                        chosen.revision_counts &&
                            !['practice', 'assessment'].includes(form.kind)
                            ? 'miqdar.repeatCounts'
                            : 'miqdar.repeatHint',
                    )}
                </p>
            )}
            <Field label={t('miqdar.topic')} error={errors.item_id}>
                <select
                    required
                    className={inputClass}
                    value={itemId ?? ''}
                    onChange={(event) => {
                        const id = Number(event.target.value);
                        setItemId(id);
                        setForm({
                            ...form,
                            ...amounts(
                                topics.find((item) => item.id === id),
                                form.kind,
                            ),
                        });
                    }}
                >
                    {offered.length === 0 && (
                        <option value="">{t('miqdar.noOpenTopic')}</option>
                    )}
                    {offered.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.number} {item.title}
                            {item.percent > 0
                                ? ` — ${words.percent(item.percent)}`
                                : ''}
                        </option>
                    ))}
                </select>
            </Field>
            {topic && (
                <div className="rounded-lg bg-muted/50 p-3 text-sm">
                    <p className="text-muted-foreground">
                        {topic.quantity > 1
                            ? t('miqdar.topicState', {
                                  total: words.amount(
                                      topic.quantity,
                                      topic.measure,
                                      topic.unit_label,
                                  ),
                                  left: n(topic.remaining),
                              })
                            : t('miqdar.lessonState', {
                                  percent: words.percent(topic.percent),
                              })}
                        {topic.quantity > 1 && topic.parts.length > 0 && (
                            <>
                                {' '}
                                {t('miqdar.taughtSoFar')}{' '}
                                <bdi>
                                    {topic.parts
                                        .map(
                                            ([from, to]) =>
                                                `${n(topic.first_unit + from)}–${n(topic.first_unit + to - 1)}`,
                                        )
                                        .join(', ')}
                                </bdi>
                            </>
                        )}
                    </p>
                    {topic.objectives && (
                        <p className="mt-1 whitespace-pre-line">
                            <bdi>{topic.objectives}</bdi>
                        </p>
                    )}
                    {isNew && before && before.status !== 'completed' && (
                        <p className="mt-1 text-warning-ink">
                            {t('miqdar.beforeFirst', { topic: before.title })}
                        </p>
                    )}
                </div>
            )}
            {topic && (
                <AmountFields
                    form={form}
                    set={set}
                    errors={errors}
                    range={
                        topic.quantity > 1
                            ? {
                                  first: topic.first_unit,
                                  last: lastOf(topic),
                                  unit: words.unit(
                                      topic.measure,
                                      topic.unit_label,
                                  ),
                              }
                            : null
                    }
                />
            )}
            {chosen.teachers.length > 1 && (
                <Field label={t('miqdar.whoTaught')} error={errors.teacher_id}>
                    <select
                        className={inputClass}
                        value={teacherId}
                        onChange={(event) => setTeacherId(event.target.value)}
                    >
                        {chosen.teachers.map((teacher) => (
                            <option key={teacher.id} value={teacher.id}>
                                {teacher.name}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
            {more ? (
                <DetailFields
                    form={form}
                    set={set}
                    errors={errors}
                    hasQuality={chosen.has_quality}
                />
            ) : (
                <Button
                    type="button"
                    variant="ghost"
                    className="w-fit"
                    onClick={() => setMore(true)}
                >
                    {t('miqdar.moreDetails')}
                </Button>
            )}
            {topic && isNew && (
                <p aria-live="polite" className="text-sm">
                    {/* Says nothing until an amount is given. */}
                    {total > topic.done && (
                        <>
                            <Check
                                className="me-1 inline size-4 text-success-ink"
                                aria-hidden="true"
                            />
                            {total >= topic.quantity
                                ? t('miqdar.willComplete')
                                : t('miqdar.willBePartial', {
                                      percent: words.percent(
                                          Math.round(
                                              (total / topic.quantity) * 1000,
                                          ) / 10,
                                      ),
                                  })}
                        </>
                    )}
                </p>
            )}
            {errors.message && (
                <p role="alert" className="text-sm text-destructive">
                    {errors.message}
                </p>
            )}
            <Button
                type="submit"
                className="h-11 w-full sm:w-auto sm:justify-self-end"
                disabled={processing || !topic}
            >
                {processing ? t('classwork.saving') : t('miqdar.saveLesson')}
            </Button>
        </form>
    );
}
