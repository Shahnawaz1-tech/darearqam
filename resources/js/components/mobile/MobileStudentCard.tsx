import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { MobileAvatar } from '@/components/mobile/MobileAvatar';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Props = {
    href: string;
    name: string;
    className?: string | null;
    roll?: string | null;
    photo?: string | null;
    status: string;
};

export function MobileStudentCard({ href, name, className, roll, photo, status }: Props) {
    const { t } = useI18n();
    const active = status.toLowerCase() === 'active';

    return (
        <Link
            href={href}
            className="flex items-center gap-3 rounded-2xl bg-card p-3 shadow-sm active:bg-subtle"
        >
            <MobileAvatar name={name} src={photo} className="size-12" />
            <div className="min-w-0 flex-1 text-sm">
                <p className="truncate font-bold">{name}</p>
                {className && (
                    <p className="truncate text-xs text-foreground-tertiary">
                        {t('mobile.class')}: {className}
                    </p>
                )}
                {roll && (
                    <p className="truncate text-xs text-foreground-tertiary">
                        {t('mobile.rollNo')}: {roll}
                    </p>
                )}
            </div>
            <span
                className={cn(
                    'rounded-lg px-2.5 py-1 text-[11px] font-semibold',
                    active
                        ? 'bg-spring-green-100 text-spring-green-600'
                        : 'bg-danger-soft text-danger-ink',
                )}
            >
                {active ? t('mobile.active') : t('mobile.inactive')}
            </span>
            <ChevronRight className="size-4 text-foreground-faint rtl:rotate-180" aria-hidden />
        </Link>
    );
}
