import { Link } from '@inertiajs/react';
import { Home, MoreHorizontal } from 'lucide-react';
import { useNavigation } from '@/hooks/use-navigation';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';

const TABS = 3;

/** Home, the three most used pages of this person, and the whole menu. */
export function MobileBottomNavigation({
    menuOpen,
    onMore,
}: {
    menuOpen: boolean;
    onMore: () => void;
}) {
    const { t } = useI18n();
    const { groups, active, home } = useNavigation();
    const pages = groups
        .flatMap((group) => group.items)
        .filter((item) => item.tab !== undefined && item.href !== home)
        .sort((a, b) => (a.tab ?? 0) - (b.tab ?? 0))
        .slice(0, TABS);
    const tabs = [
        {
            key: 'home',
            label: t('mobile.home'),
            href: home,
            icon: Home,
            isActive: active?.item.href === home,
        },
        ...pages.map((item) => ({
            key: item.key,
            label: t(item.tabLabel ?? item.label),
            href: item.href,
            icon: item.icon,
            isActive: active?.item.key === item.key,
        })),
    ];
    const isElsewhere = !tabs.some((tab) => tab.isActive);

    const itemClass = (isActive: boolean) =>
        cn(
            'flex min-h-16 w-full flex-col items-center justify-center gap-0.5 rounded-xl px-0.5 text-center text-[11px] leading-tight font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring',
            isActive ? 'text-brand-ink' : 'text-foreground-tertiary',
        );
    const iconClass = (isActive: boolean) =>
        cn(
            'flex h-7 w-12 shrink-0 items-center justify-center rounded-full',
            isActive && 'bg-(--brand-soft)',
        );

    return (
        <nav
            aria-label={t('mobile.primaryNavigation')}
            className="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-card px-1 pt-1 pb-[max(env(safe-area-inset-bottom),0.35rem)] shadow-[0_-8px_24px_rgba(57,33,57,0.08)] print:hidden"
        >
            <ul className="mx-auto flex max-w-xl items-stretch">
                {tabs.map((tab) => (
                    <li key={tab.key} className="min-w-0 flex-1">
                        <Link
                            href={tab.href}
                            aria-current={tab.isActive ? 'page' : undefined}
                            className={itemClass(tab.isActive)}
                        >
                            <span className={iconClass(tab.isActive)}>
                                <tab.icon className="size-5" aria-hidden />
                            </span>
                            <span className="line-clamp-2 max-w-full break-words">
                                {tab.label}
                            </span>
                        </Link>
                    </li>
                ))}
                <li className="min-w-0 flex-1">
                    <button
                        type="button"
                        onClick={onMore}
                        aria-haspopup="dialog"
                        aria-expanded={menuOpen}
                        className={itemClass(isElsewhere)}
                    >
                        <span className={iconClass(isElsewhere)}>
                            <MoreHorizontal className="size-5" aria-hidden />
                        </span>
                        <span className="line-clamp-2 max-w-full break-words">
                            {t('mobile.more')}
                        </span>
                    </button>
                </li>
            </ul>
        </nav>
    );
}
