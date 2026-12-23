import {
    BarChart3,
    Award,
    Bell,
    BookMarked,
    BookOpen,
    Building2,
    CalendarCheck,
    CalendarDays,
    ClipboardCheck,
    CloudDownload,
    FileText,
    FlaskConical,
    ReceiptText,
    Globe,
    GraduationCap,
    IdCard,
    LayoutDashboard,
    MessageCircle,
    Palette,
    ShieldCheck,
    UserRound,
    Users,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { TranslationKey } from '@/lib/i18n';
import type { Permission } from '@/types';
import { dashboard as adminDashboard } from '@/routes/admin';
import { create as adminAdmission } from '@/routes/admin/admission';
import { index as adminAcademicSessions } from '@/routes/admin/academic-sessions';
import { idCards as adminIdCards } from '@/routes/admin/attendance';
import { index as adminAttendance } from '@/routes/admin/attendance';
import { index as adminFees } from '@/routes/admin/fees';
import { index as adminHifz } from '@/routes/admin/hifz';
import { index as adminNotices } from '@/routes/admin/notices';
import { edit as adminSettings } from '@/routes/admin/settings';
import demoData from '@/routes/admin/settings/demo-data';
import { index as adminStaff } from '@/routes/admin/staff';
import { index as adminStudents } from '@/routes/admin/students';
import { index as adminUsers } from '@/routes/admin/users';
import { index as userApprovals } from '@/routes/admin/user-approvals';
import { dashboard as parentDashboard } from '@/routes/parent';
import { index as platformDemoRequests } from '@/routes/platform/demo-requests';
import { edit as platformSite } from '@/routes/platform/site';
import { edit as profileEdit } from '@/routes/profile';
import {
    attendance as studentAttendance,
    courses as studentCourses,
    dashboard as studentDashboard,
    fees as studentFees,
    homework as studentHomework,
    idCard as studentIdCard,
    notices as studentNotices,
    profile as studentProfile,
    results as studentResults,
    timetable as studentTimetable,
} from '@/routes/student';
import { dashboard as staffDashboard } from '@/routes/staff';
import { index as teacherHifz } from '@/routes/teacher/hifz';
import { index as teacherSubjects } from '@/routes/teacher/subjects';

export interface NavLink {
    key: string;
    label: TranslationKey;
    href: string;
    icon: LucideIcon;
    requires: Permission[];
    match?: string[];
    exact?: boolean;
}

export interface NavGroup {
    key: string;
    label: TranslationKey;
    icon: LucideIcon;
    items: NavLink[];
}

const staffDashboardUrl = staffDashboard.url();

const GROUPS: NavGroup[] = [
    {
        key: 'overview',
        label: 'nav.group.overview',
        icon: LayoutDashboard,
        items: [
            {
                key: 'admin-dashboard',
                label: 'nav.dashboard',
                href: adminDashboard.url(),
                icon: LayoutDashboard,
                requires: ['admin.dashboard'],
                match: ['/dashboard'],
            },
            {
                key: 'staff-dashboard',
                label: 'nav.dashboard',
                href: staffDashboardUrl,
                icon: LayoutDashboard,
                requires: ['staff.dashboard'],
            },
            {
                key: 'student-dashboard',
                label: 'nav.dashboard',
                href: studentDashboard.url(),
                icon: LayoutDashboard,
                requires: ['student.portal'],
            },
            {
                key: 'parent-dashboard',
                label: 'nav.dashboard',
                href: parentDashboard.url(),
                icon: LayoutDashboard,
                requires: ['parent.dashboard'],
            },
        ],
    },
    {
        key: 'student-lifecycle',
        label: 'nav.group.studentLifecycle',
        icon: GraduationCap,
        items: [
            {
                key: 'admission',
                label: 'nav.admission',
                href: adminAdmission.url(),
                icon: ClipboardCheck,
                requires: ['admission.manage'],
            },
            {
                key: 'students',
                label: 'nav.students',
                href: adminStudents.url(),
                icon: GraduationCap,
                requires: ['students.view'],
            },
        ],
    },
    {
        key: 'academics',
        label: 'nav.group.academics',
        icon: BookOpen,
        items: [
            {
                key: 'academic-sessions',
                label: 'nav.academicSessions',
                href: adminAcademicSessions.url(),
                icon: CalendarDays,
                requires: ['classes.view'],
                match: [
                    '/admin/classes',
                    '/admin/sections',
                    '/admin/subjects',
                    '/admin/admission-settings',
                ],
            },
            {
                key: 'teacher-subjects',
                label: 'nav.subjects',
                href: teacherSubjects.url(),
                icon: BookOpen,
                requires: ['staff.dashboard'],
            },
            {
                key: 'exams',
                label: 'nav.exams',
                href: '/admin/exams',
                icon: FileText,
                requires: ['exams.manage'],
            },
            {
                key: 'teacher-exams',
                label: 'nav.exams',
                href: '/teacher/exams',
                icon: FileText,
                requires: ['exams.teach'],
            },
            {
                key: 'syllabus-admin',
                label: 'nav.syllabusCoverage',
                href: '/admin/syllabus',
                icon: ClipboardCheck,
                requires: ['syllabus.admin'],
            },
            {
                key: 'syllabus-teacher',
                label: 'nav.mySyllabus',
                href: '/teacher/syllabus',
                icon: BookMarked,
                requires: ['syllabus.teacher'],
            },
            {
                key: 'syllabus-operator',
                label: 'nav.syllabusEntry',
                href: '/operator/syllabus',
                icon: ClipboardCheck,
                requires: ['syllabus.operator'],
            },
            {
                key: 'teacher-timetable',
                label: 'nav.timetable',
                href: `${staffDashboardUrl}#timetable`,
                icon: CalendarDays,
                requires: ['staff.dashboard'],
            },
            {
                key: 'teacher-homework',
                label: 'nav.homework',
                href: `${staffDashboardUrl}#homework`,
                icon: ClipboardCheck,
                requires: ['staff.dashboard'],
            },
            {
                key: 'student-courses',
                label: 'nav.courses',
                href: studentCourses.url(),
                icon: BookOpen,
                requires: ['student.portal'],
            },
            {
                key: 'student-timetable',
                label: 'nav.timetable',
                href: studentTimetable.url(),
                icon: CalendarDays,
                requires: ['student.portal'],
            },
            {
                key: 'student-attendance',
                label: 'nav.attendance',
                href: studentAttendance.url(),
                icon: CalendarCheck,
                requires: ['student.portal'],
            },
            {
                key: 'student-homework',
                label: 'nav.homework',
                href: studentHomework.url(),
                icon: ClipboardCheck,
                requires: ['student.portal'],
            },
            {
                key: 'student-results',
                label: 'nav.results',
                href: studentResults.url(),
                icon: GraduationCap,
                requires: ['student.portal'],
            },
        ],
    },
    {
        key: 'quran',
        label: 'nav.group.quran',
        icon: BookMarked,
        items: [
            {
                key: 'admin-hifz',
                label: 'nav.hifzDashboard',
                href: adminHifz.url(),
                icon: BookMarked,
                requires: ['admission.manage'],
            },
            {
                key: 'teacher-hifz',
                label: 'nav.hifzLog',
                href: teacherHifz.url(),
                icon: BookOpen,
                requires: ['staff.dashboard'],
            },
        ],
    },
    {
        key: 'operations',
        label: 'nav.group.operations',
        icon: ClipboardCheck,
        items: [
            {
                key: 'admin-attendance',
                label: 'nav.attendance',
                href: adminAttendance.url(),
                icon: CalendarCheck,
                requires: ['attendance.view'],
                exact: true,
            },
            {
                key: 'admin-reports',
                label: 'nav.reports',
                href: '/admin/reports',
                icon: BarChart3,
                requires: ['admin.dashboard'],
            },
            {
                key: 'teacher-classes',
                label: 'nav.myClasses',
                href: `${staffDashboardUrl}#classes`,
                icon: BookOpen,
                requires: ['staff.dashboard'],
            },
            {
                key: 'teacher-attendance',
                label: 'nav.attendance',
                href: `${staffDashboardUrl}#attendance`,
                icon: CalendarCheck,
                requires: ['staff.dashboard'],
            },
            {
                key: 'teacher-performance',
                label: 'nav.subjectPerformance',
                href: `${staffDashboardUrl}#performance`,
                icon: GraduationCap,
                requires: ['staff.dashboard'],
            },
        ],
    },
    {
        key: 'people',
        label: 'nav.group.people',
        icon: Users,
        items: [
            {
                key: 'staff',
                label: 'nav.teachers',
                href: adminStaff.url(),
                icon: Users,
                requires: ['staff.view'],
            },
        ],
    },
    {
        key: 'documents',
        label: 'nav.group.documents',
        icon: FileText,
        items: [
            {
                key: 'id-cards',
                label: 'nav.documents.idCards',
                href: adminIdCards.url(),
                icon: IdCard,
                requires: ['attendance.view'],
            },
            {
                key: 'result-cards',
                label: 'nav.documents.resultCards',
                href: '/admin/documents/result-cards',
                icon: GraduationCap,
                requires: ['admin.dashboard'],
            },
            {
                key: 'fee-vouchers',
                label: 'nav.documents.feeVouchers',
                href: '/admin/documents/fee-vouchers',
                icon: ReceiptText,
                requires: ['admin.dashboard'],
            },
            {
                key: 'fee-receipts',
                label: 'nav.documents.feeReceipts',
                href: '/admin/documents/fee-receipts',
                icon: Wallet,
                requires: ['admin.dashboard'],
            },
            {
                key: 'certificates',
                label: 'nav.documents.certificates',
                href: '/admin/documents/certificates',
                icon: Award,
                requires: ['admin.dashboard'],
            },
            {
                key: 'student-reports',
                label: 'nav.documents.studentReports',
                href: '/admin/documents/student-reports',
                icon: BarChart3,
                requires: ['admin.dashboard'],
            },
        ],
    },
    {
        key: 'finance',
        label: 'nav.group.finance',
        icon: Wallet,
        items: [
            {
                key: 'fees',
                label: 'nav.fees',
                href: adminFees.url(),
                icon: Wallet,
                requires: ['fees.view'],
            },
            {
                key: 'student-fees',
                label: 'nav.fees',
                href: studentFees.url(),
                icon: Wallet,
                requires: ['student.portal'],
            },
        ],
    },
    {
        key: 'communication',
        label: 'nav.group.communication',
        icon: Bell,
        items: [
            {
                key: 'homepage',
                label: 'nav.homepage',
                href: '/admin/homepage',
                icon: Globe,
                requires: ['homepage.manage'],
            },
            {
                key: 'notices',
                label: 'nav.notices',
                href: adminNotices.url(),
                icon: Bell,
                requires: ['notices.manage'],
            },
            {
                key: 'contact-inquiries',
                label: 'nav.contactInquiries',
                href: '/admin/contact-inquiries',
                icon: MessageCircle,
                requires: ['notices.manage'],
            },
            {
                key: 'student-notices',
                label: 'nav.notices',
                href: studentNotices.url(),
                icon: Bell,
                requires: ['student.portal'],
            },
            {
                key: 'teacher-announcements',
                label: 'nav.announcements',
                href: `${staffDashboardUrl}#announcements`,
                icon: Bell,
                requires: ['staff.dashboard'],
            },
            {
                key: 'teacher-messages',
                label: 'nav.messages',
                href: `${staffDashboardUrl}#messages`,
                icon: MessageCircle,
                requires: ['staff.dashboard'],
            },
        ],
    },
    {
        key: 'access',
        label: 'nav.group.access',
        icon: ShieldCheck,
        items: [
            {
                key: 'users',
                label: 'nav.users',
                href: adminUsers.url(),
                icon: Users,
                requires: ['users.manage'],
            },
            {
                key: 'user-approvals',
                label: 'nav.pendingApprovals',
                href: userApprovals.url(),
                icon: ShieldCheck,
                requires: ['users.manage'],
            },
        ],
    },
    {
        key: 'administration',
        label: 'nav.group.administration',
        icon: Palette,
        items: [
            {
                key: 'branches',
                label: 'nav.branches',
                href: '/admin/branches',
                icon: Building2,
                requires: ['branches.manage'],
            },
            {
                key: 'branding',
                label: 'nav.settings',
                href: adminSettings.url(),
                icon: Palette,
                requires: ['branding.update'],
            },
            {
                key: 'attendance-alerts',
                label: 'nav.attendanceAlerts',
                href: '/admin/settings/attendance-alerts',
                icon: Bell,
                requires: ['branding.update'],
            },
            {
                key: 'demo-data',
                label: 'nav.demoData',
                href: demoData.index.url(),
                icon: FlaskConical,
                requires: ['branding.update'],
            },
        ],
    },
    {
        key: 'platform',
        label: 'nav.group.platform',
        icon: ShieldCheck,
        items: [
            {
                key: 'demo-requests',
                label: 'nav.demoRequests',
                href: platformDemoRequests.url(),
                icon: MessageCircle,
                requires: ['platform.manage'],
            },
            {
                key: 'website-content',
                label: 'nav.websiteContent',
                href: platformSite.url(),
                icon: Palette,
                requires: ['platform.manage'],
            },
        ],
    },
    {
        key: 'account',
        label: 'nav.group.account',
        icon: UserRound,
        items: [
            {
                key: 'student-profile',
                label: 'nav.profile',
                href: studentProfile.url(),
                icon: UserRound,
                requires: ['student.portal'],
            },
            {
                key: 'student-id-card',
                label: 'nav.idCard',
                href: studentIdCard.url(),
                icon: GraduationCap,
                requires: ['student.portal'],
            },
            {
                key: 'profile',
                label: 'nav.profile',
                href: profileEdit.url(),
                icon: UserRound,
                requires: [
                    'admin.dashboard',
                    'staff.dashboard',
                    'parent.dashboard',
                    'fees.view',
                ],
            },
            {
                key: 'offline-mode',
                label: 'nav.offlineMode',
                href: '/offline/setup',
                icon: CloudDownload,
                requires: ['offline.prepare'],
            },
        ],
    },
];

export function buildNavigation(
    can: Partial<Record<Permission, boolean>>,
): NavGroup[] {
    const seen = new Set<string>();

    return GROUPS.map((group) => ({
        ...group,
        items: group.items.filter((item) => {
            if (!item.requires.some((permission) => can[permission]))
                return false;
            if (seen.has(item.href)) return false;
            seen.add(item.href);
            return true;
        }),
    })).filter((group) => group.items.length > 0);
}

export function homeHref(can: Partial<Record<Permission, boolean>>): string {
    if (can['admin.dashboard']) return adminDashboard.url();
    if (can['staff.dashboard']) return staffDashboardUrl;
    if (can['student.portal']) return studentDashboard.url();
    if (can['parent.dashboard']) return parentDashboard.url();
    if (can['fees.view']) return adminFees.url();

    return '/dashboard';
}

export function isNavItemActive(item: NavLink, url: string): boolean {
    const [currentUrl, currentHash] = url.split('#');
    const currentPath = currentUrl.split('?')[0];
    const [itemUrl, itemHash] = item.href.split('#');
    const itemPath = itemUrl.split('?')[0];

    if (itemHash) {
        return currentPath === itemPath && currentHash === itemHash;
    }

    if (currentHash) {
        return false;
    }

    if (item.exact) {
        return currentPath === itemPath;
    }

    if (
        currentPath === itemPath ||
        (item.match ?? []).some(
            (m) => currentPath === m || currentPath.startsWith(`${m}/`),
        )
    ) {
        return true;
    }

    return currentPath.startsWith(`${itemPath}/`);
}
