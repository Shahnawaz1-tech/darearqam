import {
    // ArrowLeftRight, // hidden menu entries
    ArrowUpCircle,
    Award,
    Banknote,
    BarChart3,
    // BedDouble, // hidden menu entries
    Bell,
    BellRing,
    BookMarked,
    BookOpen,
    BookOpenCheck,
    BookText,
    Building2,
    CalendarCheck,
    CalendarClock,
    CalendarDays,
    CalendarOff,
    ChartNoAxesColumn,
    ChartPie,
    ClipboardCheck,
    ClipboardList,
    ClipboardPen,
    CloudDownload,
    FileBadge,
    FileClock,
    FileText,
    FolderOpen,
    Gauge,
    Globe,
    GraduationCap,
    HandCoins,
    HeartHandshake,
    IdCard,
    Inbox,
    Landmark,
    Layers,
    LayoutDashboard,
    // Library, // hidden menu entries
    ListX,
    Mail,
    Medal,
    Megaphone,
    MessageCircle,
    MessageSquareText,
    MessageSquareWarning,
    Network,
    NotebookPen,
    Palette,
    Receipt,
    ReceiptText,
    ScanLine,
    School,
    Send,
    ScrollText,
    Server,
    Settings,
    Settings2,
    ShieldCheck,
    SlidersHorizontal,
    Target,
    TrendingUp,
    UserCheck,
    UserPlus,
    UserRound,
    UserRoundCog,
    Users,
    UsersRound,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { TranslationKey } from '@/lib/i18n';
import type { Permission } from '@/types';
import { dashboard as adminDashboard } from '@/routes/admin';
import { create as adminAdmission } from '@/routes/admin/admission';
import { index as adminAdmissionApplications } from '@/routes/admin/admission-applications';
import { index as adminAdmissionSettings } from '@/routes/admin/admission-settings';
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
// import { index as hostelIndex } from '@/routes/hostel';
// import { index as libraryIndex } from '@/routes/library';
// import { index as libraryLoans } from '@/routes/library/loans';
// import { hostel as myHostel, library as myLibrary } from '@/routes/my';
// import { index as adminHifz } from '@/routes/admin/hifz';
import { index as adminNotices } from '@/routes/admin/notices';
import {
    edit as madrasaDetails,
    index as adminSettings,
} from '@/routes/admin/settings';
import { index as madrasaPlan } from '@/routes/admin/plan';
import { index as adminStaff } from '@/routes/admin/staff';
import { index as adminStudents } from '@/routes/admin/students';
import { index as adminUsers } from '@/routes/admin/users';
import { index as userApprovals } from '@/routes/admin/user-approvals';
import { dashboard as parentDashboard } from '@/routes/parent';
import {
    activity as platformActivity,
    home as platformHome,
    server as platformServer,
} from '@/routes/platform';
import { index as platformDemoRequests } from '@/routes/platform/demo-requests';
import { index as platformDomains } from '@/routes/platform/domains';
import { index as platformInvoices } from '@/routes/platform/invoices';
import { index as platformMadrasas } from '@/routes/platform/madrasas';
import { index as platformPayments } from '@/routes/platform/payments';
import { index as platformPlans } from '@/routes/platform/plans';
import { index as platformReports } from '@/routes/platform/reports';
import { edit as platformSite } from '@/routes/platform/site';
import { index as platformStaff } from '@/routes/platform/staff';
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
import {
    notices as teacherNotices,
    performance as teacherPerformance,
} from '@/routes/teacher';
import { index as teacherClasses } from '@/routes/teacher/classes';
import { index as teacherHifz } from '@/routes/teacher/hifz';
import { index as teacherSubjects } from '@/routes/teacher/subjects';

export interface NavLink {
    key: string;
    label: TranslationKey;
    href: string;
    icon: LucideIcon;
    /** A small heading inside a long group. Neighbours with the same one stand together. */
    part?: TranslationKey;
    /** Any one of these is enough. */
    requires: Permission[];
    /** Other addresses that belong to this item. */
    match?: string[];
    /** Place in the phone's bottom bar. The lowest three a person may open are shown. */
    tab?: number;
    /** A shorter name for that bar, where a long one would be cut off. */
    tabLabel?: TranslationKey;
    /** How many wait there for an answer. Counted by the server for each page. */
    waiting?: number;
}

export interface NavGroup {
    key: string;
    label: TranslationKey;
    icon: LucideIcon;
    items: NavLink[];
}

const staffDashboardUrl = staffDashboard.url();

/**
 * The only list of menu links. The sidebar, the phone drawer, the bottom bar
 * and the breadcrumb all read it through useNavigation().
 */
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
                match: ['/parent/children'],
            },
        ],
    },
    {
        key: 'students',
        label: 'nav.group.studentLifecycle',
        icon: GraduationCap,
        items: [
            {
                key: 'students',
                label: 'nav.students',
                href: adminStudents.url(),
                icon: GraduationCap,
                requires: ['students.view'],
                tab: 1,
            },
            {
                key: 'admission-dashboard',
                label: 'nav.admissionDashboard',
                href: adminAdmissionDashboard.url(),
                icon: Gauge,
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
                icon: UserPlus,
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
                key: 'enrollments',
                label: 'academics.enrollment',
                href: '/admin/enrollments',
                icon: UserCheck,
                requires: ['classes.view'],
            },
            {
                key: 'promotions',
                label: 'academics.promotion',
                href: '/admin/promotions',
                icon: ArrowUpCircle,
                requires: ['classes.view'],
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
                icon: ChartPie,
                requires: ['classes.view'],
            },
            {
                key: 'teacher-classes',
                label: 'nav.myClasses',
                href: teacherClasses.url(),
                icon: School,
                requires: ['staff.dashboard'],
                tab: 2,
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
                key: 'teacher-timetable',
                label: 'nav.timetable',
                href: '/teacher/timetable',
                icon: CalendarClock,
                requires: ['staff.dashboard'],
            },
            {
                key: 'student-timetable',
                label: 'nav.timetable',
                href: studentTimetable.url(),
                icon: CalendarClock,
                requires: ['student.portal'],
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
                tab: 2,
            },
            {
                key: 'syllabus-admin',
                label: 'nav.syllabusCoverage',
                href: '/admin/syllabus',
                icon: Target,
                requires: ['syllabus.admin'],
            },
            {
                key: 'syllabus-teacher',
                label: 'nav.mySyllabus',
                href: '/teacher/syllabus',
                icon: Target,
                requires: ['syllabus.teacher'],
            },
            {
                key: 'syllabus-operator',
                label: 'nav.syllabusEntry',
                href: '/operator/syllabus',
                icon: Target,
                requires: ['syllabus.operator'],
                tab: 1,
            },
        ],
    },
    {
        key: 'classwork',
        label: 'nav.group.classwork',
        icon: NotebookPen,
        items: [
            {
                key: 'homework',
                label: 'nav.homework',
                href: '/admin/homework',
                icon: BookOpenCheck,
                requires: ['classes.view'],
            },
            {
                key: 'teacher-homework',
                label: 'nav.homework',
                href: '/teacher/homework',
                icon: BookOpenCheck,
                requires: ['staff.dashboard'],
                tab: 3,
            },
            {
                key: 'student-homework',
                label: 'nav.homework',
                href: studentHomework.url(),
                icon: BookOpenCheck,
                requires: ['student.portal'],
                tab: 2,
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
                key: 'student-remarks',
                label: 'remarks.title',
                href: '/student/remarks',
                icon: MessageSquareText,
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
        key: 'attendance',
        label: 'nav.group.operations',
        icon: CalendarCheck,
        items: [
            {
                key: 'admin-attendance',
                label: 'nav.dailyAttendance',
                href: adminAttendance.url(),
                icon: CalendarCheck,
                requires: ['attendance.view'],
                tab: 2,
                tabLabel: 'nav.attendance',
            },
            {
                key: 'attendance-dashboard',
                label: 'nav.attendanceDashboard',
                href: '/admin/attendance/dashboard',
                icon: ChartNoAxesColumn,
                requires: ['attendance.view'],
            },
            {
                key: 'attendance-parent-reports',
                label: 'nav.parentReports',
                href: '/admin/attendance/parent-reports',
                icon: Send,
                requires: ['attendance.view'],
            },
            {
                key: 'teacher-attendance',
                label: 'nav.dailyAttendance',
                href: '/teacher/attendance',
                icon: CalendarCheck,
                requires: ['staff.dashboard'],
                tab: 1,
                tabLabel: 'nav.attendance',
            },
            {
                key: 'student-attendance',
                label: 'nav.dailyAttendance',
                href: studentAttendance.url(),
                icon: CalendarCheck,
                requires: ['student.portal'],
                tab: 1,
                tabLabel: 'nav.attendance',
            },
            {
                key: 'my-attendance',
                label: 'nav.myAttendance',
                href: '/staff/attendance',
                icon: UserCheck,
                requires: ['staff.dashboard'],
            },
            {
                key: 'attendance-scan',
                label: 'nav.attendanceScan',
                href: '/attendance/scan',
                icon: ScanLine,
                requires: ['attendance.scan'],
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
        ],
    },
    {
        key: 'quran',
        label: 'nav.group.quran',
        icon: BookMarked,
        items: [
            // Hidden from the menu for now; /admin/hifz itself still works.
            // {
            //     key: 'admin-hifz',
            //     label: 'nav.hifzDashboard',
            //     href: adminHifz.url(),
            //     icon: BookMarked,
            //     requires: ['admission.manage'],
            // },
            {
                key: 'student-hifz',
                label: 'nav.hifzLog',
                href: '/student/hifz',
                icon: BookMarked,
                requires: ['student.portal'],
            },
            {
                key: 'teacher-hifz',
                label: 'nav.hifzLog',
                href: teacherHifz.url(),
                icon: BookMarked,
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
                key: 'exam-rechecks',
                label: 'exams.rechecks',
                href: '/admin/rechecks',
                icon: MessageSquareWarning,
                requires: ['exams.manage'],
            },
            {
                key: 'teacher-exam-rechecks',
                label: 'exams.rechecks',
                href: '/teacher/rechecks',
                icon: MessageSquareWarning,
                requires: ['exams.teach'],
            },
            {
                key: 'student-results',
                label: 'nav.results',
                href: studentResults.url(),
                icon: Medal,
                requires: ['student.portal'],
            },
            {
                key: 'teacher-performance',
                label: 'nav.subjectPerformance',
                href: teacherPerformance.url(),
                icon: TrendingUp,
                requires: ['staff.dashboard'],
            },
            {
                key: 'wifaq',
                label: 'nav.wifaq',
                href: '/admin/wifaq',
                icon: ScrollText,
                requires: ['exams.manage'],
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
                tab: 4,
            },
            {
                key: 'fee-defaulters',
                label: 'finance.owed.title',
                href: adminDefaulters.url(),
                icon: ListX,
                requires: ['fees.view'],
                tab: 5,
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
                icon: Landmark,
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
                tab: 3,
            },
        ],
    },
    {
        key: 'documents',
        label: 'nav.group.documents',
        icon: FolderOpen,
        items: [
            {
                key: 'id-cards',
                label: 'nav.documents.idCards',
                href: adminIdCards.url(),
                icon: IdCard,
                requires: ['attendance.view'],
                match: ['/admin/documents/id-cards'],
            },
            {
                key: 'result-cards',
                label: 'nav.documents.resultCards',
                href: '/admin/documents/result-cards',
                icon: FileBadge,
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
                icon: Receipt,
                requires: ['admin.dashboard'],
            },
            {
                key: 'student-reports',
                label: 'nav.documents.studentReports',
                href: '/admin/documents/student-reports',
                icon: ClipboardList,
                requires: ['admin.dashboard'],
            },
            {
                key: 'admin-reports',
                label: 'nav.reports',
                href: '/admin/reports',
                icon: BarChart3,
                requires: ['admin.dashboard'],
                tab: 3,
            },
        ],
    },
    // Darul Iqama and Library are hidden from the menu for now; their pages
    // still work. To show them again, uncomment this and the imports above.
    // {
    //     key: 'hostel',
    //     label: 'nav.group.hostel',
    //     icon: BedDouble,
    //     items: [
    //         {
    //             key: 'hostel',
    //             label: 'hostel.title',
    //             href: hostelIndex.url(),
    //             icon: BedDouble,
    //             requires: ['hostel.work'],
    //         },
    //         {
    //             key: 'my-hostel',
    //             label: 'hostel.myTitle',
    //             href: myHostel.url(),
    //             icon: BedDouble,
    //             requires: ['hostel.own'],
    //         },
    //     ],
    // },
    // {
    //     key: 'library',
    //     label: 'nav.group.library',
    //     icon: Library,
    //     items: [
    //         {
    //             key: 'library',
    //             label: 'library.books',
    //             href: libraryIndex.url(),
    //             match: ['/library/books'],
    //             icon: Library,
    //             requires: ['library.work'],
    //         },
    //         {
    //             key: 'library-loans',
    //             label: 'library.loans',
    //             href: libraryLoans.url(),
    //             icon: ArrowLeftRight,
    //             requires: ['library.work'],
    //         },
    //         {
    //             key: 'my-library',
    //             label: 'library.myTitle',
    //             href: myLibrary.url(),
    //             icon: BookOpen,
    //             requires: ['library.own'],
    //         },
    //     ],
    // },
    {
        key: 'communication',
        label: 'nav.group.communication',
        icon: MessageCircle,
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
                href: teacherNotices.url(),
                icon: Megaphone,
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
                icon: Mail,
                requires: ['notices.manage'],
            },
        ],
    },
    {
        key: 'settings',
        label: 'nav.group.administration',
        icon: Settings,
        items: [
            {
                key: 'all-settings',
                label: 'nav.allSettings',
                href: adminSettings.url(),
                icon: SlidersHorizontal,
                requires: ['branding.update'],
            },
            {
                key: 'branding',
                label: 'nav.settings',
                part: 'settingsHome.madrasa',
                href: madrasaDetails.url(),
                icon: School,
                requires: ['branding.update'],
            },
            {
                key: 'branches',
                label: 'nav.branches',
                part: 'settingsHome.madrasa',
                href: '/admin/branches',
                icon: Building2,
                requires: ['branches.manage'],
            },
            {
                key: 'homepage',
                label: 'nav.homepage',
                part: 'settingsHome.madrasa',
                href: '/admin/homepage',
                icon: Globe,
                requires: ['homepage.manage'],
            },
            {
                key: 'madrasa-plan',
                label: 'nav.madrasaPlan',
                part: 'settingsHome.madrasa',
                href: madrasaPlan.url(),
                icon: Wallet,
                requires: ['plan.view'],
            },
            {
                key: 'academic-sessions',
                label: 'nav.academicSessions',
                part: 'academicTabs.setup',
                href: adminAcademicSessions.url(),
                icon: CalendarDays,
                requires: ['sessions.view'],
            },
            {
                key: 'departments',
                label: 'academics.departments',
                part: 'academicTabs.setup',
                href: '/admin/departments',
                icon: Network,
                requires: ['classes.view'],
            },
            {
                key: 'classes',
                label: 'nav.classes',
                part: 'academicTabs.setup',
                href: '/admin/classes',
                icon: School,
                requires: ['classes.view'],
            },
            {
                key: 'sections',
                label: 'nav.sections',
                part: 'academicTabs.setup',
                href: '/admin/sections',
                icon: Layers,
                requires: ['classes.view'],
            },
            {
                key: 'subjects',
                label: 'nav.subjects',
                part: 'academicTabs.setup',
                href: '/admin/subjects',
                icon: BookOpen,
                requires: ['classes.view'],
            },
            {
                key: 'teacher-assignments',
                label: 'nav.teacherAssignments',
                part: 'academicTabs.setup',
                href: '/admin/teacher-assignments',
                icon: UserRoundCog,
                requires: ['classes.view'],
            },
            {
                key: 'timetable',
                label: 'nav.classTimetable',
                part: 'academicTabs.setup',
                href: '/admin/timetable',
                icon: CalendarClock,
                requires: ['classes.view'],
            },
            {
                key: 'exam-timetable',
                label: 'nav.examTimetable',
                part: 'academicTabs.setup',
                href: '/admin/exam-timetable',
                icon: FileClock,
                requires: ['exams.manage'],
            },
            {
                key: 'admission-settings',
                label: 'academicTabs.admissionSettings',
                part: 'nav.moreSettings',
                href: adminAdmissionSettings.url(),
                icon: ClipboardPen,
                requires: ['admission.manage'],
            },
            {
                key: 'attendance-alerts',
                label: 'nav.attendanceAlerts',
                part: 'nav.moreSettings',
                href: '/admin/settings/attendance-alerts',
                icon: BellRing,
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
                key: 'users',
                label: 'nav.users',
                href: adminUsers.url(),
                icon: UsersRound,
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
                    'platform.view',
                ],
                match: ['/settings'],
                tab: 9,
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
                label: 'nav.myIdCard',
                href: studentIdCard.url(),
                icon: IdCard,
                requires: ['student.portal'],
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
                requires: ['platform.view'],
            },
        ],
    },
];

/** The menu of the platform's own people, shown on /platform pages. */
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
                requires: ['platform.view'],
            },
            {
                key: 'madrasas',
                label: 'nav.madrasas',
                href: platformMadrasas.url(),
                icon: Building2,
                requires: ['platform.view'],
            },
            {
                key: 'plans',
                label: 'nav.plans',
                href: platformPlans.url(),
                icon: Wallet,
                requires: ['platform.manage'],
            },
            {
                key: 'plan-invoices',
                label: 'nav.planInvoices',
                href: platformInvoices.url(),
                icon: FileText,
                requires: ['platform.money'],
            },
            {
                key: 'plan-payments',
                label: 'nav.planPayments',
                href: platformPayments.url(),
                match: ['/platform/payment-accounts'],
                icon: Receipt,
                requires: ['platform.money'],
            },
            {
                key: 'plan-reports',
                label: 'nav.planReports',
                href: platformReports.url(),
                icon: ChartNoAxesColumn,
                requires: ['platform.money'],
            },
            {
                key: 'demo-requests',
                label: 'nav.demoRequests',
                href: platformDemoRequests.url(),
                icon: MessageCircle,
                requires: ['platform.help'],
            },
            {
                key: 'website-content',
                label: 'nav.websiteContent',
                href: platformSite.url(),
                icon: Palette,
                requires: ['platform.manage'],
            },
            {
                key: 'platform-domains',
                label: 'nav.platformDomains',
                href: platformDomains.url(),
                icon: Globe,
                requires: ['platform.manage'],
            },
            {
                key: 'platform-staff',
                label: 'nav.platformStaff',
                href: platformStaff.url(),
                icon: UserRoundCog,
                requires: ['platform.manage'],
            },
            {
                key: 'platform-activity',
                label: 'nav.platformActivity',
                href: platformActivity.url(),
                icon: ScrollText,
                requires: ['platform.manage'],
            },
            {
                key: 'platform-server',
                label: 'nav.platformServer',
                href: platformServer.url(),
                icon: Server,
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
                    'platform.view',
                ],
                match: ['/settings'],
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

/** The small heading above this item, when it begins another part of its group. */
export const partAbove = (
    items: NavLink[],
    index: number,
): TranslationKey | undefined =>
    items[index].part === items[index - 1]?.part
        ? undefined
        : items[index].part;

/** What this person may open. A group with nothing in it is left out. */
export function buildNavigation(
    can: Partial<Record<Permission, boolean>>,
    url = '',
): NavGroup[] {
    const platform =
        can['platform.view'] &&
        (url.startsWith('/platform') || !can['madrasa.member']);

    return (platform ? PLATFORM_GROUPS : GROUPS)
        .map((group) => ({
            ...group,
            items: group.items.filter((item) =>
                item.requires.some((permission) => can[permission]),
            ),
        }))
        .filter((group) => group.items.length > 0);
}

export function homeHref(can: Partial<Record<Permission, boolean>>): string {
    if (can['admin.dashboard']) return adminDashboard.url();
    if (can['staff.dashboard']) return staffDashboardUrl;
    if (can['student.portal']) return studentDashboard.url();
    if (can['parent.dashboard']) return parentDashboard.url();
    if (can['fees.view']) return adminFees.url();
    if (can['platform.view']) return platformHome.url();

    return '/dashboard';
}

/** How closely an item fits the address: 0 is not at all, more is closer. */
function closeness(item: NavLink, url: string): number {
    const path = url.split(/[?#]/)[0].replace(/(.)\/+$/, '$1');

    return Math.max(
        0,
        ...[item.href, ...(item.match ?? [])]
            .filter((own) => path === own || path.startsWith(`${own}/`))
            .map((own) => own.length),
    );
}

/**
 * The one item the open page belongs to. Several can fit an address, such as
 * "Branding" and "Attendance alerts" on /admin/settings/attendance-alerts;
 * the closest wins, so two items are never marked together.
 */
export function findActiveNavItem(
    groups: NavGroup[],
    url: string,
): { group: NavGroup; item: NavLink } | null {
    let best: { group: NavGroup; item: NavLink } | null = null;
    let most = 0;

    for (const group of groups) {
        for (const item of group.items) {
            const fit = closeness(item, url);
            if (fit > most) {
                most = fit;
                best = { group, item };
            }
        }
    }

    return best;
}

/**
 * One step up from the open page: a page inside an item leads to the item, an
 * item to the first page of its group, and that one to the start page. Null on
 * the start page itself. The label is the page it leads to.
 */
export function stepBack(
    active: { group: NavGroup; item: NavLink },
    url: string,
    home: string,
): Pick<NavLink, 'href' | 'label'> | null {
    const path = url.split(/[?#]/)[0].replace(/(.)\/+$/, '$1');
    const first = active.group.items[0];

    if (path === home) return null;
    if (path !== active.item.href) return active.item;
    if (path !== first.href) return first;

    return { href: home, label: 'nav.dashboard' };
}
