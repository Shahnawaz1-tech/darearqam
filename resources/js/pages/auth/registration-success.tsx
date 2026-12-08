import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useI18n } from '@/lib/i18n';
import { login } from '@/routes';

export default function RegistrationSuccess() {
    const { flash } = usePage<{ flash: { registration_verified?: boolean } }>().props;
    const { t } = useI18n();
    const verified = Boolean(flash.registration_verified);

    return <>
        <Head title={t(verified ? 'auth.registrationSuccess.verifiedTitle' : 'auth.registrationSuccess.title')} />
        <div className="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-center dark:border-emerald-900 dark:bg-emerald-950/40 sm:p-9">
            <div className="mx-auto mb-4 grid size-14 place-items-center rounded-full bg-emerald-700 text-white shadow-md" aria-hidden="true"><CheckCircle2 className="size-8" /></div>
            <h1 className="text-xl font-bold text-emerald-950 dark:text-emerald-100">{t(verified ? 'auth.registrationSuccess.verifiedTitle' : 'auth.registrationSuccess.title')}</h1>
            <p className="mt-3 leading-relaxed text-emerald-900 dark:text-emerald-100">{t(verified ? 'auth.registrationSuccess.verifiedBody' : 'auth.registrationSuccess.body')}</p>
            <Link href={login()} className="mt-6 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-emerald-800 px-6 font-semibold text-white no-underline transition hover:bg-emerald-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 sm:w-auto">{t('auth.registrationSuccess.continue')}</Link>
        </div>
    </>;
}

RegistrationSuccess.layout = { title: 'auth.registrationSuccess.title', description: 'auth.register.description' };
