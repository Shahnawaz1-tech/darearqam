import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Check, FormSection, PageForm } from '@/components/academics/form';
import { AcademicPage } from '@/components/academics/shared';
import { Field, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { useI18n } from '@/lib/i18n';
import type { AcademicSession } from '@/pages/admin/academic-sessions';
import { index, show, store, update } from '@/routes/admin/academic-sessions';

export default function AcademicSessionForm({
    session,
    hasCurrent,
}: {
    session: AcademicSession | null;
    /** Another session is the current one. */
    hasCurrent: boolean;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        name: session?.name ?? '',
        code: session?.code ?? '',
        hijri_label: session?.hijri_label ?? '',
        starts_at: session?.starts_at ?? '',
        ends_at: session?.ends_at ?? '',
        admissions_open_at: session?.admissions_open_at ?? '',
        admissions_close_at: session?.admissions_close_at ?? '',
        description: session?.description ?? '',
        is_active: session?.is_active ?? true,
        is_current: session?.is_current ?? !hasCurrent,
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const title = t(
        session
            ? 'academicSessions.editSession'
            : 'academicSessions.addSession',
    );
    const date = (
        key:
            | 'starts_at'
            | 'ends_at'
            | 'admissions_open_at'
            | 'admissions_close_at',
        label: string,
        min?: string,
    ) => (
        <Field label={label} error={errors[key]}>
            <input
                type="date"
                className={inputClass}
                min={min || undefined}
                aria-invalid={Boolean(errors[key])}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );

    return (
        <AcademicPage title={title} hint={t('academics.sessionFormHint')}>
            <Head title={title} />
            <PageForm
                label={t('classwork.save')}
                processing={processing}
                cancel={session ? show.url(session.id) : index.url()}
                onSubmit={() =>
                    session
                        ? router.patch(update.url(session.id), form, options())
                        : router.post(store.url(), form, options())
                }
            >
                <FormSection title={t('academics.basics')}>
                    <Field
                        label={t('academicSessions.sessionName')}
                        hint={t('academics.sessionNameHint')}
                        error={errors.name}
                    >
                        <input
                            required
                            maxLength={Math.max(20, session?.name.length ?? 0)}
                            className={inputClass}
                            placeholder="1448–1449 AH"
                            aria-invalid={Boolean(errors.name)}
                            value={form.name}
                            onChange={(event) =>
                                set({ name: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('academics.code')}
                        hint={t('academics.codeFromName')}
                        error={errors.code}
                    >
                        <input
                            maxLength={30}
                            dir="ltr"
                            className={`${inputClass} text-start`}
                            aria-invalid={Boolean(errors.code)}
                            value={form.code}
                            onChange={(event) =>
                                set({ code: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('academics.hijriLabel')}
                        hint={t('academics.hijriLabelHint')}
                        error={errors.hijri_label}
                    >
                        <input
                            maxLength={30}
                            className={inputClass}
                            value={form.hijri_label}
                            onChange={(event) =>
                                set({ hijri_label: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('academics.description')}
                        error={errors.description}
                        className="sm:col-span-2"
                    >
                        <textarea
                            maxLength={2000}
                            className={`${inputClass} h-24 py-2`}
                            value={form.description}
                            onChange={(event) =>
                                set({ description: event.target.value })
                            }
                        />
                    </Field>
                </FormSection>
                <FormSection title={t('academics.dates')}>
                    {date('starts_at', t('academics.starts'))}
                    {date('ends_at', t('academics.ends'), form.starts_at)}
                    {date(
                        'admissions_open_at',
                        t('academicSessions.admissionStartDate'),
                    )}
                    {date(
                        'admissions_close_at',
                        t('academicSessions.admissionEndDate'),
                        form.admissions_open_at,
                    )}
                </FormSection>
                <FormSection title={t('academics.statusLabel')}>
                    <Check
                        label={t('academicSessions.activeSession')}
                        hint={t('academics.activeSessionHint')}
                        checked={form.is_active}
                        error={errors.is_active}
                        onChange={(is_active) =>
                            set({
                                is_active,
                                is_current: is_active && form.is_current,
                            })
                        }
                    />
                    <Check
                        label={t('academics.currentSession')}
                        hint={t(
                            hasCurrent
                                ? 'academics.currentReplaces'
                                : 'academics.currentHint',
                        )}
                        checked={form.is_current}
                        error={errors.is_current}
                        onChange={(is_current) =>
                            set({
                                is_current,
                                is_active: is_current || form.is_active,
                            })
                        }
                    />
                </FormSection>
            </PageForm>
        </AcademicPage>
    );
}
