import { Head, Link, router } from '@inertiajs/react';
import {
    Bell,
    Copy,
    Download,
    Lock,
    Pencil,
    Plus,
    Printer,
    Target as TargetIcon,
    Trash2,
    Unlock,
} from 'lucide-react';
import { useState } from 'react';
import { Empty } from '@/components/academics/empty';
import { Filters } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
import { RowMenu } from '@/components/academics/row-menu';
import { AcademicPage, UNITS } from '@/components/academics/shared';
import { isolate } from '@/components/admissions/isolate';
import {
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill, Stat, Stats } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { index as subjectList } from '@/routes/admin/subjects';

const base = '/admin/syllabus';
const TERMS = ['quarterly', 'half_yearly', 'annual'] as const;
const termWords: Record<string, TranslationKey> = {
    quarterly: 'syllabus.quarterly',
    half_yearly: 'syllabus.halfYearly',
    annual: 'syllabus.annual',
};
const statusWords = {
    completed: 'syllabus.completedFully',
    partial: 'syllabus.partiallyCompleted',
    not_started: 'syllabus.notStarted',
} as const;
const tones = {
    completed: 'good',
    partial: 'info',
    not_started: 'wait',
} as const;

const unitName = (type: string, t: ReturnType<typeof useI18n>['t']) => {
    const known = UNITS.find(([key]) => key === type);

    return known ? t(known[1]) : type;
};

type Coverage = {
    completed_from: string | null;
    completed_to: string | null;
    status: keyof typeof statusWords;
    remarks: string | null;
};
type Target = {
    id: number;
    /** Nobody, while the book has no teacher. */
    teacher_id: number | null;
    teacher: string | null;
    academic_year: string;
    academic_year_id: number;
    term: string;
    class: string;
    class_id: number;
    subject: string;
    subject_id: number;
    unit_type: string;
    from_unit: string;
    to_unit: string;
    description: string | null;
    locked: boolean;
    coverage: Coverage | null;
    progress: { percent: number | null; remaining: number | null };
};
type Book = Option & {
    class_id: number;
    unit_type: string;
    total_units: number | null;
};

export default function SyllabusAdminPage({
    targets,
    summary,
    filters,
    years,
    classes,
    subjects,
    teachers,
}: {
    targets: Paginated<Target>;
    summary: {
        teachers: number;
        submitted: number;
        pending: number;
        completed: number;
        partial: number;
    };
    filters: Record<string, string | number>;
    years: Option[];
    classes: Option[];
    subjects: Book[];
    teachers: Option[];
}) {
    const { t, n } = useI18n();
    const { ask, dialog } = useQuestion();
    const { processing, options } = useSave();
    const [editing, setEditing] = useState<Target | 'new' | null>(null);
    const [copying, setCopying] = useState(false);
    const values = Object.fromEntries(
        Object.entries(filters).map(([name, value]) => [
            name,
            String(value ?? ''),
        ]),
    );
    const list = (items: Option[]) =>
        items.map((item) => ({ value: item.id, label: item.name }));
    const filtered = Object.values(values).some(Boolean);
    const query = new URLSearchParams(
        Object.entries(values).filter(([, value]) => value !== ''),
    ).toString();
    const term = values.academic_year_id && values.term;
    const patch = (path: string) =>
        router.patch(`${base}/${path}`, {}, options());

    return (
        <AcademicPage
            title={t('syllabus.pageTitle')}
            hint={t('syllabus.setTeachingTargetsAndTrack')}
            actions={
                <span className="flex flex-wrap gap-2 print:hidden">
                    <Button variant="outline" onClick={() => window.print()}>
                        <Printer aria-hidden="true" />
                        {t('attendance.reports.pdf')}
                    </Button>
                    <Button asChild variant="outline">
                        <a href={`${base}/export${query ? `?${query}` : ''}`}>
                            <Download aria-hidden="true" />
                            {t('syllabus.exportCsvExcel')}
                        </a>
                    </Button>
                    {years.length > 1 && (
                        <Button
                            variant="outline"
                            onClick={() => setCopying(true)}
                        >
                            <Copy aria-hidden="true" />
                            {t('syllabus.copySyllabusTargets')}
                        </Button>
                    )}
                    <Button
                        disabled={subjects.length === 0}
                        onClick={() => setEditing('new')}
                    >
                        <Plus aria-hidden="true" />
                        {t('syllabus.addTarget')}
                    </Button>
                </span>
            }
        >
            <Head title={t('syllabus.pageTitle')} />
            <Stats>
                <Stat
                    label={t('academics.teachers')}
                    value={n(summary.teachers)}
                />
                <Stat
                    label={t('words.submitted')}
                    value={n(summary.submitted)}
                />
                <Stat
                    label={t('syllabus.waiting')}
                    value={n(summary.pending)}
                />
                <Stat
                    label={t('syllabus.completedFully')}
                    value={n(summary.completed)}
                    hint={
                        summary.partial > 0
                            ? `${t('syllabus.partiallyCompleted')}: ${n(summary.partial)}`
                            : undefined
                    }
                />
            </Stats>
            <div className="print:hidden">
                <Filters
                    url={base}
                    values={values}
                    fields={[
                        {
                            name: 'academic_year_id',
                            label: t('academics.session'),
                            options: list(years),
                        },
                        {
                            name: 'term',
                            label: t('syllabus.term'),
                            options: TERMS.map((value) => ({
                                value,
                                label: t(termWords[value]),
                            })),
                        },
                        {
                            name: 'class_id',
                            label: t('classwork.class'),
                            options: list(classes),
                            clears: ['subject_id'],
                        },
                        {
                            name: 'subject_id',
                            label: t('syllabus.bookSubject'),
                            options: list(
                                subjects.filter(
                                    (book) =>
                                        !values.class_id ||
                                        String(book.class_id) ===
                                            values.class_id,
                                ),
                            ),
                            extra: true,
                        },
                        {
                            name: 'teacher_id',
                            label: t('academics.teacher'),
                            options: list(teachers),
                            extra: true,
                        },
                        {
                            name: 'status',
                            label: t('academics.statusLabel'),
                            options: [
                                {
                                    value: 'submitted',
                                    label: t('words.submitted'),
                                },
                                {
                                    value: 'pending',
                                    label: t('syllabus.waiting'),
                                },
                                ...(
                                    [
                                        'completed',
                                        'partial',
                                        'not_started',
                                    ] as const
                                ).map((value) => ({
                                    value,
                                    label: t(statusWords[value]),
                                })),
                            ],
                            extra: true,
                        },
                    ]}
                />
            </div>
            {term && targets.data.length > 0 && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-warning-soft p-4 text-sm text-warning-ink print:hidden">
                    <p className="min-w-0 flex-1 basis-64">
                        {t('syllabus.paperSettingControlLockOr')}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {(['lock', 'unlock'] as const).map((step) => (
                            <Button
                                key={step}
                                size="sm"
                                variant="outline"
                                className="text-foreground"
                                disabled={processing}
                                onClick={() =>
                                    patch(
                                        `terms/${values.academic_year_id}/${values.term}/${step}`,
                                    )
                                }
                            >
                                {step === 'lock' ? (
                                    <Lock aria-hidden="true" />
                                ) : (
                                    <Unlock aria-hidden="true" />
                                )}
                                {t(`syllabus.${step}Term`)}
                            </Button>
                        ))}
                    </div>
                </div>
            )}
            {targets.data.length === 0 ? (
                filtered ? (
                    <EmptyCard>
                        {t('syllabus.noSyllabusTargetsMatchThese')}
                    </EmptyCard>
                ) : (
                    <Empty
                        icon={TargetIcon}
                        title={t('academics.empty.targets')}
                        text={t(
                            subjects.length === 0
                                ? 'academics.empty.targetsSubjects'
                                : 'academics.empty.targetsText',
                        )}
                    >
                        {subjects.length > 0 ? (
                            <Button onClick={() => setEditing('new')}>
                                <Plus aria-hidden="true" />
                                {t('syllabus.addTarget')}
                            </Button>
                        ) : (
                            <Button asChild>
                                <Link href={subjectList.url()}>
                                    {t('nav.subjects')}
                                </Link>
                            </Button>
                        )}
                    </Empty>
                )
            ) : (
                <>
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {targets.data.map((row) => (
                            <TargetCard
                                key={`${row.id}-${row.teacher_id}`}
                                row={row}
                                menu={
                                    <RowMenu
                                        name={`${row.subject} · ${row.class}`}
                                        items={[
                                            !row.locked && {
                                                label: t('admission.form.edit'),
                                                icon: Pencil,
                                                onSelect: () => setEditing(row),
                                            },
                                            {
                                                label: t(
                                                    row.locked
                                                        ? 'syllabus.unlockTarget'
                                                        : 'syllabus.lockTarget',
                                                ),
                                                icon: row.locked
                                                    ? Unlock
                                                    : Lock,
                                                onSelect: () =>
                                                    patch(
                                                        `targets/${row.id}/${row.locked ? 'unlock' : 'lock'}`,
                                                    ),
                                            },
                                            !row.coverage &&
                                                row.teacher_id !== null && {
                                                    label: t('syllabus.remind'),
                                                    icon: Bell,
                                                    onSelect: () =>
                                                        router.post(
                                                            `${base}/targets/${row.id}/remind`,
                                                            {},
                                                            options(),
                                                        ),
                                                },
                                            !row.locked && {
                                                label: t('classwork.delete'),
                                                icon: Trash2,
                                                destructive: true,
                                                onSelect: () =>
                                                    ask({
                                                        title: t(
                                                            'classwork.delete',
                                                        ),
                                                        text: t(
                                                            'syllabus.deleteTargetForSubjectClass',
                                                            {
                                                                subject:
                                                                    isolate(
                                                                        row.subject,
                                                                    ),
                                                                class: isolate(
                                                                    row.class,
                                                                ),
                                                            },
                                                        ),
                                                        action: t(
                                                            'classwork.delete',
                                                        ),
                                                        url: `${base}/targets/${row.id}`,
                                                        method: 'delete',
                                                        destructive: true,
                                                    }),
                                            },
                                        ]}
                                    />
                                }
                            />
                        ))}
                    </ul>
                    <Pager links={targets.links} />
                </>
            )}
            {editing && (
                <TargetDialog
                    target={editing === 'new' ? null : editing}
                    start={values}
                    years={years}
                    classes={classes}
                    subjects={subjects}
                    onClose={() => setEditing(null)}
                />
            )}
            {copying && (
                <CopyDialog years={years} onClose={() => setCopying(false)} />
            )}
            {dialog}
        </AcademicPage>
    );
}

function TargetCard({ row, menu }: { row: Target; menu: React.ReactNode }) {
    const { t, n } = useI18n();
    const { coverage, progress } = row;
    const paper =
        row.teacher_id === null
            ? t('syllabus.noTeacherText')
            : `${t('syllabus.paperShouldBeSetUp')} ${
                  !coverage
                      ? t('syllabus.pendingTeacherSubmission')
                      : coverage.status === 'completed'
                        ? row.to_unit
                        : coverage.status === 'partial'
                          ? (coverage.completed_to ?? t('syllabus.notEntered'))
                          : t('syllabus.noUnitsTaughtYet')
              }`;

    return (
        <li className={`${cardClass} flex min-w-0 flex-col gap-2`}>
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="font-semibold break-words">
                        <bdi>{row.subject}</bdi>
                        <span className="font-normal text-muted-foreground">
                            {' · '}
                            <bdi>{row.class}</bdi>
                        </span>
                    </p>
                    <p className="text-xs text-muted-foreground">
                        <bdi>{row.teacher ?? t('timetable.noTeacher')}</bdi>
                        {' · '}
                        <bdi>{row.academic_year}</bdi>
                        {' · '}
                        {termWords[row.term]
                            ? t(termWords[row.term])
                            : row.term}
                    </p>
                </div>
                <div className="-mt-1.5 shrink-0 print:hidden">{menu}</div>
            </div>
            <div className="flex flex-wrap gap-1.5">
                {row.teacher_id !== null &&
                    (coverage ? (
                        <Pill tone={tones[coverage.status]}>
                            {t(statusWords[coverage.status])}
                        </Pill>
                    ) : (
                        <Pill tone="wait">{t('syllabus.waiting')}</Pill>
                    ))}
                {row.locked && <Pill tone="quiet">{t('syllabus.locked')}</Pill>}
            </div>
            <p className="text-sm">
                {t('syllabus.target')}{' '}
                <b>
                    <bdi>{row.from_unit}</bdi> – <bdi>{row.to_unit}</bdi>
                </b>{' '}
                <span className="text-muted-foreground">
                    ({unitName(row.unit_type, t)})
                </span>
                {row.description && (
                    <span className="block text-xs text-muted-foreground">
                        {row.description}
                    </span>
                )}
            </p>
            {coverage && (
                <p className="text-sm text-muted-foreground">
                    {t('syllabus.actualValueValue2Value3', {
                        value: coverage.completed_from || '—',
                        value2: coverage.completed_to || '—',
                        value3: coverage.remarks
                            ? ` · ${coverage.remarks}`
                            : '',
                    })}
                </p>
            )}
            {progress.percent !== null && row.teacher_id !== null && (
                <div>
                    <div className="mb-1 flex justify-between gap-2 text-xs">
                        <span>
                            {t('syllabus.coveredPercent', {
                                percent: n(progress.percent),
                            })}
                        </span>
                        <span>
                            {t('syllabus.unitsRemainingRemaining', {
                                remaining: n(progress.remaining ?? 0),
                            })}
                        </span>
                    </div>
                    <div
                        aria-hidden="true"
                        className="h-2 overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            className="h-full rounded-full bg-brand"
                            style={{ width: `${progress.percent}%` }}
                        />
                    </div>
                </div>
            )}
            <p className="mt-auto border-t border-border pt-2 text-sm font-medium text-brand-ink">
                {paper}
            </p>
        </li>
    );
}

function Pick({
    label,
    hint,
    error,
    value,
    options,
    onChange,
    empty,
}: {
    label: string;
    hint?: string;
    error?: string;
    value: string;
    options: { value: string | number; label: string }[];
    onChange: (value: string) => void;
    /** Shown until something is chosen. */
    empty?: string;
}) {
    return (
        <Field label={label} hint={hint} error={error}>
            <select
                required
                className={inputClass}
                aria-invalid={Boolean(error)}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                {empty && <option value="">{empty}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </Field>
    );
}

const named = (items: Option[]) =>
    items.map((item) => ({ value: item.id, label: item.name }));

function useTerms() {
    const { t } = useI18n();

    return TERMS.map((value) => ({ value, label: t(termWords[value]) }));
}

function TargetDialog({
    target,
    start,
    years,
    classes,
    subjects,
    onClose,
}: {
    target: Target | null;
    /** The filters of the list: a new target begins with them. */
    start: Record<string, string>;
    years: Option[];
    classes: Option[];
    subjects: Book[];
    onClose: () => void;
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const terms = useTerms();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        academic_year_id: String(
            target?.academic_year_id ??
                (start.academic_year_id || (years[0]?.id ?? '')),
        ),
        term: target?.term ?? (start.term || 'quarterly'),
        class_id: String(
            target?.class_id ?? (start.class_id || (classes[0]?.id ?? '')),
        ),
        subject_id: String(target?.subject_id ?? start.subject_id ?? ''),
        from_unit: target?.from_unit ?? '',
        to_unit: target?.to_unit ?? '',
        description: target?.description ?? '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const books = subjects.filter(
        (book) => String(book.class_id) === form.class_id,
    );
    const book = books.find((one) => String(one.id) === form.subject_id);
    // Only a book with units of its own kind takes words, such as the name of a chapter.
    const byNumber = book !== undefined && book.unit_type !== 'custom';
    const unit = (key: 'from_unit' | 'to_unit', label: string) => (
        <Field label={label} error={errors[key]}>
            <input
                required
                className={inputClass}
                inputMode={byNumber ? 'numeric' : undefined}
                aria-invalid={Boolean(errors[key])}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );

    return (
        <FormDialog
            title={t(
                target
                    ? 'syllabus.editSyllabusTarget'
                    : 'syllabus.defineSyllabusTarget',
            )}
            text={t('syllabus.booksUseTheirUnitType')}
            onClose={onClose}
            onSubmit={() =>
                target
                    ? router.patch(
                          `${base}/targets/${target.id}`,
                          form,
                          options(onClose),
                      )
                    : router.post(`${base}/targets`, form, options(onClose))
            }
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Pick
                    label={t('academics.session')}
                    error={errors.academic_year_id}
                    value={form.academic_year_id}
                    options={named(years)}
                    onChange={(academic_year_id) => set({ academic_year_id })}
                    empty={t('syllabus.selectYear')}
                />
                <Pick
                    label={t('syllabus.term')}
                    error={errors.term}
                    value={form.term}
                    options={terms}
                    onChange={(term) => set({ term })}
                />
                <Pick
                    label={t('classwork.class')}
                    error={errors.class_id}
                    value={form.class_id}
                    options={named(classes)}
                    onChange={(class_id) => set({ class_id, subject_id: '' })}
                    empty={t('mobile.selectClass')}
                />
                <Pick
                    label={t('syllabus.bookSubject')}
                    hint={
                        form.class_id && books.length === 0
                            ? t('timetable.noSubjects')
                            : book &&
                              [
                                  unitName(book.unit_type, t),
                                  book.total_units &&
                                      t('syllabus.unitsTotal_unitsInBrackets', {
                                          total_units: n(book.total_units),
                                      }),
                              ]
                                  .filter(Boolean)
                                  .join(' ')
                    }
                    error={errors.subject_id}
                    value={form.subject_id}
                    options={named(books)}
                    onChange={(subject_id) => set({ subject_id })}
                    empty={t('syllabus.selectBook')}
                />
                {unit('from_unit', t('syllabus.fromUnit'))}
                {unit('to_unit', t('syllabus.toUnit'))}
            </div>
            <Field
                label={t('academics.description')}
                error={errors.description}
            >
                <textarea
                    className={`${inputClass} h-20 py-2`}
                    placeholder={t('syllabus.para1ToPara5')}
                    value={form.description}
                    onChange={(event) =>
                        set({ description: event.target.value })
                    }
                />
            </Field>
            <FormButtons
                label={t(
                    target ? 'syllabus.updateTarget' : 'syllabus.saveTarget',
                )}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function CopyDialog({
    years,
    onClose,
}: {
    years: Option[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const terms = useTerms();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        source_year_id: '',
        source_term: 'quarterly',
        target_year_id: '',
        target_term: 'quarterly',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));

    return (
        <FormDialog
            title={t('syllabus.copyFromPreviousTermYear')}
            text={t('syllabus.copyHint')}
            onClose={onClose}
            onSubmit={() => router.post(`${base}/copy`, form, options(onClose))}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                {(['source', 'target'] as const).map((side) => (
                    <div key={side} className="grid content-start gap-3">
                        <Pick
                            label={t(`syllabus.${side}Year`)}
                            error={errors[`${side}_year_id`]}
                            value={form[`${side}_year_id`]}
                            // Targets go from one session to another, never into the same one.
                            options={named(
                                years.filter(
                                    (year) =>
                                        side === 'source' ||
                                        String(year.id) !== form.source_year_id,
                                ),
                            )}
                            onChange={(value) =>
                                set({
                                    [`${side}_year_id`]: value,
                                    ...(side === 'source' &&
                                        value === form.target_year_id && {
                                            target_year_id: '',
                                        }),
                                })
                            }
                            empty={t('syllabus.selectYear')}
                        />
                        <Pick
                            label={t('syllabus.term')}
                            error={errors[`${side}_term`]}
                            value={form[`${side}_term`]}
                            options={terms}
                            onChange={(value) =>
                                set({ [`${side}_term`]: value })
                            }
                        />
                    </div>
                ))}
            </div>
            <FormButtons
                label={t('syllabus.copySyllabusTargets')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
