import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { authInputClass } from '@/layouts/auth/auth-simple-layout';
import { useI18n } from '@/lib/i18n';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.reset.title')} />

            <Form {...update.form()} transform={(data) => ({ ...data, token, email })} resetOnSuccess={['password', 'password_confirmation']}>
                {({ processing, errors }) => (
                    <div className="grid gap-5">
                        <div className="grid gap-1.5">
                            <Label htmlFor="email">{t('auth.email')}</Label>
                            <Input id="email" type="email" name="email" autoComplete="email" value={email} dir="ltr" readOnly className={`${authInputClass} bg-muted text-muted-foreground`} />
                            <InputError message={errors.email} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="password">{t('auth.newPassword')}</Label>
                            <PasswordInput id="password" name="password" autoComplete="new-password" autoFocus required placeholder={t('auth.createPlaceholder')} passwordrules={passwordRules} aria-invalid={!!errors.password} className={authInputClass} />
                            <InputError message={errors.password} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="password_confirmation">{t('auth.confirmPassword')}</Label>
                            <PasswordInput id="password_confirmation" name="password_confirmation" autoComplete="new-password" required placeholder={t('auth.confirmPlaceholder')} passwordrules={passwordRules} aria-invalid={!!errors.password_confirmation} className={authInputClass} />
                            <InputError message={errors.password_confirmation} />
                        </div>

                        <Button
                            type="submit"
                            className="h-11 w-full rounded-xl bg-brand font-semibold text-brand-foreground shadow-md hover:bg-brand-hover"
                            disabled={processing}
                            aria-busy={processing}
                            data-test="reset-password-button"
                        >
                            {processing && <Spinner />}
                            {processing ? t('auth.resetting') : t('auth.resetPassword')}
                        </Button>
                    </div>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    title: 'auth.reset.title',
    description: 'auth.reset.description',
};
