import { useSyncExternalStore } from 'react';

/**
 * Lightweight i18n for the app shell, admin dashboard and auth screens.
 *
 * - Shares the `lang` localStorage key already used by the student, teacher and
 *   welcome pages, so the chosen language follows the user everywhere.
 * - Mirrors the choice into a `lang` cookie so Laravel (SetLocale middleware)
 *   returns validation and auth messages in the same language.
 * - Applies <html lang/dir> so Urdu renders right-to-left.
 */

export type Locale = 'en' | 'ur';

export const LOCALES: { value: Locale; label: string; native: string }[] = [
    { value: 'en', label: 'English', native: 'English' },
    { value: 'ur', label: 'Urdu', native: 'اردو' },
];

const en = {
    // Brand
    'brand.name': 'Madrasa Dar-e-Arqam',
    'brand.place': 'Gurguri',
    'brand.tagline': 'Educating today, leading tomorrow',

    // Navigation groups
    'nav.group.overview': 'Overview',
    'nav.group.academics': 'Academics',
    'nav.group.people': 'People',
    'nav.group.finance': 'Finance',
    'nav.group.communication': 'Communication',
    'nav.group.administration': 'Administration',
    'nav.group.myLearning': 'My learning',
    'nav.group.account': 'Account',
    'nav.group.teaching': 'Teaching',

    // Navigation items
    'nav.dashboard': 'Dashboard',
    'nav.students': 'Students',
    'nav.classes': 'Classes',
    'nav.teachers': 'Teachers & staff',
    'nav.users': 'Users',
    'nav.attendance': 'Attendance',
    'nav.fees': 'Fees',
    'nav.notices': 'Notices',
    'nav.settings': 'Branding',
    'nav.profile': 'Profile',
    'nav.courses': 'My courses',
    'nav.timetable': 'Timetable',
    'nav.homework': 'Homework',
    'nav.results': 'Results',
    'nav.myClasses': 'My classes',
    'nav.classDiary': 'Class diary',
    'nav.leaveRequests': 'Leave requests',
    'nav.messages': 'Messages',
    'nav.hifzLog': 'Hifz log',
    'nav.library': 'Library',
    'nav.announcements': 'Announcements',
    'nav.children': 'My children',

    // Header
    'header.search': 'Search students, classes…',
    'header.notifications': 'Notifications',
    'header.toLight': 'Switch to light mode',
    'header.toDark': 'Switch to dark mode',
    'header.language': 'Language',
    'header.live': 'Live',
    'header.profileMenu': 'Profile menu',
    'header.home': 'Home',

    // Roles
    'role.owner': 'Owner',
    'role.admin': 'Administrator',
    'role.branch_admin': 'Branch admin',
    'role.accountant': 'Accountant',
    'role.staff': 'Teacher',
    'role.member': 'Staff',
    'role.student': 'Student',
    'role.parent': 'Parent',

    // Dashboard
    'dash.welcome': 'Welcome back',
    'dash.title': 'Overview',
    'dash.subtitle': 'Current figures for your madrasa.',
    'dash.branchSubtitle': 'Current figures for your branch.',
    'dash.addStudent': 'Add Student',
    'dash.totalStudents': 'Total students',
    'dash.activeStudents': 'Active students',
    'dash.teachers': 'Teachers',
    'dash.classes': 'Active classes',
    'dash.presentToday': 'Present today',
    'dash.absentToday': 'Absent today',
    'dash.feesCollected': 'Fees collected',
    'dash.overdueFees': 'Overdue fees',
    'dash.newThisMonth': '+{n} admitted this month',
    'dash.vsLastMonth': '{sign}{n}% vs last month',
    'dash.ofTotal': '{n}% of all students',
    'dash.pending': '{n} pending admission',
    'dash.lateToday': '{n} late',
    'dash.attendanceRate': '{n}% attendance rate',
    'dash.notMarked': 'Attendance not marked yet',
    'dash.ofDue': 'of {n} due this month',
    'dash.overdueHint': 'past due date',
    'dash.sections': '{n} sections',
    'dash.branches': '{n} branches',
    'dash.attendanceTrend': 'Attendance — last 7 days',
    'dash.noAttendance': 'No attendance recorded in the last 7 days.',
    'dash.recorded': '{n} records',
    'dash.studentsOverview': 'Students overview',
    'dash.active': 'Active',
    'dash.inactive': 'Inactive',
    'dash.total': 'Total',
    'dash.recentActivity': 'Recent activity',
    'dash.noActivity': 'No recent activity.',
    'dash.quickLinks': 'Quick links',
    'dash.viewAll': 'View all',

    // Common
    'common.cancel': 'Cancel',
    'common.save': 'Save',
    'common.loading': 'Loading…',

    // Auth
    'auth.login.title': 'Welcome back',
    'auth.login.description': 'Sign in to your Dar-e-Arqam account.',
    'auth.register.title': 'Create an account',
    'auth.register.description': 'Register a parent account to stay connected with your child’s learning.',
    'auth.forgot.title': 'Forgot your password?',
    'auth.forgot.description': 'Enter your email and we will send you a reset link.',
    'auth.reset.title': 'Set a new password',
    'auth.reset.description': 'Choose a strong password you have not used before.',
    'auth.verify.title': 'Verify your email',
    'auth.verify.description': 'We sent a verification link to your email address.',
    'auth.email': 'Email address',
    'auth.emailPlaceholder': 'you@example.com',
    'auth.password': 'Password',
    'auth.passwordPlaceholder': 'Enter your password',
    'auth.newPassword': 'New password',
    'auth.confirmPassword': 'Confirm password',
    'auth.confirmPlaceholder': 'Re-enter your password',
    'auth.name': 'Full name',
    'auth.namePlaceholder': 'Your full name',
    'auth.phone': 'Mobile number',
    'auth.remember': 'Remember me',
    'auth.forgotLink': 'Forgot password?',
    'auth.signIn': 'Sign in',
    'auth.signingIn': 'Signing in…',
    'auth.signUp': 'Create account',
    'auth.creating': 'Creating account…',
    'auth.noAccount': "Don't have an account?",
    'auth.haveAccount': 'Already have an account?',
    'auth.sendLink': 'Email reset link',
    'auth.sending': 'Sending…',
    'auth.backToLogin': 'Back to sign in',
    'auth.resetPassword': 'Reset password',
    'auth.resetting': 'Saving…',
    'auth.resend': 'Resend verification email',
    'auth.logout': 'Log out',
    'auth.verifySent': 'A new verification link has been sent to your email address.',
    'auth.showPassword': 'Show password',
    'auth.hidePassword': 'Hide password',
    'auth.panelTitle': 'One place for your whole madrasa',
    'auth.panelBody': 'Admissions, attendance, Hifz progress, exams and fees, together for administrators, teachers, students and parents.',
    'auth.feature.students': 'Student records and admissions',
    'auth.feature.attendance': 'Daily attendance and Hifz diary',
    'auth.feature.fees': 'Fee collection and receipts',
    'auth.feature.secure': 'Private, role-based access',
    'auth.rights': 'All rights reserved.',
    'auth.parentName': 'Parent / guardian name',
    'auth.phoneOptional': 'Phone number (optional)',
    'auth.registerNote': 'The school will review your registration before activating your account.',
    'auth.accountType': 'Account type',
    'auth.chooseAccountType': 'Choose an account type',
    'auth.roleStudent': 'Student',
    'auth.roleParent': 'Parent',
    'auth.roleTeacher': 'Teacher',
    'auth.roleStaff': 'Staff',
    'auth.school': 'School / madrasa',
    'auth.chooseSchool': 'Choose your school',
    'auth.noSchools': 'Online registration is not available yet',
    'auth.createPlaceholder': 'Create a password',
    'auth.pending.title': 'Parent account review',
    'auth.pending.description': 'Your parent account has been submitted for review.',
    'auth.pending.heading': 'Your account is awaiting review',
    'auth.pending.body': 'The madrasa office will review your details and link your account to your child’s student record. Your dashboard will be available once this is done.',
    'auth.homeLink': 'Back to website',

    // Settings
    'settings.title': 'Settings',
    'settings.description': 'Manage your profile and account settings',
    'settings.tab.profile': 'Profile',
    'settings.tab.security': 'Security',
    'settings.tab.appearance': 'Appearance',
    'settings.security.pageTitle': 'Security settings',
    'settings.security.heading': 'Update password',
    'settings.security.description': 'Use a long, random password to keep your account secure.',
    'settings.security.current': 'Current password',
    'settings.security.new': 'New password',
    'settings.security.confirm': 'Confirm password',
    'settings.security.saving': 'Saving…',
    'settings.security.saved': 'Password updated.',
    'settings.appearance.pageTitle': 'Appearance settings',
    'settings.appearance.description': 'Choose how the app looks on this device.',
    'settings.appearance.light': 'Light',
    'settings.appearance.dark': 'Dark',
    'settings.appearance.system': 'System',
} as const;

export type TranslationKey = keyof typeof en;

const ur: Record<TranslationKey, string> = {
    'brand.name': 'مدرسہ دارِ ارقم',
    'brand.place': 'گرگری',
    'brand.tagline': 'آج کی تعلیم، کل کی قیادت',

    'nav.group.overview': 'جائزہ',
    'nav.group.academics': 'تعلیم',
    'nav.group.people': 'افراد',
    'nav.group.finance': 'مالیات',
    'nav.group.communication': 'رابطہ',
    'nav.group.administration': 'انتظام',
    'nav.group.myLearning': 'میری تعلیم',
    'nav.group.account': 'اکاؤنٹ',
    'nav.group.teaching': 'تدریس',

    'nav.dashboard': 'ڈیش بورڈ',
    'nav.students': 'طلبہ',
    'nav.classes': 'کلاسیں',
    'nav.teachers': 'اساتذہ اور عملہ',
    'nav.users': 'صارفین',
    'nav.attendance': 'حاضری',
    'nav.fees': 'فیس',
    'nav.notices': 'اعلانات',
    'nav.settings': 'برانڈنگ',
    'nav.profile': 'پروفائل',
    'nav.courses': 'میرے کورس',
    'nav.timetable': 'ٹائم ٹیبل',
    'nav.homework': 'ہوم ورک',
    'nav.results': 'نتائج',
    'nav.myClasses': 'میری کلاسیں',
    'nav.classDiary': 'کلاس ڈائری',
    'nav.leaveRequests': 'چھٹی کی درخواستیں',
    'nav.messages': 'پیغامات',
    'nav.hifzLog': 'حفظ ڈائری',
    'nav.library': 'لائبریری',
    'nav.announcements': 'اعلانات',
    'nav.children': 'میرے بچے',

    'header.search': 'طلبہ، کلاسیں تلاش کریں…',
    'header.notifications': 'اطلاعات',
    'header.toLight': 'لائٹ موڈ',
    'header.toDark': 'ڈارک موڈ',
    'header.language': 'زبان',
    'header.live': 'براہِ راست',
    'header.profileMenu': 'پروفائل مینو',
    'header.home': 'ہوم',

    'role.owner': 'مالک',
    'role.admin': 'منتظم',
    'role.branch_admin': 'برانچ منتظم',
    'role.accountant': 'اکاؤنٹنٹ',
    'role.staff': 'استاد',
    'role.member': 'عملہ',
    'role.student': 'طالب علم',
    'role.parent': 'والدین',

    'dash.welcome': 'خوش آمدید',
    'dash.title': 'جائزہ',
    'dash.subtitle': 'آپ کے مدرسے کے تازہ اعداد و شمار۔',
    'dash.branchSubtitle': 'آپ کی برانچ کے تازہ اعداد و شمار۔',
    'dash.addStudent': 'طالب علم شامل کریں',
    'dash.totalStudents': 'کل طلبہ',
    'dash.activeStudents': 'فعال طلبہ',
    'dash.teachers': 'اساتذہ',
    'dash.classes': 'فعال کلاسیں',
    'dash.presentToday': 'آج حاضر',
    'dash.absentToday': 'آج غیر حاضر',
    'dash.feesCollected': 'وصول شدہ فیس',
    'dash.overdueFees': 'واجب الادا فیس',
    'dash.newThisMonth': 'اس ماہ +{n} داخلے',
    'dash.vsLastMonth': 'پچھلے ماہ سے {sign}{n}%',
    'dash.ofTotal': 'کل طلبہ کا {n}%',
    'dash.pending': '{n} داخلے زیر التوا',
    'dash.lateToday': '{n} تاخیر سے',
    'dash.attendanceRate': 'حاضری کی شرح {n}%',
    'dash.notMarked': 'ابھی حاضری درج نہیں ہوئی',
    'dash.ofDue': 'اس ماہ کے {n} میں سے',
    'dash.overdueHint': 'آخری تاریخ گزر چکی',
    'dash.sections': '{n} سیکشن',
    'dash.branches': '{n} برانچیں',
    'dash.attendanceTrend': 'حاضری — گزشتہ 7 دن',
    'dash.noAttendance': 'گزشتہ 7 دنوں میں کوئی حاضری درج نہیں۔',
    'dash.recorded': '{n} اندراج',
    'dash.studentsOverview': 'طلبہ کا جائزہ',
    'dash.active': 'فعال',
    'dash.inactive': 'غیر فعال',
    'dash.total': 'کل',
    'dash.recentActivity': 'حالیہ سرگرمی',
    'dash.noActivity': 'کوئی حالیہ سرگرمی نہیں۔',
    'dash.quickLinks': 'فوری روابط',
    'dash.viewAll': 'سب دیکھیں',

    'common.cancel': 'منسوخ',
    'common.save': 'محفوظ کریں',
    'common.loading': 'لوڈ ہو رہا ہے…',

    'auth.login.title': 'خوش آمدید',
    'auth.login.description': 'اپنے دارِ ارقم اکاؤنٹ میں سائن اِن کریں۔',
    'auth.register.title': 'نیا اکاؤنٹ بنائیں',
    'auth.register.description': 'اپنے بچے کی تعلیم سے جڑے رہنے کے لیے والدین اکاؤنٹ رجسٹر کریں۔',
    'auth.forgot.title': 'پاس ورڈ بھول گئے؟',
    'auth.forgot.description': 'اپنا ای میل درج کریں، ہم ری سیٹ لنک بھیج دیں گے۔',
    'auth.reset.title': 'نیا پاس ورڈ مقرر کریں',
    'auth.reset.description': 'ایسا مضبوط پاس ورڈ منتخب کریں جو پہلے استعمال نہ ہوا ہو۔',
    'auth.verify.title': 'اپنا ای میل تصدیق کریں',
    'auth.verify.description': 'ہم نے آپ کے ای میل پر تصدیقی لنک بھیجا ہے۔',
    'auth.email': 'ای میل',
    'auth.emailPlaceholder': 'you@example.com',
    'auth.password': 'پاس ورڈ',
    'auth.passwordPlaceholder': 'اپنا پاس ورڈ درج کریں',
    'auth.newPassword': 'نیا پاس ورڈ',
    'auth.confirmPassword': 'پاس ورڈ کی تصدیق',
    'auth.confirmPlaceholder': 'پاس ورڈ دوبارہ درج کریں',
    'auth.name': 'پورا نام',
    'auth.namePlaceholder': 'آپ کا پورا نام',
    'auth.phone': 'موبائل نمبر',
    'auth.remember': 'مجھے یاد رکھیں',
    'auth.forgotLink': 'پاس ورڈ بھول گئے؟',
    'auth.signIn': 'سائن اِن',
    'auth.signingIn': 'سائن اِن ہو رہا ہے…',
    'auth.signUp': 'اکاؤنٹ بنائیں',
    'auth.creating': 'اکاؤنٹ بن رہا ہے…',
    'auth.noAccount': 'اکاؤنٹ نہیں ہے؟',
    'auth.haveAccount': 'پہلے سے اکاؤنٹ ہے؟',
    'auth.sendLink': 'ری سیٹ لنک بھیجیں',
    'auth.sending': 'بھیجا جا رہا ہے…',
    'auth.backToLogin': 'سائن اِن پر واپس',
    'auth.resetPassword': 'پاس ورڈ ری سیٹ کریں',
    'auth.resetting': 'محفوظ ہو رہا ہے…',
    'auth.resend': 'تصدیقی ای میل دوبارہ بھیجیں',
    'auth.logout': 'لاگ آؤٹ',
    'auth.verifySent': 'نیا تصدیقی لنک آپ کے ای میل پر بھیج دیا گیا ہے۔',
    'auth.showPassword': 'پاس ورڈ دکھائیں',
    'auth.hidePassword': 'پاس ورڈ چھپائیں',
    'auth.panelTitle': 'پورا مدرسہ، ایک جگہ',
    'auth.panelBody': 'داخلے، حاضری، حفظ کی پیش رفت، امتحانات اور فیس — منتظمین، اساتذہ، طلبہ اور والدین کے لیے یکجا۔',
    'auth.feature.students': 'طلبہ کا ریکارڈ اور داخلے',
    'auth.feature.attendance': 'روزانہ حاضری اور حفظ ڈائری',
    'auth.feature.fees': 'فیس کی وصولی اور رسیدیں',
    'auth.feature.secure': 'محفوظ، کردار کے مطابق رسائی',
    'auth.rights': 'جملہ حقوق محفوظ ہیں۔',
    'auth.parentName': 'والد / سرپرست کا نام',
    'auth.phoneOptional': 'فون نمبر (اختیاری)',
    'auth.registerNote': 'مدرسہ آپ کا اکاؤنٹ فعال کرنے سے پہلے رجسٹریشن کا جائزہ لے گا۔',
    'auth.accountType': 'اکاؤنٹ کی قسم',
    'auth.chooseAccountType': 'اکاؤنٹ کی قسم منتخب کریں',
    'auth.roleStudent': 'طالب علم',
    'auth.roleParent': 'والدین',
    'auth.roleTeacher': 'استاد',
    'auth.roleStaff': 'عملہ',
    'auth.school': 'مدرسہ',
    'auth.chooseSchool': 'اپنا مدرسہ منتخب کریں',
    'auth.noSchools': 'آن لائن رجسٹریشن فی الحال دستیاب نہیں',
    'auth.createPlaceholder': 'پاس ورڈ بنائیں',
    'auth.pending.title': 'والدین اکاؤنٹ کا جائزہ',
    'auth.pending.description': 'آپ کا والدین اکاؤنٹ جائزے کے لیے جمع ہو گیا ہے۔',
    'auth.pending.heading': 'آپ کا اکاؤنٹ جائزے کا منتظر ہے',
    'auth.pending.body': 'مدرسہ دفتر آپ کی تفصیلات کا جائزہ لے کر آپ کا اکاؤنٹ آپ کے بچے کے ریکارڈ سے منسلک کرے گا۔ اس کے بعد آپ کا ڈیش بورڈ دستیاب ہو گا۔',
    'auth.homeLink': 'ویب سائٹ پر واپس',

    'settings.title': 'ترتیبات',
    'settings.description': 'اپنی پروفائل اور اکاؤنٹ کی ترتیبات کا انتظام کریں',
    'settings.tab.profile': 'پروفائل',
    'settings.tab.security': 'سیکیورٹی',
    'settings.tab.appearance': 'ظاہری شکل',
    'settings.security.pageTitle': 'سیکیورٹی کی ترتیبات',
    'settings.security.heading': 'پاس ورڈ تبدیل کریں',
    'settings.security.description': 'اپنے اکاؤنٹ کو محفوظ رکھنے کے لیے لمبا اور منفرد پاس ورڈ استعمال کریں۔',
    'settings.security.current': 'موجودہ پاس ورڈ',
    'settings.security.new': 'نیا پاس ورڈ',
    'settings.security.confirm': 'پاس ورڈ کی تصدیق',
    'settings.security.saving': 'محفوظ ہو رہا ہے…',
    'settings.security.saved': 'پاس ورڈ تبدیل ہو گیا۔',
    'settings.appearance.pageTitle': 'ظاہری شکل کی ترتیبات',
    'settings.appearance.description': 'منتخب کریں کہ اس ڈیوائس پر ایپ کیسی دکھائی دے۔',
    'settings.appearance.light': 'روشن',
    'settings.appearance.dark': 'تاریک',
    'settings.appearance.system': 'سسٹم',
};

const DICTIONARIES: Record<Locale, Record<TranslationKey, string>> = { en, ur };

// ── Store ───────────────────────────────────────────────────────────────

const STORAGE_KEY = 'lang';
const listeners = new Set<() => void>();
let current: Locale = 'en';

const isLocale = (v: unknown): v is Locale => v === 'en' || v === 'ur';

function readStored(): Locale {
    if (typeof window === 'undefined') return 'en';
    try {
        const v = localStorage.getItem(STORAGE_KEY);
        return isLocale(v) ? v : 'en';
    } catch {
        return 'en';
    }
}

function apply(locale: Locale): void {
    if (typeof document === 'undefined') return;
    document.documentElement.lang = locale;
    document.documentElement.dir = locale === 'ur' ? 'rtl' : 'ltr';
}

export function initializeLocale(): void {
    current = readStored();
    apply(current);
    // Keep the server-side locale cookie in sync for validation messages.
    document.cookie = `${STORAGE_KEY}=${current};path=/;max-age=31536000;SameSite=Lax`;

    // Another tab (or a portal layout) changed the language.
    window.addEventListener('storage', (e) => {
        if (e.key === STORAGE_KEY && isLocale(e.newValue) && e.newValue !== current) {
            current = e.newValue;
            apply(current);
            listeners.forEach((l) => l());
        }
    });
}

export function setLocale(locale: Locale): void {
    current = locale;
    try {
        localStorage.setItem(STORAGE_KEY, locale);
    } catch {
        /* storage unavailable */
    }
    document.cookie = `${STORAGE_KEY}=${locale};path=/;max-age=31536000;SameSite=Lax`;
    apply(locale);
    listeners.forEach((l) => l());
}

function subscribe(cb: () => void) {
    listeners.add(cb);
    return () => listeners.delete(cb);
}

export function translate(locale: Locale, key: TranslationKey, params?: Record<string, string | number>): string {
    let text: string = DICTIONARIES[locale][key] ?? en[key] ?? key;
    if (params) {
        for (const [k, v] of Object.entries(params)) {
            text = text.replaceAll(`{${k}}`, String(v));
        }
    }
    return text;
}

export function useI18n() {
    const locale = useSyncExternalStore(subscribe, () => current, () => 'en' as Locale);

    return {
        locale,
        dir: (locale === 'ur' ? 'rtl' : 'ltr') as 'rtl' | 'ltr',
        isRtl: locale === 'ur',
        setLocale,
        t: (key: TranslationKey, params?: Record<string, string | number>) => translate(locale, key, params),
        /** Locale-aware number formatting (keeps Western digits for data tables). */
        n: (value: number) => new Intl.NumberFormat(locale === 'ur' ? 'ur-PK' : 'en-PK', { numberingSystem: 'latn' }).format(value),
    };
}
