import { Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    Bell,
    BookOpen,
    CalendarCheck,
    CalendarDays,
    CheckSquare,
    ClipboardCheck,
    FileQuestion,
    FileText,
    GraduationCap,
    Home,
    LayoutDashboard,
    Library,
    MessageCircle,
    Moon,
    Settings,
    UserRound,
    Users,
    Wallet,
} from 'lucide-react';
import { index as teacherSubjectsIndex } from '@/routes/teacher/subjects';
import {
    attendance as studentAttendance,
    courses as studentCourses,
    dashboard as studentDashboard,
    fees as studentFees,
    homework as studentHomework,
    notices as studentNotices,
    results as studentResults,
    profile as studentProfile,
    timetable as studentTimetable,
} from '@/routes/student';
import { edit as adminSettings } from '@/routes/admin/settings';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';
import { useTranslation } from 'react-i18next';
import { useAppLocale } from '@/hooks/use-app-locale';

export function AppSidebar() {
    const page = usePage();
    const { t } = useTranslation();
    const { direction } = useAppLocale();
    const { tenancy } = page.props;
    const { isCurrentUrl } = useCurrentUrl();
    const isAdmin =
        tenancy.current &&
        ['owner', 'admin', 'branch_admin'].includes(tenancy.current.role);
    const isAccountant = tenancy.current?.role === 'accountant';
    const isStudent = tenancy.current?.role === 'student';
    const isStaff =
        tenancy.current && ['staff', 'member'].includes(tenancy.current.role);

    const adminNavItems: NavItem[] = [
        { title: t('app.dashboard'), href: '/admin/dashboard', icon: Home },
        { title: t('app.admission'), href: '/admin/admission', icon: ClipboardCheck },
        { title: t('app.students'), href: '/admin/students', icon: GraduationCap },
        { title: t('app.classes'), href: '/admin/classes', icon: BookOpen },
        { title: t('app.teachers'), href: '/admin/staff', icon: Users },
        { title: 'Users', href: '/admin/users', icon: Users },
        { title: t('app.attendance'), href: '/admin/attendance', icon: CalendarCheck },
        { title: t('app.fees'), href: '/admin/fees', icon: Wallet },
        { title: t('app.notices'), href: '/admin/notices', icon: Bell },
        { title: t('app.exams'), href: '/admin/dashboard#exams', icon: FileText },
        { title: t('app.reports'), href: '/admin/dashboard#reports', icon: BarChart3 },
        { title: t('app.settings'), href: adminSettings.url(), icon: Settings },
    ];

    const studentNavItems: NavItem[] = [
        {
            title: t('app.dashboard'),
            href: studentDashboard.url(),
            icon: LayoutDashboard,
        },
        { title: t('app.myCourses'), href: studentCourses.url(), icon: BookOpen },
        {
            title: t('app.timetable'),
            href: studentTimetable.url(),
            icon: CalendarDays,
        },
        {
            title: t('app.attendance'),
            href: studentAttendance.url(),
            icon: CalendarCheck,
        },
        { title: t('app.homework'), href: studentHomework.url(), icon: CheckSquare },
        { title: t('app.results'), href: studentResults.url(), icon: GraduationCap },
        { title: t('app.fees'), href: studentFees.url(), icon: Wallet },
        { title: t('app.notices'), href: studentNotices.url(), icon: Bell },
        { title: t('app.profile'), href: studentProfile.url(), icon: UserRound },
    ];

    const accountantNavItems: NavItem[] = [
        { title: t('app.students'), href: '/admin/students', icon: GraduationCap },
        { title: t('app.fees'), href: '/admin/fees', icon: Wallet },
    ];

    const staffNavItems: NavItem[] = [
        { title: t('app.dashboard'), href: '/staff/dashboard', icon: LayoutDashboard },
        { title: t('app.myClasses'), href: '#classes', icon: BookOpen },
        { title: t('app.subjects'), href: teacherSubjectsIndex.url(), icon: Library },
        { title: t('app.timetable'), href: '#timetable', icon: CalendarDays },
        { title: t('app.classDiary'), href: '#class-diary', icon: ClipboardCheck },
        {
            title: t('app.leaveRequests'),
            href: '#leave-requests',
            icon: FileQuestion,
        },
        { title: t('app.messages'), href: '#messages', icon: MessageCircle },
        { title: t('app.hifzLog'), href: '#hifz-log', icon: Moon },
        { title: t('app.library'), href: '#library', icon: Library },
        { title: t('app.announcements'), href: '#announcements', icon: Bell },
        { title: t('app.profile'), href: '/settings/profile', icon: UserRound },
    ];

    const workspaceItems = isAdmin
        ? adminNavItems
        : isAccountant
          ? accountantNavItems
          : isStudent
            ? studentNavItems
            : staffNavItems;

    const isActive = (href: NavItem['href']) => {
        if (typeof href === 'string') {
            if (href === '/admin/dashboard') {
                return (
                    page.url === '/admin/dashboard' ||
                    page.url === '/admin' ||
                    page.url === '/dashboard'
                );
            }
            if (href === '/admin/dashboard#exams') {
                return page.url.split('?')[0].endsWith('#exams');
            }
            if (href === '/admin/classes') {
                return ['/admin/classes', '/admin/academic-sessions', '/admin/sections', '/admin/subjects'].includes(page.url.split('?')[0]);
            }
            if (href.startsWith('#')) {
                return page.url.split('#')[1]?.split('?')[0] === href.slice(1);
            }
        }
        return isCurrentUrl(href);
    };

    return (
        <Sidebar
            side={direction === 'rtl' ? 'right' : 'left'}
            collapsible="icon"
            variant="sidebar"
            className="border-inline-end border-[#1f2460]/60 !bg-[#181a48] !text-white [&_[data-sidebar=content]]:!bg-[#181a48] [&_[data-sidebar=footer]]:!border-white/10 [&_[data-sidebar=footer]]:!bg-[#181a48] [&_[data-sidebar=header]]:!bg-[#181a48] [&_[data-sidebar=menu-button]]:!text-white [&_[data-sidebar=menu-button]]:hover:!bg-white/8 [&_[data-sidebar=sidebar]]:!bg-[#181a48] [&_[data-sidebar=sidebar]]:!text-white"
        >
            {/* ── Logo / Brand ── */}
            <SidebarHeader className="border-b border-white/10 px-4 py-5">
                <Link
                    href={
                        isAdmin
                            ? '/admin/dashboard'
                            : isAccountant
                              ? '/admin/fees'
                              : isStudent
                                ? '/student/dashboard'
                                : isStaff
                                  ? '/staff/dashboard'
                                  : '/'
                    }
                    className="flex flex-col items-center justify-center text-center group-data-[collapsible=icon]:px-0"
                >
                    {/* Logo circle — white ring with mosque+book icon inside */}
                    <div className="relative mb-2.5 flex size-14 items-center justify-center rounded-full border-2 border-white/40 bg-white/10 shadow-lg backdrop-blur-sm">
                        <img
                            src={
                                tenancy.current?.logo_url ?? '/madrasa-logo.png'
                            }
                            alt={`${tenancy.current?.name ?? 'Madrasa'} logo`}
                            className="size-10 rounded-full object-contain"
                            onError={(e) => {
                                /* fallback: mosque+book SVG */
                                (e.target as HTMLImageElement).style.display =
                                    'none';
                                (
                                    e.target as HTMLImageElement
                                ).nextElementSibling?.removeAttribute('style');
                            }}
                        />
                        {/* Fallback SVG when logo missing */}
                        <svg
                            style={{ display: 'none' }}
                            viewBox="0 0 48 48"
                            className="size-9"
                            fill="none"
                        >
                            {/* Mosque dome */}
                            <path
                                d="M10 36 L10 24 Q24 10 38 24 L38 36 Z"
                                fill="white"
                                opacity="0.9"
                            />
                            {/* Minarets */}
                            <rect
                                x="6"
                                y="20"
                                width="4"
                                height="16"
                                fill="white"
                                opacity="0.8"
                                rx="1"
                            />
                            <rect
                                x="38"
                                y="20"
                                width="4"
                                height="16"
                                fill="white"
                                opacity="0.8"
                                rx="1"
                            />
                            <path
                                d="M6 20 Q8 14 10 20 Z"
                                fill="white"
                                opacity="0.8"
                            />
                            <path
                                d="M38 20 Q40 14 42 20 Z"
                                fill="white"
                                opacity="0.8"
                            />
                            {/* Book */}
                            <rect
                                x="17"
                                y="28"
                                width="6"
                                height="8"
                                rx="1"
                                fill="#f59e0b"
                            />
                            <rect
                                x="25"
                                y="28"
                                width="6"
                                height="8"
                                rx="1"
                                fill="#f59e0b"
                            />
                            <rect
                                x="22.5"
                                y="27"
                                width="3"
                                height="10"
                                fill="#d97706"
                                rx="0.5"
                            />
                        </svg>

                        {/* Live dot */}
                        <span className="absolute -top-0.5 -right-0.5 flex size-3.5">
                            <span className="absolute inline-flex size-full animate-ping rounded-full bg-[#22c55e] opacity-60" />
                            <span className="relative inline-flex size-3.5 rounded-full border-2 border-[#181a48] bg-[#22c55e]" />
                        </span>
                    </div>

                    <div className="group-data-[collapsible=icon]:hidden">
                        <h2 className="text-sm leading-tight font-extrabold tracking-wide text-white">
                            Madrasa
                        </h2>
                        <h3 className="text-xs font-bold text-[#F4B400]">
                            Dar-e-Arqam
                        </h3>
                        <p className="mt-0.5 text-[10px] font-medium tracking-wider text-slate-400">
                            Gurguri
                        </p>
                    </div>
                </Link>
            </SidebarHeader>

            {/* ── Navigation ── */}
            <SidebarContent className="px-3 pt-3 pb-2">
                <SidebarGroup className="p-0">
                    <SidebarMenu className="gap-1">
                        {workspaceItems.map((item) => {
                            const active = isActive(item.href);
                            return (
                                <SidebarMenuItem key={item.title}>
                                    <SidebarMenuButton
                                        asChild
                                        isActive={active}
                                        tooltip={{ children: item.title }}
                                        className={`h-10 rounded-xl px-3 text-xs font-semibold transition-all duration-150 ${
                                            active
                                                ? /* Green active pill — exactly like reference image */
                                                  '!bg-[#1db869] !text-white shadow-md shadow-green-500/30 hover:!bg-[#18a85e] hover:!text-white'
                                                : 'text-slate-300 hover:!bg-white/10 hover:!text-white'
                                        }`}
                                    >
                                        <Link
                                            href={item.href}
                                            className="flex items-center gap-3"
                                        >
                                            {item.icon && (
                                                <item.icon
                                                    className={`size-4 shrink-0 ${
                                                        active
                                                            ? 'text-white'
                                                            : 'text-slate-400'
                                                    }`}
                                                />
                                            )}
                                            <span className="truncate">
                                                {item.title}
                                            </span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            );
                        })}
                    </SidebarMenu>
                </SidebarGroup>
            </SidebarContent>

            

            <SidebarFooter className="border-t border-white/10 p-2">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
