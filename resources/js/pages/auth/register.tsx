import { Form, Head, Link } from '@inertiajs/react';
import { ArrowRight, Check, LockKeyhole, ShieldCheck, UserRound } from 'lucide-react';
import { useMemo, useState } from 'react';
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
    accountTypes: ('student' | 'parent' | 'teacher' | 'staff')[];
};

const ACCOUNT_TYPE_LABELS = {
    student: 'auth.roleStudent',
    parent: 'auth.roleParent',
    teacher: 'auth.roleTeacher',
    staff: 'auth.roleStaff',
} as const;

export default function Register({ tenants, passwordRules, accountTypes }: Props) {
    const { t } = useI18n();
    const [password, setPassword] = useState('');
    const minimumPasswordLength = Number(passwordRules.match(/minlength:\s*(\d+)/i)?.[1] ?? 8);
    const requiredRules = [
        { pattern: /required:\s*lower/i, label: t('auth.requirement.lowercase') },
        { pattern: /required:\s*upper/i, label: t('auth.requirement.uppercase') },
        { pattern: /required:\s*digit/i, label: t('auth.requirement.number') },
        { pattern: /required:\s*special/i, label: t('auth.requirement.symbol') },
    ].filter((rule) => rule.pattern.test(passwordRules)).map((rule) => rule.label);
    const strength = useMemo(() => [
        password.length >= minimumPasswordLength,
        /[a-z]/.test(password) && /[A-Z]/.test(password),
        /\d/.test(password),
        /[^A-Za-z0-9]/.test(password),
    ].filter(Boolean).length, [minimumPasswordLength, password]);
    const strengthLabel = strength === 0 ? t('auth.strength.empty')
        : strength === 1 ? t('auth.strength.weak')
        : strength === 2 ? t('auth.strength.fair')
        : strength === 3 ? t('auth.strength.good') : t('auth.strength.strong');
    const strengthColor = strength <= 1 ? 'bg-rose-500' : strength === 2 ? 'bg-amber-500' : 'bg-emerald-600';

    return (
        <>
            <Head title={t('auth.register.title')} />

            <Form {...store.form()} resetOnSuccess={['password', 'password_confirmation']} className="grid gap-5">
                {({ errors, processing }) => (
                    <>
                        <section aria-labelledby="registration-account-title" className="space-y-3">
                            <div className="flex items-center gap-2 border-b border-border pb-2">
                                <span className="grid size-8 place-items-center rounded-lg bg-brand/10 text-brand-ink"><UserRound className="size-4" aria-hidden="true" /></span>
                                <h2 id="registration-account-title" className="text-sm font-semibold text-foreground">{t('auth.section.account')}</h2>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="account_type">{t('auth.accountType')}</Label>
                                    <select id="account_type" name="account_type" required defaultValue="" aria-invalid={!!errors.account_type} className={authInputClass}>
                                        <option value="" disabled>{t('auth.chooseAccountType')}</option>
                                        {accountTypes.map((type) => <option key={type} value={type}>{t(ACCOUNT_TYPE_LABELS[type])}</option>)}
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
                            </div>
                        </section>

                        <section aria-labelledby="registration-personal-title" className="space-y-3">
                            <div className="flex items-center gap-2 border-b border-border pb-2">
                                <span className="grid size-8 place-items-center rounded-lg bg-brand/10 text-brand-ink"><Check className="size-4" aria-hidden="true" /></span>
                                <h2 id="registration-personal-title" className="text-sm font-semibold text-foreground">{t('auth.section.personal')}</h2>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-1.5 sm:col-span-2">
                                    <Label htmlFor="name">{t('auth.name')}</Label>
                                    <Input id="name" name="name" autoComplete="name" autoFocus required maxLength={255} placeholder={t('auth.namePlaceholder')} aria-invalid={!!errors.name} className={authInputClass} />
                                    <InputError message={errors.name} />
                                </div>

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
                        </section>

                        <section aria-labelledby="registration-security-title" className="space-y-3">
                            <div className="flex items-center gap-2 border-b border-border pb-2">
                                <span className="grid size-8 place-items-center rounded-lg bg-brand/10 text-brand-ink"><LockKeyhole className="size-4" aria-hidden="true" /></span>
                                <h2 id="registration-security-title" className="text-sm font-semibold text-foreground">{t('auth.section.security')}</h2>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid content-start gap-1.5">
                                    <Label htmlFor="password">{t('auth.password')}</Label>
                                    <PasswordInput id="password" name="password" autoComplete="new-password" required placeholder={t('auth.createPlaceholder')} aria-invalid={!!errors.password} className={authInputClass} onChange={(event) => setPassword(event.target.value)} />
                                    <InputError message={errors.password} />
                                </div>
                                <div className="grid content-start gap-1.5">
                                    <Label htmlFor="password_confirmation">{t('auth.confirmPassword')}</Label>
                                    <PasswordInput id="password_confirmation" name="password_confirmation" autoComplete="new-password" required placeholder={t('auth.confirmPlaceholder')} aria-invalid={!!errors.password_confirmation} className={authInputClass} />
                                    <InputError message={errors.password_confirmation} />
                                </div>
                            </div>
                            <div aria-live="polite" className="space-y-1.5">
                                <div className="flex items-center justify-between text-xs">
                                    <span className="text-muted-foreground">{t('auth.passwordStrength')}</span>
                                    <span className="font-medium text-foreground">{strengthLabel}</span>
                                </div>
                                <div className="grid grid-cols-4 gap-1" aria-hidden="true">
                                    {[0, 1, 2, 3].map((index) => <span key={index} className={`h-1.5 rounded-full ${index < strength ? strengthColor : 'bg-border'}`} />)}
                                </div>
                                <p className="text-xs text-muted-foreground">{t('auth.passwordRequirements')}:</p>
                                <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                    <li>{t('auth.requirement.minimum', { count: minimumPasswordLength })}</li>
                                    {requiredRules.map((rule) => <li key={rule}>{rule}</li>)}
                                </ul>
                            </div>
                        </section>

                        <Button
                            type="submit"
                            disabled={processing || tenants.length === 0}
                            aria-busy={processing}
                            data-test="register-user-button"
                            className="h-11 w-full rounded-xl bg-brand font-semibold text-brand-foreground shadow-md hover:bg-brand-hover"
                        >
                            {processing && <Spinner />}
                            {processing ? t('auth.creating') : <>{t('auth.signUp')} <ArrowRight className="ms-2 size-4" aria-hidden="true" /></>}
                        </Button>

                        <p className="flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-xs leading-relaxed text-emerald-950 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100">
                            <ShieldCheck className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                            <span>{t('auth.registerNote')}</span>
                        </p>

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
