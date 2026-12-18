import { Link, router, usePage } from '@inertiajs/react';
import { Globe, LogOut, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { buildNavigation, isNavItemActive } from '@/lib/navigation';
import type { NavLink } from '@/lib/navigation';
import { LOCALES, useI18n } from '@/lib/i18n';
import { logout } from '@/routes';
import { cn } from '@/lib/utils';
import type { Permission } from '@/types';

/** Keys shown first, in the order of the design reference. */
const PRIMARY_ORDER = [
    'admin-dashboard',
    'staff-dashboard',
    'student-dashboard',
    'parent-dashboard',
    'admission',
    'students',
    'staff',
    'admin-attendance',
    'teacher-attendance',
    'student-attendance',
    'admin-reports',
    'fees',
    'student-fees',
    'branding',
];

export function MobileNavigationDrawer({
    open,
    onClose,
}: {
    open: boolean;
    onClose: () => void;
}) {
    const page = usePage();
    const { t, locale, setLocale } = useI18n();
    const [languageOpen, setLanguageOpen] = useState(false);
    const can = page.props.auth.can as Partial<Record<Permission, boolean>>;
    const tenant = page.props.tenancy.current;
    const role = (tenant?.role ?? '').replace(/_/g, ' ');

    const { primary, secondary } = useMemo(() => {
        const all = buildNavigation(can).flatMap((group) => group.items);
        const first = PRIMARY_ORDER.map((key) =>
            all.find((item) => item.key === key),
        ).filter((item): item is NavLink => Boolean(item));
        return {
            primary: first,
            secondary: all.filter((item) => !first.includes(item)),
        };
    }, [can]);

    // Close on route change and on Escape; lock body scroll while open.
    useEffect(() => {
        onClose();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [page.url]);

    useEffect(() => {
        if (!open) return;
        const onKey = (event: KeyboardEvent) =>
            event.key === 'Escape' && onClose();
        document.addEventListener('keydown', onKey);
        const previous = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = previous;
        };
    }, [open, onClose]);

    const renderItem = (item: NavLink) => {
        const Icon = item.icon;
        const active = isNavItemActive(item, page.url);

        return (
            <li key={item.key}>
                <Link
                    href={item.href}
                    aria-current={active ? 'page' : undefined}
                    className={cn(
                        'mx-2 flex items-center gap-4 rounded-xl px-4 py-3 text-[15px]',
                        active
                            ? 'bg-success-soft font-semibold text-success-ink'
                            : 'text-foreground-secondary hover:bg-subtle',
                    )}
                >
                    <Icon className="size-5 shrink-0" aria-hidden />
                    {t(item.label)}
                </Link>
            </li>
        );
    };

    return (
        <div
            className={cn('fixed inset-0 z-50', !open && 'pointer-events-none')}
            aria-hidden={!open}
        >
            <div
                onClick={onClose}
                className={cn(
                    'absolute inset-0 bg-black/45 transition-opacity duration-200',
                    open ? 'opacity-100' : 'opacity-0',
                )}
            />
            <aside
                role="dialog"
                aria-modal="true"
                aria-label={t('mobile.navigation')}
                className={cn(
                    'absolute inset-y-0 start-0 flex w-[82%] max-w-[340px] flex-col bg-card text-foreground shadow-2xl transition-transform duration-250 ease-out',
                    open
                        ? 'translate-x-0'
                        : 'ltr:-translate-x-full rtl:translate-x-full',
                )}
            >
                <div className="flex items-center gap-3 bg-sidebar px-4 pt-[calc(1.25rem+env(safe-area-inset-top))] pb-5 text-sidebar-foreground">
                    <span className="flex size-14 shrink-0 items-center justify-center overflow-hidden rounded-full bg-card p-1 ring-2 ring-sidebar-ring">
                        {tenant?.logo_url ? (
                            <img
                                src={tenant.logo_url}
                                alt=""
                                className="size-full object-contain"
                            />
                        ) : (
                            <AppLogoIcon className="size-full object-contain" />
                        )}
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="line-clamp-2 text-base leading-tight font-bold">
                            {tenant?.name ?? t('brand.name')}
                        </p>
                        <p className="mt-1 flex items-center gap-1.5 text-xs text-sidebar-foreground/80 capitalize">
                            <span className="size-1.5 rounded-full bg-spring-green-400" />
                            {role}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label={t('mobile.close')}
                        className="flex size-9 items-center justify-center self-start rounded-full hover:bg-white/10"
                    >
                        <X className="size-5" aria-hidden />
                    </button>
                </div>

                <nav className="flex-1 overflow-y-auto bg-card py-2">
                    <ul className="space-y-0.5">{primary.map(renderItem)}</ul>
                    {secondary.length > 0 && (
                        <>
                            <p className="px-6 pt-4 pb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                {t('mobile.moreModules')}
                            </p>
                            <ul className="space-y-0.5">
                                {secondary.map(renderItem)}
                            </ul>
                        </>
                    )}
                </nav>

                <div className="border-t border-border bg-card py-2 pb-[calc(0.5rem+env(safe-area-inset-bottom))]">
                    <button
                        type="button"
                        onClick={() => setLanguageOpen((value) => !value)}
                        aria-expanded={languageOpen}
                        className="mx-2 flex w-[calc(100%-1rem)] items-center gap-4 rounded-xl px-4 py-3 text-[15px] text-foreground-secondary hover:bg-subtle"
                    >
                        <Globe className="size-5" aria-hidden />
                        {t('mobile.changeLanguage')}
                    </button>
                    {languageOpen && (
                        <div className="mx-4 mb-2 flex gap-2">
                            {LOCALES.map((item) => (
                                <button
                                    key={item.value}
                                    type="button"
                                    onClick={() => setLocale(item.value)}
                                    className={cn(
                                        'flex-1 rounded-lg border px-2 py-2 text-sm font-semibold',
                                        locale === item.value
                                            ? 'border-emerald-700 bg-emerald-700 text-white'
                                            : 'border-border bg-card',
                                    )}
                                >
                                    {item.native}
                                </button>
                            ))}
                        </div>
                    )}
                    <Link
                        href={logout()}
                        as="button"
                        onClick={() => router.flushAll()}
                        className="mx-2 flex w-[calc(100%-1rem)] items-center gap-4 rounded-xl px-4 py-3 text-[15px] text-danger-ink hover:bg-danger-soft"
                    >
                        <LogOut className="size-5 rtl:rotate-180" aria-hidden />
                        {t('mobile.logout')}
                    </Link>
                </div>
            </aside>
        </div>
    );
}
