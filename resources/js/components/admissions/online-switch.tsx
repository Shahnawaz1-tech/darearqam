import { Link, router } from '@inertiajs/react';
import { useSave } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { online as saveOnline } from '@/routes/admin/admission-applications';
import { index as websiteSettings } from '@/routes/admin/homepage';

export type Online = {
    open: boolean;
    website_open: boolean;
    url: string | null;
};

/** The owner opens or closes the form families fill in on the website. */
export function OnlineSwitch({ online }: { online: Online }) {
    const { t } = useI18n();
    const { processing, options } = useSave();
    const reachable = online.open && online.website_open;

    return (
        <section
            className={`${cardClass} flex flex-wrap items-center justify-between gap-3`}
        >
            <div className="min-w-0 flex-1 basis-64">
                <h2 className="font-semibold">
                    {t(
                        online.open
                            ? 'applications.onlineOpen'
                            : 'applications.onlineClosed',
                    )}
                </h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    {t(
                        !online.open
                            ? 'applications.onlineClosedHint'
                            : reachable
                              ? 'applications.onlineShare'
                              : 'applications.websiteClosed',
                    )}{' '}
                    {reachable && online.url && (
                        <a
                            href={online.url}
                            target="_blank"
                            rel="noopener"
                            className="break-all text-brand-ink underline"
                        >
                            <bdi dir="ltr">{online.url}</bdi>
                        </a>
                    )}
                    {online.open && !online.website_open && (
                        <Link
                            href={websiteSettings.url()}
                            className="text-brand-ink underline"
                        >
                            {t('applications.openWebsite')}
                        </Link>
                    )}
                </p>
            </div>
            <Button
                variant={online.open ? 'outline' : 'default'}
                disabled={processing}
                onClick={() =>
                    router.put(
                        saveOnline.url(),
                        { open: !online.open },
                        options(),
                    )
                }
            >
                {t(
                    online.open
                        ? 'applications.closeOnline'
                        : 'applications.openOnline',
                )}
            </Button>
        </section>
    );
}
