import { Link, usePage } from '@inertiajs/react';
import { Home, MoreHorizontal } from 'lucide-react';
import { useMemo } from 'react';
import { buildNavigation, homeHref, isNavItemActive } from '@/lib/navigation';
import type { NavLink } from '@/lib/navigation';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { Permission } from '@/types';

/** Candidate keys per slot; the first one the user may open wins. */
const SLOTS: string[][] = [
    ['students'],
    ['admin-attendance', 'teacher-attendance', 'student-attendance'],
    [
        'admin-reports',
        'fees',
        'student-fees',
        'teacher-classes',
        'student-courses',
    ],
];
const FALLBACK = [
    'teacher-homework',
    'student-homework',
    'teacher-messages',
    'fees',
    'classes',
];

export function MobileBottomNavigation({ onMore }: { onMore: () => void }) {
    const page = usePage();
    const { t } = useI18n();
    const can = page.props.auth.can as Partial<Record<Permission, boolean>>;
    const onPlatform = page.url.startsWith('/platform');

    const tabs = useMemo(() => {
        const all = buildNavigation(can, onPlatform ? '/platform' : '').flatMap(
            (group) => group.items,
        );
        const find = (keys: string[]) =>
            keys
                .map((key) => all.find((item) => item.key === key))
                .find(Boolean);
        const home: NavLink = {
            key: 'mobile-home',
            label: 'nav.dashboard',
            href: homeHref(can),
            icon: Home,
            requires: [],
        };
        const picked = SLOTS.map(find).filter((item): item is NavLink =>
            Boolean(item),
        );
        FALLBACK.forEach((key) => {
            const item = all.find((candidate) => candidate.key === key);
            if (item && picked.length < 3 && !picked.includes(item))
                picked.push(item);
        });

        return [home, ...picked];
    }, [can, onPlatform]);

    const itemClass = (active: boolean) =>
        cn(
            'flex min-h-14 w-full flex-col items-center justify-center gap-0.5 rounded-xl px-1 text-[10px] leading-tight font-semibold',
            active ? 'text-brand-ink' : 'text-foreground-tertiary',
        );

    return (
        <nav
            aria-label={t('mobile.primaryNavigation')}
            className="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-card px-1 pt-1 pb-[max(env(safe-area-inset-bottom),0.35rem)] shadow-[0_-8px_24px_rgba(57,33,57,0.08)]"
        >
            <ul className="mx-auto flex max-w-xl items-stretch">
                {tabs.map((item) => {
                    const active = isNavItemActive(item, page.url);
                    const Icon = item.icon;

                    return (
                        <li key={item.key} className="min-w-0 flex-1">
                            <Link
                                href={item.href}
                                aria-current={active ? 'page' : undefined}
                                className={itemClass(active)}
                            >
                                <Icon className="size-5" aria-hidden />
                                <span className="max-w-full truncate">
                                    {item.key === 'mobile-home'
                                        ? t('mobile.home')
                                        : t(item.label)}
                                </span>
                            </Link>
                        </li>
                    );
                })}
                <li className="min-w-0 flex-1">
                    <button
                        type="button"
                        onClick={onMore}
                        className={itemClass(false)}
                    >
                        <MoreHorizontal className="size-5" aria-hidden />
                        <span>{t('mobile.more')}</span>
                    </button>
                </li>
            </ul>
        </nav>
    );
}
