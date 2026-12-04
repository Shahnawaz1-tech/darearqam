import {
    Bell,
    BookOpen,
    CalendarCheck,
    CalendarDays,
    CheckSquare,
    ClipboardCheck,
    GraduationCap,
    LayoutDashboard,
    Library,
    MessageCircle,
    Palette,
    UserRound,
    Users,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { TranslationKey } from '@/lib/i18n';
import type { Permission } from '@/types';

/**
 * Single source of truth for the app sidebar.
 *
 * Each item names the capability it needs; `buildNavigation` keeps only the
 * items the signed-in user may open (capabilities come from the server via
 * `auth.can`). Never use this as security: routes authorize on the backend.
 */

export interface NavLink {
    key: string;
    label: TranslationKey;
    href: string;
    icon: LucideIcon;
    /** Any of these grants visibility. */
    requires: Permission[];
    /** Extra URL prefixes that should mark this item active. */
    match?: string[];
}

export interface NavGroup {
    key: string;
    label: TranslationKey;
    items: NavLink[];
}

const GROUPS: NavGroup[] = [
    {
        key: 'overview',
        label: 'nav.group.overview',
        items: [
            { key: 'admin-dashboard', label: 'nav.dashboard', href: '/admin/dashboard', icon: LayoutDashboard, requires: ['admin.dashboard'], match: ['/dashboard'] },
            { key: 'staff-dashboard', label: 'nav.dashboard', href: '/staff/dashboard', icon: LayoutDashboard, requires: ['staff.dashboard'] },
            { key: 'student-dashboard', label: 'nav.dashboard', href: '/student/dashboard', icon: LayoutDashboard, requires: ['student.portal'] },
            { key: 'parent-dashboard', label: 'nav.dashboard', href: '/parent/dashboard', icon: LayoutDashboard, requires: ['parent.dashboard'] },
        ],
    },
    {
        key: 'academics',
        label: 'nav.group.academics',
        items: [
            { key: 'admission', label: 'nav.admission', href: '/admin/admission', icon: ClipboardCheck, requires: ['students.view'] },
            { key: 'students', label: 'nav.students', href: '/admin/students', icon: GraduationCap, requires: ['students.view'] },
            { key: 'classes', label: 'nav.classes', href: '/admin/classes', icon: BookOpen, requires: ['classes.view'] },
            { key: 'attendance', label: 'nav.attendance', href: '/admin/attendance', icon: CalendarCheck, requires: ['attendance.view'] },
            // Student portal
            { key: 'courses', label: 'nav.courses', href: '/student/courses', icon: BookOpen, requires: ['student.portal'] },
            { key: 'timetable', label: 'nav.timetable', href: '/student/timetable', icon: CalendarDays, requires: ['student.portal'] },
            { key: 'student-attendance', label: 'nav.attendance', href: '/student/attendance', icon: CalendarCheck, requires: ['student.portal'] },
            { key: 'homework', label: 'nav.homework', href: '/student/homework', icon: CheckSquare, requires: ['student.portal'] },
            { key: 'results', label: 'nav.results', href: '/student/results', icon: GraduationCap, requires: ['student.portal'] },
            // Teacher portal: sections that exist on the staff dashboard
            { key: 'my-classes', label: 'nav.myClasses', href: '/staff/dashboard#classes', icon: BookOpen, requires: ['staff.dashboard'] },
            { key: 'teacher-subjects', label: 'nav.subjects', href: '/teacher/subjects', icon: Library, requires: ['staff.dashboard'] },
            { key: 'staff-timetable', label: 'nav.timetable', href: '/staff/dashboard#timetable', icon: CalendarDays, requires: ['staff.dashboard'] },
            { key: 'staff-messages', label: 'nav.messages', href: '/staff/dashboard#messages', icon: MessageCircle, requires: ['staff.dashboard'] },
        ],
    },
    {
        key: 'people',
        label: 'nav.group.people',
        items: [
            { key: 'staff', label: 'nav.teachers', href: '/admin/staff', icon: Users, requires: ['staff.view'] },
            // "Users" (UserManagementController) is hidden until its admin.users.* routes
            // are registered again in routes/web.php; the link would 404 today.
            // { key: 'users', label: 'nav.users', href: '/admin/users', icon: Users, requires: ['users.manage'] },
        ],
    },
    {
        key: 'finance',
        label: 'nav.group.finance',
        items: [
            { key: 'fees', label: 'nav.fees', href: '/admin/fees', icon: Wallet, requires: ['fees.view'] },
            { key: 'student-fees', label: 'nav.fees', href: '/student/fees', icon: Wallet, requires: ['student.portal'] },
        ],
    },
    {
        key: 'communication',
        label: 'nav.group.communication',
        items: [
            { key: 'notices', label: 'nav.notices', href: '/admin/notices', icon: Bell, requires: ['notices.manage'] },
            { key: 'student-notices', label: 'nav.notices', href: '/student/notices', icon: Bell, requires: ['student.portal'] },
            { key: 'staff-announcements', label: 'nav.announcements', href: '/staff/dashboard#announcements', icon: Bell, requires: ['staff.dashboard'] },
        ],
    },
    {
        key: 'administration',
        label: 'nav.group.administration',
        items: [
            { key: 'branding', label: 'nav.settings', href: '/admin/settings', icon: Palette, requires: ['branding.update'] },
        ],
    },
    {
        key: 'account',
        label: 'nav.group.account',
        items: [
            { key: 'student-profile', label: 'nav.profile', href: '/student/profile', icon: UserRound, requires: ['student.portal'] },
            { key: 'profile', label: 'nav.profile', href: '/settings/profile', icon: UserRound, requires: ['admin.dashboard', 'staff.dashboard', 'parent.dashboard', 'fees.view'] },
        ],
    },
];

export function buildNavigation(can: Partial<Record<Permission, boolean>>): NavGroup[] {
    const seen = new Set<string>();

    return GROUPS.map((group) => ({
        ...group,
        items: group.items.filter((item) => {
            if (!item.requires.some((p) => can[p])) return false;
            // A user holding several capabilities never sees the same link twice.
            if (seen.has(item.href)) return false;
            seen.add(item.href);
            return true;
        }),
    })).filter((group) => group.items.length > 0);
}

/** The landing page for the user's role: first visible item. */
export function homeHref(groups: NavGroup[]): string {
    return groups[0]?.items[0]?.href ?? '/dashboard';
}

export function isNavItemActive(item: NavLink, url: string): boolean {
    const [path, hash] = url.split('#');
    const pathname = path.split('?')[0];
    const [itemPath, itemHash] = item.href.split('#');

    if (itemHash) return pathname === itemPath && hash === itemHash;
    if (pathname === itemPath || (item.match ?? []).includes(pathname)) return true;
    // Nested pages (e.g. /admin/students/12) highlight their section.
    return itemPath !== '/admin/dashboard' && pathname.startsWith(`${itemPath}/`);
}
