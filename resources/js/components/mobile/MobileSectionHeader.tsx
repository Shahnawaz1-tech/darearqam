import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useI18n } from '@/lib/i18n';

export function MobileSectionHeader({
    title,
    href,
}: {
    title: string;
    href?: string;
}) {
    const { t } = useI18n();

    return (
        <div className="mt-5 mb-2 flex items-center justify-between">
            <h2 className="text-base font-bold text-foreground">{title}</h2>
            {href && (
                <Link
                    href={href}
                    className="flex items-center gap-1 text-xs font-semibold text-brand-ink"
                >
                    {t('mobile.viewAll')}
                    <ArrowRight className="size-3.5 rtl:rotate-180" aria-hidden />
                </Link>
            )}
        </div>
    );
}
