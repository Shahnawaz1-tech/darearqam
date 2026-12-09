import { useMemo, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { MoreHorizontal } from 'lucide-react';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useAppLocale } from '@/hooks/use-app-locale';
import { buildNavigation, homeHref, isNavItemActive } from '@/lib/navigation';
import { useI18n } from '@/lib/i18n';
import type { NavLink } from '@/lib/navigation';
import type { Permission } from '@/types';

const primaryByRole: Record<string, string[]> = {
    owner: ['admin-attendance', 'students', 'classes', 'fees'],
    admin: ['admin-attendance', 'students', 'classes', 'fees'],
    branch_admin: ['admin-attendance', 'students', 'classes', 'fees'],
    accountant: ['fees', 'students'],
    staff: [
        'teacher-attendance',
        'teacher-classes',
        'teacher-homework',
        'teacher-messages',
    ],
    member: [
        'teacher-attendance',
        'teacher-classes',
        'teacher-homework',
        'teacher-messages',
    ],
    student: [
        'student-attendance',
        'student-courses',
        'student-homework',
        'student-fees',
    ],
    parent: ['parent-dashboard'],
};

export function MobileBottomNavigation() {
    const page = usePage();
    const { t } = useI18n();
    const { direction } = useAppLocale();
    const [moreOpen, setMoreOpen] = useState(false);
    const can = page.props.auth.can as Partial<Record<Permission, boolean>>;
    const role = page.props.tenancy.current?.role ?? '';
    const groups = useMemo(() => buildNavigation(can), [can]);
    const allItems = groups.flatMap((group) => group.items);
    const home = allItems.find((item) => item.key.endsWith('-dashboard'));
    const dashboardHref = homeHref(can);
    const homeItem: NavLink = home ?? {
        key: 'mobile-home',
        label: 'nav.dashboard',
        href: dashboardHref,
        icon: groups[0]?.icon ?? MoreHorizontal,
        requires: [],
    };
    const selected = (primaryByRole[role] ?? [])
        .map((key) => allItems.find((item) => item.key === key))
        .filter((item): item is NavLink => Boolean(item));
    const preferred = [homeItem, ...selected];
    const tabs = [...preferred, ...allItems].reduce<NavLink[]>(
        (items, candidate) => {
            if (
                items.length < 4 &&
                !items.some((existing) => existing.href === candidate.href)
            )
                items.push(candidate);
            return items;
        },
        [],
    );
    const rtl = direction === 'rtl';

    return (
        <>
            <nav
                aria-label={t('mobile.primaryNavigation')}
                className="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-card/95 px-1 pt-1 pb-[max(env(safe-area-inset-bottom),0.35rem)] shadow-[0_-8px_24px_rgba(24,26,72,0.08)] backdrop-blur-xl md:hidden"
            >
                <ul className="mx-auto grid max-w-xl grid-cols-5 gap-1">
                    {tabs.map((item) => {
                        const active = isNavItemActive(item, page.url);
                        const Icon = item.icon;
                        return (
                            <li key={item.key} className="min-w-0">
                                <Link
                                    href={item.href}
                                    aria-current={active ? 'page' : undefined}
                                    className={`flex min-h-12 flex-col items-center justify-center gap-0.5 rounded-xl px-1 text-[10px] leading-tight font-semibold ${active ? 'bg-[#f3e8f5] text-[#6b1f7c]' : 'text-foreground-tertiary hover:bg-subtle'}`}
                                >
                                    <Icon
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                    <span className="max-w-full truncate">
                                        {t(item.label)}
                                    </span>
                                </Link>
                            </li>
                        );
                    })}
                    <li className="min-w-0">
                        <Sheet open={moreOpen} onOpenChange={setMoreOpen}>
                            <SheetTrigger asChild>
                                <button
                                    type="button"
                                    aria-expanded={moreOpen}
                                    className={`flex min-h-12 w-full flex-col items-center justify-center gap-0.5 rounded-xl px-1 text-[10px] leading-tight font-semibold ${moreOpen ? 'bg-spring-green-50 text-spring-green-600' : 'text-foreground-tertiary hover:bg-subtle'}`}
                                >
                                    <MoreHorizontal
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                    <span>{t('mobile.more')}</span>
                                </button>
                            </SheetTrigger>
                            <SheetContent
                                side={rtl ? 'right' : 'left'}
                                className="w-[min(88vw,420px)] overflow-y-auto border-border bg-page p-0 pb-[env(safe-area-inset-bottom)]"
                            >
                                <SheetHeader className="sticky top-0 z-10 border-b border-border bg-card px-5 py-4 text-start">
                                    <SheetTitle>
                                        {t('mobile.allModules')}
                                    </SheetTitle>
                                </SheetHeader>
                                <div className="grid gap-3 p-4 sm:p-5">
                                    {groups.map((group) => (
                                        <section
                                            key={group.key}
                                            className="rounded-2xl border border-border bg-card p-3 shadow-sm"
                                        >
                                            <h2 className="flex items-center gap-2 px-1 pb-2 text-sm font-semibold text-foreground">
                                                <group.icon className="size-4 text-brand" />
                                                {t(group.label)}
                                            </h2>
                                            <ul className="grid grid-cols-3 gap-2">
                                                {group.items.map((item) => {
                                                    const Icon = item.icon;
                                                    const active =
                                                        isNavItemActive(
                                                            item,
                                                            page.url,
                                                        );
                                                    return (
                                                        <li
                                                            key={item.key}
                                                            className="min-w-0"
                                                        >
                                                            <Link
                                                                href={item.href}
                                                                onClick={() =>
                                                                    setMoreOpen(
                                                                        false,
                                                                    )
                                                                }
                                                                aria-current={
                                                                    active
                                                                        ? 'page'
                                                                        : undefined
                                                                }
                                                                className={`flex min-h-[76px] flex-col items-center justify-center gap-2 rounded-xl border border-border-subtle px-2 py-2 text-center text-xs font-medium transition-colors ${active ? 'border-spring-green-300 bg-spring-green-50 text-spring-green-600' : 'bg-background hover:border-brand/30 hover:bg-subtle'}`}
                                                            >
                                                                <Icon
                                                                    className="size-5 text-brand"
                                                                    aria-hidden="true"
                                                                />
                                                                <span className="line-clamp-2">
                                                                    {t(
                                                                        item.label,
                                                                    )}
                                                                </span>
                                                            </Link>
                                                        </li>
                                                    );
                                                })}
                                            </ul>
                                        </section>
                                    ))}
                                </div>
                            </SheetContent>
                        </Sheet>
                    </li>
                </ul>
            </nav>
        </>
    );
}
