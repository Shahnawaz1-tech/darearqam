export type User = {
    id: number;
    name: string;
    email: string;
    phone?: string | null;
    avatar?: string | null;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

/** Navigation capabilities shared by App\Support\NavigationPermissions. */
export type Permission =
    | 'platform.view'
    | 'platform.manage'
    | 'platform.money'
    | 'platform.help'
    | 'admin.dashboard'
    | 'admission.manage'
    | 'admission.examine'
    | 'students.view'
    | 'classes.view'
    | 'staff.view'
    | 'users.manage'
    | 'attendance.view'
    | 'fees.view'
    | 'money.record'
    | 'salary.own'
    | 'hostel.work'
    | 'hostel.own'
    | 'library.work'
    | 'library.own'
    | 'madrasa.member'
    | 'sessions.view'
    | 'registrations.review'
    | 'attendance.scan'
    | 'homepage.manage'
    | 'branches.manage'
    | 'plan.view'
    | 'notices.manage'
    | 'branding.update'
    | 'search.use'
    | 'notifications.view'
    | 'notifications.own'
    | 'staff.dashboard'
    | 'student.portal'
    | 'parent.dashboard'
    | 'syllabus.admin'
    | 'syllabus.teacher'
    | 'syllabus.operator'
    | 'miqdar.read'
    | 'exams.manage'
    | 'exams.teach'
    | 'offline.prepare';

export type Auth = {
    user: User;
    is_platform_admin?: boolean;
    can: Partial<Record<Permission, boolean>>;
};
