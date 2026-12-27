import { Head, Link } from '@inertiajs/react';
import { BookOpenCheck, ChevronRight, NotebookPen } from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { EmptyCard } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { RegisterLinks, type ClassToday } from '@/components/teacher/parts';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import { index as diary } from '@/routes/teacher/class-diary';
import { show } from '@/routes/teacher/classes';
import { index as homework } from '@/routes/teacher/homework';

type ClassCard = ClassToday & {
    isClassTeacher: boolean;
    sections: string[];
    /** What this teacher teaches there. */
    subjects: string[];
    weekLessons: number;
};

export default function TeacherClasses({
    classes,
    date,
}: {
    classes: ClassCard[];
    /** Today where the madrasa is. */
    date: string;
}) {
    const { t } = useI18n();
    useRefresh(60000, ['classes', 'date']);

    return (
        <>
            <Head title={t('nav.myClasses')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('nav.myClasses')}
                    description={t('teacherClasses.about')}
                />
                {classes.length === 0 ? (
                    <EmptyCard>{t('teacherHome.noClasses')}</EmptyCard>
                ) : (
                    <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {classes.map((item) => (
                            <li key={item.id}>
                                <Card item={item} date={date} />
                            </li>
                        ))}
                    </ul>
                )}
            </AdminPageContent>
        </>
    );
}

function Card({ item, date }: { item: ClassCard; date: string }) {
    const { t, n } = useI18n();
    const ofClass = { query: { class_id: item.id } };

    return (
        <article className={`${cardClass} flex h-full min-w-0 flex-col gap-4`}>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="text-lg font-semibold break-words">
                        <bdi>{item.name}</bdi>
                    </h2>
                    <p className="text-sm break-words text-muted-foreground">
                        {t('teacherHome.studentCount', {
                            count: n(item.studentCount),
                        })}
                        {item.sections.length > 0 && (
                            <>
                                {' · '}
                                {t('nav.sections')}:{' '}
                                <Names items={item.sections} />
                            </>
                        )}
                    </p>
                </div>
                {item.isClassTeacher && (
                    <Pill tone="info">{t('teacherClasses.classTeacher')}</Pill>
                )}
            </div>
            <dl className="grid gap-3 text-sm">
                <div>
                    <dt className="text-xs text-muted-foreground">
                        {t('teacherClasses.iTeach')}
                    </dt>
                    <dd className="font-medium break-words">
                        {item.subjects.length > 0 && (
                            <Names items={item.subjects} />
                        )}
                        {item.subjects.length + item.weekLessons === 0 && '—'}
                        {item.weekLessons > 0 && (
                            <span className="block text-xs font-normal text-muted-foreground">
                                {t('teacherClasses.lessonsAWeek', {
                                    count: n(item.weekLessons),
                                })}
                            </span>
                        )}
                    </dd>
                </div>
                {item.studentCount > 0 && item.today.length > 0 && (
                    <div>
                        <dt className="mb-1.5 text-xs text-muted-foreground">
                            {t('teacherHome.attendanceToday')}
                        </dt>
                        <dd>
                            <RegisterLinks item={item} date={date} />
                        </dd>
                    </div>
                )}
            </dl>
            <div className="mt-auto flex flex-wrap gap-2 border-t border-border pt-4">
                <Button asChild size="sm">
                    <Link href={show.url(item.id)}>
                        {t('teacherClasses.open')}
                        <span className="sr-only">: {item.name}</span>
                        <ChevronRight
                            className="rtl:rotate-180"
                            aria-hidden="true"
                        />
                    </Link>
                </Button>
                <Button asChild size="sm" variant="outline">
                    <Link href={homework.url(ofClass)}>
                        <BookOpenCheck aria-hidden="true" />
                        {t('nav.homework')}
                    </Link>
                </Button>
                <Button asChild size="sm" variant="outline">
                    <Link href={diary.url(ofClass)}>
                        <NotebookPen aria-hidden="true" />
                        {t('nav.classDiary')}
                    </Link>
                </Button>
            </div>
        </article>
    );
}

/** Names of any language after one another, none mixed into the next. */
function Names({ items }: { items: string[] }) {
    return items.map((name, index) => (
        <span key={name}>
            {index > 0 && ', '}
            <bdi>{name}</bdi>
        </span>
    ));
}
