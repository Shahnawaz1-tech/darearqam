import { router } from '@inertiajs/react';
import {
    CalendarPlus,
    Eye,
    EyeOff,
    Printer,
    Trash2,
    Wand2,
} from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { useSave, weekdayName } from '@/components/classwork/shared';
import { useErrors } from '@/components/finance/dialogs';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { cardClass, formatDate, inputClass, type DatedPaper } from './shared';
import { useLeaveGuard } from './use-leave-guard';
import { clockSpan } from './watch-duties';

export type SubjectOption = {
    id: number;
    name: string;
    total_marks: number;
    passing_marks: number;
};

type Props = {
    url: string;
    papers: DatedPaper[];
    subjects: SubjectOption[];
    /** Days with lessons. 0 is Sunday. */
    workingDays: number[];
    startsOn: string | null;
    /** Where papers with no hall of their own are held. */
    hall: string | null;
    editable: boolean;
    /** Why it cannot be changed now, for people who otherwise could. */
    lockedNote?: string;
    canAnnounce: boolean;
    announced: boolean;
};

const DAY = 86_400_000;
const stamp = (date: string) => Date.parse(`${date}T00:00:00Z`);
const weekday = (date: string) => new Date(stamp(date)).getUTCDay();
const after = (date: string, days: number) =>
    new Date(stamp(date) + days * DAY).toISOString().slice(0, 10);

/** A paper without an end only takes its first minute, as on the server. */
const sameHours = (one: DatedPaper, two: DatedPaper) =>
    one.time === two.time ||
    (one.time !== null &&
        two.time !== null &&
        ((one.time < two.time && two.time < (one.ends_at ?? '')) ||
            (two.time < one.time && one.time < (two.ends_at ?? ''))));

/** The papers of an exam: when, where, and out of how many marks. */
export function DateSheetTab({
    url,
    papers,
    subjects,
    workingDays,
    startsOn,
    hall,
    editable,
    lockedNote,
    canAnnounce,
    announced,
}: Props) {
    const { t, n, locale } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [rows, setRows] = useState<DatedPaper[]>(papers);
    const [filling, setFilling] = useState(false);
    const dirty = editable && JSON.stringify(rows) !== JSON.stringify(papers);
    useLeaveGuard(dirty);
    const unused = subjects.filter(
        (subject) => !rows.some((row) => row.subject_id === subject.id),
    );
    const total = rows.reduce((sum, row) => sum + row.total_marks, 0);

    const change = (id: number, value: Partial<DatedPaper>) =>
        setRows((all) =>
            all.map((row) =>
                row.subject_id === id ? { ...row, ...value } : row,
            ),
        );

    function add(id: number) {
        const subject = subjects.find((item) => item.id === id);
        if (!subject) return;
        setRows([
            ...rows,
            {
                id: null,
                subject_id: subject.id,
                name: subject.name,
                total_marks: subject.total_marks,
                passing_marks: subject.passing_marks,
                date: null,
                time: null,
                ends_at: null,
                hall: null,
            },
        ]);
    }

    function warning(row: DatedPaper): string | null {
        if (!row.date) return null;
        const clash = rows.find(
            (other) =>
                other.subject_id !== row.subject_id &&
                other.date === row.date &&
                sameHours(row, other),
        );
        if (clash) return t('exams.sameTime', { subject: clash.name });

        return workingDays.includes(weekday(row.date))
            ? null
            : t('exams.dayOff', {
                  day: weekdayName(weekday(row.date), locale),
              });
    }

    function save() {
        router.put(
            url,
            {
                papers: rows.map((row) => ({
                    subject_id: row.subject_id,
                    date: row.date || null,
                    time: row.time || null,
                    ends_at: (row.time && row.ends_at) || null,
                    hall: row.hall || null,
                    total_marks: row.total_marks,
                    passing_marks: row.passing_marks,
                })),
            },
            options(),
        );
    }

    const columns =
        '@3xl:grid-cols-[minmax(8rem,1.3fr)_9.5rem_7.5rem_7.5rem_minmax(6rem,1fr)_5rem_5rem_2.25rem]';

    return (
        <section className="grid gap-3">
            <div
                className={`${cardClass} flex flex-wrap items-center justify-between gap-3 !p-3`}
            >
                <p className="flex min-w-0 items-center gap-2 text-sm">
                    {announced ? (
                        <Eye
                            aria-hidden="true"
                            className="size-4 shrink-0 text-success-ink"
                        />
                    ) : (
                        <EyeOff
                            aria-hidden="true"
                            className="size-4 shrink-0 text-muted-foreground"
                        />
                    )}
                    {announced ? t('exams.announced') : t('exams.notAnnounced')}
                </p>
                <div className="flex flex-wrap gap-2">
                    {editable && rows.length > 0 && (
                        <Button
                            size="sm"
                            variant="outline"
                            aria-expanded={filling}
                            onClick={() => setFilling(!filling)}
                        >
                            <Wand2 aria-hidden="true" />
                            {t('exams.fillDates')}
                        </Button>
                    )}
                    {canAnnounce && (
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={processing || dirty}
                            onClick={() =>
                                router.post(
                                    url.replace(/date-sheet$/, 'announce'),
                                    { announce: !announced },
                                    options(),
                                )
                            }
                        >
                            {announced ? t('exams.hide') : t('exams.announce')}
                        </Button>
                    )}
                    <Button asChild size="sm" variant="outline">
                        <a
                            href={`${url}/print`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Printer aria-hidden="true" />
                            {t('exams.print')}
                        </a>
                    </Button>
                </div>
                <InputError message={errors.exam} className="basis-full" />
            </div>

            {lockedNote && (
                <p className="rounded-xl border border-info-border bg-info-soft px-3 py-2 text-sm text-info-ink">
                    {lockedNote}
                </p>
            )}

            {editable && filling && (
                <FillDates
                    workingDays={workingDays}
                    startsOn={startsOn}
                    onClose={() => setFilling(false)}
                    onFill={(plan) => {
                        let day = plan.first;
                        const free = (date: string) =>
                            plan.skipOff &&
                            workingDays.length > 0 &&
                            !workingDays.includes(weekday(date));
                        setRows(
                            rows.map((row) => {
                                while (free(day)) day = after(day, 1);
                                const date = day;
                                day = after(day, 1 + plan.gap);

                                return {
                                    ...row,
                                    date,
                                    time: plan.time || row.time,
                                    ends_at: plan.time
                                        ? plan.ends_at || null
                                        : row.ends_at,
                                    hall: plan.hall || row.hall,
                                };
                            }),
                        );
                        setFilling(false);
                    }}
                />
            )}

            {rows.length === 0 && (
                <p
                    className={`${cardClass} py-10 text-center text-sm text-muted-foreground`}
                >
                    {t('exams.noSubjects')}
                </p>
            )}

            {rows.length > 0 && !editable && (
                <div className={`${cardClass} overflow-x-auto !p-0`}>
                    <table className="w-full text-sm">
                        <caption className="sr-only">
                            {t('exams.tab.dateSheet')}
                        </caption>
                        <thead className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                            <tr>
                                {[
                                    t('exams.chooseSubject'),
                                    t('exams.field.date'),
                                    t('exams.time'),
                                    t('exams.field.hall'),
                                    t('exams.totalMarks'),
                                    t('exams.passMarks'),
                                ].map((label) => (
                                    <th
                                        key={label}
                                        scope="col"
                                        className="px-4 py-2.5 text-start font-medium whitespace-nowrap"
                                    >
                                        {label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {papers.map((paper) => (
                                <tr key={paper.subject_id}>
                                    <th
                                        scope="row"
                                        className="px-4 py-3 text-start font-semibold"
                                    >
                                        <bdi>{paper.name}</bdi>
                                    </th>
                                    <td className="px-4 py-3 whitespace-nowrap">
                                        {formatDate(paper.date, locale)}
                                        {paper.date && (
                                            <span className="block text-xs text-muted-foreground">
                                                {weekdayName(
                                                    weekday(paper.date),
                                                    locale,
                                                )}
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 whitespace-nowrap">
                                        <bdi>
                                            {clockSpan(
                                                paper.time,
                                                paper.ends_at,
                                                locale,
                                            ) || '—'}
                                        </bdi>
                                    </td>
                                    <td className="px-4 py-3">
                                        <bdi>{paper.hall ?? hall ?? '—'}</bdi>
                                    </td>
                                    <td className="px-4 py-3 tabular-nums">
                                        {n(paper.total_marks)}
                                    </td>
                                    <td className="px-4 py-3 tabular-nums">
                                        {n(paper.passing_marks)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {editable && (
                <form
                    className="@container grid gap-3"
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    {rows.length > 0 && (
                        <div className={`${cardClass} !p-0`}>
                            <div
                                aria-hidden="true"
                                className={`hidden gap-2 border-b border-border px-4 py-2.5 text-xs font-medium text-muted-foreground @3xl:grid ${columns}`}
                            >
                                <span>{t('exams.chooseSubject')}</span>
                                <span>{t('exams.field.date')}</span>
                                <span>{t('timetable.from')}</span>
                                <span>{t('timetable.to')}</span>
                                <span>{t('exams.field.hall')}</span>
                                <span>{t('exams.totalMarks')}</span>
                                <span>{t('exams.passMarks')}</span>
                            </div>
                            <div className="divide-y divide-border">
                                {rows.map((row) => {
                                    const warn = warning(row);

                                    return (
                                        <fieldset
                                            key={row.subject_id}
                                            className={`grid min-w-0 grid-cols-2 gap-2 px-4 py-3 @3xl:items-center @3xl:py-2 ${columns}`}
                                        >
                                            <legend className="sr-only">
                                                {row.name}
                                            </legend>
                                            <div className="col-span-2 flex items-center justify-between gap-2 @3xl:col-span-1">
                                                <bdi className="min-w-0 font-semibold break-words">
                                                    {row.name}
                                                </bdi>
                                                <Remove
                                                    name={row.name}
                                                    className="@3xl:hidden"
                                                    disabled={rows.length === 1}
                                                    onClick={() =>
                                                        setRows(
                                                            rows.filter(
                                                                (item) =>
                                                                    item !==
                                                                    row,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </div>
                                            <Cell label={t('exams.field.date')}>
                                                <input
                                                    type="date"
                                                    className={inputClass}
                                                    value={row.date ?? ''}
                                                    onChange={(event) =>
                                                        change(row.subject_id, {
                                                            date:
                                                                event.target
                                                                    .value ||
                                                                null,
                                                        })
                                                    }
                                                />
                                            </Cell>
                                            <Cell label={t('timetable.from')}>
                                                <input
                                                    type="time"
                                                    className={inputClass}
                                                    value={row.time ?? ''}
                                                    onChange={(event) =>
                                                        change(row.subject_id, {
                                                            time:
                                                                event.target
                                                                    .value ||
                                                                null,
                                                        })
                                                    }
                                                />
                                            </Cell>
                                            <Cell label={t('timetable.to')}>
                                                <input
                                                    type="time"
                                                    className={inputClass}
                                                    disabled={!row.time}
                                                    value={
                                                        (row.time &&
                                                            row.ends_at) ??
                                                        ''
                                                    }
                                                    onChange={(event) =>
                                                        change(row.subject_id, {
                                                            ends_at:
                                                                event.target
                                                                    .value ||
                                                                null,
                                                        })
                                                    }
                                                />
                                            </Cell>
                                            <Cell
                                                label={t('exams.field.hall')}
                                                className="@3xl:col-span-1"
                                            >
                                                <input
                                                    dir="auto"
                                                    className={inputClass}
                                                    maxLength={80}
                                                    placeholder={hall ?? ''}
                                                    value={row.hall ?? ''}
                                                    onChange={(event) =>
                                                        change(row.subject_id, {
                                                            hall:
                                                                event.target
                                                                    .value ||
                                                                null,
                                                        })
                                                    }
                                                />
                                            </Cell>
                                            <Cell label={t('exams.totalMarks')}>
                                                <input
                                                    type="number"
                                                    min={1}
                                                    max={1000}
                                                    required
                                                    className={inputClass}
                                                    value={
                                                        row.total_marks || ''
                                                    }
                                                    onChange={(event) =>
                                                        change(row.subject_id, {
                                                            total_marks: Number(
                                                                event.target
                                                                    .value,
                                                            ),
                                                        })
                                                    }
                                                />
                                            </Cell>
                                            <Cell label={t('exams.passMarks')}>
                                                <input
                                                    type="number"
                                                    min={0}
                                                    max={row.total_marks}
                                                    required
                                                    className={inputClass}
                                                    value={row.passing_marks}
                                                    onChange={(event) =>
                                                        change(row.subject_id, {
                                                            passing_marks:
                                                                Number(
                                                                    event.target
                                                                        .value,
                                                                ),
                                                        })
                                                    }
                                                />
                                            </Cell>
                                            <Remove
                                                name={row.name}
                                                className="hidden @3xl:inline-flex"
                                                disabled={rows.length === 1}
                                                onClick={() =>
                                                    setRows(
                                                        rows.filter(
                                                            (item) =>
                                                                item !== row,
                                                        ),
                                                    )
                                                }
                                            />
                                            {warn && (
                                                <p className="col-span-full text-xs font-medium text-warning-ink">
                                                    {warn}
                                                </p>
                                            )}
                                        </fieldset>
                                    );
                                })}
                            </div>
                        </div>
                    )}
                    {unused.length > 0 && (
                        <label className="flex w-fit max-w-full items-center gap-2 text-sm font-medium">
                            <CalendarPlus
                                aria-hidden="true"
                                className="size-4 shrink-0"
                            />
                            <select
                                className={`${inputClass} !w-auto min-w-0`}
                                aria-label={t('exams.addSubject')}
                                value=""
                                onChange={(event) =>
                                    add(Number(event.target.value))
                                }
                            >
                                <option value="">
                                    {t('exams.addSubject')}
                                </option>
                                {unused.map((subject) => (
                                    <option key={subject.id} value={subject.id}>
                                        {subject.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {rows.length > 0 && (
                        <SaveBar
                            note={
                                dirty
                                    ? t('exams.dateSheetUnsaved')
                                    : t('exams.dateSheetTotal', {
                                          papers: n(rows.length),
                                          marks: n(total),
                                      })
                            }
                            error={
                                errors.papers ??
                                Object.entries(errors).find(([key]) =>
                                    key.startsWith('papers.'),
                                )?.[1]
                            }
                            dirty={dirty}
                            processing={processing}
                            label={t('exams.saveDateSheet')}
                            onDiscard={() => setRows(papers)}
                        />
                    )}
                </form>
            )}
        </section>
    );
}

/** Stays in view while a long sheet is filled in. */
export function SaveBar({
    note,
    error,
    dirty,
    disabled = false,
    processing,
    label,
    onDiscard,
    onSave,
    children,
}: {
    note: string;
    error?: string;
    dirty: boolean;
    disabled?: boolean;
    processing: boolean;
    label: string;
    onDiscard: () => void;
    /** Left out inside a form, where the button submits it. */
    onSave?: () => void;
    children?: ReactNode;
}) {
    const { t } = useI18n();

    return (
        <div
            className={`${cardClass} z-10 grid gap-2 !p-3 ${dirty ? 'sticky bottom-20 !border-brand/40 shadow-lg md:bottom-3' : ''}`}
        >
            {children}
            <InputError message={error} />
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span role="status" className="text-sm text-muted-foreground">
                    {note}
                </span>
                <span className="flex gap-2">
                    {dirty && (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={processing}
                            onClick={onDiscard}
                        >
                            {t('exams.discard')}
                        </Button>
                    )}
                    <Button
                        type={onSave ? 'button' : 'submit'}
                        disabled={processing || !dirty || disabled}
                        onClick={onSave}
                    >
                        {processing ? t('exams.saving') : label}
                    </Button>
                </span>
            </div>
        </div>
    );
}

type Plan = {
    first: string;
    time: string;
    ends_at: string;
    hall: string;
    gap: number;
    skipOff: boolean;
};

/** Gives every paper a day in one go. Each can still be moved by hand. */
function FillDates({
    workingDays,
    startsOn,
    onFill,
    onClose,
}: {
    workingDays: number[];
    startsOn: string | null;
    onFill: (plan: Plan) => void;
    onClose: () => void;
}) {
    const { t, n, locale } = useI18n();
    const [plan, setPlan] = useState<Plan>({
        first: startsOn ?? '',
        time: '',
        ends_at: '',
        hall: '',
        gap: 0,
        skipOff: true,
    });
    const off = [0, 1, 2, 3, 4, 5, 6].filter(
        (day) => !workingDays.includes(day),
    );

    return (
        <form
            className={`${cardClass} grid gap-3 !border-brand/40`}
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                onFill(plan);
            }}
        >
            <p className="text-sm text-muted-foreground">
                {t('exams.fillDatesHint')}
            </p>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <Cell label={t('exams.firstPaper')} always>
                    <input
                        type="date"
                        required
                        className={inputClass}
                        value={plan.first}
                        onChange={(event) =>
                            setPlan({ ...plan, first: event.target.value })
                        }
                    />
                </Cell>
                <Cell label={t('timetable.from')} always>
                    <input
                        type="time"
                        className={inputClass}
                        value={plan.time}
                        onChange={(event) =>
                            setPlan({ ...plan, time: event.target.value })
                        }
                    />
                </Cell>
                <Cell label={t('timetable.to')} always>
                    <input
                        type="time"
                        className={inputClass}
                        disabled={plan.time === ''}
                        value={plan.time === '' ? '' : plan.ends_at}
                        onChange={(event) =>
                            setPlan({ ...plan, ends_at: event.target.value })
                        }
                    />
                </Cell>
                <Cell label={t('exams.field.hall')} always>
                    <input
                        dir="auto"
                        className={inputClass}
                        maxLength={80}
                        value={plan.hall}
                        onChange={(event) =>
                            setPlan({ ...plan, hall: event.target.value })
                        }
                    />
                </Cell>
                <Cell label={t('exams.gap')} always>
                    <select
                        className={inputClass}
                        value={plan.gap}
                        onChange={(event) =>
                            setPlan({
                                ...plan,
                                gap: Number(event.target.value),
                            })
                        }
                    >
                        <option value={0}>{t('exams.everyDay')}</option>
                        {[1, 2, 3].map((days) => (
                            <option key={days} value={days}>
                                {t('exams.daysBetween', { count: n(days) })}
                            </option>
                        ))}
                    </select>
                </Cell>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-3">
                {off.length > 0 && off.length < 7 ? (
                    <label className="flex cursor-pointer items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4 accent-brand"
                            checked={plan.skipOff}
                            onChange={(event) =>
                                setPlan({
                                    ...plan,
                                    skipOff: event.target.checked,
                                })
                            }
                        />
                        {t('exams.skipDaysOff', {
                            days: off
                                .map((day) => weekdayName(day, locale))
                                .join(locale === 'en' ? ', ' : '، '),
                        })}
                    </label>
                ) : (
                    <span />
                )}
                <span className="flex gap-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        {t('exams.close')}
                    </Button>
                    <Button type="submit">{t('exams.fillNow')}</Button>
                </span>
            </div>
        </form>
    );
}

function Remove({
    name,
    className,
    disabled,
    onClick,
}: {
    name: string;
    className: string;
    disabled: boolean;
    onClick: () => void;
}) {
    const { t } = useI18n();

    return (
        <Button
            type="button"
            size="icon"
            variant="ghost"
            className={className}
            aria-label={`${t('exams.remove')}: ${name}`}
            disabled={disabled}
            onClick={onClick}
        >
            <Trash2 aria-hidden="true" />
        </Button>
    );
}

/** The label shows where there is no column heading above. */
function Cell({
    label,
    always = false,
    className = '',
    children,
}: {
    label: string;
    always?: boolean;
    className?: string;
    children: ReactNode;
}) {
    return (
        <label
            className={`grid min-w-0 content-start gap-1 text-xs font-medium ${className}`}
        >
            <span data-slot="label" className={always ? '' : '@3xl:sr-only'}>
                {label}
            </span>
            {children}
        </label>
    );
}
