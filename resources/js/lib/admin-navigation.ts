import {
    BookMarked,
    BookOpen,
    Building2,
    ClipboardList,
    FileBadge,
    Globe,
    GraduationCap,
    LayoutDashboard,
    Settings,
    UsersRound,
    Wallet,
    type LucideIcon,
} from 'lucide-react';
import type { TranslationKey } from '@/lib/i18n';
import type { NavGroup, NavLink } from '@/lib/navigation';
import type { Permission } from '@/types';

type GroupDefinition = {
    key: string;
    label: TranslationKey;
    icon: LucideIcon;
    items: string[];
};

/** The order of the administration menu, from daily work to configuration. */
const SECTIONS: GroupDefinition[] = [
    { key: 'overview', label: 'nav.dashboard', icon: LayoutDashboard, items: ['admin-dashboard'] },
    {
        key: 'admissions',
        label: 'nav.group.admissions',
        icon: GraduationCap,
        items: [
            'admission-dashboard',
            'admission-applications',
            'admission',
            'admission-meetings',
            'enrollments',
            'promotions',
        ],
    },
    {
        key: 'academics',
        label: 'nav.group.academics',
        icon: GraduationCap,
        items: [
            'academics',
            'academic-sessions',
            'departments',
            'classes',
            'sections',
            'subjects',
            'teacher-assignments',
            'timetable',
            'miqdar',
            'syllabus-admin',
            'homework',
            'class-diary',
            'remarks',
        ],
    },
    { key: 'students', label: 'nav.students', icon: UsersRound, items: ['students'] },
    { key: 'quran', label: 'nav.group.quran', icon: BookMarked, items: ['admin-hifz'] },
    {
        key: 'attendance',
        label: 'nav.attendance',
        icon: ClipboardList,
        items: [
            'admin-attendance',
            'attendance-dashboard',
            'attendance-scan',
            'attendance-parent-reports',
            'leave',
            'attendance-alerts',
        ],
    },
    {
        key: 'exams',
        label: 'nav.group.exams',
        icon: ClipboardList,
        items: ['exams', 'exam-timetable', 'exam-rechecks', 'wifaq'],
    },
    {
        key: 'finance',
        label: 'nav.group.finance',
        icon: Wallet,
        items: [
            'fees',
            'fee-setup',
            'fee-defaulters',
            'expenses',
            'salaries',
            'donations',
            'cash-book',
        ],
    },
    { key: 'staff', label: 'nav.teachers', icon: UsersRound, items: ['staff'] },
    {
        key: 'portals',
        label: 'nav.group.portals',
        icon: UsersRound,
        items: ['users', 'user-approvals'],
    },
    {
        key: 'documents',
        label: 'nav.group.documentsOnly',
        icon: FileBadge,
        items: [
            'id-cards',
            'result-cards',
            'certificates',
            'fee-vouchers',
            'fee-receipts',
            'student-reports',
        ],
    },
    {
        key: 'library',
        label: 'nav.group.library',
        icon: BookOpen,
        items: ['library', 'library-loans'],
    },
    { key: 'hostel', label: 'nav.group.hostel', icon: Building2, items: ['hostel'] },
    {
        key: 'communication',
        label: 'nav.group.communication',
        icon: UsersRound,
        items: ['notices', 'messages'],
    },
    { key: 'reports', label: 'nav.reports', icon: ClipboardList, items: ['admin-reports'] },
    {
        key: 'website',
        label: 'nav.group.website',
        icon: Globe,
        items: ['homepage', 'contact-inquiries'],
    },
    {
        key: 'settings',
        label: 'nav.group.administration',
        icon: Settings,
        items: [
            'all-settings',
            'branding',
            'branches',
            'madrasa-plan',
            'admission-settings',
            'offline-mode',
        ],
    },
    { key: 'account', label: 'nav.group.account', icon: UsersRound, items: ['profile'] },
];

/** Reuse the existing links and permissions when presenting the admin menu. */
export function adminNavigation(
    groups: NavGroup[],
    can: Partial<Record<Permission, boolean>>,
): NavGroup[] {
    const links = new Map(
        groups.flatMap((group) => group.items.map((item) => [item.key, item] as const)),
    );
    const add = (item: NavLink) => {
        if (item.requires.some((permission) => can[permission])) links.set(item.key, item);
    };
    add({
        key: 'admin-hifz',
        label: 'nav.hifzDashboard',
        href: '/admin/hifz',
        icon: BookMarked,
        requires: ['syllabus.admin'],
    });
    add({
        key: 'library',
        label: 'library.books',
        href: '/library',
        match: ['/library/books'],
        icon: BookOpen,
        requires: ['library.work'],
    });
    add({
        key: 'library-loans',
        label: 'library.loans',
        href: '/library/loans',
        icon: BookOpen,
        requires: ['library.work'],
    });
    add({
        key: 'hostel',
        label: 'hostel.title',
        href: '/hostel',
        icon: Building2,
        requires: ['hostel.work'],
    });

    const sections = SECTIONS.map(({ items, ...section }) => ({
        ...section,
        items: items.flatMap((key) => {
            const item = links.get(key);
            links.delete(key);
            return item ? [{ ...item, part: undefined }] : [];
        }),
    })).filter((section) => section.items.length > 0);

    // Keep any links belonging to another role or a newly added module reachable.
    const remaining = groups
        .map((group) => ({
            ...group,
            key: `other-${group.key}`,
            items: group.items.filter((item) => links.has(item.key)),
        }))
        .filter((group) => group.items.length > 0);
    return [...sections, ...remaining];
}
