import { Head } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import {
    Choices,
    FormBody,
    FormSection,
    PageForm,
} from '@/components/academics/form';
import { HijriDateField } from '@/components/academics/hijri-date';
import {
    dateProblems,
    isDate,
    yearFrom,
    type DateKey,
    type SessionUse,
} from '@/components/academics/session-dates';
import { SessionOutlook } from '@/components/academics/session-outlook';
import {
    YEAR_KINDS,
    firstMonth,
    overlapping,
    runningYear,
    sessionYear,
    takenBy,
    yearOf,
    type Known,
    type YearKind,
} from '@/components/academics/session-year';
import { AcademicPage } from '@/components/academics/shared';
import { YearPicker } from '@/components/academics/year-picker';
import { isolate } from '@/components/admissions/isolate';
import { Field } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useDraft } from '@/hooks/use-draft';
import { hijriMonths } from '@/lib/hijri';
import { useI18n } from '@/lib/i18n';
import type { AcademicSession } from '@/pages/admin/academic-sessions';
import { index, show, store, update } from '@/routes/admin/academic-sessions';

const DATES: DateKey[] = [
    'starts_at',
    'ends_at',
    'admissions_open_at',
    'admissions_close_at',
];
type Admission = 'always' | 'month' | 'days';

/** A name such as 1448-1449 AH, which follows the year. Any other was written by hand. */
const followsYear = (name: string) =>
    /^(1[34]\d\d([-–]1[34]\d\d)?( AH)?)?$/.test(name.trim());

/** The next year that is not there yet, of the kind the madrasa used last. */
function freeYear(others: Known[], today: string, offset: number) {
    const kind =
        others
            .map((item) =>
                yearOf(item.starts_at ?? '', item.ends_at ?? '', offset),
            )
            .find((found) => found !== null)?.kind ?? 'madrasa';
    let year = runningYear(kind, today, offset);
    while (takenBy(sessionYear(kind, year, offset), others)) year++;

    return { kind, year };
}

function admissionOf(
    { starts_at, admissions_open_at, admissions_close_at }: AcademicSession,
    offset: number,
): Admission {
    if (!admissions_open_at && !admissions_close_at) return 'always';
    if (!starts_at) return 'days';
    const month = firstMonth(starts_at, offset);

    return month.admissions_open_at === admissions_open_at &&
        month.admissions_close_at === admissions_close_at
        ? 'month'
        : 'days';
}

export default function AcademicSessionForm({
    session,
    otherCurrent,
    others,
    today,
    hijriOffset: offset,
}: {
    session: AcademicSession | null;
    /** The name of another session that is the current one. */
    otherCurrent: string | null;
    /** The other sessions, to see which years are there already. */
    others: Known[];
    /** The day it is in the madrasa. */
    today: string;
    /** How many days its moon is away from the calculated one. */
    hijriOffset: number;
}) {
    const { t, locale } = useI18n();
    const months = hijriMonths(locale);
    // A new session begins with the next free year, so it can be saved at once.
    const [begin] = useState(() =>
        session
            ? yearOf(session.starts_at ?? '', session.ends_at ?? '', offset)
            : freeYear(others, today, offset),
    );
    const [kind, setKind] = useState<YearKind | 'own'>(begin?.kind ?? 'own');
    const [year, setYear] = useState(begin?.year ?? null);
    const [admission, setAdmission] = useState<Admission>(
        session ? admissionOf(session, offset) : 'always',
    );
    const fresh =
        begin && !session ? sessionYear(begin.kind, begin.year, offset) : null;
    const draft = useDraft({
        name: session?.name ?? fresh?.name ?? '',
        code: session?.code ?? '',
        hijri_label: session?.hijri_label ?? '',
        starts_at: session?.starts_at ?? fresh?.starts_at ?? '',
        ends_at: session?.ends_at ?? fresh?.ends_at ?? '',
        admissions_open_at: session?.admissions_open_at ?? '',
        admissions_close_at: session?.admissions_close_at ?? '',
        description: session?.description ?? '',
        use: ((session ? session.is_current : otherCurrent === null)
            ? 'current'
            : (session?.is_active ?? true)
              ? 'open'
              : 'off') as SessionUse,
    });
    const { form, set, refused } = draft;
    const title = t(
        session
            ? 'academicSessions.editSession'
            : 'academicSessions.addSession',
    );
    const problems = dateProblems(form);
    const clashes = Object.keys(problems).length
        ? []
        : overlapping(
              { name: '', starts_at: form.starts_at, ends_at: form.ends_at },
              others,
          );

    /** New days of study. Admissions of the first month move with them. */
    const study = (change: Partial<typeof form>) =>
        set({
            ...change,
            ...(admission === 'month' &&
                isDate(change.starts_at ?? '') &&
                firstMonth(change.starts_at ?? '', offset)),
        });
    const chooseYear = (nextKind: YearKind, nextYear: number) => {
        const { name, starts_at, ends_at } = sessionYear(
            nextKind,
            nextYear,
            offset,
        );
        setKind(nextKind);
        setYear(nextYear);
        study({
            starts_at,
            ends_at,
            ...(followsYear(form.name) && { name }),
        });
    };
    const chooseKind = (next: YearKind | 'own') => {
        if (next === 'own') return setKind(next);
        let free = runningYear(next, today, offset);
        while (takenBy(sessionYear(next, free, offset), others)) free++;
        chooseYear(next, free);
    };
    const chooseAdmission = (next: Admission) => {
        setAdmission(next);
        if (next === 'always')
            set({ admissions_open_at: '', admissions_close_at: '' });
        else if (
            isDate(form.starts_at) &&
            (next === 'month' ||
                (!form.admissions_open_at && !form.admissions_close_at))
        )
            set(firstMonth(form.starts_at, offset));
    };

    const date = (
        key: DateKey,
        label: string,
        near: string,
        min?: string,
        max?: string,
    ) => {
        const problem = problems[key];

        return (
            <HijriDateField
                label={label}
                hint={
                    key.startsWith('admissions')
                        ? t('academics.form.noLimit')
                        : undefined
                }
                error={
                    problem
                        ? t(`academics.sessionForm.problem.${problem}`)
                        : refused(key, DATES)
                }
                value={form[key]}
                near={isDate(near) ? near : today}
                offset={offset}
                min={min}
                max={max}
                onChange={(value) =>
                    key === 'starts_at' || key === 'ends_at'
                        ? study({ [key]: value })
                        : set({ [key]: value })
                }
            />
        );
    };
    const studyDays = (
        <>
            {date('starts_at', t('academics.starts'), today)}
            {date(
                'ends_at',
                t('academics.ends'),
                form.starts_at,
                form.starts_at,
            )}
        </>
    );
    const whole =
        kind !== 'own' && year !== null
            ? sessionYear(kind, year, offset)
            : null;
    const adjusted =
        whole !== null &&
        (whole.starts_at !== form.starts_at || whole.ends_at !== form.ends_at);
    const span = ({ from, until }: { from: number; until: number }) =>
        t('academics.year.span', {
            from: months[from - 1],
            until: months[until - 1],
        });

    const nameError = refused('name');
    const codeError = refused('code', ['name', 'code']);
    const labelError = refused('hijri_label');
    const descriptionError = refused('description');
    const useError =
        refused('is_active', ['use']) ?? refused('is_current', ['use']);
    const [more, setMore] = useState(false);
    const showMore =
        more || Boolean(codeError ?? labelError ?? descriptionError);

    const save = () => {
        const { use, ...rest } = form;
        const data = {
            ...rest,
            is_active: use !== 'off',
            is_current: use === 'current',
        };
        if (session) draft.save('patch', update.url(session.id), data);
        else draft.save('post', store.url(), data);
    };

    return (
        <AcademicPage title={title} hint={t('academics.year.formHint')}>
            <Head title={title} />
            <PageForm
                label={t(
                    session
                        ? 'classwork.save'
                        : 'academicSessions.createSession',
                )}
                processing={draft.processing}
                changed={draft.changed}
                cancel={session ? show.url(session.id) : index.url()}
                onSubmit={save}
            >
                <FormBody
                    fields={draft.fields}
                    summary={
                        <SessionOutlook
                            name={form.name}
                            use={form.use}
                            dates={form}
                            today={today}
                            offset={offset}
                            counts={
                                session
                                    ? {
                                          classes: session.classes_count,
                                          enrollments:
                                              session.enrollments_count,
                                      }
                                    : undefined
                            }
                        />
                    }
                >
                    <FormSection
                        step={1}
                        title={t('academics.year.title')}
                        hint={t('academics.year.hint')}
                    >
                        <Choices
                            name="year-kind"
                            options={[
                                {
                                    value: 'madrasa',
                                    label: t('academics.year.madrasa'),
                                    hint: span(YEAR_KINDS.madrasa),
                                },
                                {
                                    value: 'calendar',
                                    label: t('academics.year.calendar'),
                                    hint: span(YEAR_KINDS.calendar),
                                },
                                {
                                    value: 'own',
                                    label: t('academics.year.own'),
                                    hint: t('academics.year.ownHint'),
                                },
                            ]}
                            value={kind}
                            onChange={chooseKind}
                        />
                        {kind === 'own' ? (
                            <>
                                {studyDays}
                                {isDate(form.starts_at) &&
                                    form.ends_at !==
                                        yearFrom(form.starts_at) && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="w-fit sm:col-span-2"
                                            onClick={() =>
                                                study({
                                                    ends_at: yearFrom(
                                                        form.starts_at,
                                                    ),
                                                })
                                            }
                                        >
                                            {t('academics.sessionForm.oneYear')}
                                        </Button>
                                    )}
                            </>
                        ) : (
                            <>
                                <YearPicker
                                    key={kind}
                                    kind={kind}
                                    year={year}
                                    others={others}
                                    today={today}
                                    offset={offset}
                                    onChange={(next) => chooseYear(kind, next)}
                                />
                                <details
                                    className="group sm:col-span-2"
                                    open={
                                        adjusted ||
                                        Boolean(
                                            refused('starts_at', DATES) ??
                                            refused('ends_at', DATES),
                                        ) ||
                                        undefined
                                    }
                                >
                                    <summary className="flex w-fit cursor-pointer list-none items-center gap-1.5 rounded-lg py-1 text-sm font-medium text-brand-ink outline-none focus-visible:ring-2 focus-visible:ring-ring [&::-webkit-details-marker]:hidden">
                                        <ChevronDown
                                            className="size-4 transition-transform group-open:rotate-180"
                                            aria-hidden="true"
                                        />
                                        {t('academics.year.adjust')}
                                    </summary>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {t('academics.year.adjustHint')}
                                    </p>
                                    <div className="mt-3 grid gap-4 sm:grid-cols-2">
                                        {studyDays}
                                        {adjusted && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                className="w-fit sm:col-span-2"
                                                onClick={() =>
                                                    chooseYear(kind, whole.year)
                                                }
                                            >
                                                {t('academics.year.back')}
                                            </Button>
                                        )}
                                    </div>
                                </details>
                            </>
                        )}
                        {clashes.length > 0 && (
                            <p
                                role="status"
                                className="rounded-lg bg-warning-soft p-3 text-sm text-warning-ink sm:col-span-2"
                            >
                                {t('academics.year.overlaps', {
                                    names: clashes
                                        .map((item) => isolate(item.name))
                                        .join(', '),
                                })}
                            </p>
                        )}
                        <Field
                            label={t('academicSessions.sessionName')}
                            hint={t(
                                session && form.name.trim() !== session.name
                                    ? 'academics.sessionForm.renameHint'
                                    : 'academics.year.nameHint',
                            )}
                            error={nameError}
                            className="sm:col-span-2"
                        >
                            <input
                                required
                                dir="auto"
                                maxLength={Math.max(
                                    20,
                                    session?.name.length ?? 0,
                                )}
                                className={inputClass}
                                aria-invalid={Boolean(nameError)}
                                value={form.name}
                                onChange={(event) =>
                                    set({ name: event.target.value })
                                }
                            />
                        </Field>
                    </FormSection>

                    <FormSection
                        step={2}
                        title={t('academics.sessionForm.admissions')}
                        hint={t('academics.year.admissionsHint')}
                    >
                        <Choices
                            name="admission"
                            options={[
                                {
                                    value: 'always',
                                    label: t('academics.year.always'),
                                    hint: t('academics.year.alwaysHint'),
                                },
                                {
                                    value: 'month',
                                    label: t('academics.year.month'),
                                    hint: t('academics.year.monthHint'),
                                    disabled: !isDate(form.starts_at),
                                },
                                {
                                    value: 'days',
                                    label: t('academics.year.days'),
                                    hint: t('academics.year.daysHint'),
                                },
                            ]}
                            value={admission}
                            onChange={chooseAdmission}
                            error={
                                admission === 'always'
                                    ? undefined
                                    : admission === 'month'
                                      ? (refused('admissions_open_at', DATES) ??
                                        refused('admissions_close_at', DATES))
                                      : undefined
                            }
                        />
                        {admission === 'days' && (
                            <>
                                {date(
                                    'admissions_open_at',
                                    t('academicSessions.admissionStartDate'),
                                    form.starts_at,
                                    undefined,
                                    form.ends_at,
                                )}
                                {date(
                                    'admissions_close_at',
                                    t('academicSessions.admissionEndDate'),
                                    form.admissions_open_at || form.starts_at,
                                    form.admissions_open_at,
                                    form.ends_at,
                                )}
                            </>
                        )}
                    </FormSection>

                    <FormSection
                        step={3}
                        title={t('academics.year.useTitle')}
                        hint={t('academics.sessionForm.useHint')}
                    >
                        <Choices
                            name="use"
                            options={[
                                {
                                    value: 'current',
                                    label: t('academics.currentSession'),
                                    hint: otherCurrent
                                        ? t('academics.sessionForm.replaces', {
                                              // A name such as 1447-1448 stays on one line.
                                              name: isolate(
                                                  otherCurrent.replaceAll(
                                                      '-',
                                                      '-\u2060',
                                                  ),
                                              ),
                                          })
                                        : t('academics.currentHint'),
                                },
                                {
                                    value: 'open',
                                    label: t('academics.sessionForm.open'),
                                    hint: t('academics.sessionForm.openHint'),
                                },
                                {
                                    value: 'off',
                                    label: t(
                                        'academics.sessionStatus.inactive',
                                    ),
                                    hint: t('academics.sessionForm.offHint'),
                                },
                            ]}
                            value={form.use}
                            onChange={(use) => set({ use })}
                            error={useError}
                        />
                        {otherCurrent === null && form.use !== 'current' && (
                            <p
                                role="status"
                                className="rounded-lg bg-warning-soft p-3 text-sm text-warning-ink sm:col-span-2"
                            >
                                {t('academics.sessionForm.noCurrent')}
                            </p>
                        )}
                    </FormSection>

                    <section className={cardClass}>
                        <button
                            type="button"
                            aria-expanded={showMore}
                            onClick={() => setMore(!showMore)}
                            className="flex w-full items-center justify-between gap-3 rounded-lg text-start outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <span>
                                <span className="block font-semibold">
                                    {t('academics.year.more')}
                                </span>
                                <span className="block text-sm text-muted-foreground">
                                    {t('academics.year.moreHint')}
                                </span>
                            </span>
                            <ChevronDown
                                className={`size-5 shrink-0 transition-transform ${showMore ? 'rotate-180' : ''}`}
                                aria-hidden="true"
                            />
                        </button>
                        {showMore && (
                            <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                <Field
                                    label={t('academics.code')}
                                    hint={
                                        session
                                            ? t(
                                                  'academics.sessionForm.codeStays',
                                                  {
                                                      code: isolate(
                                                          session.code,
                                                      ),
                                                  },
                                              )
                                            : t('academics.codeFromName')
                                    }
                                    error={codeError}
                                >
                                    <input
                                        maxLength={30}
                                        dir="ltr"
                                        className={`${inputClass} text-start`}
                                        placeholder={session?.code ?? form.name}
                                        aria-invalid={Boolean(codeError)}
                                        value={form.code}
                                        onChange={(event) =>
                                            set({ code: event.target.value })
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('academics.hijriLabel')}
                                    hint={t('academics.hijriLabelHint')}
                                    error={labelError}
                                >
                                    <input
                                        maxLength={30}
                                        dir="auto"
                                        className={inputClass}
                                        placeholder={form.name}
                                        aria-invalid={Boolean(labelError)}
                                        value={form.hijri_label}
                                        onChange={(event) =>
                                            set({
                                                hijri_label: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('academics.description')}
                                    hint={t(
                                        'academics.sessionForm.descriptionHint',
                                    )}
                                    error={descriptionError}
                                    className="sm:col-span-2"
                                >
                                    <textarea
                                        maxLength={2000}
                                        className={`${inputClass} h-20 py-2`}
                                        aria-invalid={Boolean(descriptionError)}
                                        value={form.description}
                                        onChange={(event) =>
                                            set({
                                                description: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            </div>
                        )}
                    </section>
                </FormBody>
            </PageForm>
        </AcademicPage>
    );
}
