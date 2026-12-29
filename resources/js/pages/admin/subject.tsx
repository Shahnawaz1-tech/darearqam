import { Head, Link } from '@inertiajs/react';
import { AcademicPage, Facts, RecordPill } from '@/components/academics/shared';
import type { SubjectRow } from '@/pages/admin/subjects';
import { formatDate } from '@/components/exams/shared';
import { Panel } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { edit, index } from '@/routes/admin/subjects';

export default function SubjectPage({
    subject,
    canManage,
}: {
    subject: SubjectRow;
    canManage: boolean;
}) {
    const { t, locale } = useI18n();

    return (
        <AcademicPage
            title={subject.name}
            hint={t('academics.subjectsHint')}
            actions={
                <>
                    <Button asChild variant="outline">
                        <Link href={index.url()}>{t('classwork.back')}</Link>
                    </Button>
                    {canManage && (
                        <Button asChild>
                            <Link href={edit.url(subject.id)}>
                                {t('classwork.edit')}
                            </Link>
                        </Button>
                    )}
                </>
            }
        >
            <Head title={subject.name} />
            <Facts
                items={[
                    [
                        t('academics.id'),
                        <bdi key="id" dir="ltr">
                            #{subject.id}
                        </bdi>,
                    ],
                    [
                        t('academics.code'),
                        <bdi key="code" dir="ltr">
                            {subject.code}
                        </bdi>,
                    ],
                    [
                        t('nav.classes'),
                        subject.classes.map((item) => item.name).join(', '),
                    ],
                    [t('academics.session'), subject.class_session],
                    [
                        t('academics.statusLabel'),
                        <RecordPill key="status" status={subject.status} />,
                    ],
                    [t('academics.teacher'), subject.teacher_name],
                    [
                        t('academics.createdAt'),
                        formatDate(subject.created_at, locale),
                    ],
                    [t('subjects.weeklyPeriods'), subject.weekly_periods],
                    [
                        t('academics.kindOfSubject'),
                        t(
                            subject.is_compulsory
                                ? 'academics.compulsory'
                                : 'academics.optionalSubject',
                        ),
                    ],
                ]}
            />
            <Panel
                title={t('academics.description')}
                hint={subject.category ?? undefined}
            >
                <p className="text-sm whitespace-pre-wrap">
                    {subject.description ?? '—'}
                </p>
            </Panel>
        </AcademicPage>
    );
}
