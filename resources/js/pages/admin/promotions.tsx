import { isolate } from '@/components/admissions/isolate';
import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { OUTCOMES, type Outcome } from '@/components/academics/outcomes';
import {
    OverrideField,
    PlaceFields,
} from '@/components/academics/place-fields';
import { AcademicPage, linkClass } from '@/components/academics/shared';
import {
    StudentTable,
    type StudentRow,
} from '@/components/academics/student-table';
import type { ClassOption, SessionOption } from '@/components/academics/types';
import {
    EmptyCard,
    Field,
    formatDateTime,
    useSave,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { Panel, Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { create as addSession } from '@/routes/admin/academic-sessions';
import { index, plan, show } from '@/routes/admin/promotions';

type Candidate = StudentRow & {
    section: string | null;
    since: string;
    can: boolean;
    result: { exam: string; percentage: number; passed: boolean } | null;
};
type Batch = {
    batch: string;
    title: string;
    to: string | null;
    totals: Partial<Record<Outcome, number>>;
    by: string | null;
    at: string | null;
};
type Filters = {
    from_session_id: string;
    from_class_id: string;
    from_section_id: string;
};

export default function PromotionsPage({
    filters,
    students,
    classes,
    academicSessions,
    batches,
    today,
    canOverride,
}: {
    filters: Filters;
    students: Candidate[] | null;
    classes: ClassOption[];
    academicSessions: SessionOption[];
    batches: Batch[];
    today: string;
    canOverride: boolean;
}) {
    const { t, n, locale } = useI18n();
    const errors = useErrors();
    const visit = (change: Partial<Filters>) =>
        router.get(
            index.url(),
            Object.fromEntries(
                Object.entries({ ...filters, ...change }).filter(
                    ([, value]) => value !== '',
                ),
            ),
            { preserveScroll: true, replace: true },
        );
    const offered = classes.filter((item) =>
        item.session_ids.includes(Number(filters.from_session_id)),
    );
    const from = classes.find(
        (item) => String(item.id) === filters.from_class_id,
    );
    const choice = (
        key: keyof Filters,
        label: string,
        items: { id: number; name: string }[],
        clear: Partial<Filters>,
        all?: string,
    ) => (
        <Field label={label}>
            <select
                className={inputClass}
                value={filters[key]}
                onChange={(event) =>
                    visit({ ...clear, [key]: event.target.value })
                }
            >
                <option value="">{all ?? t('classwork.choose')}</option>
                {items.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </select>
        </Field>
    );

    return (
        <AcademicPage
            title={t('academics.promotion')}
            hint={t('academics.promotionHint')}
        >
            <Head title={t('academics.promotion')} />
            <section
                aria-label={t('academics.step1')}
                className={`${cardClass} grid gap-3`}
            >
                <h2 className="text-lg font-semibold">
                    {t('academics.step1')}
                </h2>
                <div className="grid gap-3 sm:grid-cols-3">
                    {choice(
                        'from_session_id',
                        t('academics.session'),
                        academicSessions,
                        { from_class_id: '', from_section_id: '' },
                    )}
                    {choice('from_class_id', t('classwork.class'), offered, {
                        from_section_id: '',
                    })}
                    {(from?.sections.length ?? 0) > 0 &&
                        choice(
                            'from_section_id',
                            t('classwork.section'),
                            from?.sections ?? [],
                            {},
                            t('academics.wholeClass'),
                        )}
                </div>
                {students === null && errors.outcomes && (
                    <p role="alert" className="text-sm text-destructive">
                        {errors.outcomes}
                    </p>
                )}
            </section>
            {students !== null &&
                (students.length === 0 ? (
                    <EmptyCard>{t('academics.nobodyToPromote')}</EmptyCard>
                ) : (
                    <PlanForm
                        // Another class starts with nobody decided.
                        key={`${filters.from_class_id}-${filters.from_section_id}`}
                        filters={filters}
                        students={students}
                        classes={classes}
                        sessions={academicSessions}
                        branchId={from?.branch_id}
                        today={today}
                        canOverride={canOverride}
                    />
                ))}
            <Panel
                title={t('academics.lastPromotions')}
                hint={t('academics.lastPromotionsHint')}
            >
                {batches.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('academics.noPromotions')}
                    </p>
                ) : (
                    <ul className="divide-y divide-border text-sm">
                        {batches.map((batch) => (
                            <li
                                key={batch.batch}
                                className="py-2.5 first:pt-0 last:pb-0"
                            >
                                <Link
                                    href={show.url(batch.batch)}
                                    className={linkClass}
                                >
                                    <bdi>{batch.title}</bdi>
                                    {batch.to && (
                                        <>
                                            {' → '}
                                            <bdi>{batch.to}</bdi>
                                        </>
                                    )}
                                </Link>
                                <p className="text-xs text-muted-foreground">
                                    {OUTCOMES.filter(
                                        (outcome) => batch.totals[outcome],
                                    )
                                        .map(
                                            (outcome) =>
                                                `${t(`academics.outcome.${outcome}`)}: ${n(batch.totals[outcome] ?? 0)}`,
                                        )
                                        .join(' · ')}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {[
                                        batch.by,
                                        batch.at &&
                                            formatDateTime(batch.at, locale),
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
        </AcademicPage>
    );
}

function PlanForm({
    filters,
    students,
    classes,
    sessions,
    branchId,
    today,
    canOverride,
}: {
    filters: Filters;
    students: Candidate[];
    classes: ClassOption[];
    sessions: SessionOption[];
    branchId: number | null | undefined;
    today: string;
    canOverride: boolean;
}) {
    const { t, n, locale } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    // Nobody is decided about until the office says so.
    const [outcomes, setOutcomes] = useState<Record<number, Outcome>>({});
    const [toSession, setToSession] = useState('');
    const nowhere = { class_id: '', section_id: '' };
    const [places, setPlaces] = useState({ promote: nowhere, repeat: nowhere });
    const [form, setForm] = useState({
        effective_on: today,
        reason: '',
        capacity_override: false,
    });
    const free = students.filter((student) => student.can);
    const total = (outcome: Outcome) =>
        Object.values(outcomes).filter((item) => item === outcome).length;
    const decided = Object.keys(outcomes).length;
    const moving = (['promote', 'repeat'] as const).filter(
        (outcome) => total(outcome) > 0,
    );
    const others = sessions.filter(
        (item) => item.is_active && String(item.id) !== filters.from_session_id,
    );
    const everyone = (outcome: Outcome | '') =>
        setOutcomes(
            outcome === ''
                ? {}
                : Object.fromEntries(
                      free.map((student) => [student.id, outcome]),
                  ),
        );
    const failures = [
        errors.outcomes,
        errors.capacity,
        errors.student_id,
        errors.from_session_id,
        errors.from_class_id,
    ].filter(Boolean);

    return (
        <form
            className="grid gap-5"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                if (processing) return;
                router.post(
                    plan.url(),
                    {
                        from_session_id: filters.from_session_id,
                        from_class_id: filters.from_class_id,
                        to_session_id: moving.length > 0 ? toSession : '',
                        outcomes,
                        promote: places.promote,
                        repeat: places.repeat,
                        ...form,
                    },
                    options(),
                );
            }}
        >
            <section
                aria-label={t('academics.step2')}
                className="grid min-w-0 gap-3"
            >
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 className="text-lg font-semibold">
                            {t('academics.step2')}
                        </h2>
                        <p
                            aria-live="polite"
                            className="text-sm text-muted-foreground"
                        >
                            {t('academics.decided', {
                                count: n(decided),
                                total: n(students.length),
                            })}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-end gap-2">
                        {free.some((student) => student.result) && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    setOutcomes({
                                        ...outcomes,
                                        ...Object.fromEntries(
                                            free
                                                .filter(({ result }) => result)
                                                .map(({ id, result }) => [
                                                    id,
                                                    result?.passed
                                                        ? 'promote'
                                                        : 'repeat',
                                                ]),
                                        ),
                                    })
                                }
                            >
                                {t('academics.byResult')}
                            </Button>
                        )}
                        <label className="text-sm font-medium">
                            <span className="mb-1 block">
                                {t('academics.setEveryone')}
                            </span>
                            <select
                                className={inputClass}
                                value={
                                    OUTCOMES.find(
                                        (outcome) =>
                                            free.length > 0 &&
                                            total(outcome) === free.length,
                                    ) ?? ''
                                }
                                onChange={(event) =>
                                    everyone(event.target.value as Outcome | '')
                                }
                            >
                                <option value="">
                                    {t('academics.undecided')}
                                </option>
                                {OUTCOMES.map((outcome) => (
                                    <option key={outcome} value={outcome}>
                                        {t(`academics.outcome.${outcome}`)}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </div>
                </div>
                <StudentTable
                    rows={students}
                    extra={[
                        {
                            label: t('classwork.section'),
                            cell: (row) => row.section ?? '—',
                        },
                        {
                            label: t('academics.lastResult'),
                            cell: (row) =>
                                row.result ? (
                                    <>
                                        <Pill
                                            tone={
                                                row.result.passed
                                                    ? 'good'
                                                    : 'bad'
                                            }
                                        >
                                            {t(
                                                row.result.passed
                                                    ? 'applications.passed'
                                                    : 'applications.notPassed',
                                            )}{' '}
                                            {n(row.result.percentage)}%
                                        </Pill>
                                        <span className="block text-xs text-muted-foreground">
                                            {row.result.exam}
                                        </span>
                                    </>
                                ) : (
                                    '—'
                                ),
                        },
                        {
                            label: t('academics.decision'),
                            cell: (row) =>
                                row.can ? (
                                    <select
                                        aria-label={t('academics.decisionFor', {
                                            name: isolate(row.name),
                                        })}
                                        className={`${inputClass} min-w-36`}
                                        value={outcomes[row.id] ?? ''}
                                        onChange={(event) => {
                                            const { [row.id]: _, ...rest } =
                                                outcomes;
                                            setOutcomes(
                                                event.target.value === ''
                                                    ? rest
                                                    : {
                                                          ...rest,
                                                          [row.id]: event.target
                                                              .value as Outcome,
                                                      },
                                            );
                                        }}
                                    >
                                        <option value="">
                                            {t('academics.undecided')}
                                        </option>
                                        {OUTCOMES.map((outcome) => (
                                            <option
                                                key={outcome}
                                                value={outcome}
                                            >
                                                {t(
                                                    `academics.outcome.${outcome}`,
                                                )}
                                            </option>
                                        ))}
                                    </select>
                                ) : (
                                    <span className="text-xs text-muted-foreground">
                                        {t('academics.notActiveStudent')}
                                    </span>
                                ),
                        },
                    ]}
                />
            </section>
            <section
                aria-label={t('academics.step3')}
                className={`${cardClass} grid gap-4`}
            >
                <h2 className="text-lg font-semibold">
                    {t('academics.step3')}
                </h2>
                {moving.length > 0 && (
                    <div className="max-w-sm">
                        <Field
                            label={t('academics.toSession')}
                            error={errors.to_session_id}
                            hint={
                                others.length === 0
                                    ? t('academics.noNextSession')
                                    : undefined
                            }
                        >
                            <select
                                required
                                className={inputClass}
                                value={toSession}
                                onChange={(event) => {
                                    setToSession(event.target.value);
                                    setPlaces({
                                        promote: nowhere,
                                        repeat: nowhere,
                                    });
                                }}
                            >
                                <option value="">
                                    {t('classwork.choose')}
                                </option>
                                {others.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        {others.length === 0 && canOverride && (
                            <Link
                                href={addSession.url()}
                                className={`${linkClass} text-sm`}
                            >
                                {t('academicSessions.addSession')}
                            </Link>
                        )}
                    </div>
                )}
                {toSession !== '' &&
                    moving.map((outcome) => (
                        <fieldset key={outcome} className="min-w-0">
                            <legend className="mb-2 text-sm font-semibold">
                                {t(`academics.outcome.${outcome}`)} (
                                {n(total(outcome))})
                            </legend>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <PlaceFields
                                    value={{
                                        academic_session_id: toSession,
                                        ...places[outcome],
                                    }}
                                    onChange={({ class_id, section_id }) =>
                                        setPlaces({
                                            ...places,
                                            [outcome]: { class_id, section_id },
                                        })
                                    }
                                    classes={classes}
                                    branchId={branchId ?? undefined}
                                    errors={errors}
                                    names={{
                                        class_id: `${outcome}.class_id`,
                                        section_id: `${outcome}.section_id`,
                                    }}
                                />
                            </div>
                        </fieldset>
                    ))}
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field
                        label={t('academics.effectiveOn')}
                        error={errors.effective_on}
                    >
                        <input
                            type="date"
                            required
                            className={inputClass}
                            value={form.effective_on}
                            onChange={(event) =>
                                setForm({
                                    ...form,
                                    effective_on: event.target.value,
                                })
                            }
                        />
                    </Field>
                    <Field
                        label={t('academics.reason')}
                        hint={t('academics.optional')}
                        error={errors.reason}
                    >
                        <input
                            maxLength={255}
                            className={inputClass}
                            value={form.reason}
                            onChange={(event) =>
                                setForm({ ...form, reason: event.target.value })
                            }
                        />
                    </Field>
                </div>
                <OverrideField
                    allowed={canOverride}
                    checked={form.capacity_override}
                    error={errors.capacity_override}
                    onChange={(capacity_override) =>
                        setForm({ ...form, capacity_override })
                    }
                />
                {failures.length > 0 && (
                    <p role="alert" className="text-sm text-destructive">
                        {failures.join(' ')}
                    </p>
                )}
                <div className="flex flex-wrap items-center justify-end gap-3">
                    <p className="text-sm text-muted-foreground">
                        {t('academics.nothingYet', {
                            date: formatDate(form.effective_on, locale),
                        })}
                    </p>
                    <Button
                        type="submit"
                        disabled={processing || decided === 0}
                    >
                        {processing
                            ? t('classwork.loading')
                            : t('academics.toReview')}
                    </Button>
                </div>
            </section>
        </form>
    );
}
