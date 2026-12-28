import { useEffect, useState } from 'react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { SidebarTrigger, useSidebar } from '@/components/ui/sidebar';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { AdminHeaderNotifications } from '@/components/admin/admin-header-notifications';
import { AdminHeaderSearch } from '@/components/admin/admin-header-search';
import { AdminBreadcrumb } from '@/components/admin/admin-breadcrumb';
import { usePage } from '@inertiajs/react';
import { useIsMobile } from '@/hooks/use-mobile';
import { useBrand } from '@/hooks/use-brand';
import { useInitials } from '@/hooks/use-initials';
import { useAppearance } from '@/hooks/use-appearance';
import { Moon, Sun } from 'lucide-react';
import LanguageSwitcher from '@/components/language-switcher';
import { useI18n } from '@/lib/i18n';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import MobileAppLayout from '@/layouts/mobile/MobileAppLayout';
import type { AppLayoutProps } from '@/types';

function formatHeaderDateTime(date: Date, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'en' ? 'en-PK' : `${locale}-PK`, {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        numberingSystem: 'latn',
    }).format(date);
}

export default function AppSidebarLayout({ children }: AppLayoutProps) {
    const isMobile = useIsMobile();

    if (isMobile) {
        return <MobileAppLayout>{children}</MobileAppLayout>;
    }

    return (
        <AppShell variant="sidebar">
            <LayoutFrame>{children}</LayoutFrame>
        </AppShell>
    );
}

function LayoutFrame({ children }: { children: React.ReactNode }) {
    const page = usePage();
    const user = page.props.auth.user;
    const { state } = useSidebar();
    const isMobile = useIsMobile();
    const getInitials = useInitials();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';
    const can = page.props.auth.can ?? {};
    const { t, locale } = useI18n();
    const brand = useBrand();
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = setInterval(() => setNow(new Date()), 15000);
        return () => clearInterval(timer);
    }, []);

    const contentMargin = isMobile
        ? 0
        : state === 'collapsed'
          ? 'var(--sidebar-width-icon)'
          : 'var(--sidebar-width)';

    return (
        <>
            <AppSidebar />
            <AppContent
                variant="sidebar"
                className="min-w-0 overflow-x-clip bg-page transition-[margin] duration-200 ease-linear motion-reduce:transition-none print:ms-0!"
                style={{ marginInlineStart: contentMargin }}
            >
                {/* ── Premium Admin Header ── */}
                <header className="sticky top-0 z-30 flex h-[56px] shrink-0 items-center justify-between gap-2 border-b border-border bg-card/95 px-2.5 text-foreground shadow-sm backdrop-blur-sm sm:h-[62px] sm:px-5 lg:px-6 print:hidden">
                    {/* Left: Sidebar Toggle + Search Input */}
                    <div className="flex min-w-0 items-center gap-1.5 sm:gap-3">
                        <SidebarTrigger className="size-9 shrink-0 rounded-xl border border-border bg-card text-muted-foreground shadow-sm transition-all hover:border-border-strong hover:bg-page hover:text-foreground" />
                        {can['search.use'] && (
                            <div className="hidden md:block">
                                <AdminHeaderSearch />
                            </div>
                        )}
                        <div className="flex min-w-0 items-center gap-1.5 md:hidden">
                            <img
                                src={
                                    page.props.tenancy.current?.logo_url ??
                                    '/madrasa-logo.png'
                                }
                                alt=""
                                className="size-7 shrink-0 rounded-full object-contain"
                            />
                            <span className="max-w-[22vw] truncate text-xs font-bold text-foreground">
                                {brand.name}
                            </span>
                        </div>
                    </div>

                    {/* Right: controls */}
                    <div className="flex shrink-0 items-center gap-1 sm:gap-3">
                        {/* Theme toggle */}
                        <button
                            type="button"
                            onClick={() =>
                                updateAppearance(isDark ? 'light' : 'dark')
                            }
                            aria-label={
                                isDark
                                    ? t('header.toLight')
                                    : t('header.toDark')
                            }
                            title={
                                isDark
                                    ? t('header.toLight')
                                    : t('header.toDark')
                            }
                            className="hidden size-8 items-center justify-center rounded-xl border border-border bg-card text-foreground-tertiary shadow-sm transition hover:border-border-strong hover:bg-page hover:text-foreground sm:flex"
                        >
                            {isDark ? (
                                <Sun className="size-4" />
                            ) : (
                                <Moon className="size-4" />
                            )}
                        </button>

                        {/* Language (en / ur / ar) — saved per user on the server */}
                        <LanguageSwitcher />

                        {/* Live status pill */}
                        <div className="hidden items-center gap-1.5 rounded-full border border-success-border bg-success-soft px-2.5 py-1 text-xs font-semibold text-success-ink sm:flex">
                            <span className="size-1.5 animate-pulse rounded-full bg-spring-green-600" />
                            <span>{t('appSidebarLayout.live')}</span>
                        </div>

                        {/* Date & time */}
                        <div className="hidden text-xs font-medium text-foreground-faint xl:block">
                            {formatHeaderDateTime(now, locale)}
                        </div>

                        {/* Notifications */}
                        {(can['notifications.view'] ||
                            can['notifications.own']) && (
                            <AdminHeaderNotifications />
                        )}

                        {/* Avatar */}
                        {user && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        aria-label={t(
                                            'appSidebarLayout.profileMenuForName',
                                            { name: user.name },
                                        )}
                                        className="relative flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-full border-2 border-border bg-subtle p-0 shadow-sm transition-all hover:border-spring-green-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-spring-green-600"
                                    >
                                        <Avatar className="size-full">
                                            <AvatarImage
                                                src={user.avatar ?? undefined}
                                                alt={user.name}
                                                className="size-full object-cover"
                                            />
                                            <AvatarFallback className="bg-gradient-to-tr from-plum-800 to-plum-600 text-xs font-black text-white">
                                                {getInitials(user.name)}
                                            </AvatarFallback>
                                        </Avatar>
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="min-w-56 rounded-2xl border-border p-1.5 shadow-2xl"
                                >
                                    <UserMenuContent user={user} />
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                </header>
                <AdminBreadcrumb />
                <div className="pb-[calc(4.75rem+env(safe-area-inset-bottom))] md:pb-0">
                    {children}
                </div>
            </AppContent>
        </>
    );
}
