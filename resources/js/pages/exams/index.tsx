import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarDays,
    FileText,
    Pencil,
    Plus,
    Printer,
    Search,
    Settings2,
    Table2,
    Trash2,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { RowMenu } from '@/components/academics/row-menu';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    ConfirmDialog,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import {
    ComingPapers,
    type ComingPaper,
} from '@/components/exams/coming-papers';
import { ExamForm, type ClassChoice } from '@/components/exams/exam-form';
import {
    Bar,
    cardClass,
    formatDate,
    formatDay,
    inputClass,
    percent,
    StagePill,
    stageOf,
    typeKey,
    type ExamHeader,
    type Progress,
} from '@/components/exams/shared';
import { Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

type Exam = ExamHeader & {
    canEdit: boolean;
    canDelete: boolean;
    progress: Progress;
};
type Filters = { search: string; class_id: string; status: string };
type Props = {
    exams: Paginated<Exam>;
    classes: Option[];
    creatable: ClassChoice[];
    counts: Record<'all' | 'draft' | 'published' | 'cancelled', number>;
    coming: ComingPaper[];
    filters: Filters;
    types: string[];
    years: string[];
    today: string;
    canManageRules: boolean;
    base: string;
};

const STATUSES = ['', 'draft', 'published', 'cancelled'] as const;

export default function ExamsIndex({
    exams,
    classes,
    creatable,
    counts,
    coming,
    filters,
    types,
    years,
    today,
    canManageRules,
    base,
}: Props) {
    const { t, n, locale } = useI18n();
    const { processing, options } = useSave();
    const [search, setSearch] = useState(filters.search);
    const [form, setForm] = useState<Exam | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Exam | null>(null);
    const filtered = Boolean(
        filters.search || filters.class_id || filters.status,
    );
    const open = (url: string) => () =>
        void window.open(url, '_blank', 'noreferrer');

    function apply(change: Partial<Filters>) {
        router.get(
            base,
            Object.fromEntries(
                Object.entries({ ...filters, search, ...change }).filter(
                    ([, value]) => value !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <AdminPageContent>
            <Head title={t('exams.title')} />
            <AdminPageHeader
                title={t('exams.title')}
                description={t('exams.description')}
                actions={
                    <>
                        {canManageRules && (
                            <Button asChild variant="outline">
                                <Link href={`${base}/rules`}>
                                    <Settings2 aria-hidden="true" />
                                    {t('exams.rules')}
                                </Link>
                            </Button>
                        )}
                        {creatable.length > 0 && (
                            <Button onClick={() => setForm('new')}>
                                <Plus aria-hidden="true" />
                                {t('exams.new')}
                            </Button>
                        )}
                    </>
                }
            />

            {coming.length > 0 && !filtered && (
                <ComingPapers papers={coming} today={today} base={base} />
            )}

            <div className="space-y-3">
                <div
                    className={`${cardClass} flex flex-col gap-3 !p-3 lg:flex-row lg:items-center lg:justify-between`}
                >
                    <div
                        role="group"
                        aria-label={t('exams.allStatuses')}
                        className="flex flex-wrap gap-1"
                    >
                        {STATUSES.map((status) => {
                            const on = filters.status === status;

                            return (
                                <button
                                    key={status}
                                    type="button"
                                    aria-pressed={on}
                                    onClick={() => apply({ status })}
                                    className={`inline-flex min-h-9 items-center gap-2 rounded-xl px-3 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-ring ${on ? 'bg-brand text-brand-foreground' : 'text-foreground-tertiary hover:bg-subtle'}`}
                                >
                                    {status === ''
                                        ? t('exams.all')
                                        : t(`exams.status.${status}`)}
                                    <span
                                        className={`rounded-full px-1.5 text-xs tabular-nums ${on ? 'bg-white/20' : 'bg-subtle'}`}
                                    >
                                        {n(counts[status || 'all'])}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                    <form
                        role="search"
                        onSubmit={(event: FormEvent) => {
                            event.preventDefault();
                            apply({});
                        }}
                        className="flex flex-col gap-2 sm:flex-row lg:w-[30rem]"
                    >
                        <select
                            className={`${inputClass} sm:!w-44`}
                            aria-label={t('exams.field.class')}
                            value={filters.class_id}
                            onChange={(event) =>
                                apply({ class_id: event.target.value })
                            }
                        >
                            <option value="">{t('exams.allClasses')}</option>
                            {classes.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                        <span className="relative min-w-0 flex-1">
                            <Search
                                aria-hidden="true"
                                className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <input
                                type="search"
                                dir="auto"
                                maxLength={100}
                                className={`${inputClass} !ps-9`}
                                aria-label={t('exams.search')}
                                placeholder={t('exams.search')}
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </span>
                        <Button
                            type="submit"
                            variant="outline"
                            className="h-10"
                        >
                            {t('exams.filter')}
                        </Button>
                    </form>
                </div>

                {exams.data.length === 0 ? (
                    <section className={`${cardClass} py-12 text-center`}>
                        <FileText
                            aria-hidden="true"
                            className="mx-auto size-8 text-muted-foreground"
                        />
                        <p className="mt-3 font-semibold">{t('exams.empty')}</p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {filtered
                                ? t('exams.emptyFiltered')
                                : creatable.length > 0
                                  ? t('exams.emptyHint')
                                  : t('exams.emptyNoClass')}
                        </p>
                        {!filtered && creatable.length > 0 && (
                            <Button
                                className="mt-4"
                                onClick={() => setForm('new')}
                            >
                                <Plus aria-hidden="true" />
                                {t('exams.new')}
                            </Button>
                        )}
                    </section>
                ) : (
                    <Table
                        wide
                        label={t('exams.title')}
                        rows={exams.data}
                        faded={(exam) => exam.status === 'cancelled'}
                        columns={[
                            {
                                label: t('exams.field.title'),
                                main: true,
                                cell: (exam) => (
                                    <Link
                                        href={`${base}/${exam.id}`}
                                        className="group block min-w-40"
                                    >
                                        <bdi className="font-semibold group-hover:underline">
                                            {exam.title}
                                        </bdi>
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            {t(typeKey(exam.type))}
                                            {exam.academicYear && (
                                                <>
                                                    {' · '}
                                                    <bdi>
                                                        {exam.academicYear}
                                                    </bdi>
                                                </>
                                            )}
                                        </span>
                                    </Link>
                                ),
                            },
                            {
                                label: t('exams.field.class'),
                                cell: (exam) => (
                                    <>
                                        <bdi className="font-medium">
                                            {exam.className ?? '—'}
                                        </bdi>
                                        <span className="block text-xs text-muted-foreground">
                                            {t('exams.studentCount', {
                                                count: n(
                                                    exam.progress.students,
                                                ),
                                            })}
                                        </span>
                                    </>
                                ),
                            },
                            {
                                label: t('exams.dates'),
                                cell: (exam) => (
                                    <Dates exam={exam} locale={locale} />
                                ),
                            },
                            {
                                label: t('exams.tab.marks'),
                                cell: (exam) => <Entered exam={exam} />,
                            },
                            {
                                label: t('exams.stage'),
                                cell: (exam) => (
                                    <div className="space-y-1">
                                        <StagePill
                                            stage={stageOf(
                                                exam.status,
                                                exam.progress,
                                            )}
                                        />
                                        {exam.progress.results !== null &&
                                            exam.progress.results > 0 && (
                                                <p className="text-xs text-muted-foreground">
                                                    {t('exams.passedOf', {
                                                        passed: n(
                                                            exam.progress
                                                                .passed ?? 0,
                                                        ),
                                                        total: n(
                                                            exam.progress
                                                                .results,
                                                        ),
                                                    })}
                                                </p>
                                            )}
                                    </div>
                                ),
                            },
                        ]}
                        actions={(exam) => (
                            <>
                                <Button asChild size="sm" variant="outline">
                                    <Link href={`${base}/${exam.id}`}>
                                        {t('exams.open')}
                                    </Link>
                                </Button>
                                <RowMenu
                                    name={exam.title}
                                    items={[
                                        exam.canEdit &&
                                            exam.status !== 'cancelled' && {
                                                label: t('exams.edit'),
                                                icon: Pencil,
                                                onSelect: () => setForm(exam),
                                            },
                                        exam.status !== 'cancelled' && {
                                            label: t('exams.printDateSheet'),
                                            icon: CalendarDays,
                                            onSelect: open(
                                                `${base}/${exam.id}/date-sheet/print`,
                                            ),
                                        },
                                        (exam.progress.results ?? 0) > 0 && {
                                            label: t('exams.printResultSheet'),
                                            icon: Table2,
                                            onSelect: open(
                                                `${base}/${exam.id}/result-sheet/print`,
                                            ),
                                        },
                                        (exam.progress.results ?? 0) > 0 &&
                                            base.startsWith('/admin') && {
                                                label: t('exams.printAll'),
                                                icon: Printer,
                                                onSelect: open(
                                                    `${base}/${exam.id}/result-cards/print`,
                                                ),
                                            },
                                        exam.canDelete && {
                                            label: t('exams.delete'),
                                            icon: Trash2,
                                            destructive: true,
                                            onSelect: () => setDeleting(exam),
                                        },
                                    ]}
                                />
                            </>
                        )}
                    />
                )}
                <Pager links={exams.links} />
            </div>

            {form !== null && (
                <ExamForm
                    base={base}
                    exam={form === 'new' ? undefined : form}
                    classes={creatable}
                    types={types}
                    years={years}
                    onClose={() => setForm(null)}
                />
            )}
            {deleting && (
                <ConfirmDialog
                    title={t('exams.delete')}
                    text={t('exams.deleteText', {
                        name: `${deleting.title} – ${deleting.className ?? ''}`,
                    })}
                    action={t('exams.delete')}
                    processing={processing}
                    onConfirm={() =>
                        router.delete(`${base}/${deleting.id}`, {
                            ...options(),
                            onFinish: () => setDeleting(null),
                        })
                    }
                    onClose={() => setDeleting(null)}
                />
            )}
        </AdminPageContent>
    );
}

function Dates({ exam, locale }: { exam: Exam; locale: string }) {
    const { t, n } = useI18n();
    const { firstDate, lastDate, papers } = exam.progress;

    return (
        <>
            <bdi className="whitespace-nowrap">
                {firstDate && lastDate && firstDate !== lastDate
                    ? `${formatDay(firstDate, locale)} – ${formatDay(lastDate, locale)}`
                    : formatDate(firstDate ?? exam.examDate, locale)}
            </bdi>
            <span className="block text-xs text-muted-foreground">
                {t('exams.paperCount', { count: n(papers) })}
            </span>
        </>
    );
}

function Entered({ exam }: { exam: Exam }) {
    const { t, n } = useI18n();
    const { entered, expected } = exam.progress;
    const done = percent(entered, expected);

    return (
        <div className="min-w-28">
            <p className="mb-1 text-xs text-muted-foreground tabular-nums">
                {t('exams.entered', { done: n(entered), total: n(expected) })}
            </p>
            <Bar value={done} tone={done >= 100 ? 'good' : 'brand'} />
        </div>
    );
}
