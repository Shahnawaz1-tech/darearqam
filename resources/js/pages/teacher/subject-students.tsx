import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    EmptyCard,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useTeacherShell } from '@/layouts/teacher-layout';
import { useI18n } from '@/lib/i18n';
import { index } from '@/routes/teacher/subjects';

type Props = {
    subject: { id: number; name: string; code: string | null };
    class: { id: number; name: string; session: string };
    students: Paginated<{
        id: number;
        name: string;
        roll_number: string | null;
    }>;
};

export default function TeacherSubjectStudentsPage({
    subject,
    class: darja,
    students,
}: Props) {
    const { t } = useTeacherShell();
    const { t: say, n } = useI18n();

    return (
        <>
            <Head title={`${subject.name} · ${darja.name}`} />
            <AdminPageContent>
                <AdminPageHeader
                    title={subject.name}
                    description={[
                        darja.name,
                        darja.session,
                        say('teacherHome.studentCount', {
                            count: n(students.total),
                        }),
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                    actions={
                        <Button asChild variant="outline">
                            <Link href={index.url()}>
                                <ArrowLeft
                                    className="rtl:rotate-180"
                                    aria-hidden="true"
                                />
                                {t.subjectsTitle}
                            </Link>
                        </Button>
                    }
                />
                {students.data.length === 0 ? (
                    <EmptyCard>{t.noStudents}</EmptyCard>
                ) : (
                    <Table
                        label={t.studentRoster}
                        rows={students.data}
                        columns={[
                            {
                                label: t.studentName,
                                main: true,
                                cell: (student) => <bdi>{student.name}</bdi>,
                            },
                            {
                                label: t.rollNumber,
                                cell: (student) => (
                                    <bdi>{student.roll_number || '—'}</bdi>
                                ),
                            },
                        ]}
                    />
                )}
                <Pager links={students.links} />
            </AdminPageContent>
        </>
    );
}
