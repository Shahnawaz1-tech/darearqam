import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { AuthButton } from '@/components/auth/auth-button';
import { AuthField } from '@/components/auth/auth-field';
import { Input } from '@/components/ui/input';
import { authInputClass } from '@/layouts/auth/auth-simple-layout';
import { useI18n } from '@/lib/i18n';
import { login } from '@/routes';
import { store } from '@/routes/two-factor/login';

const linkClass =
    'min-h-8 text-sm font-medium text-brand-ink underline-offset-4 hover:underline focus-visible:underline';

/** The second step of signing in: a code from the phone, or one of the saved codes. */
export default function TwoFactorChallenge() {
    const { t } = useI18n();
    const [saved, setSaved] = useState(false);
    const name = saved ? 'recovery_code' : 'code';

    return (
        <>
            <Head title={t('auth.twoFactor.title')} />

            <Form
                key={name}
                {...store.form()}
                resetOnError
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <AuthField
                            id={name}
                            label={t(
                                saved
                                    ? 'auth.twoFactor.saved'
                                    : 'auth.twoFactor.code',
                            )}
                            // Too many tries is told under the first name, whichever is asked.
                            error={errors[name] ?? errors.code}
                        >
                            {(field) => (
                                <Input
                                    {...field}
                                    required
                                    autoFocus
                                    dir="ltr"
                                    autoComplete={
                                        saved ? 'off' : 'one-time-code'
                                    }
                                    inputMode={saved ? 'text' : 'numeric'}
                                    maxLength={saved ? 60 : 7}
                                    placeholder={saved ? undefined : '000000'}
                                    className={`${authInputClass} text-center font-mono ${saved ? '' : 'text-lg tracking-widest'}`}
                                />
                            )}
                        </AuthField>

                        <AuthButton
                            processing={processing}
                            busyLabel={t('auth.confirm.busy')}
                        >
                            {t('auth.twoFactor.button')}
                        </AuthButton>

                        <div className="flex flex-wrap justify-between gap-x-4 gap-y-2">
                            <button
                                type="button"
                                className={linkClass}
                                onClick={() => setSaved(!saved)}
                            >
                                {t(
                                    saved
                                        ? 'auth.twoFactor.usePhone'
                                        : 'auth.twoFactor.useSaved',
                                )}
                            </button>
                            <Link href={login()} className={linkClass}>
                                {t('auth.twoFactor.back')}
                            </Link>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

TwoFactorChallenge.layout = {
    title: 'auth.twoFactor.title',
    description: 'auth.twoFactor.description',
};
