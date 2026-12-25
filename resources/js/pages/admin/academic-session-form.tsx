import { Head } from '@inertiajs/react';
import {
    Choices,
    FormBody,
    FormSection,
    PageForm,
} from '@/components/academics/form';
import {
    dateProblems,
    isDate,
    yearFrom,
    type DateKey,
    type SessionUse,
} from '@/components/academics/session-dates';
import {
    SessionOutlook,
    useLongDate,
} from '@/components/academics/session-outlook';
import { AcademicPage } from '@/components/academics/shared';
import { isolate } from '@/components/admissions/isolate';
import { Field } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useDraft } from '@/hooks/use-draft';
import { useI18n } from '@/lib/i18n';
import type { AcademicSession } from '@/pages/admin/academic-sessions';
import { index, show, store, update } from '@/routes/admin/academic-sessions';

const DATES: DateKey[] = [
    'starts_at',
    'ends_at',
    'admissions_open_at',
    'admissions_close_at',
];

export default function AcademicSessionForm({
    session,
    otherCurrent,
    today,
}: {
    session: AcademicSession | null;
    /** The name of another session that is the current one. */
    otherCurrent: string | null;
    /** The day it is in the madrasa. */
    today: string;
}) {
    const { t } = useI18n();
    const longDate = useLongDate();
    const draft = useDraft({
        name: session?.name ?? '',
        code: session?.code ?? '',
        hijri_label: session?.hijri_label ?? '',
        starts_at: session?.starts_at ?? '',
        ends_at: session?.ends_at ?? '',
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
    const known = (date: string) => (isDate(date) ? date : undefined);
    const date = (key: DateKey, label: string, min?: string, max?: string) => {
        const problem = problems[key];
        const error = problem
            ? t(`academics.sessionForm.problem.${problem}`)
            : refused(key, DATES);

        return (
            <Field label={label} hint={longDate(form[key])} error={error}>
                <input
                    type="date"
                    className={inputClass}
                    min={min && known(min)}
                    max={max && known(max)}
                    aria-invalid={Boolean(error)}
                    value={form[key]}
                    onChange={(event) => set({ [key]: event.target.value })}
                />
            </Field>
        );
    };
    const nameError = refused('name');
    const codeError = refused('code', ['name', 'code']);
    const useError =
        refused('is_active', ['use']) ?? refused('is_current', ['use']);
    const uses: { value: SessionUse; label: string; hint: string }[] = [
        {
            value: 'current',
            label: t('academics.currentSession'),
            hint: otherCurrent
                ? t('academics.sessionForm.replaces', {
                      // A name such as 1447-1448 stays on one line.
                      name: isolate(otherCurrent.replaceAll('-', '-\u2060')),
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
            label: t('academics.sessionStatus.inactive'),
            hint: t('academics.sessionForm.offHint'),
        },
    ];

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
        <AcademicPage title={title} hint={t('academics.sessionFormHint')}>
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
                    <FormSection title={t('academics.basics')}>
                        <Field
                            label={t('academicSessions.sessionName')}
                            hint={t(
                                session && form.name.trim() !== session.name
                                    ? 'academics.sessionForm.renameHint'
                                    : 'academics.sessionNameHint',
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
                                placeholder={isolate('1448–1449 AH')}
                                aria-invalid={Boolean(nameError)}
                                value={form.name}
                                onChange={(event) =>
                                    set({ name: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('academics.code')}
                            hint={
                                session
                                    ? t('academics.sessionForm.codeStays', {
                                          code: isolate(session.code),
                                      })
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
                            error={refused('hijri_label')}
                        >
                            <input
                                maxLength={30}
                                dir="auto"
                                className={inputClass}
                                placeholder={form.name}
                                value={form.hijri_label}
                                onChange={(event) =>
                                    set({ hijri_label: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('academics.description')}
                            hint={t('academics.sessionForm.descriptionHint')}
                            error={refused('description')}
                            className="sm:col-span-2"
                        >
                            <textarea
                                maxLength={2000}
                                className={`${inputClass} h-20 py-2`}
                                value={form.description}
                                onChange={(event) =>
                                    set({ description: event.target.value })
                                }
                            />
                        </Field>
                    </FormSection>

                    <FormSection
                        title={t('academics.sessionForm.studyDates')}
                        hint={t('academics.sessionForm.studyDatesHint')}
                    >
                        {date('starts_at', t('academics.starts'))}
                        {date('ends_at', t('academics.ends'), form.starts_at)}
                        {isDate(form.starts_at) &&
                            form.ends_at !== yearFrom(form.starts_at) && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="w-fit sm:col-span-2"
                                    onClick={() =>
                                        set({
                                            ends_at: yearFrom(form.starts_at),
                                        })
                                    }
                                >
                                    {t('academics.sessionForm.oneYear')}
                                </Button>
                            )}
                    </FormSection>

                    <FormSection
                        title={t('academicSessions.admissionDates')}
                        hint={t('academics.sessionForm.admissionDatesHint')}
                    >
                        {date(
                            'admissions_open_at',
                            t('academicSessions.admissionStartDate'),
                            undefined,
                            form.ends_at,
                        )}
                        {date(
                            'admissions_close_at',
                            t('academicSessions.admissionEndDate'),
                            form.admissions_open_at,
                            form.ends_at,
                        )}
                        {(form.admissions_open_at ||
                            form.admissions_close_at) && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="w-fit sm:col-span-2"
                                onClick={() =>
                                    set({
                                        admissions_open_at: '',
                                        admissions_close_at: '',
                                    })
                                }
                            >
                                {t('academics.sessionForm.noLimit')}
                            </Button>
                        )}
                    </FormSection>

                    <FormSection
                        title={t('academics.statusLabel')}
                        hint={t('academics.sessionForm.useHint')}
                    >
                        <Choices
                            name="use"
                            options={uses}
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
                </FormBody>
            </PageForm>
        </AcademicPage>
    );
}
