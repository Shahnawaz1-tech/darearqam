import { Form, Head, router } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Field } from '@/components/classwork/shared';
import { KeepFresh } from '@/components/keep-fresh';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { store } from '@/routes/tenants';

type Props = {
    /** Madrasas of this person that the platform has removed. */
    removed: string[];
    /** Madrasas that open as soon as their database is ready. */
    preparing: string[];
    applications: {
        id: number;
        name: string;
        status: 'pending' | 'rejected';
        reason: string | null;
    }[];
};

/** Start page of a person who does not belong to any open madrasa yet. */
export default function Dashboard({ removed, preparing, applications }: Props) {
    const { t } = useI18n();
    const waiting = applications.some((item) => item.status === 'pending');

    return (
        <>
            <Head title={t('start.title')} />
            {(preparing.length > 0 || waiting) && (
                <KeepFresh
                    seconds={preparing.length > 0 ? 10 : 60}
                    only={['preparing', 'applications', 'removed']}
                />
            )}
            <main className="mx-auto grid w-full max-w-2xl gap-4 p-3 sm:p-5 lg:p-7">
                <header>
                    <h1 className="text-2xl font-bold text-brand-ink">
                        {t('start.title')}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('start.body')}
                    </p>
                </header>

                {removed.map((name) => (
                    <section key={name} className={cardClass}>
                        <h2 className="flex items-center gap-2 font-semibold break-words">
                            <Building2
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <bdi>{name}</bdi>
                        </h2>
                        <p className="mt-2 text-sm">{t('start.removed')}</p>
                    </section>
                ))}

                {preparing.map((name) => (
                    <section key={name} className={cardClass}>
                        <h2 className="flex items-center gap-2 font-semibold break-words">
                            <Building2
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <bdi>{name}</bdi>
                        </h2>
                        <p className="mt-2 text-sm">{t('start.preparing')}</p>
                        <Button
                            variant="outline"
                            className="mt-3"
                            onClick={() => router.reload()}
                        >
                            {t('start.lookAgain')}
                        </Button>
                    </section>
                ))}

                {applications.map((item) => (
                    <section key={item.id} className={cardClass}>
                        <h2 className="flex items-center gap-2 font-semibold break-words">
                            <Building2
                                className="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {item.name}
                        </h2>
                        <p className="mt-2 text-sm">
                            {t(
                                item.status === 'pending'
                                    ? 'start.waiting'
                                    : 'start.rejected',
                            )}
                        </p>
                        {item.reason && (
                            <p className="mt-1 text-sm break-words text-muted-foreground">
                                {t('auth.closed.reason', {
                                    reason: item.reason,
                                })}
                            </p>
                        )}
                    </section>
                ))}

                {!waiting && removed.length === 0 && preparing.length === 0 && (
                    <section className={cardClass}>
                        <h2 className="font-semibold">{t('start.apply')}</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('start.applyBody')}
                        </p>
                        <Form
                            {...store.form()}
                            className="mt-4 grid gap-3 sm:grid-cols-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <Field
                                        label={t('auth.madrasa.name')}
                                        error={errors.name}
                                    >
                                        <input
                                            name="name"
                                            required
                                            maxLength={120}
                                            className={inputClass}
                                        />
                                    </Field>
                                    <Field
                                        label={t('auth.madrasa.city')}
                                        error={errors.city}
                                    >
                                        <input
                                            name="city"
                                            maxLength={100}
                                            className={inputClass}
                                        />
                                    </Field>
                                    <div className="sm:col-span-2">
                                        <Button disabled={processing}>
                                            {t('auth.madrasa.send')}
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </section>
                )}
            </main>
        </>
    );
}
