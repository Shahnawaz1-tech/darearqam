import { isolate } from '@/components/admissions/isolate';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Filters, type FilterField } from '@/components/academics/filters';
import {
    OverrideField,
    PlaceFields,
} from '@/components/academics/place-fields';
import {
    AcademicPage,
    KindPill,
    linkClass,
    placeText,
} from '@/components/academics/shared';
import type {
    ClassOption,
    Placement,
    SessionOption,
} from '@/components/academics/types';
import { ViewTabs } from '@/components/academics/view-tabs';
import {
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Table, today } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { create as admissionForm } from '@/routes/admin/admission';
import { show as showApplication } from '@/routes/admin/admission-applications';
import { index, place, section, withdraw } from '@/routes/admin/enrollments';
import { show as showStudent, transfer } from '@/routes/admin/students';

type Enrolled = {
    id: number;
    student_id: number;
    /** A class of a branch takes only the students of that branch. */
    student_branch_id: number | null;
    student: string;
    father: string | null;
    number: string | null;
    student_status: string;
    session_id: number | null;
    session: string | null;
    class_id: number;
    class: string | null;
    section_id: number | null;
    section: string | null;
    since: string;
};
type Waiting = {
    id: number;
    student_id: number;
    /** A class of a branch takes only the students of that branch. */
    student_branch_id: number | null;
    student: string;
    father: string | null;
    number: string | null;
    class: string | null;
    department: string | null;
    application_id: number | null;
    application: string | null;
    since: string | null;
};
type View = 'enrolled' | 'pending' | 'unplaced' | 'history';
type Job = {
    kind: 'place' | 'section' | 'transfer' | 'withdraw';
    student: Pick<Enrolled, 'student_id' | 'student_branch_id' | 'student'>;
    now?: Enrolled;
};

const KINDS = [
    'enrolled',
    'promoted',
    'repeated',
    'completed',
    'class_transfer',
    'section_transfer',
    're_admitted',
    'withdrawn',
];

export default function EnrollmentsPage({
    view,
    filters,
    rows,
    counts,
    classes,
    academicSessions,
    departments,
    branches,
    canOverride,
}: {
    view: View;
    filters: Record<string, string>;
    rows: Paginated<unknown>;
    counts: { enrolled: number; pending: number; unplaced: number };
    classes: ClassOption[];
    academicSessions: SessionOption[];
    departments: Option[];
    branches: Option[];
    canOverride: boolean;
}) {
    const { t, n, locale } = useI18n();
    const [job, setJob] = useState<Job | null>(null);
    const options = (items: Option[]) =>
        items.map((item) => ({ value: item.id, label: item.name }));
    const offered = classes.filter(
        (item) =>
            (!filters.academic_session_id ||
                item.session_ids.includes(
                    Number(filters.academic_session_id),
                )) &&
            (!filters.department_id ||
                item.department_id === Number(filters.department_id)),
    );
    const placed = view === 'enrolled' || view === 'history';
    const fields: FilterField[] = [
        ...(placed
            ? [
                  {
                      name: 'academic_session_id',
                      label: t('academics.session'),
                      options: options(academicSessions),
                      clears: ['class_id', 'section_id'],
                  },
              ]
            : []),
        ...(view === 'unplaced'
            ? []
            : [
                  {
                      name: 'department_id',
                      label: t('academics.department'),
                      options: options(departments),
                      clears: ['class_id', 'section_id'],
                  },
              ]),
        ...(placed
            ? [
                  {
                      name: 'class_id',
                      label: t('classwork.class'),
                      options: options(offered),
                      clears: ['section_id'],
                  },
                  {
                      name: 'section_id',
                      label: t('classwork.section'),
                      options: options(
                          classes.find(
                              (item) => String(item.id) === filters.class_id,
                          )?.sections ?? [],
                      ),
                  },
              ]
            : []),
        {
            name: 'branch_id',
            label: t('academics.branch'),
            options: options(branches),
        },
        ...(view === 'history'
            ? [
                  {
                      name: 'kind',
                      label: t('academics.event'),
                      options: KINDS.map((kind) => ({
                          value: kind,
                          label: t(`academics.kind.${kind}` as TranslationKey),
                      })),
                  },
              ]
            : []),
    ];
    const student = (row: {
        student_id: number;
        student: string | null;
        father?: string | null;
        number: string | null;
    }) => (
        <>
            <Link href={showStudent.url(row.student_id)} className={linkClass}>
                <bdi>{row.student ?? '—'}</bdi>
            </Link>
            <span className="block text-xs text-muted-foreground">
                {row.father && <bdi>{row.father}</bdi>}
                {row.father && row.number && ' · '}
                {row.number && <bdi dir="ltr">{row.number}</bdi>}
            </span>
        </>
    );

    return (
        <AcademicPage
            title={t('academics.enrollment')}
            hint={t('academics.enrollmentHint')}
        >
            <Head title={t('academics.enrollment')} />
            <ViewTabs
                label={t('academics.enrollment')}
                items={(
                    ['enrolled', 'pending', 'unplaced', 'history'] as const
                ).map((key) => ({
                    key,
                    href: index.url({ query: { view: key } }),
                    active: view === key,
                    label:
                        key === 'history'
                            ? t('academics.view.history')
                            : `${t(`academics.view.${key}`)} (${n(counts[key])})`,
                }))}
            />
            <p className="text-sm text-muted-foreground">
                {t(`academics.viewHint.${view}`)}
            </p>
            <Filters
                key={view}
                url={index.url()}
                values={filters}
                fields={fields}
                keep={{ view }}
                search={t('academics.searchStudent')}
            />
            {rows.data.length === 0 ? (
                <EmptyCard>{t(`academics.viewEmpty.${view}`)}</EmptyCard>
            ) : view === 'enrolled' ? (
                <Table
                    label={t('academics.view.enrolled')}
                    rows={rows.data as Enrolled[]}
                    columns={[
                        {
                            label: t('classwork.student'),
                            main: true,
                            cell: student,
                        },
                        {
                            label: t('academics.session'),
                            cell: (row) => row.session ?? '—',
                        },
                        {
                            label: t('classwork.class'),
                            cell: (row) => row.class ?? '—',
                        },
                        {
                            label: t('classwork.section'),
                            cell: (row) => row.section ?? '—',
                        },
                        {
                            label: t('academics.sinceDate'),
                            cell: (row) => formatDate(row.since, locale),
                        },
                    ]}
                    actions={(row) =>
                        row.student_status === 'active' && (
                            <>
                                {(classes.find(
                                    (item) => item.id === row.class_id,
                                )?.sections.length ?? 0) > 0 && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setJob({
                                                kind: 'section',
                                                student: row,
                                                now: row,
                                            })
                                        }
                                    >
                                        {t('academics.job.section')}
                                    </Button>
                                )}
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setJob({
                                            kind: 'transfer',
                                            student: row,
                                            now: row,
                                        })
                                    }
                                >
                                    {t('academics.job.transfer')}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setJob({
                                            kind: 'withdraw',
                                            student: row,
                                            now: row,
                                        })
                                    }
                                >
                                    {t('academics.job.withdraw')}
                                </Button>
                            </>
                        )
                    }
                />
            ) : view === 'history' ? (
                <Table
                    label={t('academics.view.history')}
                    rows={rows.data as Placement[]}
                    columns={[
                        {
                            label: t('classwork.student'),
                            main: true,
                            cell: student,
                        },
                        {
                            label: t('academics.event'),
                            cell: (row) => <KindPill kind={row.kind} />,
                        },
                        {
                            label: t('academics.from'),
                            cell: (row) => placeText(row.from),
                        },
                        {
                            label: t('academics.to'),
                            cell: (row) => placeText(row.to),
                        },
                        {
                            label: t('classwork.date'),
                            cell: (row) => formatDate(row.on, locale),
                        },
                        {
                            label: t('academics.reason'),
                            cell: (row) => (
                                <>
                                    {row.reason ?? '—'}
                                    {row.by && (
                                        <span className="block text-xs text-muted-foreground">
                                            <bdi>{row.by}</bdi>
                                        </span>
                                    )}
                                </>
                            ),
                        },
                    ]}
                />
            ) : (
                <Table
                    label={t(`academics.view.${view}`)}
                    rows={rows.data as Waiting[]}
                    columns={[
                        {
                            label: t('classwork.student'),
                            main: true,
                            cell: student,
                        },
                        {
                            label: t('academics.wishedClass'),
                            cell: (row) =>
                                [row.class, row.department]
                                    .filter(Boolean)
                                    .join(' · ') || '—',
                        },
                        {
                            label: t('academics.application'),
                            cell: (row) =>
                                row.application_id ? (
                                    <Link
                                        href={showApplication.url(
                                            row.application_id,
                                        )}
                                        className={linkClass}
                                    >
                                        <bdi dir="ltr">
                                            {row.application ??
                                                t('classwork.openPage')}
                                        </bdi>
                                    </Link>
                                ) : (
                                    '—'
                                ),
                        },
                        {
                            label: t('academics.sinceDate'),
                            cell: (row) => formatDate(row.since, locale),
                        },
                    ]}
                    actions={(row) =>
                        view === 'pending' ? (
                            <Button asChild size="sm">
                                <Link
                                    href={admissionForm.url({
                                        query: { student_id: row.student_id },
                                    })}
                                >
                                    {t('academics.finishAdmission')}
                                </Link>
                            </Button>
                        ) : (
                            <Button
                                size="sm"
                                onClick={() =>
                                    setJob({ kind: 'place', student: row })
                                }
                            >
                                {t('academics.job.place')}
                            </Button>
                        )
                    }
                />
            )}
            <Pager links={rows.links} />
            {job && (
                <JobDialog
                    key={`${job.kind}-${job.student.student_id}`}
                    job={job}
                    classes={classes}
                    sessions={academicSessions}
                    canOverride={canOverride}
                    onClose={() => setJob(null)}
                />
            )}
        </AcademicPage>
    );
}

/** One student: a first place, another section, another class, or the end of the place. */
function JobDialog({
    job: { kind, student, now },
    classes,
    sessions,
    canOverride,
    onClose,
}: {
    job: Job;
    classes: ClassOption[];
    sessions: SessionOption[];
    canOverride: boolean;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const current = sessions.find(
        (item) => item.is_active && item.id === now?.session_id,
    );
    const [where, setWhere] = useState({
        academic_session_id: String(
            (current ?? sessions.find((item) => item.is_current))?.id ?? '',
        ),
        class_id: kind === 'section' ? String(now?.class_id ?? '') : '',
        section_id: '',
    });
    const [form, setForm] = useState({
        effective_on: today(),
        reason: '',
        capacity_override: false,
    });
    const needsReason = kind === 'transfer' || kind === 'withdraw';
    const urls = {
        place: place.url(student.student_id),
        section: section.url(student.student_id),
        transfer: transfer.url(student.student_id),
        withdraw: withdraw.url(student.student_id),
    };
    const sections =
        classes
            .find((item) => item.id === now?.class_id)
            ?.sections.filter(
                (item) => item.is_active && item.id !== now?.section_id,
            ) ?? [];

    return (
        <FormDialog
            title={t(`academics.job.${kind}`)}
            text={t(`academics.jobText.${kind}`, {
                name: isolate(student.student),
                place: now
                    ? placeText({
                          session: now.session,
                          class: now.class,
                          section: now.section,
                      })
                    : '',
            })}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    urls[kind],
                    {
                        ...(kind === 'withdraw' ? {} : where),
                        ...form,
                        // The class transfer calls its date by an older name.
                        started_at: form.effective_on,
                    },
                    options(onClose),
                )
            }
        >
            {kind === 'section' && (
                <Field
                    label={t('academics.toSection')}
                    error={errors.section_id}
                    hint={
                        sections.length === 0
                            ? t('academics.noOtherSection')
                            : undefined
                    }
                >
                    <select
                        required
                        className={inputClass}
                        disabled={sections.length === 0}
                        value={where.section_id}
                        onChange={(event) =>
                            setWhere({
                                ...where,
                                section_id: event.target.value,
                            })
                        }
                    >
                        <option value="">{t('classwork.choose')}</option>
                        {sections.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
            {(kind === 'place' || kind === 'transfer') && (
                <PlaceFields
                    value={where}
                    onChange={setWhere}
                    // A transfer to the same class would change nothing.
                    classes={
                        kind === 'transfer'
                            ? classes.filter(
                                  (item) => item.id !== now?.class_id,
                              )
                            : classes
                    }
                    sessions={sessions}
                    branchId={student.student_branch_id}
                    errors={errors}
                />
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    label={t('academics.effectiveOn')}
                    error={errors.effective_on ?? errors.started_at}
                >
                    <input
                        type="date"
                        required
                        max={today()}
                        className={inputClass}
                        value={form.effective_on}
                        onChange={(event) =>
                            setForm({
                                ...form,
                                effective_on: event.target.value,
                            })
                        }
                    />
                </Field>
                <Field
                    label={t('academics.reason')}
                    hint={needsReason ? undefined : t('academics.optional')}
                    error={errors.reason}
                >
                    <input
                        required={needsReason}
                        maxLength={255}
                        className={inputClass}
                        value={form.reason}
                        onChange={(event) =>
                            setForm({ ...form, reason: event.target.value })
                        }
                    />
                </Field>
            </div>
            {kind !== 'withdraw' && (
                <OverrideField
                    allowed={canOverride}
                    checked={form.capacity_override}
                    error={errors.capacity_override}
                    onChange={(capacity_override) =>
                        setForm({ ...form, capacity_override })
                    }
                />
            )}
            <FormButtons
                label={t(`academics.job.${kind}`)}
                processing={processing}
                destructive={kind === 'withdraw'}
                disabled={
                    (kind === 'section' && sections.length === 0) ||
                    (['place', 'transfer'].includes(kind) &&
                        where.class_id === '')
                }
                onCancel={onClose}
            />
        </FormDialog>
    );
}
