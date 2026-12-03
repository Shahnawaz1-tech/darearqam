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
import { Moon, Sun } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import type { AppLayoutProps } from '@/types';

const pageTitles: [string, string][] = [
    ['/admin/dashboard', 'Overview'],
    ['/admin/admission', 'Admission'],
    ['/admin/students', 'Students'],
    ['/admin/sections', 'Sections'],
    ['/admin/classes', 'Classes'],
    ['/admin/staff', 'Teachers'],
    ['/admin/attendance', 'Attendance'],
    ['/admin/fees', 'Fees'],
    ['/admin/notices', 'Notices'],
    ['/student/courses', 'My Courses'],
    ['/student/timetable', 'Timetable'],
    ['/student/attendance', 'Attendance'],
    ['/student/homework', 'Homework'],
    ['/student/results', 'Results'],
    ['/student/fees', 'Fees'],
    ['/student/notices', 'Notices'],
    ['/student/dashboard', 'Student Dashboard'],
    ['/student/profile', 'Student Profile'],
    ['/staff/dashboard', 'Staff Dashboard'],
];

function formatHeaderDateTime(date: Date): string {
    const dayName = date.toLocaleDateString('en-US', { weekday: 'short' });
    const monthName = date.toLocaleDateString('en-US', { month: 'short' });
    const dayNum = date.toLocaleDateString('en-US', { day: '2-digit' });
    const year = date.getFullYear();
    const timeStr = date.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: true });
    return `${dayName}, ${monthName} ${dayNum}, ${year} | ${timeStr}`;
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
    const user = page.props.auth.user;
    const { state } = useSidebar();
    const isMobile = useIsMobile();
    const getInitials = useInitials();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';
    const [currentTime, setCurrentTime] = useState<string>(() => formatHeaderDateTime(new Date()));
    const [workspaceLang, setWorkspaceLang] = useState<'en' | 'ur'>('en');

    useEffect(() => {
        const saved = localStorage.getItem('lang');
        if (saved === 'ur' || saved === 'en') {
            setWorkspaceLang(saved);
        }
    }, []);

    useEffect(() => {
        document.documentElement.lang = workspaceLang;
        document.documentElement.dir = workspaceLang === 'ur' ? 'rtl' : 'ltr';
    }, [workspaceLang]);

    function toggleWorkspaceLang() {
        const next = workspaceLang === 'en' ? 'ur' : 'en';
        setWorkspaceLang(next);
        localStorage.setItem('lang', next);
        window.dispatchEvent(new CustomEvent('workspace-language', { detail: next }));
    }

    useEffect(() => {
        const timer = setInterval(() => {
            setCurrentTime(formatHeaderDateTime(new Date()));
        }, 15000);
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
                className="min-w-0 overflow-x-clip bg-page"
                style={{ marginInlineStart: contentMargin }}
            >
                {/* ── Premium Admin Header ── */}
                <header className="sticky top-0 z-30 flex h-[62px] shrink-0 items-center justify-between border-b border-border bg-card/95 backdrop-blur-sm px-4 text-foreground shadow-sm sm:px-5 lg:px-6">
                    {/* Left: Sidebar Toggle + Search Input */}
                    <div className="flex min-w-0 items-center gap-3">
                        <SidebarTrigger className="size-9 shrink-0 rounded-xl border border-border bg-card text-muted-foreground shadow-sm transition-all hover:bg-page hover:text-foreground hover:border-border-strong" />
                        <AdminHeaderSearch />
                    </div>

                    {/* Right: controls */}
                    <div className="flex items-center gap-2 sm:gap-3">
                        {/* Theme toggle */}
                        <button
                            type="button"
                            onClick={() => updateAppearance(isDark ? 'light' : 'dark')}
                            aria-label={isDark ? 'Switch to light mode' : 'Switch to dark mode'}
                            title={isDark ? 'Light mode' : 'Dark mode'}
                            className="flex size-8 items-center justify-center rounded-xl border border-border bg-card text-foreground-tertiary shadow-sm transition hover:bg-page hover:border-border-strong hover:text-foreground"
                        >
                            {isDark ? <Sun className="size-4" /> : <Moon className="size-4" />}
                        </button>

                        {/* Language toggle */}
                        <button
                            type="button"
                            onClick={toggleWorkspaceLang}
                            aria-label={workspaceLang === 'en' ? 'Switch to Urdu' : 'Switch to English'}
                            className="flex h-8 items-center rounded-xl border border-border bg-card px-2.5 text-xs font-bold text-foreground-tertiary shadow-sm transition hover:bg-page hover:border-border-strong"
                        >
                            {workspaceLang === 'en' ? 'اردو' : 'EN'}
                        </button>

                        {/* Live status pill */}
                        <div className="hidden sm:flex items-center gap-1.5 rounded-full border border-success-border bg-success-soft px-2.5 py-1 text-xs font-semibold text-success-ink">
                            <span className="size-1.5 rounded-full bg-emerald-500 animate-pulse" />
                            <span>Live</span>
                        </div>

                        {/* Date & time */}
                        <div className="hidden text-xs font-medium text-foreground-faint xl:block">
                            {currentTime}
                        </div>

                        {/* Notifications */}
                        <AdminHeaderNotifications />

                        {/* Avatar */}
                        {user && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        aria-label={`Profile menu for ${user.name}`}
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
