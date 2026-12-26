import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Choices } from '@/components/academics/form';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { FormDialog } from '@/components/finance/dialogs';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { useI18n } from '@/lib/i18n';
import { store } from '@/routes/platform/madrasas/administrator';

export type Administrator = {
    admin_name: string;
    admin_email: string;
    admin_phone: string;
    /** A link to choose a password, or a first password written here. */
    admin_login: 'link' | 'password';
    admin_password: string;
};

export const NO_ADMINISTRATOR: Administrator = {
    admin_name: '',
    admin_email: '',
    admin_phone: '',
    admin_login: 'link',
    admin_password: '',
};

/** Who runs the madrasa, and how this person signs in the first time. */
export function AdministratorFields({
    form,
    set,
    refused,
}: {
    form: Administrator;
    set: (change: Partial<Administrator>) => void;
    refused: (field: keyof Administrator) => string | undefined;
}) {
    const { t } = useI18n();

    return (
        <>
            <Field
                label={t('platform.admin.name')}
                needed
                error={refused('admin_name')}
            >
                <input
                    required
                    maxLength={255}
                    dir="auto"
                    autoComplete="off"
                    className={inputClass}
                    aria-invalid={Boolean(refused('admin_name'))}
                    value={form.admin_name}
                    onChange={(event) =>
                        set({ admin_name: event.target.value })
                    }
                />
            </Field>
            <Field
                label={t('platform.admin.phone')}
                error={refused('admin_phone')}
            >
                <input
                    type="tel"
                    maxLength={32}
                    dir="ltr"
                    autoComplete="off"
                    placeholder="03XX-XXXXXXX"
                    className={`${inputClass} rtl:text-right`}
                    aria-invalid={Boolean(refused('admin_phone'))}
                    value={form.admin_phone}
                    onChange={(event) =>
                        set({ admin_phone: event.target.value })
                    }
                />
            </Field>
            <Field
                label={t('platform.admin.email')}
                hint={t('platform.admin.emailHint')}
                needed
                error={refused('admin_email')}
                className="sm:col-span-2"
            >
                <input
                    type="email"
                    required
                    maxLength={255}
                    dir="ltr"
                    autoComplete="off"
                    className={`${inputClass} rtl:text-right`}
                    aria-invalid={Boolean(refused('admin_email'))}
                    value={form.admin_email}
                    onChange={(event) =>
                        set({ admin_email: event.target.value })
                    }
                />
            </Field>
            <Choices
                name="admin_login"
                value={form.admin_login}
                onChange={(admin_login) => set({ admin_login })}
                error={refused('admin_login')}
                options={[
                    {
                        value: 'link',
                        label: t('platform.admin.link'),
                        hint: t('platform.admin.linkHint'),
                    },
                    {
                        value: 'password',
                        label: t('platform.admin.password'),
                        hint: t('platform.admin.passwordHint'),
                    },
                ]}
            />
            {form.admin_login === 'password' && (
                <Field
                    label={t('platform.admin.firstPassword')}
                    hint={t('platform.admin.firstPasswordHint')}
                    needed
                    error={refused('admin_password')}
                    className="sm:col-span-2"
                >
                    <PasswordInput
                        required
                        autoComplete="new-password"
                        dir="ltr"
                        aria-invalid={Boolean(refused('admin_password'))}
                        value={form.admin_password}
                        onChange={(event) =>
                            set({ admin_password: event.target.value })
                        }
                    />
                </Field>
            )}
        </>
    );
}

/** For a madrasa that has nobody to run it. */
export function AddAdministrator({
    madrasa,
    onClose,
}: {
    madrasa: number;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { processing, options } = useSave();
    const [form, setForm] = useState(NO_ADMINISTRATOR);
    const [errors, setErrors] = useState<Record<string, string>>({});

    return (
        <FormDialog
            title={t('platform.admin.add')}
            text={t('platform.admin.addText')}
            onClose={onClose}
            onSubmit={() =>
                router.post(store.url(madrasa), form, {
                    ...options(onClose),
                    onError: setErrors,
                })
            }
        >
            <div className="@container grid gap-4 sm:grid-cols-2">
                <AdministratorFields
                    form={form}
                    set={(change) => setForm({ ...form, ...change })}
                    refused={(field) => errors[field]}
                />
            </div>
            <InputError message={errors.action} />
            <FormButtons
                label={t('platform.admin.add')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
