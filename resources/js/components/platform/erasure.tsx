import { router } from '@inertiajs/react';
import { Eraser, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { isolate } from '@/components/admissions/isolate';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog } from '@/components/finance/dialogs';
import InputError from '@/components/input-error';
import { PasswordField } from '@/components/platform/password-field';
import type { MadrasaStatus } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { erase } from '@/routes/platform/madrasas';
import { again } from '@/routes/platform/madrasas/erase';

/** Only for the owner. */
export type Erasure = {
    state: 'waiting' | 'possible' | 'working' | 'stopped' | 'erased';
    /** The last try stopped before anything was lost. */
    failed: boolean;
    /** Where its records were saved before they were erased. */
    backup: string | null;
};

/** On the page of a madrasa that is deleted: what is left of it, and what can still be done. */
export function GoneNotice({
    madrasa,
    erasure,
    reason,
    onRestore,
}: {
    madrasa: {
        id: number;
        name: string;
        status: MadrasaStatus;
        deleted_on: string | null;
        kept_until: string | null;
    };
    /** Null for someone who is not the owner. */
    erasure: Erasure | null;
    reason: string | null;
    onRestore: () => void;
}) {
    const { t, locale } = useI18n();
    const { processing, options } = useSave();
    const [erasing, setErasing] = useState(false);
    const { status } = madrasa;

    return (
        <section className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-danger-border bg-danger-soft p-4 text-sm text-danger-ink">
            <div className="grid min-w-0 flex-1 basis-72 gap-1 break-words">
                <p className="font-semibold">
                    {status === 'erasing'
                        ? t('platform.erase.working')
                        : status === 'erased'
                          ? t('platform.erase.done')
                          : t('platform.deleted.title', {
                                date: formatDate(madrasa.deleted_on, locale),
                            })}
                </p>
                {status === 'deleted' && (
                    <p>
                        {erasure?.state === 'possible'
                            ? t('platform.erase.possible')
                            : t('platform.deleted.text', {
                                  date: formatDate(madrasa.kept_until, locale),
                              })}
                    </p>
                )}
                {erasure?.failed && <p>{t('platform.erase.failed')}</p>}
                {erasure?.state === 'working' && (
                    <p>{t('platform.erase.workingText')}</p>
                )}
                {erasure?.state === 'stopped' && (
                    <p>
                        {t(
                            erasure.backup
                                ? 'platform.erase.stoppedLate'
                                : 'platform.erase.stoppedEarly',
                        )}
                    </p>
                )}
                {status === 'erased' && <p>{t('platform.erase.doneText')}</p>}
                {erasure?.state === 'erased' && erasure.backup && (
                    <p>
                        {t('platform.erase.backup', {
                            folder: isolate(erasure.backup),
                        })}
                    </p>
                )}
                {reason && <p>{t('auth.closed.reason', { reason })}</p>}
            </div>
            <div className="flex flex-wrap gap-2 empty:hidden">
                {status === 'deleted' && erasure && (
                    <Button onClick={onRestore}>
                        <RotateCcw aria-hidden="true" />
                        {t('platform.restore.title')}
                    </Button>
                )}
                {erasure?.state === 'possible' && (
                    <Button
                        variant="outline"
                        className="text-danger-ink hover:text-danger-ink"
                        onClick={() => setErasing(true)}
                    >
                        <Eraser aria-hidden="true" />
                        {t('platform.erase.title')}
                    </Button>
                )}
                {erasure?.state === 'stopped' && (
                    <Button
                        disabled={processing}
                        onClick={() =>
                            router.post(again.url(madrasa.id), {}, options())
                        }
                    >
                        <RotateCcw aria-hidden="true" />
                        {t('platform.erase.again')}
                    </Button>
                )}
            </div>
            {erasing && (
                <EraseMadrasa
                    madrasa={madrasa}
                    onClose={() => setErasing(false)}
                />
            )}
        </section>
    );
}

/** The last step before nothing is left, so it asks for the name and the password. */
function EraseMadrasa({
    madrasa,
    onClose,
}: {
    madrasa: { id: number; name: string };
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { processing, options } = useSave();
    const [form, setForm] = useState({ name: '', reason: '', password: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const matches = form.name.trim() === madrasa.name.trim();

    return (
        <FormDialog
            title={t('platform.erase.title')}
            text={t('platform.erase.text', { name: isolate(madrasa.name) })}
            onClose={onClose}
            onSubmit={() =>
                router.post(erase.url(madrasa.id), form, {
                    ...options(onClose),
                    onError: setErrors,
                })
            }
        >
            <Field
                label={t('platform.delete.reason')}
                hint={t('platform.erase.reasonHint')}
                needed
                error={errors.reason}
            >
                <textarea
                    required
                    minLength={5}
                    maxLength={500}
                    dir="auto"
                    className={`${inputClass} h-20 py-2`}
                    aria-invalid={Boolean(errors.reason)}
                    value={form.reason}
                    onChange={(event) =>
                        setForm({ ...form, reason: event.target.value })
                    }
                />
            </Field>
            <Field
                label={t('platform.delete.typeName', {
                    name: isolate(madrasa.name),
                })}
                needed
                error={errors.name}
            >
                <input
                    required
                    dir="auto"
                    autoComplete="off"
                    className={inputClass}
                    aria-invalid={Boolean(errors.name)}
                    value={form.name}
                    onChange={(event) =>
                        setForm({ ...form, name: event.target.value })
                    }
                />
            </Field>
            <PasswordField
                hint={t('platform.erase.passwordHint')}
                value={form.password}
                error={errors.password}
                onChange={(password) => setForm({ ...form, password })}
            />
            <InputError message={errors.action} />
            <FormButtons
                label={t('platform.erase.title')}
                processing={processing}
                disabled={!matches || form.password === ''}
                destructive
                onCancel={onClose}
            />
        </FormDialog>
    );
}
