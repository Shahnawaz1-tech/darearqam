import { Head } from '@inertiajs/react';
import { Palette } from 'lucide-react';
import AppearanceTabs from '@/components/appearance-tabs';
import { useI18n } from '@/lib/i18n';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('settings.appearance.pageTitle')} />

            <h1 className="sr-only">{t('settings.appearance.pageTitle')}</h1>

            <div className="max-w-2xl rounded-2xl border border-border bg-card p-5 shadow-xs sm:p-6">
                <div className="mb-6 flex items-start gap-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Palette className="size-5" />
                    </span>
                    <div className="space-y-0.5">
                        <h2 className="text-base font-semibold">
                            {t('settings.appearance.pageTitle')}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {t('settings.appearance.description')}
                        </p>
                    </div>
                </div>
                <AppearanceTabs className="w-full sm:w-auto" />
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Appearance settings',
            href: editAppearance(),
        },
    ],
};
