import { useI18n, type TranslationKey } from '@/lib/i18n';

/** The words a record stores (status, role, gender and so on) and how to say them. */
const words: Record<string, TranslationKey> = {
    active: 'mobile.active',
    inactive: 'mobile.inactive',
    pending: 'applications.status.pending',
    approved: 'applications.status.approved',
    rejected: 'applications.status.rejected',
    suspended: 'platform.count.suspended',
    pending_admission: 'students.pendingAdmission',
    transferred: 'students.transferred',
    graduated: 'students.graduated',
    withdrawn: 'words.withdrawn',
    dropped: 'students.dropped',
    promoted: 'words.promoted',
    repeated: 'words.studentRepeated',
    completed: 'words.completed',
    not_done: 'studentProfile.notDone',
    submitted: 'words.submitted',
    graded: 'words.graded',

    male: 'apply.male',
    female: 'apply.female',
    other: 'admission.form.other',

    present: 'offline.present',
    absent: 'offline.absent',
    late: 'attendance.status.late',
    half_day: 'attendance.status.halfDay',
    leave: 'offline.leave',
    excused: 'attendance.status.excused',
    morning: 'offline.morning',
    evening: 'offline.evening',
    daily: 'studentProfile.legacyDaily',

    sabaq: 'parent.sabaq',
    sabqi: 'parent.sabqi',
    manzil: 'parent.manzil',
    excellent: 'studentProfile.excellent',
    good: 'studentProfile.good',
    needs_work: 'studentProfile.needsWork',

    partial: 'words.partial',
    sent: 'words.sent',
    failed: 'words.failed',
    skipped: 'words.skipped',

    new: 'words.new',
    approve: 'applications.status.approved',
    reject: 'applications.status.rejected',
    suspend: 'platform.count.suspended',
    reactivate: 'words.reactivated',

    admission_created: 'words.admissionCreated',
    branch_changed: 'words.branchChanged',
    document_uploaded: 'words.documentUploaded',
    document_removed: 'words.documentRemoved',
    student_account_enable: 'words.loginEnabled',
    student_account_disable: 'words.loginDisabled',
    student_account_reset: 'words.passwordReset',
    student_archived: 'words.studentArchived',
    student_restored: 'words.studentRestored',
    student_updated: 'words.studentUpdated',
    student_promoted: 'words.studentPromoted',
    student_readmitted: 'words.studentReadmitted',
    student_transferred: 'words.studentTransferred',
    student_repeated: 'words.studentRepeated',
    student_enrolled: 'words.studentEnrolled',
    student_section_changed: 'words.studentSectionChanged',
    student_completed: 'words.studentCompleted',
    student_withdrawn: 'words.studentWithdrawn',
    student_login_linked: 'words.studentLoginLinked',
    student_login_unlinked: 'words.studentLoginUnlinked',
    parent_login_linked: 'words.parentLoginLinked',
    parent_login_unlinked: 'words.parentLoginUnlinked',
    admission_reopened: 'words.admissionReopened',
    wifaq_result: 'words.wifaqResult',
    wifaq_registration: 'words.wifaqRegistration',

    birth_certificate: 'studentProfile.birthCertificate',
    b_form: 'studentProfile.bForm',
    previous_certificate: 'studentProfile.previousCertificate',
    photograph: 'studentProfile.photograph',

    student: 'role.student',
    parent: 'role.parent',
    staff: 'role.staff',
    member: 'role.member',
    accountant: 'role.accountant',
    computer_operator: 'role.computer_operator',
    admin: 'invitations.roles.admin',
    owner: 'role.owner',
    branch_admin: 'role.branch_admin',
};

/** A stored word in the reader's language; a word we do not know is shown as it is. */
/** The key for a stored word, for code that is outside an Inertia page. */
export const statusWordKey = (value: string): TranslationKey | undefined => words[value];

export function useStatusWords() {
    const { t } = useI18n();

    return (value: string | null | undefined): string => {
        if (!value) {
            return '';
        }

        return words[value] ? t(words[value]) : value.replace(/_/g, ' ');
    };
}
