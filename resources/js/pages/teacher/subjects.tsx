import { Head, Link, router } from '@inertiajs/react';
import { ClipboardCheck, Pencil, Search, Users } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import {
    FormDialog,
    useErrors,
    useForgetErrors,
} from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useTeacherShell } from '@/layouts/teacher-layout';
import { useI18n } from '@/lib/i18n';
import attendance from '@/routes/teacher/attendance';
import {
    index,
    students as studentsRoute,
    update,
} from '@/routes/teacher/subjects';

type Subject = {
    id: number;
    name: string;
    code: string | null;
    description: string | null;
    class_id: number;
    class_name: string;
    class_type: string;
    /** Only named when the teacher does not have the whole class. */
    sections: string[];
    can_update: boolean;
    is_active: boolean;
    total_marks: number;
    is_mine: boolean;
    student_count: number;
};

type Props = {
    subjects: Paginated<Subject> & { from: number | null; to: number | null };
    filters: { search: string };
};

export default function TeacherSubjectsPage({ subjects, filters }: Props) {
    const { t: copy } = useTeacherShell();
    const { t, n } = useI18n();
    const [search, setSearch] = useState(filters.search);
    const [editing, setEditing] = useState<Subject | null>(null);

    return (
        <>
            <Head title={copy.subjectsTitle} />
            <AdminPageContent>
                <AdminPageHeader
                    title={copy.subjectsTitle}
                    description={t('teacherSubjects.about')}
                />
                <form
                    role="search"
                    className={`${cardClass} flex flex-wrap items-end gap-3`}
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        router.get(
                            index.url({
                                query: { search: search.trim() || undefined },
                            }),
                            {},
                            { preserveState: true, replace: true },
                        );
                    }}
                >
                    <Field
                        label={t('subjects.searchNameOrCode')}
                        className="min-w-0 flex-1"
                    >
                        <input
                            type="search"
                            maxLength={100}
                            className={inputClass}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </Field>
                    <Button type="submit" variant="outline">
                        <Search aria-hidden="true" />
                        {t('teacherSubjects.search')}
                    </Button>
                </form>
                {subjects.data.length === 0 ? (
                    <EmptyCard>
                        {filters.search
                            ? t('subjects.noSubjectsFound')
                            : copy.noAssignedSubjects}
                    </EmptyCard>
                ) : (
                    <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {subjects.data.map((subject) => (
                            <SubjectCard
                                key={subject.id}
                                subject={subject}
                                onEdit={() => setEditing(subject)}
                            />
                        ))}
                    </ul>
                )}
                {subjects.total > subjects.data.length && (
                    <p className="text-center text-xs text-muted-foreground">
                        {t('subjects.ofSubjects', {
                            value: n(subjects.from ?? 0),
                            value2: n(subjects.to ?? 0),
                            total: n(subjects.total),
                        })}
                    </p>
                )}
                <Pager links={subjects.links} />
            </AdminPageContent>
            {editing && (
                <DescriptionDialog
                    subject={editing}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function SubjectCard({
    subject,
    onEdit,
}: {
    subject: Subject;
    onEdit: () => void;
}) {
    const { t: copy } = useTeacherShell();
    const { t, n } = useI18n();

    return (
        <li className={`${cardClass} flex min-w-0 flex-col gap-3`}>
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 className="font-semibold break-words">
                        <bdi>{subject.name}</bdi>
                    </h2>
                    <p className="mt-0.5 text-sm break-words text-muted-foreground">
                        <bdi>
                            {[subject.class_name, subject.sections.join(', ')]
                                .filter(Boolean)
                                .join(' · ')}
                        </bdi>
                        {subject.code && (
                            <>
                                {' · '}
                                <bdi>{subject.code}</bdi>
                            </>
                        )}
                    </p>
                </div>
                {!subject.is_active && (
                    <Pill tone="quiet">{copy.inactive}</Pill>
                )}
            </div>
            {subject.description && (
                <p className="text-sm break-words whitespace-pre-line text-muted-foreground">
                    <bdi>{subject.description}</bdi>
                </p>
            )}
            <div className="mt-auto flex flex-wrap gap-2 pt-1">
                <Button asChild size="sm" variant="outline">
                    <Link href={studentsRoute.url({ subject: subject.id })}>
                        <Users aria-hidden="true" />
                        {t('teacherHome.studentCount', {
                            count: n(subject.student_count),
                        })}
                    </Link>
                </Button>
                <Button asChild size="sm" variant="outline">
                    <Link
                        href={attendance.index.url({
                            query: { class_id: subject.class_id },
                        })}
                    >
                        <ClipboardCheck aria-hidden="true" />
                        {copy.attendance}
                    </Link>
                </Button>
                {subject.can_update && (
                    <Button size="sm" variant="outline" onClick={onEdit}>
                        <Pencil aria-hidden="true" />
                        {copy.editDescription}
                    </Button>
                )}
            </div>
        </li>
    );
}

function DescriptionDialog({
    subject,
    onClose,
}: {
    subject: Subject;
    onClose: () => void;
}) {
    const { t: copy } = useTeacherShell();
    const { t } = useI18n();
    const errors = useErrors();
    const forget = useForgetErrors();
    const { processing, options } = useSave();
    const [description, setDescription] = useState(subject.description ?? '');
    const close = () => {
        forget();
        onClose();
    };

    return (
        <FormDialog
            title={copy.editDescription}
            text={`${subject.name} · ${subject.class_name}`}
            onClose={close}
            onSubmit={() =>
                router.patch(
                    update.url({ subject: subject.id }),
                    { description },
                    options(onClose),
                )
            }
        >
            <Field label={copy.description} error={errors.description}>
                <textarea
                    rows={5}
                    maxLength={1000}
                    className={`${inputClass} h-auto py-2`}
                    value={description}
                    onChange={(event) => setDescription(event.target.value)}
                />
            </Field>
            <FormButtons
                label={t('common.save')}
                processing={processing}
                onCancel={close}
            />
        </FormDialog>
    );
}
