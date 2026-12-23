import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import {
    Field,
    FormButtons,
    useSave,
    type Option,
} from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';
import { update } from '@/routes/admin/admission-applications';

export type ApplicationFields = {
    student_name: string | null;
    father_name: string | null;
    date_of_birth: string | null;
    gender: string | null;
    department_id: number | null;
    branch_id: number | null;
    father_mobile: string | null;
    guardian_whatsapp: string | null;
    guardian_name: string | null;
    guardian_relationship: string | null;
    current_address: string | null;
    previous_school: string | null;
    previous_class: string | null;
    hifz_status: string | null;
    current_para: number | null;
};

/** The office corrects what the family wrote, after speaking to them. */
export function CorrectDialog({
    id,
    fields,
    departments,
    branches,
    onClose,
}: {
    id: number;
    fields: ApplicationFields;
    departments: Option[];
    branches: Option[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { options } = useSave();
    const form = useForm(
        Object.fromEntries(
            Object.entries(fields).map(([key, value]) => [
                key,
                String(value ?? ''),
            ]),
        ) as Record<keyof ApplicationFields, string>,
    );

    const text = (
        key: keyof ApplicationFields,
        max: number,
        required = false,
        type = 'text',
    ) => (
        <Field label={t(`apply.${key}` as never)} error={form.errors[key]}>
            <input
                type={type}
                dir={type === 'tel' ? 'ltr' : undefined}
                required={required}
                {...(type === 'number' ? { min: 1, max } : { maxLength: max })}
                className={inputClass}
                aria-invalid={!!form.errors[key]}
                value={form.data[key]}
                onChange={(event) => form.setData(key, event.target.value)}
            />
        </Field>
    );
    const choice = (
        key: keyof ApplicationFields,
        items: { id: number | string; name: string }[],
        required: boolean,
    ) => (
        <Field label={t(`apply.${key}` as never)} error={form.errors[key]}>
            <select
                required={required}
                className={inputClass}
                value={form.data[key]}
                onChange={(event) => form.setData(key, event.target.value)}
            >
                <option value="">
                    {t(required ? 'apply.choose' : 'apply.noBranch')}
                </option>
                {items.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </select>
        </Field>
    );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{t('applications.correct')}</DialogTitle>
                    <DialogDescription>
                        {t('applications.correctHint')}
                    </DialogDescription>
                </DialogHeader>
                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        form.patch(update.url(id), options(onClose));
                    }}
                    className="grid gap-3 sm:grid-cols-2"
                >
                    {text('student_name', 100, true)}
                    {text('father_name', 100, true)}
                    {text('date_of_birth', 10, true, 'date')}
                    {choice(
                        'gender',
                        [
                            { id: 'male', name: t('apply.male') },
                            { id: 'female', name: t('apply.female') },
                        ],
                        true,
                    )}
                    {departments.length > 0 &&
                        choice('department_id', departments, true)}
                    {branches.length > 0 &&
                        choice('branch_id', branches, false)}
                    {text('father_mobile', 20, true, 'tel')}
                    {text('guardian_whatsapp', 20, false, 'tel')}
                    {text('guardian_name', 100)}
                    {text('guardian_relationship', 50)}
                    {choice(
                        'hifz_status',
                        (
                            ['not_started', 'in_progress', 'completed'] as const
                        ).map((value) => ({
                            id: value,
                            name: t(`apply.hifz.${value}`),
                        })),
                        true,
                    )}
                    {form.data.hifz_status === 'in_progress' &&
                        text('current_para', 30, false, 'number')}
                    {text('previous_school', 150)}
                    {text('previous_class', 100)}
                    <Field
                        label={t('apply.current_address')}
                        error={form.errors.current_address}
                        className="sm:col-span-2"
                    >
                        <textarea
                            required
                            maxLength={500}
                            className={`${inputClass} h-20 py-2`}
                            value={form.data.current_address}
                            onChange={(event) =>
                                form.setData(
                                    'current_address',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <div className="sm:col-span-2">
                        <FormButtons
                            label={t('applications.save')}
                            processing={form.processing}
                            onCancel={onClose}
                        />
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
