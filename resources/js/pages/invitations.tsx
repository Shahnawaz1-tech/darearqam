import { Form, Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useAppLocale } from '@/hooks/use-app-locale';

type Invitation = {
    id: number;
    madrasa: string;
    role: string;
    expires_at: string;
};

export default function InvitationsPage({
    invitations,
}: {
    invitations: Invitation[];
}) {
    const { t } = useTranslation();
    const { locale } = useAppLocale();

    return (
        <>
            <Head title={t('invitations.title')} />
            <main
                dir={locale === 'en' ? 'ltr' : 'rtl'}
                lang={locale}
                className="min-h-svh bg-page px-4 py-10 text-foreground"
            >
                <div className="mx-auto max-w-xl space-y-4">
                    <h1 className="text-2xl font-semibold">
                        {t('invitations.title')}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {t('invitations.intro')}
                    </p>

                    {invitations.length === 0 && (
                        <p className="rounded-2xl border border-border bg-card p-5 text-sm">
                            {t('invitations.empty')}
                        </p>
                    )}

                    {invitations.map((invitation) => (
                        <section
                            key={invitation.id}
                            className="space-y-3 rounded-2xl border border-border bg-card p-5"
                        >
                            <h2 className="font-semibold">
                                {invitation.madrasa}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {t('invitations.role')}:{' '}
                                {t(`invitations.roles.${invitation.role}`)}
                                {' · '}
                                {t('invitations.expires')}:{' '}
                                <bdi>{invitation.expires_at}</bdi>
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <Form
                                    action={`/invitations/${invitation.id}/accept`}
                                    method="post"
                                >
                                    {({ processing }) => (
                                        <button
                                            disabled={processing}
                                            className="h-11 rounded-xl bg-brand px-5 text-sm font-semibold text-white hover:bg-brand-hover disabled:opacity-60"
                                        >
                                            {t('invitations.accept')}
                                        </button>
                                    )}
                                </Form>
                                <Form
                                    action={`/invitations/${invitation.id}/decline`}
                                    method="post"
                                >
                                    {({ processing }) => (
                                        <button
                                            disabled={processing}
                                            className="h-11 rounded-xl border border-border px-5 text-sm font-semibold hover:bg-muted disabled:opacity-60"
                                        >
                                            {t('invitations.decline')}
                                        </button>
                                    )}
                                </Form>
                            </div>
                        </section>
                    ))}

                    <Link
                        href="/dashboard"
                        className="inline-block text-sm font-semibold underline"
                    >
                        {t('invitations.back')}
                    </Link>
                </div>
            </main>
        </>
    );
}
