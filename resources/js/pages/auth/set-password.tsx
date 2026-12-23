import { Form, Head } from '@inertiajs/react';
import { AuthButton } from '@/components/auth/auth-button';
import { AuthField } from '@/components/auth/auth-field';
import PasswordInput from '@/components/password-input';
import { authInputClass } from '@/layouts/auth/auth-simple-layout';
import { useI18n } from '@/lib/i18n';

type Props = {
    email: string | null;
    /** The signed address itself; null when the link no longer works. */
    action: string | null;
    passwordRules: string;
};

export default function SetPassword({ email, action, passwordRules }: Props) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.setPassword.title')} />
            {action === null ? (
                <p role="alert" className="rounded-xl bg-muted p-4 text-sm">
                    {t('auth.setPassword.expired')}
                </p>
            ) : (
                <Form
                    action={action}
                    method="post"
                    resetOnError
                    className="grid gap-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <p className="text-sm break-all">
                                {t('auth.email')}: <bdi>{email}</bdi>
                            </p>
                            <AuthField
                                id="password"
                                label={t('auth.newPassword')}
                                error={errors.password}
                            >
                                {(field) => (
                                    <PasswordInput
                                        {...field}
                                        required
                                        autoFocus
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
                            <AuthButton
                                processing={processing}
                                busyLabel={t('auth.setPassword.saving')}
                            >
                                {t('auth.setPassword.save')}
                            </AuthButton>
                        </>
                    )}
                </Form>
            )}
        </>
    );
}

SetPassword.layout = {
    title: 'auth.setPassword.title',
    description: 'auth.setPassword.description',
};
