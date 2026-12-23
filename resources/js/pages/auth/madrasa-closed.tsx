import { Form, Head, Link } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { AuthButton } from '@/components/auth/auth-button';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { logout } from '@/routes';
import { switchMethod } from '@/routes/tenants';

type Props = {
    madrasa: string;
    reason: string | null;
    contact: { email: string | null; phone: string | null } | null;
    others: { id: number; name: string }[];
};

export default function MadrasaClosed({
    madrasa,
    reason,
    contact,
    others,
}: Props) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.closed.title')} />
            <div className="grid gap-5">
                <div className="flex items-start gap-3 rounded-2xl border border-border bg-muted p-4">
                    <Lock
                        className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <div className="min-w-0 space-y-2 text-sm">
                        <p className="font-semibold break-words">{madrasa}</p>
                        <p>{t('auth.closed.body')}</p>
                        {reason && (
                            <p className="break-words">
                                {t('auth.closed.reason', { reason })}
                            </p>
                        )}
                        {!contact && <p>{t('auth.closed.askOffice')}</p>}
                    </div>
                </div>

                {contact && (contact.email || contact.phone) && (
                    <div className="text-sm">
                        <p className="font-semibold">
                            {t('auth.closed.contact')}
                        </p>
                        {contact.email && (
                            <p>
                                <a
                                    className="text-brand-ink underline"
                                    href={`mailto:${contact.email}`}
                                >
                                    <bdi>{contact.email}</bdi>
                                </a>
                            </p>
                        )}
                        {contact.phone && (
                            <p>
                                <a
                                    className="text-brand-ink underline"
                                    href={`tel:${contact.phone}`}
                                >
                                    <bdi dir="ltr">{contact.phone}</bdi>
                                </a>
                            </p>
                        )}
                    </div>
                )}

                {others.map((other) => (
                    <Form key={other.id} {...switchMethod.form(other.id)}>
                        {({ processing }) => (
                            <AuthButton
                                processing={processing}
                                busyLabel={t('auth.closed.opening')}
                            >
                                {t('auth.closed.open', { name: other.name })}
                            </AuthButton>
                        )}
                    </Form>
                ))}

                <Button asChild variant="outline">
                    <Link href={logout()} as="button">
                        {t('auth.logout')}
                    </Link>
                </Button>
            </div>
        </>
    );
}

MadrasaClosed.layout = {
    title: 'auth.closed.title',
    description: 'auth.closed.description',
};
