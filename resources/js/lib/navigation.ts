import {
    ArrowUpCircle,
    ArrowLeftRight,
    Award,
    Banknote,
    BarChart3,
    BedDouble,
    Bell,
    BookMarked,
    BookOpen,
    BookText,
    Building2,
    CalendarCheck,
    CalendarDays,
    CalendarOff,
    ClipboardCheck,
    CloudDownload,
    FileText,
    FlaskConical,
    Globe,
    GraduationCap,
    HandCoins,
    HeartHandshake,
    IdCard,
    Inbox,
    Layers,
    LayoutDashboard,
    Library,
    ListX,
    MessageCircle,
    MessageSquareText,
    NotebookPen,
    Palette,
    ReceiptText,
    ScanLine,
    School,
    Settings2,
    ShieldCheck,
    UserRound,
    Users,
    Wallet,
    ScrollText,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { TranslationKey } from '@/lib/i18n';
import type { Permission } from '@/types';
import { dashboard as adminDashboard } from '@/routes/admin';
import { create as adminAdmission } from '@/routes/admin/admission';
import { index as adminAdmissionApplications } from '@/routes/admin/admission-applications';
import { dashboard as adminAdmissionDashboard } from '@/routes/admin/admissions';
import { index as admissionMeetings } from '@/routes/admission-meetings';
import { index as adminAcademicSessions } from '@/routes/admin/academic-sessions';
import { idCards as adminIdCards } from '@/routes/admin/attendance';
import { index as adminAttendance } from '@/routes/admin/attendance';
import { index as adminCashBook } from '@/routes/admin/cash-book';
import { index as adminDonations } from '@/routes/admin/donations';
import { index as adminExpenses } from '@/routes/admin/expenses';
import {
    index as adminFees,
    setup as adminFeeSetup,
} from '@/routes/admin/fees';
import { index as adminDefaulters } from '@/routes/admin/fees/defaulters';
import { index as adminSalaries } from '@/routes/admin/salaries';
import { index as mySalary } from '@/routes/my/salary';
import { index as hostelIndex } from '@/routes/hostel';
import { index as libraryIndex } from '@/routes/library';
import { index as libraryLoans } from '@/routes/library/loans';
import { hostel as myHostel, library as myLibrary } from '@/routes/my';
import { index as adminHifz } from '@/routes/admin/hifz';
import { index as adminNotices } from '@/routes/admin/notices';
import { edit as adminSettings } from '@/routes/admin/settings';
import demoData from '@/routes/admin/settings/demo-data';
import { index as adminStaff } from '@/routes/admin/staff';
import { index as adminStudents } from '@/routes/admin/students';
import { index as adminUsers } from '@/routes/admin/users';
import { index as userApprovals } from '@/routes/admin/user-approvals';
import { dashboard as parentDashboard } from '@/routes/parent';
import { home as platformHome } from '@/routes/platform';
import { index as platformDemoRequests } from '@/routes/platform/demo-requests';
import { index as platformMadrasas } from '@/routes/platform/madrasas';
import { index as platformPlans } from '@/routes/platform/plans';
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

/** In the order a madrasa works: admission, teaching, attendance, exams, fees. */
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
        key: 'students',
        label: 'nav.group.studentLifecycle',
        icon: GraduationCap,
        items: [
            {
                key: 'admission-dashboard',
                label: 'nav.admissionDashboard',
                href: adminAdmissionDashboard.url(),
                icon: BarChart3,
                requires: ['admission.manage'],
            },
            {
                key: 'admission-applications',
                label: 'nav.admissionApplications',
                href: adminAdmissionApplications.url(),
                icon: Inbox,
                requires: ['admission.manage'],
            },
            {
                key: 'admission',
                label: 'nav.admission',
                href: adminAdmission.url(),
                icon: ClipboardCheck,
                requires: ['admission.manage'],
            },
            {
                key: 'admission-meetings',
                label: 'nav.admissionMeetings',
                href: admissionMeetings.url(),
                icon: ClipboardCheck,
                requires: ['admission.examine'],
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
                key: 'academics',
                label: 'academics.overview',
                href: '/admin/academics',
                icon: LayoutDashboard,
                requires: ['classes.view'],
            },
            {
                key: 'academic-sessions',
                label: 'nav.academicSessions',
                href: adminAcademicSessions.url(),
                icon: CalendarDays,
                requires: ['sessions.view'],
                match: ['/admin/admission-settings'],
            },
            {
                key: 'departments',
                label: 'academics.departments',
                href: '/admin/departments',
                icon: Building2,
                requires: ['classes.view'],
            },
            {
                key: 'classes',
                label: 'nav.classes',
                href: '/admin/classes',
                icon: School,
                requires: ['classes.view'],
            },
            {
                key: 'sections',
                label: 'nav.sections',
                href: '/admin/sections',
                icon: Layers,
                requires: ['classes.view'],
            },
            {
                key: 'subjects',
                label: 'nav.subjects',
                href: '/admin/subjects',
                icon: BookOpen,
                requires: ['classes.view'],
            },
            {
                key: 'teacher-assignments',
                label: 'academics.teachers',
                href: '/admin/teacher-assignments',
                icon: UserRound,
                requires: ['classes.view'],
            },
            {
                key: 'enrollments',
                label: 'academics.enrollment',
                href: '/admin/enrollments',
                icon: Users,
                requires: ['classes.view'],
            },
            {
                key: 'promotions',
                label: 'academics.promotion',
                href: '/admin/promotions',
                icon: ArrowUpCircle,
                requires: ['classes.view'],
            },
            {
                key: 'teacher-classes',
                label: 'nav.myClasses',
                href: `${staffDashboardUrl}#classes`,
                icon: BookOpen,
                requires: ['staff.dashboard'],
            },
            {
                key: 'teacher-subjects',
                label: 'nav.subjects',
                href: teacherSubjects.url(),
                icon: BookOpen,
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
                key: 'timetable',
                label: 'nav.timetable',
                href: '/admin/timetable',
                icon: CalendarDays,
                requires: ['classes.view'],
            },
            {
                key: 'teacher-timetable',
                label: 'nav.timetable',
                href: '/teacher/timetable',
                icon: CalendarDays,
                requires: ['staff.dashboard'],
            },
            {
                key: 'student-timetable',
                label: 'nav.timetable',
                href: studentTimetable.url(),
                icon: CalendarDays,
                requires: ['student.portal'],
            },
            {
                key: 'homework',
                label: 'nav.homework',
                href: '/admin/homework',
                icon: ClipboardCheck,
                requires: ['classes.view'],
            },
            {
                key: 'teacher-homework',
                label: 'nav.homework',
                href: '/teacher/homework',
                icon: ClipboardCheck,
                requires: ['staff.dashboard'],
            },
            {
                key: 'student-homework',
                label: 'nav.homework',
                href: studentHomework.url(),
                icon: ClipboardCheck,
                requires: ['student.portal'],
            },
            {
                key: 'class-diary',
                label: 'diary.title',
                href: '/admin/class-diary',
                icon: NotebookPen,
                requires: ['classes.view'],
            },
            {
                key: 'teacher-class-diary',
                label: 'diary.title',
                href: '/teacher/class-diary',
                icon: NotebookPen,
                requires: ['staff.dashboard'],
            },
            {
                key: 'student-class-diary',
                label: 'diary.title',
                href: '/student/class-diary',
                icon: NotebookPen,
                requires: ['student.portal'],
            },
            {
                key: 'remarks',
                label: 'remarks.title',
                href: '/admin/remarks',
                icon: MessageSquareText,
                requires: ['classes.view'],
            },
            {
                key: 'teacher-remarks',
                label: 'remarks.title',
                href: '/teacher/remarks',
                icon: MessageSquareText,
                requires: ['staff.dashboard'],
            },
            {
                key: 'miqdar',
                label: 'nav.miqdar',
                href: '/admin/miqdar/dashboard',
                icon: BookText,
                requires: ['syllabus.admin'],
                match: ['/admin/miqdar'],
            },
            {
                key: 'teacher-miqdar',
                label: 'nav.miqdar',
                href: '/teacher/miqdar/teach',
                icon: BookText,
                requires: ['staff.dashboard'],
                match: ['/teacher/miqdar'],
            },
            {
                key: 'operator-miqdar',
                label: 'nav.miqdar',
                href: '/operator/miqdar/dashboard',
                icon: BookText,
                requires: ['miqdar.read'],
                match: ['/operator/miqdar'],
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
        ],
    },
    {
        key: 'attendance',
        label: 'nav.group.operations',
        icon: CalendarCheck,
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
                key: 'teacher-attendance',
                label: 'nav.attendance',
                href: `${staffDashboardUrl}#attendance`,
                icon: CalendarCheck,
                requires: ['staff.dashboard'],
            },
            {
                key: 'student-attendance',
                label: 'nav.attendance',
                href: studentAttendance.url(),
                icon: CalendarCheck,
                requires: ['student.portal'],
            },
            {
                key: 'leave',
                label: 'nav.leave',
                href: '/admin/leave-requests',
                icon: CalendarOff,
                requires: ['classes.view'],
            },
            {
                key: 'teacher-leave',
                label: 'nav.leave',
                href: '/teacher/leave-requests',
                icon: CalendarOff,
                requires: ['staff.dashboard'],
            },
            {
                key: 'student-leave',
                label: 'nav.leave',
                href: '/student/leave-requests',
                icon: CalendarOff,
                requires: ['student.portal'],
            },
            {
                key: 'attendance-scan',
                label: 'nav.attendanceScan',
                href: '/attendance/scan',
                icon: ScanLine,
                requires: ['attendance.scan'],
            },
            {
                key: 'id-cards',
                label: 'nav.documents.idCards',
                href: adminIdCards.url(),
                icon: IdCard,
                requires: ['attendance.view'],
            },
            {
                key: 'staff-id-card',
                label: 'nav.myIdCard',
                href: '/staff/id-card',
                icon: IdCard,
                requires: ['staff.dashboard'],
            },
            {
                key: 'student-id-card',
                label: 'nav.idCard',
                href: studentIdCard.url(),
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
        key: 'exams',
        label: 'nav.group.exams',
        icon: FileText,
        items: [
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
                key: 'wifaq',
                label: 'nav.wifaq',
                href: '/admin/wifaq',
                icon: ScrollText,
                requires: ['exams.manage'],
            },
            {
                key: 'student-results',
                label: 'nav.results',
                href: studentResults.url(),
                icon: GraduationCap,
                requires: ['student.portal'],
            },
            {
                key: 'result-cards',
                label: 'nav.documents.resultCards',
                href: '/admin/documents/result-cards',
                icon: GraduationCap,
                requires: ['admin.dashboard'],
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
        key: 'finance',
        label: 'nav.group.finance',
        icon: Wallet,
        items: [
            {
                key: 'fee-setup',
                label: 'finance.setup.title',
                href: adminFeeSetup.url(),
                icon: Settings2,
                requires: ['fees.view'],
            },
            {
                key: 'fees',
                label: 'finance.bills.title',
                href: adminFees.url(),
                icon: Wallet,
                requires: ['fees.view'],
                match: ['/admin/fees/invoices'],
                exact: true,
            },
            {
                key: 'fee-defaulters',
                label: 'finance.owed.title',
                href: adminDefaulters.url(),
                icon: ListX,
                requires: ['fees.view'],
            },
            {
                key: 'expenses',
                label: 'finance.expenses.title',
                href: adminExpenses.url(),
                icon: Banknote,
                requires: ['money.record'],
            },
            {
                key: 'salaries',
                label: 'finance.salaries.title',
                href: adminSalaries.url(),
                icon: HandCoins,
                requires: ['money.record'],
            },
            {
                key: 'donations',
                label: 'finance.donations.title',
                href: adminDonations.url(),
                icon: HeartHandshake,
                requires: ['money.record'],
            },
            {
                key: 'cash-book',
                label: 'finance.book.title',
                href: adminCashBook.url(),
                icon: BookText,
                requires: ['money.record'],
            },
            {
                key: 'my-salary',
                label: 'finance.mySalary.title',
                href: mySalary.url(),
                icon: HandCoins,
                requires: ['salary.own'],
            },
            {
                key: 'student-fees',
                label: 'nav.fees',
                href: studentFees.url(),
                icon: Wallet,
                requires: ['student.portal'],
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
        ],
    },
    {
        key: 'staff',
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
        key: 'hostel',
        label: 'nav.group.hostel',
        icon: BedDouble,
        items: [
            {
                key: 'hostel',
                label: 'hostel.title',
                href: hostelIndex.url(),
                icon: BedDouble,
                requires: ['hostel.work'],
            },
            {
                key: 'my-hostel',
                label: 'hostel.myTitle',
                href: myHostel.url(),
                icon: BedDouble,
                requires: ['hostel.own'],
            },
        ],
    },
    {
        key: 'library',
        label: 'nav.group.library',
        icon: Library,
        items: [
            {
                key: 'library',
                label: 'library.books',
                href: libraryIndex.url(),
                // "Lent books" lives below this address.
                exact: true,
                match: ['/library/books'],
                icon: Library,
                requires: ['library.work'],
            },
            {
                key: 'library-loans',
                label: 'library.loans',
                href: libraryLoans.url(),
                icon: ArrowLeftRight,
                requires: ['library.work'],
            },
            {
                key: 'my-library',
                label: 'library.myTitle',
                href: myLibrary.url(),
                icon: BookOpen,
                requires: ['library.own'],
            },
        ],
    },
    {
        key: 'communication',
        label: 'nav.group.communication',
        icon: Bell,
        items: [
            {
                key: 'notices',
                label: 'nav.notices',
                href: adminNotices.url(),
                icon: Bell,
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
                key: 'messages',
                label: 'nav.messages',
                href: '/admin/messages',
                match: ['/admin/discussions'],
                icon: MessageCircle,
                requires: ['classes.view'],
            },
            {
                key: 'teacher-messages',
                label: 'nav.messages',
                href: '/teacher/messages',
                match: ['/teacher/discussions'],
                icon: MessageCircle,
                requires: ['staff.dashboard'],
            },
            {
                key: 'student-discussions',
                label: 'messages.classes',
                href: '/student/discussions',
                icon: MessageCircle,
                requires: ['student.portal'],
            },
            {
                key: 'contact-inquiries',
                label: 'nav.contactInquiries',
                href: '/admin/contact-inquiries',
                icon: MessageCircle,
                requires: ['notices.manage'],
            },
        ],
    },
    {
        key: 'documents',
        label: 'nav.group.documents',
        icon: BarChart3,
        items: [
            {
                key: 'admin-reports',
                label: 'nav.reports',
                href: '/admin/reports',
                icon: BarChart3,
                requires: ['admin.dashboard'],
            },
            {
                key: 'student-reports',
                label: 'nav.documents.studentReports',
                href: '/admin/documents/student-reports',
                icon: BarChart3,
                requires: ['admin.dashboard'],
            },
            {
                key: 'certificates',
                label: 'nav.documents.certificates',
                href: '/admin/documents/certificates',
                icon: Award,
                requires: ['admin.dashboard'],
            },
        ],
    },
    {
        key: 'website',
        label: 'nav.group.website',
        icon: Globe,
        items: [
            {
                key: 'homepage',
                label: 'nav.homepage',
                href: '/admin/homepage',
                icon: Globe,
                requires: ['homepage.manage'],
            },
        ],
    },
    {
        key: 'settings',
        label: 'nav.group.administration',
        icon: Palette,
        items: [
            {
                key: 'branding',
                label: 'nav.settings',
                href: adminSettings.url(),
                icon: Palette,
                requires: ['branding.update'],
            },
            {
                key: 'branches',
                label: 'nav.branches',
                href: '/admin/branches',
                icon: Building2,
                requires: ['branches.manage'],
            },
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
                requires: ['registrations.review'],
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
                key: 'profile',
                label: 'nav.profile',
                href: profileEdit.url(),
                icon: UserRound,
                requires: [
                    'admin.dashboard',
                    'staff.dashboard',
                    'parent.dashboard',
                    'fees.view',
                    'syllabus.operator',
                    'platform.manage',
                ],
            },
            {
                key: 'offline-mode',
                label: 'nav.offlineMode',
                href: '/offline/setup',
                icon: CloudDownload,
                requires: ['offline.prepare'],
            },
            {
                key: 'platform',
                label: 'nav.group.platform',
                href: platformHome.url(),
                icon: ShieldCheck,
                requires: ['platform.manage'],
            },
        ],
    },
];

/** The platform owner's own menu, shown on /platform pages. */
const PLATFORM_GROUPS: NavGroup[] = [
    {
        key: 'platform',
        label: 'nav.group.platform',
        icon: ShieldCheck,
        items: [
            {
                key: 'platform-home',
                label: 'nav.platformHome',
                href: platformHome.url(),
                icon: LayoutDashboard,
                requires: ['platform.manage'],
                exact: true,
            },
            {
                key: 'madrasas',
                label: 'nav.madrasas',
                href: platformMadrasas.url(),
                icon: Building2,
                requires: ['platform.manage'],
            },
            {
                key: 'plans',
                label: 'nav.plans',
                href: platformPlans.url(),
                icon: Wallet,
                requires: ['platform.manage'],
            },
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
                key: 'profile',
                label: 'nav.profile',
                href: profileEdit.url(),
                icon: UserRound,
                requires: [
                    'admin.dashboard',
                    'staff.dashboard',
                    'parent.dashboard',
                    'fees.view',
                    'syllabus.operator',
                    'platform.manage',
                ],
            },
            {
                key: 'back-to-madrasa',
                label: 'nav.backToMadrasa',
                href: '/dashboard',
                icon: LayoutDashboard,
                requires: ['madrasa.member'],
            },
        ],
    },
];

export function buildNavigation(
    can: Partial<Record<Permission, boolean>>,
    url = '',
): NavGroup[] {
    const seen = new Set<string>();
    const platform =
        can['platform.manage'] &&
        (url.startsWith('/platform') || !can['madrasa.member']);

    return (platform ? PLATFORM_GROUPS : GROUPS)
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => {
                if (!item.requires.some((permission) => can[permission]))
                    return false;
                if (seen.has(item.href)) return false;
                seen.add(item.href);
                return true;
            }),
        }))
        .filter((group) => group.items.length > 0);
}

export function homeHref(can: Partial<Record<Permission, boolean>>): string {
    if (can['admin.dashboard']) return adminDashboard.url();
    if (can['staff.dashboard']) return staffDashboardUrl;
    if (can['student.portal']) return studentDashboard.url();
    if (can['parent.dashboard']) return parentDashboard.url();
    if (can['fees.view']) return adminFees.url();
    if (can['platform.manage']) return platformHome.url();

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

    const matched = (item.match ?? []).some(
        (m) => currentPath === m || currentPath.startsWith(`${m}/`),
    );

    // An exact item has other items below its own address.
    if (item.exact) {
        return currentPath === itemPath || matched;
    }

    return (
        currentPath === itemPath ||
        matched ||
        currentPath.startsWith(`${itemPath}/`)
    );
}
