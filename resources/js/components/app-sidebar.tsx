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
import { useAppLocale } from '@/hooks/use-app-locale';
import { useI18n, type TranslationKey } from '@/lib/i18n';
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

export function AppSidebar() {
    const page = usePage();
    const { t } = useI18n();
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
        { title: 'Dashboard', href: '/admin/dashboard', icon: Home },
        { title: 'Admission', href: '/admin/admission', icon: ClipboardCheck },
        { title: 'Students', href: '/admin/students', icon: GraduationCap },
        { title: 'Classes', href: '/admin/classes', icon: BookOpen },
        { title: 'Teachers', href: '/admin/staff', icon: Users },
        { title: 'Attendance', href: '/admin/attendance', icon: CalendarCheck },
        { title: 'Fees', href: '/admin/fees', icon: Wallet },
        { title: 'Notices', href: '/admin/notices', icon: Bell },
        { title: 'Exams', href: '/admin/dashboard#exams', icon: FileText },
        { title: 'Reports', href: '/admin/dashboard#reports', icon: BarChart3 },
        { title: 'Settings', href: adminSettings.url(), icon: Settings },
    ];

    const studentNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: studentDashboard.url(),
            icon: LayoutDashboard,
        },
        { title: 'My courses', href: studentCourses.url(), icon: BookOpen },
        {
            title: 'Timetable',
            href: studentTimetable.url(),
            icon: CalendarDays,
        },
        {
            title: 'Attendance',
            href: studentAttendance.url(),
            icon: CalendarCheck,
        },
        { title: 'Homework', href: studentHomework.url(), icon: CheckSquare },
        { title: 'Results', href: studentResults.url(), icon: GraduationCap },
        { title: 'Fees', href: studentFees.url(), icon: Wallet },
        { title: 'Notices', href: studentNotices.url(), icon: Bell },
        { title: 'Profile', href: studentProfile.url(), icon: UserRound },
    ];

    const accountantNavItems: NavItem[] = [
        { title: 'Students', href: '/admin/students', icon: GraduationCap },
        { title: 'Fees', href: '/admin/fees', icon: Wallet },
    ];

    const staffNavItems: NavItem[] = [
        { title: 'Dashboard', href: '/staff/dashboard', icon: LayoutDashboard },
        { title: 'My classes', href: '#classes', icon: BookOpen },
        { title: 'Subjects', href: teacherSubjectsIndex.url(), icon: Library },
        { title: 'Timetable', href: '#timetable', icon: CalendarDays },
        { title: 'Class diary', href: '#class-diary', icon: ClipboardCheck },
        {
            title: 'Leave requests',
            href: '#leave-requests',
            icon: FileQuestion,
        },
        { title: 'Messages', href: '#messages', icon: MessageCircle },
        { title: 'Hifz log', href: '#hifz-log', icon: Moon },
        { title: 'Library', href: '#library', icon: Library },
        { title: 'Announcements', href: '#announcements', icon: Bell },
        { title: 'Profile', href: '/settings/profile', icon: UserRound },
    ];

    const workspaceItems = isAdmin
        ? adminNavItems
        : isAccountant
          ? accountantNavItems
          : isStudent
            ? studentNavItems
            : staffNavItems;
    const navigationTranslations: Partial<Record<string, TranslationKey>> = {
        Admission: 'nav.admission',
        Attendance: 'nav.attendance',
        Classes: 'nav.classes',
        Dashboard: 'nav.dashboard',
        Exams: 'nav.exams',
        Fees: 'nav.fees',
        Homework: 'nav.homework',
        'My classes': 'nav.myClasses',
        'My courses': 'nav.courses',
        Notices: 'nav.notices',
        Profile: 'nav.profile',
        Reports: 'nav.reports',
        Settings: 'nav.settings',
        Students: 'nav.students',
        Subjects: 'nav.subjects',
        Teachers: 'nav.teachers',
        Timetable: 'nav.timetable',
    };
    const translateNavigation = (label: string) => {
        const key = navigationTranslations[label];

        return key ? t(key) : label;
    };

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
            className="border-e border-[#1f2460]/60 !bg-[#181a48] !text-white [&_[data-sidebar=content]]:!bg-[#181a48] [&_[data-sidebar=footer]]:!border-white/10 [&_[data-sidebar=footer]]:!bg-[#181a48] [&_[data-sidebar=header]]:!bg-[#181a48] [&_[data-sidebar=menu-button]]:!text-white [&_[data-sidebar=menu-button]]:hover:!bg-white/8 [&_[data-sidebar=sidebar]]:!bg-[#181a48] [&_[data-sidebar=sidebar]]:!text-white"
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
                        <span className="absolute -top-0.5 -end-0.5 flex size-3.5">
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
                            const title = translateNavigation(item.title);

                            return (
                                <SidebarMenuItem key={item.title}>
                                    <SidebarMenuButton
                                        asChild
                                        isActive={active}
                                        tooltip={{ children: title }}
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
                                                {title}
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
