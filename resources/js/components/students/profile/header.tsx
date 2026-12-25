import { Link } from '@inertiajs/react';
import {
    Archive,
    ArrowLeftRight,
    IdCard,
    KeyRound,
    MoreHorizontal,
    UserPen,
    Wallet,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { destroy } from '@/actions/App/Http/Controllers/Admin/StudentController';
import { useQuestion } from '@/components/academics/form';
import { formatDate } from '@/components/exams/shared';
import { tabUrl } from '@/components/students/profile/shared';
import type { Can, Student } from '@/components/students/profile/types';
import {
    StudentAvatar,
    StudentStatus,
} from '@/components/students/student-identity';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useI18n } from '@/lib/i18n';

/** Who it is, where they study, and what the office can do. The same above every part. */
export function ProfileHeader({
    student,
    can,
    hasLogins,
    heading: Heading,
}: {
    student: Student;
    can: Can;
    hasLogins: boolean;
    /** On a phone the bar above the page already has the first heading. */
    heading: 'h1' | 'h2';
}) {
    const { t, locale } = useI18n();
    const { ask, dialog } = useQuestion();
    const cells: [string, ReactNode][] = [
        [
            t('studentProfile.admissionNumber'),
            student.admission_number && (
                <bdi dir="ltr">{student.admission_number}</bdi>
            ),
        ],
        [
            t('academics.rollNumber'),
            student.roll_number && <bdi dir="ltr">{student.roll_number}</bdi>,
        ],
        [
            t('dash.class'),
            student.class && (
                <bdi>
                    {[student.class, student.section]
                        .filter(Boolean)
                        .join(' · ')}
                </bdi>
            ),
        ],
        [
            t('academics.session'),
            student.session && <bdi>{student.session}</bdi>,
        ],
        [t('academics.branch'), student.branch && <bdi>{student.branch}</bdi>],
        [
            t('students.admitted'),
            student.admission_date &&
                formatDate(student.admission_date, locale),
        ],
    ];

    return (
        <section
            aria-label={student.name}
            className="overflow-hidden rounded-2xl border border-border bg-card shadow-sm"
        >
            <div
                aria-hidden="true"
                className="h-14 bg-linear-to-r from-brand to-brand-hover sm:h-20 rtl:bg-linear-to-l"
            />
            <div className="px-4 pb-4 sm:px-6 sm:pb-6">
                <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
                    <div className="flex min-w-0 flex-1 basis-72 flex-wrap items-end gap-x-4 gap-y-3 sm:flex-nowrap">
                        <StudentAvatar
                            name={student.name}
                            photo={student.photo}
                            className="-mt-10 size-24 shrink-0 text-2xl ring-4 ring-card sm:-mt-12 sm:size-28 [&_[data-slot=avatar-fallback]]:text-2xl"
                        />
                        <div className="min-w-0 flex-1 basis-52 sm:pt-3">
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <Heading className="text-xl font-bold break-words text-foreground sm:text-2xl">
                                    <bdi>{student.name}</bdi>
                                </Heading>
                                <StudentStatus status={student.status} />
                            </div>
                            {student.name_ur && (
                                <p className="mt-0.5 text-sm text-foreground-secondary">
                                    <bdi lang="ur">{student.name_ur}</bdi>
                                </p>
                            )}
                            {student.father_name && (
                                <p className="mt-0.5 text-sm text-muted-foreground">
                                    {t('admission.form.father')}:{' '}
                                    <bdi className="font-medium text-foreground-secondary">
                                        {student.father_name}
                                    </bdi>
                                </p>
                            )}
                        </div>
                    </div>
                    <div className="flex w-full items-center gap-2 sm:w-auto">
                        {can.fees && (
                            <Button
                                asChild
                                variant="outline"
                                className="flex-1 sm:flex-none"
                            >
                                <Link
                                    href={tabUrl(student.id, 'fees')}
                                    preserveScroll
                                >
                                    <Wallet aria-hidden="true" />
                                    {t('studentProfile.fees')}
                                </Link>
                            </Button>
                        )}
                        {can.update && (
                            <Button asChild className="flex-1 sm:flex-none">
                                <Link
                                    href={`/admin/students/${student.id}/edit`}
                                >
                                    <UserPen aria-hidden="true" />
                                    {t('admission.form.edit')}
                                </Link>
                            </Button>
                        )}
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="outline"
                                    aria-label={t('students.moreActions', {
                                        name: student.name,
                                    })}
                                    title={t('students.moreActions', {
                                        name: student.name,
                                    })}
                                >
                                    <MoreHorizontal aria-hidden="true" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                className="min-w-56"
                            >
                                {/* Only a student who studies here has a card. */}
                                {student.status === 'active' && can.update && (
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href={`/admin/attendance/id-cards?type=student&person_id=${student.id}`}
                                        >
                                            <IdCard aria-hidden="true" />
                                            {t('myProfile.card')}
                                        </Link>
                                    </DropdownMenuItem>
                                )}
                                {can.move && (
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href={tabUrl(
                                                student.id,
                                                'academic',
                                            )}
                                            preserveScroll
                                        >
                                            <ArrowLeftRight aria-hidden="true" />
                                            {t('studentProfile.move')}
                                        </Link>
                                    </DropdownMenuItem>
                                )}
                                {hasLogins && (
                                    <DropdownMenuItem asChild>
                                        <Link
                                            href={tabUrl(student.id, 'logins')}
                                            preserveScroll
                                        >
                                            <KeyRound aria-hidden="true" />
                                            {t('studentProfile.logins')}
                                        </Link>
                                    </DropdownMenuItem>
                                )}
                                {can.archive && (
                                    <>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            variant="destructive"
                                            onSelect={() =>
                                                ask({
                                                    title: t(
                                                        'students.archive',
                                                        { name: student.name },
                                                    ),
                                                    text: t(
                                                        'students.archiveStudentYouCanRestore',
                                                        { name: student.name },
                                                    ),
                                                    action: t(
                                                        'students.archiveStudent',
                                                    ),
                                                    url: destroy.url({
                                                        student: student.id,
                                                    }),
                                                    method: 'delete',
                                                    destructive: true,
                                                })
                                            }
                                        >
                                            <Archive aria-hidden="true" />
                                            {t('students.archiveStudent')}
                                        </DropdownMenuItem>
                                    </>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>
                <dl className="mt-4 grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-border bg-border sm:mt-5 sm:grid-cols-3 xl:grid-cols-6">
                    {cells.map(([label, value]) => (
                        <div
                            key={label}
                            className="min-w-0 bg-card px-3 py-2.5 sm:px-4"
                        >
                            <dt className="text-xs text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="mt-0.5 text-sm font-semibold break-words">
                                {value || '—'}
                            </dd>
                        </div>
                    ))}
                </dl>
            </div>
            {dialog}
        </section>
    );
}
