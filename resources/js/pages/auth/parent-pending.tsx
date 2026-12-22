import { Head, Link } from '@inertiajs/react';
import { Clock3 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { logout } from '@/routes';

export default function ParentPending() {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('auth.pending.title')} />

            <section className="space-y-5 text-center">
                <div className="mx-auto flex size-14 items-center justify-center rounded-2xl bg-warning-soft text-warning-ink">
                    <Clock3 className="size-7" aria-hidden="true" />
                </div>
                <div className="space-y-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        {t('auth.pending.heading')}
                    </h2>
                    <p className="text-sm leading-relaxed text-muted-foreground">
                        {t('auth.pending.body')}
                    </p>
                </div>
                <Button asChild variant="outline" className="h-10 rounded-xl">
                    <Link href={logout()} method="post" as="button">
                        {t('auth.logout')}
                    </Link>
                </Button>
            </section>
        </>
    );
}

ParentPending.layout = {
    title: 'auth.pending.title',
    description: 'auth.pending.description',
};
