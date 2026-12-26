import { Link } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { show as twoFactor } from '@/routes/two-factor';

/** Asks the reader to switch on two-factor sign-in, with the way there. */
export function TwoFactorNotice({ text }: { text: string }) {
    const { t } = useI18n();

    return (
        <section className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-warning-border bg-warning-soft p-4 text-sm text-warning-ink">
            <p className="flex min-w-0 flex-1 basis-64 items-start gap-3">
                <ShieldAlert className="size-5 shrink-0" aria-hidden="true" />
                {text}
            </p>
            <Button asChild size="sm">
                <Link href={twoFactor()}>{t('twoFactor.setUp')}</Link>
            </Button>
        </section>
    );
}
