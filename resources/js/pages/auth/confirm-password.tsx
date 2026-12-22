import { Form, Head } from '@inertiajs/react';
import { AuthButton } from '@/components/auth/auth-button';
import { AuthField } from '@/components/auth/auth-field';
import PasswordInput from '@/components/password-input';
import { authInputClass } from '@/layouts/auth/auth-simple-layout';
import { useI18n } from '@/lib/i18n';
import { store } from '@/routes/password/confirm';

export default function ConfirmPassword() {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.confirm.title')} />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <AuthField
                            id="password"
                            label={t('auth.password')}
                            error={errors.password}
                        >
                            {(field) => (
                                <PasswordInput
                                    {...field}
                                    required
                                    autoFocus
                                    autoComplete="current-password"
                                    placeholder={t('auth.passwordPlaceholder')}
                                    className={authInputClass}
                                />
                            )}
                        </AuthField>

                        <AuthButton
                            processing={processing}
                            busyLabel={t('auth.confirm.busy')}
                        >
                            {t('auth.confirm.button')}
                        </AuthButton>
                    </>
                )}
            </Form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'auth.confirm.title',
    description: 'auth.confirm.description',
};
