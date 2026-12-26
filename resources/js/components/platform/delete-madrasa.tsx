import { router } from '@inertiajs/react';
import { useState } from 'react';
import { isolate } from '@/components/admissions/isolate';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { FormDialog } from '@/components/finance/dialogs';
import InputError from '@/components/input-error';
import { useI18n } from '@/lib/i18n';
import { destroy } from '@/routes/platform/madrasas';

/** Asks for the name and the reason, so a madrasa is never deleted by a quick click. */
export function DeleteMadrasa({
    madrasa,
    onClose,
}: {
    madrasa: { id: number; name: string };
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { processing, options } = useSave();
    const [form, setForm] = useState({ name: '', reason: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const matches = form.name.trim() === madrasa.name.trim();

    return (
        <FormDialog
            title={t('platform.delete.title')}
            text={t('platform.delete.text', { name: isolate(madrasa.name) })}
            onClose={onClose}
            onSubmit={() =>
                router.delete(destroy.url(madrasa.id), {
                    ...options(onClose),
                    data: form,
                    onError: setErrors,
                })
            }
        >
            <Field
                label={t('platform.delete.reason')}
                hint={t('platform.delete.reasonHint')}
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
            <InputError message={errors.action} />
            <FormButtons
                label={t('platform.delete.title')}
                processing={processing}
                disabled={!matches}
                destructive
                onCancel={onClose}
            />
        </FormDialog>
    );
}
