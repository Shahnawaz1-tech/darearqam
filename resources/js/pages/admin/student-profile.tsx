import { Head, Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { StudentLogins, type Logins } from '@/components/admin/student-logins';
import { MobilePageHeader } from '@/components/mobile/MobilePageHeader';
import { AcademicTab } from '@/components/students/profile/academic-tab';
import { ActivityTab } from '@/components/students/profile/activity-tab';
import { AttendanceTab } from '@/components/students/profile/attendance-tab';
import { DetailsTab } from '@/components/students/profile/details-tab';
import { DocumentsTab } from '@/components/students/profile/documents-tab';
import { FeesTab } from '@/components/students/profile/fees-tab';
import { ProfileHeader } from '@/components/students/profile/header';
import { HifzTab } from '@/components/students/profile/hifz-tab';
import { HomeworkTab } from '@/components/students/profile/homework-tab';
import { OverviewTab } from '@/components/students/profile/overview-tab';
import { ResultsTab } from '@/components/students/profile/results-tab';
import { ProfileTabs, TABS } from '@/components/students/profile/tabs';
import type {
    Academic,
    Activity,
    Attendance,
    Can,
    Details,
    Documents,
    Exam,
    Fees,
    Guardian,
    Hifz,
    Homework,
    Overview,
    Student,
    Tab,
} from '@/components/students/profile/types';
import { useNewLogins } from '@/components/students/use-new-logins';
import { useIsMobile } from '@/hooks/use-mobile';
import { useI18n } from '@/lib/i18n';

type Props = {
    tab: Tab;
    tabs: Tab[];
    student: Student;
    guardians: Guardian[];
    logins: Logins | null;
    can: Can;
    /** Only the part that is open comes with the page. */
    overview?: Overview;
    details?: Details;
    academic?: Academic;
    attendance?: Attendance;
    fees?: Fees;
    results?: Exam[];
    hifz?: Hifz;
    homework?: Homework[];
    documents?: Documents | null;
    activity?: Activity;
};

/** Everything the office knows about one student. Each part has its own address. */
export default function StudentProfile(props: Props) {
    const { t, locale } = useI18n();
    const isMobile = useIsMobile();
    const newLogins = useNewLogins();
    const { tab, tabs, student, guardians, logins, can } = props;

    return (
        <>
            <Head
                title={t('studentProfile.studentProfile', {
                    name: student.name,
                })}
            />
            {isMobile && (
                <MobilePageHeader
                    title={t('mobile.studentProfile')}
                    leading="/admin/students"
                    action={
                        can.update ? (
                            <Link
                                href={`/admin/students/${student.id}/edit`}
                                aria-label={t('admission.form.edit')}
                                className="flex size-10 items-center justify-center rounded-xl hover:bg-white/10"
                            >
                                <Pencil className="size-5" aria-hidden />
                            </Link>
                        ) : undefined
                    }
                />
            )}
            <AdminPageContent
                className={
                    locale === 'ur'
                        ? 'max-w-7xl space-y-5 [&_p]:leading-loose'
                        : 'max-w-7xl space-y-5'
                }
            >
                <ProfileHeader
                    student={student}
                    can={can}
                    hasLogins={logins !== null}
                    heading={isMobile ? 'h2' : 'h1'}
                />
                <ProfileTabs studentId={student.id} tabs={tabs} open={tab} />
                {/* A new part starts afresh, and so does another student. */}
                <section
                    key={`${student.id}-${tab}`}
                    aria-label={t(TABS[tab].label)}
                >
                    {props.overview && (
                        <OverviewTab
                            student={student}
                            guardians={guardians}
                            overview={props.overview}
                            can={can}
                        />
                    )}
                    {props.details && (
                        <DetailsTab student={student} details={props.details} />
                    )}
                    {props.academic && (
                        <AcademicTab
                            student={student}
                            academic={props.academic}
                        />
                    )}
                    {props.attendance && (
                        <AttendanceTab
                            studentId={student.id}
                            attendance={props.attendance}
                        />
                    )}
                    {props.fees && (
                        <FeesTab
                            student={student}
                            fees={props.fees}
                            can={can}
                        />
                    )}
                    {props.results && <ResultsTab exams={props.results} />}
                    {props.hifz && (
                        <HifzTab
                            student={student}
                            hifz={props.hifz}
                            can={can}
                        />
                    )}
                    {props.homework && (
                        <HomeworkTab homework={props.homework} />
                    )}
                    {props.documents && (
                        <DocumentsTab
                            student={student}
                            documents={props.documents}
                            can={can}
                        />
                    )}
                    {tab === 'logins' && logins && (
                        <StudentLogins student={student} logins={logins} />
                    )}
                    {props.activity && (
                        <ActivityTab activity={props.activity} />
                    )}
                </section>
            </AdminPageContent>
            {newLogins}
        </>
    );
}
