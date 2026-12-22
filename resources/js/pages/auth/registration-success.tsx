import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useI18n } from '@/lib/i18n';
import { login } from '@/routes';

export default function RegistrationSuccess() {
    const { flash } = usePage<{ flash: { registration_verified?: boolean } }>()
        .props;
    const { t } = useI18n();
    const verified = Boolean(flash.registration_verified);

    return (
        <>
            <Head
                title={t(
                    verified
                        ? 'auth.registrationSuccess.verifiedTitle'
                        : 'auth.registrationSuccess.title',
                )}
            />
            <div className="text-center">
                <div
                    className="mx-auto mb-4 grid size-14 place-items-center rounded-full bg-success-soft text-success-ink"
                    aria-hidden="true"
                >
                    <CheckCircle2 className="size-8" />
                </div>
                {verified && (
                    <h2 className="mb-2 text-lg font-semibold text-foreground">
                        {t('auth.registrationSuccess.verifiedTitle')}
                    </h2>
                )}
                <p
                    role="status"
                    className="leading-relaxed text-muted-foreground"
                >
                    {t(
                        verified
                            ? 'auth.registrationSuccess.verifiedBody'
                            : 'auth.registrationSuccess.body',
                    )}
                </p>
                <Link
                    href={login()}
                    className="mt-6 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand px-6 font-semibold text-brand-foreground hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    {t('auth.registrationSuccess.continue')}
                </Link>
            </div>
        </>
    );
}

RegistrationSuccess.layout = {
    title: 'auth.registrationSuccess.title',
    description: '',
};
