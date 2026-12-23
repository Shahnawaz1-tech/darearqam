import { Form, Head, Link } from '@inertiajs/react';
import { AuthButton } from '@/components/auth/auth-button';
import { AuthField } from '@/components/auth/auth-field';
import PasswordInput from '@/components/password-input';
import { Input } from '@/components/ui/input';
import { authInputClass } from '@/layouts/auth/auth-simple-layout';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { login, register } from '@/routes';
import { store } from '@/routes/madrasa-application';

type Props = { passwordRules: string; trialDays: number };

const FIELDS: {
    name: string;
    label: TranslationKey;
    type?: string;
    autoComplete: string;
    ltr?: boolean;
}[] = [
    {
        name: 'madrasa_name',
        label: 'auth.madrasa.name',
        autoComplete: 'organization',
    },
    {
        name: 'city',
        label: 'auth.madrasa.city',
        autoComplete: 'address-level2',
    },
    { name: 'name', label: 'auth.madrasa.owner', autoComplete: 'name' },
    {
        name: 'phone',
        label: 'auth.madrasa.phone',
        type: 'tel',
        autoComplete: 'tel',
        ltr: true,
    },
    {
        name: 'email',
        label: 'auth.email',
        type: 'email',
        autoComplete: 'email',
        ltr: true,
    },
];

export default function RegisterMadrasa({ passwordRules, trialDays }: Props) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.madrasa.title')} />
            <Form
                {...store.form()}
                resetOnError={['password', 'password_confirmation']}
                className="grid gap-5"
            >
                {({ errors, processing }) => (
                    <>
                        <p className="rounded-xl bg-muted p-3 text-sm">
                            {t('auth.madrasa.how', { count: trialDays })}
                        </p>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {FIELDS.map((item) => (
                                <AuthField
                                    key={item.name}
                                    id={item.name}
                                    label={t(item.label)}
                                    error={errors[item.name]}
                                >
                                    {(field) => (
                                        <Input
                                            {...field}
                                            type={item.type ?? 'text'}
                                            required
                                            dir={item.ltr ? 'ltr' : undefined}
                                            autoComplete={item.autoComplete}
                                            className={authInputClass}
                                        />
                                    )}
                                </AuthField>
                            ))}
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <AuthField
                                id="password"
                                label={t('auth.password')}
                                error={errors.password}
                            >
                                {(field) => (
                                    <PasswordInput
                                        {...field}
                                        required
                                        autoComplete="new-password"
                                        passwordrules={passwordRules}
                                        className={authInputClass}
                                    />
                                )}
                            </AuthField>
                            <AuthField
                                id="password_confirmation"
                                label={t('auth.confirmPassword')}
                                error={errors.password_confirmation}
                            >
                                {(field) => (
                                    <PasswordInput
                                        {...field}
                                        required
                                        autoComplete="new-password"
                                        className={authInputClass}
                                    />
                                )}
                            </AuthField>
                        </div>
                        {/* Hidden from people; form-filling programs fill it in. */}
                        <div className="hidden" aria-hidden="true">
                            <input
                                type="text"
                                name="website"
                                tabIndex={-1}
                                autoComplete="off"
                            />
                        </div>
                        <AuthButton
                            processing={processing}
                            busyLabel={t('auth.madrasa.sending')}
                        >
                            {t('auth.madrasa.send')}
                        </AuthButton>
                        <p className="text-center text-sm text-muted-foreground">
                            {t('auth.madrasa.joining')}{' '}
                            <Link
                                href={register()}
                                className="font-semibold text-brand-ink hover:underline"
                            >
                                {t('auth.signUp')}
                            </Link>
                            {' · '}
                            <Link
                                href={login()}
                                className="font-semibold text-brand-ink hover:underline"
                            >
                                {t('auth.signIn')}
                            </Link>
                        </p>
                    </>
                )}
            </Form>
        </>
    );
}

RegisterMadrasa.layout = {
    title: 'auth.madrasa.title',
    description: 'auth.madrasa.description',
    wide: true,
};
