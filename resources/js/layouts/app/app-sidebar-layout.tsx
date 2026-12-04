import { useEffect, useState } from 'react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { SidebarTrigger, useSidebar } from '@/components/ui/sidebar';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { AdminHeaderSearch } from '@/components/admin/admin-header-search';
import { AdminHeaderNotifications } from '@/components/admin/admin-header-notifications';
import { usePage } from '@inertiajs/react';
import { useIsMobile } from '@/hooks/use-mobile';
import { useInitials } from '@/hooks/use-initials';
import { useAppearance } from '@/hooks/use-appearance';
import { Languages, Moon, Sun } from 'lucide-react';
import { useI18n } from '@/lib/i18n';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import type { AppLayoutProps } from '@/types';
import { LanguageSwitcher } from '@/components/language-switcher';
import { useAppLocale } from '@/hooks/use-app-locale';
import { useTranslation } from 'react-i18next';

function formatHeaderDateTime(date: Date, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'ur' ? 'ur-PK' : 'en-US', {
        weekday: 'short',
        month: 'short',
        day: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        numberingSystem: 'latn',
    }).format(date);
}

export default function AppSidebarLayout({ children }: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <LayoutFrame>{children}</LayoutFrame>
        </AppShell>
    );
}

function LayoutFrame({ children }: { children: React.ReactNode }) {
    const page = usePage();
    const { t } = useTranslation();
    const { direction, locale } = useAppLocale();
    const user = page.props.auth.user;
    const { state } = useSidebar();
    const isMobile = useIsMobile();
    const getInitials = useInitials();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';
    const can = page.props.auth.can ?? {};
    const { t, locale, setLocale } = useI18n();
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = setInterval(() => setNow(new Date()), 15000);
        return () => clearInterval(timer);
    }, [locale]);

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
                className="min-w-0 overflow-x-clip bg-page"
                style={{ marginInlineStart: contentMargin }}
            >
                {/* ── Premium Admin Header ── */}
                <header className="sticky top-0 z-30 flex h-[62px] shrink-0 items-center justify-between border-b border-border bg-card/95 backdrop-blur-sm px-4 text-foreground shadow-sm sm:px-5 lg:px-6">
                    {/* Left: Sidebar Toggle + Search Input */}
                    <div className="flex min-w-0 items-center gap-3">
                        <SidebarTrigger className="size-9 shrink-0 rounded-xl border border-border bg-card text-muted-foreground shadow-sm transition-all hover:bg-page hover:text-foreground hover:border-border-strong" />
                        {can['search.use'] && <AdminHeaderSearch />}
                    </div>

                    {/* Right: controls */}
                    <div className="flex items-center gap-2 sm:gap-3">
                        {/* Theme toggle */}
                        <button
                            type="button"
                            onClick={() => updateAppearance(isDark ? 'light' : 'dark')}
                            aria-label={isDark ? t('header.toLight') : t('header.toDark')}
                            title={isDark ? t('header.toLight') : t('header.toDark')}
                            className="flex size-8 items-center justify-center rounded-xl border border-border bg-card text-foreground-tertiary shadow-sm transition hover:bg-page hover:border-border-strong hover:text-foreground"
                        >
                            {isDark ? <Sun className="size-4" /> : <Moon className="size-4" />}
                        </button>

                        {/* Language toggle */}
                        <button
                            type="button"
                            onClick={() => setLocale(locale === 'en' ? 'ur' : 'en')}
                            aria-label={`${t('header.language')}: ${locale === 'en' ? 'اردو' : 'English'}`}
                            title={t('header.language')}
                            className="flex h-8 items-center gap-1.5 rounded-xl border border-border bg-card px-2.5 text-xs font-bold text-foreground-tertiary shadow-sm transition hover:bg-page hover:border-border-strong"
                        >
                            <Languages className="size-3.5" aria-hidden />
                            {locale === 'en' ? 'اردو' : 'EN'}
                        </button>

                        {/* Date & time */}
                        <div className="hidden text-xs font-medium text-foreground-faint xl:block">
                            {formatHeaderDateTime(now, locale)}
                        </div>

                        {/* Notifications */}
                        {can['notifications.view'] && <AdminHeaderNotifications />}

                        {/* Avatar */}
                        {user && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        aria-label={`${t('header.profileMenu')}: ${user.name}`}
                                        className="relative flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-full border-2 border-border bg-subtle p-0 shadow-sm transition-all hover:border-[#16A66A]/40 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#16A66A]"
                                    >
                                        <Avatar className="size-full">
                                            <AvatarImage
                                                src={user.avatar ?? undefined}
                                                alt={user.name}
                                                className="size-full object-cover"
                                            />
                                            <AvatarFallback className="bg-gradient-to-tr from-[#071B49] to-[#16A66A] text-xs font-black text-white">
                                                {getInitials(user.name)}
                                            </AvatarFallback>
                                        </Avatar>
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="min-w-56 rounded-2xl p-1.5 shadow-2xl border-border"
                                >
                                    <UserMenuContent user={user} />
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                </header>
                {children}
            </AppContent>
        </>
    );
}
