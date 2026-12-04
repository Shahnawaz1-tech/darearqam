import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { authInputClass } from '@/layouts/auth/auth-simple-layout';
import { useI18n } from '@/lib/i18n';
import { login } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    tenants: { id: number; name: string }[];
    passwordRules: string;
};

export default function Register({ tenants, passwordRules }: Props) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.register.title')} />

            <Form {...store.form()} resetOnSuccess={['password', 'password_confirmation']} className="grid gap-4">
                {({ errors, processing }) => (
                    <>
                        <div className="grid gap-1.5">
                            <Label htmlFor="account_type">{t('auth.accountType')}</Label>
                            <select id="account_type" name="account_type" required defaultValue="" aria-invalid={!!errors.account_type} className={authInputClass}>
                                <option value="" disabled>{t('auth.chooseAccountType')}</option>
                                <option value="student">{t('auth.roleStudent')}</option>
                                <option value="parent">{t('auth.roleParent')}</option>
                                <option value="teacher">{t('auth.roleTeacher')}</option>
                                <option value="staff">{t('auth.roleStaff')}</option>
                            </select>
                            <InputError message={errors.account_type} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="tenant_id">{t('auth.school')}</Label>
                            <select id="tenant_id" name="tenant_id" required defaultValue="" disabled={tenants.length === 0} aria-invalid={!!errors.tenant_id} className={authInputClass}>
                                <option value="" disabled>{tenants.length ? t('auth.chooseSchool') : t('auth.noSchools')}</option>
                                {tenants.map((tenant) => <option key={tenant.id} value={tenant.id}>{tenant.name}</option>)}
                            </select>
                            <InputError message={errors.tenant_id} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="name">{t('auth.name')}</Label>
                            <Input id="name" name="name" autoComplete="name" autoFocus required maxLength={255} placeholder={t('auth.namePlaceholder')} aria-invalid={!!errors.name} className={authInputClass} />
                            <InputError message={errors.name} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="email">{t('auth.email')}</Label>
                                <Input id="email" type="email" name="email" autoComplete="email" required maxLength={255} dir="ltr" placeholder={t('auth.emailPlaceholder')} aria-invalid={!!errors.email} className={authInputClass} />
                                <InputError message={errors.email} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="phone">{t('auth.phoneOptional')}</Label>
                                <Input id="phone" type="tel" name="phone" autoComplete="tel" maxLength={32} dir="ltr" placeholder="03XX XXXXXXX" aria-invalid={!!errors.phone} className={authInputClass} />
                                <InputError message={errors.phone} />
                            </div>
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="password">{t('auth.password')}</Label>
                            <PasswordInput id="password" name="password" autoComplete="new-password" required placeholder={t('auth.createPlaceholder')} aria-invalid={!!errors.password} className={authInputClass} />
                            <InputError message={errors.password} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="password_confirmation">{t('auth.confirmPassword')}</Label>
                            <PasswordInput id="password_confirmation" name="password_confirmation" autoComplete="new-password" required placeholder={t('auth.confirmPlaceholder')} aria-invalid={!!errors.password_confirmation} className={authInputClass} />
                            <InputError message={errors.password_confirmation} />
                        </div>

                        <p className="text-xs text-muted-foreground">{passwordRules}</p>

                        <Button
                            type="submit"
                            disabled={processing || tenants.length === 0}
                            aria-busy={processing}
                            data-test="register-user-button"
                            className="mt-1 h-11 w-full rounded-xl bg-brand font-semibold text-brand-foreground shadow-md hover:bg-brand-hover"
                        >
                            {processing && <Spinner />}
                            {processing ? t('auth.creating') : t('auth.signUp')}
                        </Button>

                        <p className="rounded-xl bg-muted px-3 py-2.5 text-center text-xs leading-relaxed text-muted-foreground">{t('auth.registerNote')}</p>

                        <p className="text-center text-sm text-muted-foreground">
                            {t('auth.haveAccount')}{' '}
                            <Link href={login()} className="font-semibold text-brand-ink hover:underline dark:text-emerald-300">
                                {t('auth.signIn')}
                            </Link>
                        </p>
                    </>
                )}
            </Form>
        </>
    );
}

Register.layout = {
    title: 'auth.register.title',
    description: 'auth.register.description',
    wide: true,
};
