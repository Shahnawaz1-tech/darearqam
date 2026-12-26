import { Form, Head, Link } from '@inertiajs/react';
import { KeyRound, ShieldCheck } from 'lucide-react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import { Pill } from '@/components/finance/shared';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/lib/i18n';
import { edit } from '@/routes/security';
import { show as twoFactor } from '@/routes/two-factor';

// oxfmt-ignore
type Props = {
    passwordRules: string;
    canManageTwoFactor: boolean;
    /** Left out when this server does not offer it. */
    twoFactorEnabled?: boolean;
};

export default function Security(props: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);
    const { t } = useI18n();

    return (
        <>
            <Head title={t('settings.security.pageTitle')} />

            <h1 className="sr-only">{t('settings.security.pageTitle')}</h1>

            <div className="max-w-2xl rounded-2xl border border-border bg-card p-5 shadow-xs sm:p-6">
                <div className="mb-6 flex items-start gap-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <KeyRound className="size-5" />
                    </span>
                    <div className="space-y-0.5">
                        <h2 className="text-base font-semibold">
                            {t('settings.security.heading')}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t('settings.security.description')}
                        </p>
                    </div>
                </div>

                <Form
                    {...SecurityController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    resetOnError={[
                        'password',
                        'password_confirmation',
                        'current_password',
                    ]}
                    resetOnSuccess
                    onError={(errors) => {
                        if (errors.password) {
                            passwordInput.current?.focus();
                        }

                        if (errors.current_password) {
                            currentPasswordInput.current?.focus();
                        }
                    }}
                    className="space-y-5"
                >
                    {({ errors, processing, recentlySuccessful }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="current_password">
                                    {t('settings.security.current')}
                                </Label>

                                <PasswordInput
                                    id="current_password"
                                    ref={currentPasswordInput}
                                    name="current_password"
                                    className="block w-full"
                                    autoComplete="current-password"
                                    placeholder={t('settings.security.current')}
                                />

                                <InputError message={errors.current_password} />
                            </div>

                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="grid content-start gap-2">
                                    <Label htmlFor="password">
                                        {t('settings.security.new')}
                                    </Label>

                                    <PasswordInput
                                        id="password"
                                        ref={passwordInput}
                                        name="password"
                                        className="block w-full"
                                        autoComplete="new-password"
                                        placeholder={t('settings.security.new')}
                                        passwordrules={props.passwordRules}
                                    />

                                    <InputError message={errors.password} />
                                </div>

                                <div className="grid content-start gap-2">
                                    <Label htmlFor="password_confirmation">
                                        {t('settings.security.confirm')}
                                    </Label>

                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        className="block w-full"
                                        autoComplete="new-password"
                                        placeholder={t(
                                            'settings.security.confirm',
                                        )}
                                        passwordrules={props.passwordRules}
                                    />

                                    <InputError
                                        message={errors.password_confirmation}
                                    />
                                </div>
                            </div>

                            <div className="flex flex-col-reverse items-stretch gap-3 border-t border-border pt-5 sm:flex-row sm:items-center">
                                <Button
                                    disabled={processing}
                                    data-test="update-password-button"
                                    className="w-full sm:w-auto"
                                >
                                    {processing
                                        ? t('settings.security.saving')
                                        : t('common.save')}
                                </Button>
                                {recentlySuccessful && (
                                    <p className="text-sm text-emerald-600 dark:text-emerald-400">
                                        {t('settings.security.saved')}
                                    </p>
                                )}
                            </div>
                        </>
                    )}
                </Form>
            </div>

            {props.canManageTwoFactor && (
                <section className="mt-5 max-w-2xl rounded-2xl border border-border bg-card p-5 shadow-xs sm:p-6">
                    <div className="flex items-start gap-3">
                        <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                            <ShieldCheck className="size-5" />
                        </span>
                        <div className="min-w-0 space-y-1">
                            <h2 className="text-base font-semibold">
                                {t('twoFactor.title')}{' '}
                                <Pill
                                    tone={
                                        props.twoFactorEnabled
                                            ? 'good'
                                            : 'quiet'
                                    }
                                >
                                    {t(
                                        props.twoFactorEnabled
                                            ? 'twoFactor.on'
                                            : 'twoFactor.off',
                                    )}
                                </Pill>
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {t('twoFactor.about')}
                            </p>
                        </div>
                    </div>
                    <Button
                        asChild
                        variant={props.twoFactorEnabled ? 'outline' : 'default'}
                        className="mt-4 w-full sm:w-auto"
                    >
                        <Link href={twoFactor()}>
                            {t(
                                props.twoFactorEnabled
                                    ? 'twoFactor.manage'
                                    : 'twoFactor.setUp',
                            )}
                        </Link>
                    </Button>
                </section>
            )}
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Security settings',
            href: edit(),
        },
    ],
};
