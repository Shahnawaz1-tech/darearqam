import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, Download, Plus, Printer, Upload } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { SelectField } from '@/components/classwork/class-fields';
import {
    ConfirmDialog,
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, inputClass, type Mark } from '@/components/exams/shared';
import {
    WifaqMarks,
    WifaqSubjects,
    type WifaqPaper,
} from '@/components/exams/wifaq-papers';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import {
    Pill,
    Stat,
    Stats,
    Table,
    type Column,
} from '@/components/finance/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import {
    card,
    destroy,
    exportMethod,
    importMethod,
    index,
    print,
    publish,
    save,
    store,
} from '@/routes/admin/wifaq';

const VIEWS = ['list', 'results'] as const;
type View = (typeof VIEWS)[number];

type Row = {
    id: number;
    studentId: number;
    name: string;
    father: string | null;
    number: string | null;
    dateOfBirth: string | null;
    bForm: string | null;
    registration: string | null;
    missing: string[];
    missingNames: string[];
    rollNumber: string | null;
    obtained: number | null;
    total: number | null;
    grade: string | null;
    outcome: string | null;
    published: boolean;
    /** By subject. Empty where only the totals are recorded. */
    marks: Record<string, Mark>;
};

type Candidate = { id: number; name: string; father: string | null };

type Props = {
    rows: Paginated<Row>;
    papers: WifaqPaper[];
    suggestedPapers: { name: string; total: number }[];
    filters: {
        year: number;
        level: string;
        view: View;
        show: '' | 'missing' | 'noresult';
        search: string;
        addClass: number | null;
    };
    years: number[];
    levels: { value: string; name: string; count: number }[];
    summary: {
        total: number;
        missing: number;
        results: number;
        published: number;
    };
    outcomes: { value: string; name: string }[];
    classes: Option[];
    candidates: Candidate[];
};

/** The box names the server uses, and the row value each one edits. */
const FIELDS = {
    registration: 'registration',
    roll_number: 'rollNumber',
    marks_obtained: 'obtained',
    marks_total: 'total',
    grade: 'grade',
    outcome: 'outcome',
} as const;
type Name = keyof typeof FIELDS;
type Draft = Record<number, Partial<Record<Name, string>>>;

export default function Wifaq({
    rows,
    papers,
    suggestedPapers,
    filters,
    years,
    levels,
    summary,
    outcomes,
    classes,
    candidates,
}: Props) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [search, setSearch] = useState(filters.search);
    const [draft, setDraft] = useState<Draft>({});
    const [dialog, setDialog] = useState<
        'add' | 'upload' | 'publish' | 'unpublish' | 'subjects' | null
    >(null);
    const [marking, setMarking] = useState<Row | null>(null);
    const [removing, setRemoving] = useState<Row | null>(null);

    const exam = { year: filters.year, level: filters.level };
    const dirty = Object.keys(draft).length;
    const level = levels.find((item) => item.value === filters.level);

    function apply(change: Partial<Props['filters']>) {
        const next = { ...filters, ...change };
        router.get(
            index.url(),
            {
                year: next.year,
                level: next.level,
                view: next.view,
                ...(next.show ? { show: next.show } : {}),
                ...(next.search ? { search: next.search } : {}),
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    /** A box: what was typed, or what is saved. Typing back the saved value clears the change. */
    function box(row: Row, name: Name, label: string, extra = '') {
        const saved = String(row[FIELDS[name]] ?? '');
        const value = draft[row.id]?.[name] ?? saved;
        const error = errors[`rows.${row.id}.${name}`];
        // Marks by subject add up by themselves.
        const summed =
            name.startsWith('marks') && Object.keys(row.marks).length > 0;
        const locked = (row.published && name !== 'registration') || summed;
        const change = (next: string) =>
            setDraft((current) => {
                const fields = { ...current[row.id], [name]: next };
                if (next === saved) delete fields[name];
                const rest = { ...current };
                if (Object.keys(fields).length === 0) delete rest[row.id];
                else rest[row.id] = fields;

                return rest;
            });
        const shared = {
            'aria-label': `${label}: ${row.name}`,
            'aria-invalid': Boolean(error),
            disabled: locked,
            title: summed ? t('wifaq.summed') : undefined,
            className: `${inputClass} ${extra} disabled:opacity-60`,
        };

        return (
            <>
                {name === 'outcome' ? (
                    <select
                        {...shared}
                        value={value}
                        onChange={(event) => change(event.target.value)}
                    >
                        <option value="">—</option>
                        {outcomes.map((item) => (
                            <option key={item.value} value={item.value}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                ) : (
                    <input
                        {...shared}
                        dir={name === 'grade' ? 'auto' : 'ltr'}
                        inputMode={
                            name.startsWith('marks') ? 'numeric' : undefined
                        }
                        maxLength={name === 'grade' ? 60 : 30}
                        list={name === 'grade' ? 'wifaq-grades' : undefined}
                        value={value}
                        onChange={(event) => change(event.target.value)}
                    />
                )}
                <InputError message={error} className="mt-1" />
            </>
        );
    }

    function saveDraft() {
        router.put(
            save.url(),
            {
                ...exam,
                rows: Object.entries(draft).map(([id, fields]) => ({
                    id: Number(id),
                    ...fields,
                })),
            },
            options(() => setDraft({})),
        );
    }

    const student: Column<Row> = {
        label: t('wifaq.name'),
        main: true,
        cell: (row) => (
            <div className="min-w-32">
                <bdi className="font-medium">{row.name}</bdi>
                <p className="text-xs font-normal text-muted-foreground">
                    <bdi>{row.father}</bdi>
                    {row.number && (
                        <>
                            {' · '}
                            <bdi dir="ltr">{row.number}</bdi>
                        </>
                    )}
                </p>
            </div>
        ),
    };

    const columns: Column<Row>[] =
        filters.view === 'list'
            ? [
                  student,
                  {
                      label: t('wifaq.dateOfBirth'),
                      cell: (row) => (
                          <bdi dir="ltr" className="whitespace-nowrap">
                              {row.dateOfBirth ?? '—'}
                          </bdi>
                      ),
                  },
                  {
                      label: t('wifaq.bForm'),
                      cell: (row) => (
                          <bdi dir="ltr" className="whitespace-nowrap">
                              {row.bForm ?? '—'}
                          </bdi>
                      ),
                  },
                  {
                      label: t('wifaq.registration'),
                      cell: (row) =>
                          box(
                              row,
                              'registration',
                              t('wifaq.registration'),
                              'min-w-28',
                          ),
                  },
                  {
                      label: t('wifaq.details'),
                      cell: (row) =>
                          row.missing.length === 0 ? (
                              <Pill tone="good">{t('wifaq.complete')}</Pill>
                          ) : (
                              <div className="flex flex-wrap items-center gap-1">
                                  {row.missingNames.map((name) => (
                                      <Pill key={name} tone="bad">
                                          {name}
                                      </Pill>
                                  ))}
                                  {row.missing.some(
                                      (field) => field !== 'registrationNumber',
                                  ) && (
                                      <Link
                                          href={`/admin/students/${row.studentId}/edit`}
                                          className="text-xs font-semibold text-foreground underline"
                                      >
                                          {t('wifaq.editStudent')}
                                      </Link>
                                  )}
                              </div>
                          ),
                  },
              ]
            : [
                  student,
                  {
                      label: t('wifaq.rollNumber'),
                      cell: (row) =>
                          box(
                              row,
                              'roll_number',
                              t('wifaq.rollNumber'),
                              'min-w-24',
                          ),
                  },
                  {
                      label: t('wifaq.obtained'),
                      cell: (row) =>
                          box(
                              row,
                              'marks_obtained',
                              t('wifaq.obtained'),
                              'min-w-16 max-w-24',
                          ),
                  },
                  {
                      label: t('wifaq.total'),
                      cell: (row) =>
                          box(
                              row,
                              'marks_total',
                              t('wifaq.total'),
                              'min-w-16 max-w-24',
                          ),
                  },
                  {
                      label: t('wifaq.grade'),
                      cell: (row) =>
                          box(row, 'grade', t('wifaq.grade'), 'min-w-24'),
                  },
                  {
                      label: t('wifaq.result'),
                      cell: (row) => (
                          <div className="min-w-28">
                              {box(row, 'outcome', t('wifaq.result'))}
                              {row.published && (
                                  <p className="mt-1">
                                      <Pill tone="info">
                                          {t('wifaq.published')}
                                      </Pill>
                                  </p>
                              )}
                          </div>
                      ),
                  },
              ];

    return (
        <AdminPageContent className="exam-page">
            <Head title={t('wifaq.title')} />
            <AdminPageHeader
                title={t('wifaq.title')}
                description={t('wifaq.description')}
                actions={
                    <Button onClick={() => setDialog('add')}>
                        <Plus className="size-4" />
                        {t('wifaq.add')}
                    </Button>
                }
            />

            <p className="text-sm text-muted-foreground">
                {t('wifaq.noUpload')}
            </p>

            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    apply({ search });
                }}
                className={`${cardClass} grid gap-3 sm:grid-cols-2 lg:grid-cols-[auto_1fr_auto_1fr_auto] lg:items-end`}
            >
                <Field label={t('wifaq.year')}>
                    <select
                        className={inputClass}
                        value={filters.year}
                        disabled={dirty > 0}
                        onChange={(event) =>
                            apply({ year: Number(event.target.value) })
                        }
                    >
                        {years.map((year) => (
                            <option key={year} value={year}>
                                {year}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('wifaq.darja')}>
                    <select
                        className={inputClass}
                        value={filters.level}
                        disabled={dirty > 0}
                        onChange={(event) =>
                            apply({ level: event.target.value })
                        }
                    >
                        {levels.map((item) => (
                            <option key={item.value} value={item.value}>
                                {item.name}
                                {item.count ? ` (${n(item.count)})` : ''}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('wifaq.show')}>
                    <select
                        className={inputClass}
                        value={filters.show}
                        disabled={dirty > 0}
                        onChange={(event) =>
                            apply({
                                show: event.target
                                    .value as Props['filters']['show'],
                            })
                        }
                    >
                        <option value="">{t('wifaq.show.all')}</option>
                        <option value="missing">
                            {t('wifaq.show.missing')}
                        </option>
                        <option value="noresult">
                            {t('wifaq.show.noresult')}
                        </option>
                    </select>
                </Field>
                <Field label={t('wifaq.search')}>
                    <input
                        type="search"
                        maxLength={100}
                        className={inputClass}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                </Field>
                <Button type="submit" disabled={dirty > 0}>
                    {t('finance.show')}
                </Button>
            </form>

            <Stats>
                <Stat label={t('wifaq.onList')} value={n(summary.total)} />
                <Stat
                    label={t('wifaq.show.missing')}
                    value={n(summary.missing)}
                    tone={summary.missing ? 'bad' : 'plain'}
                />
                <Stat
                    label={t('wifaq.withResult')}
                    value={n(summary.results)}
                />
                <Stat
                    label={t('wifaq.published')}
                    value={n(summary.published)}
                />
            </Stats>

            <div className="flex flex-wrap items-center justify-between gap-2">
                <nav
                    aria-label={t('wifaq.title')}
                    className="flex flex-wrap gap-2"
                >
                    {VIEWS.map((view) => (
                        <Button
                            key={view}
                            size="sm"
                            variant={
                                filters.view === view ? 'default' : 'outline'
                            }
                            aria-current={
                                filters.view === view ? 'page' : undefined
                            }
                            disabled={dirty > 0}
                            onClick={() => apply({ view })}
                        >
                            {t(`wifaq.view.${view}`)}
                        </Button>
                    ))}
                </nav>
                {summary.total > 0 && (
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={print.url({
                                    query: { ...exam, sheet: filters.view },
                                })}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer className="size-4" />
                                {filters.view === 'list'
                                    ? t('wifaq.printList')
                                    : t('wifaq.printResults')}
                            </a>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                            <a href={exportMethod.url({ query: exam })}>
                                <Download className="size-4" />
                                {t('wifaq.download')}
                            </a>
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={dirty > 0}
                            onClick={() => setDialog('upload')}
                        >
                            <Upload className="size-4" />
                            {t('wifaq.upload')}
                        </Button>
                        {filters.view === 'results' && (
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={dirty > 0}
                                onClick={() => setDialog('subjects')}
                            >
                                <BookOpen className="size-4" />
                                {t('wifaq.subjects')} ({n(papers.length)})
                            </Button>
                        )}
                        {filters.view === 'results' && summary.results > 0 && (
                            <Button
                                size="sm"
                                disabled={dirty > 0}
                                onClick={() => setDialog('publish')}
                            >
                                {t('wifaq.publish')}
                            </Button>
                        )}
                        {filters.view === 'results' &&
                            summary.published > 0 && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={dirty > 0}
                                    onClick={() => setDialog('unpublish')}
                                >
                                    {t('wifaq.unpublish')}
                                </Button>
                            )}
                    </div>
                )}
            </div>

            {rows.total === 0 ? (
                <EmptyCard>
                    {summary.total === 0
                        ? t('wifaq.empty')
                        : t('wifaq.noMatch')}
                </EmptyCard>
            ) : (
                <Table
                    label={level?.name ?? t('wifaq.title')}
                    rows={rows.data}
                    columns={columns}
                    wide={filters.view === 'results'}
                    actions={(row) => {
                        const printable =
                            filters.view === 'results' && row.outcome !== null;
                        if (row.published && !printable) return null;

                        return (
                            <div className="flex flex-wrap justify-end gap-1">
                                {filters.view === 'results' &&
                                    papers.length > 0 &&
                                    !row.published && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={dirty > 0}
                                            onClick={() => setMarking(row)}
                                        >
                                            {t('wifaq.enterMarks')}
                                        </Button>
                                    )}
                                {printable && (
                                    <Button asChild size="sm" variant="ghost">
                                        <a
                                            href={card.url(row.id)}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            {t('wifaq.printCard')}
                                        </a>
                                    </Button>
                                )}
                                {!row.published && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        disabled={dirty > 0}
                                        onClick={() => setRemoving(row)}
                                    >
                                        {t('wifaq.remove')}
                                    </Button>
                                )}
                            </div>
                        );
                    }}
                />
            )}

            <datalist id="wifaq-grades">
                {['ممتاز', 'جید جداً', 'جید', 'مقبول', 'راسب'].map((grade) => (
                    <option key={grade} value={grade} />
                ))}
            </datalist>

            {dirty > 0 ? (
                <div
                    className={`${cardClass} sticky bottom-20 z-10 flex flex-wrap items-center justify-between gap-2 shadow-lg md:bottom-3`}
                >
                    <p role="status" className="text-sm font-medium">
                        {t('wifaq.unsaved', { count: n(dirty) })}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            disabled={processing}
                            onClick={() => setDraft({})}
                        >
                            {t('wifaq.discard')}
                        </Button>
                        <Button disabled={processing} onClick={saveDraft}>
                            {processing
                                ? t('classwork.saving')
                                : t('wifaq.save')}
                        </Button>
                    </div>
                </div>
            ) : (
                <Pager links={rows.links} />
            )}

            {filters.view === 'list' && (
                <p className="text-xs text-muted-foreground">
                    {t('wifaq.guideNote')}
                </p>
            )}

            {dialog === 'add' && (
                <AddDialog
                    exam={exam}
                    title={level?.name ?? ''}
                    classes={classes}
                    addClass={filters.addClass}
                    candidates={candidates}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'upload' && (
                <UploadDialog exam={exam} onClose={() => setDialog(null)} />
            )}
            {(dialog === 'publish' || dialog === 'unpublish') && (
                <ConfirmDialog
                    title={t(`wifaq.${dialog}`)}
                    text={t(`wifaq.${dialog}Text`)}
                    action={t(`wifaq.${dialog}`)}
                    destructive={dialog === 'unpublish'}
                    processing={processing}
                    onConfirm={() =>
                        router.post(
                            publish.url(),
                            { ...exam, publish: dialog === 'publish' },
                            options(undefined, () => setDialog(null)),
                        )
                    }
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'subjects' && (
                <WifaqSubjects
                    exam={exam}
                    title={level?.name ?? ''}
                    papers={papers}
                    suggested={suggestedPapers}
                    onClose={() => setDialog(null)}
                />
            )}
            {marking && (
                <WifaqMarks
                    exam={exam}
                    row={marking}
                    papers={papers}
                    outcomes={outcomes}
                    onClose={() => setMarking(null)}
                />
            )}
            {removing && (
                <ConfirmDialog
                    title={t('wifaq.removeTitle')}
                    text={t('wifaq.removeText', { name: removing.name })}
                    action={t('wifaq.remove')}
                    processing={processing}
                    onConfirm={() =>
                        router.delete(
                            destroy.url(removing.id),
                            options(() => setRemoving(null)),
                        )
                    }
                    onClose={() => setRemoving(null)}
                />
            )}
        </AdminPageContent>
    );
}

type Exam = { year: number; level: string };

/** Pick a class, then the students of it who sit this exam. All start ticked. */
function AddDialog({
    exam,
    title,
    classes,
    addClass,
    candidates,
    onClose,
}: {
    exam: Exam;
    title: string;
    classes: Option[];
    addClass: number | null;
    candidates: Candidate[];
    onClose: () => void;
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [chosen, setChosen] = useState(addClass ? String(addClass) : '');
    const [left, setLeft] = useState<number[]>([]);
    const [loading, setLoading] = useState(false);
    const picked = candidates.filter((item) => !left.includes(item.id));

    function load(id: string) {
        setChosen(id);
        setLeft([]);
        router.reload({
            only: ['candidates', 'filters'],
            data: { add_class: id || undefined },
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    return (
        <FormDialog
            title={t('wifaq.addTitle')}
            text={`${title} · ${exam.year}`}
            onClose={onClose}
            onSubmit={() =>
                picked.length > 0 &&
                router.post(
                    store.url(),
                    { ...exam, student_ids: picked.map((item) => item.id) },
                    options(onClose),
                )
            }
        >
            <SelectField
                label={t('wifaq.class')}
                value={chosen}
                options={classes}
                onChange={load}
            />
            {chosen !== '' &&
                !loading &&
                (candidates.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('wifaq.noCandidates')}
                    </p>
                ) : (
                    <>
                        <label className="flex items-center gap-2 text-sm font-medium">
                            <input
                                type="checkbox"
                                checked={left.length === 0}
                                onChange={(event) =>
                                    setLeft(
                                        event.target.checked
                                            ? []
                                            : candidates.map((item) => item.id),
                                    )
                                }
                            />
                            {t('wifaq.selectAll')}
                        </label>
                        <ul className="max-h-60 divide-y divide-border overflow-y-auto rounded-lg border border-border">
                            {candidates.map((item) => (
                                <li key={item.id}>
                                    <label className="flex items-center gap-2 px-3 py-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={!left.includes(item.id)}
                                            onChange={(event) =>
                                                setLeft((current) =>
                                                    event.target.checked
                                                        ? current.filter(
                                                              (id) =>
                                                                  id !==
                                                                  item.id,
                                                          )
                                                        : [...current, item.id],
                                                )
                                            }
                                        />
                                        <span className="min-w-0">
                                            <bdi className="block">
                                                {item.name}
                                            </bdi>
                                            <bdi className="block text-xs text-muted-foreground">
                                                {item.father}
                                            </bdi>
                                        </span>
                                    </label>
                                </li>
                            ))}
                        </ul>
                        <p className="text-xs text-muted-foreground">
                            {t('wifaq.selected', { count: n(picked.length) })}
                        </p>
                    </>
                ))}
            <InputError message={errors.student_ids} />
            <FormButtons
                label={t('wifaq.addButton')}
                processing={processing}
                disabled={picked.length === 0}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function UploadDialog({ exam, onClose }: { exam: Exam; onClose: () => void }) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [file, setFile] = useState<File | null>(null);

    return (
        <FormDialog
            title={t('wifaq.uploadTitle')}
            text={t('wifaq.uploadText')}
            onClose={onClose}
            onSubmit={() =>
                file &&
                router.post(
                    importMethod.url(),
                    { ...exam, file },
                    { ...options(onClose), forceFormData: true },
                )
            }
        >
            <Field label={t('wifaq.file')} error={errors.file}>
                <input
                    type="file"
                    accept=".csv,text/csv"
                    required
                    className={inputClass}
                    onChange={(event) =>
                        setFile(event.target.files?.[0] ?? null)
                    }
                />
            </Field>
            <FormButtons
                label={t('wifaq.upload')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
