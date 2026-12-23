import { router, usePage } from '@inertiajs/react';
import { Plus, Printer, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { cardClass, formatDate, inputClass, type Paper } from './shared';

export type SubjectOption = {
    id: number;
    name: string;
    total_marks: number;
    passing_marks: number;
};

type Props = {
    url: string;
    papers: Paper[];
    subjects: SubjectOption[];
    editable: boolean;
    canAnnounce: boolean;
    announced: boolean;
};

export function DateSheetTab({
    url,
    papers,
    subjects,
    editable,
    canAnnounce,
    announced,
}: Props) {
    const { t, locale } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const [rows, setRows] = useState<Paper[]>(papers);
    const [processing, setProcessing] = useState(false);
    const unused = subjects.filter(
        (subject) => !rows.some((row) => row.subject_id === subject.id),
    );

    const options = {
        preserveScroll: true,
        preserveState: true,
        onSuccess: (page: { props: Record<string, unknown> }) => {
            const flash = page.props.flash as { success?: string };
            if (flash?.success) toast.success(flash.success);
        },
        onFinish: () => setProcessing(false),
    };

    function change(index: number, value: Partial<Paper>) {
        setRows(
            rows.map((row, at) => (at === index ? { ...row, ...value } : row)),
        );
    }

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
                hall: null,
            },
        ]);
    }

    function save(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        router.put(
            url,
            {
                papers: rows.map((row) => ({
                    subject_id: row.subject_id,
                    date: row.date || null,
                    time: row.time || null,
                    hall: row.hall || null,
                    total_marks: row.total_marks,
                    passing_marks: row.passing_marks,
                })),
            },
            options,
        );
    }

    return (
        <section className={`${cardClass} grid gap-4`}>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm text-muted-foreground">
                    {announced ? t('exams.announced') : t('exams.notAnnounced')}
                </p>
                <div className="flex flex-wrap gap-2">
                    {canAnnounce && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    url.replace('date-sheet', 'announce'),
                                    { announce: !announced },
                                    options,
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
                            <Printer className="size-4" />
                            {t('exams.print')}
                        </a>
                    </Button>
                </div>
            </div>
            <InputError message={errors.exam ?? errors.papers} />

            {!editable ? (
                <ul className="divide-y divide-border">
                    {papers.map((paper) => (
                        <li
                            key={paper.subject_id}
                            className="flex flex-wrap justify-between gap-2 py-2 text-sm"
                        >
                            <bdi className="font-medium">{paper.name}</bdi>
                            <span className="text-muted-foreground">
                                {formatDate(paper.date, locale)}{' '}
                                <span dir="ltr">{paper.time}</span> {paper.hall}{' '}
                                · {t('exams.totalMarks')}: {paper.total_marks}
                            </span>
                        </li>
                    ))}
                </ul>
            ) : (
                <form onSubmit={save} className="grid gap-3">
                    {rows.map((row, index) => (
                        <fieldset
                            key={row.subject_id}
                            // A date input cannot shrink much below 10rem.
                            className="grid grid-cols-[repeat(auto-fill,minmax(10rem,1fr))] gap-2 rounded-xl border border-border p-3"
                        >
                            <legend className="px-1 font-semibold">
                                <bdi>{row.name}</bdi>
                            </legend>
                            <Cell label={t('exams.field.date')}>
                                <input
                                    type="date"
                                    className={inputClass}
                                    value={row.date ?? ''}
                                    onChange={(event) =>
                                        change(index, {
                                            date: event.target.value,
                                        })
                                    }
                                />
                            </Cell>
                            <Cell label={t('exams.time')}>
                                <input
                                    type="time"
                                    className={inputClass}
                                    value={row.time ?? ''}
                                    onChange={(event) =>
                                        change(index, {
                                            time: event.target.value,
                                        })
                                    }
                                />
                            </Cell>
                            <Cell label={t('exams.field.hall')}>
                                <input
                                    className={inputClass}
                                    maxLength={80}
                                    value={row.hall ?? ''}
                                    onChange={(event) =>
                                        change(index, {
                                            hall: event.target.value,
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
                                    value={row.total_marks}
                                    onChange={(event) =>
                                        change(index, {
                                            total_marks: Number(
                                                event.target.value,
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
                                        change(index, {
                                            passing_marks: Number(
                                                event.target.value,
                                            ),
                                        })
                                    }
                                />
                            </Cell>
                            <Button
                                type="button"
                                variant="ghost"
                                className="self-end justify-self-start"
                                aria-label={`${t('exams.remove')}: ${row.name}`}
                                disabled={rows.length === 1}
                                onClick={() =>
                                    setRows(
                                        rows.filter((_, at) => at !== index),
                                    )
                                }
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        </fieldset>
                    ))}
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        {unused.length > 0 ? (
                            <label className="flex items-center gap-2 text-sm">
                                <Plus className="size-4" />
                                <select
                                    className={`${inputClass} !w-auto`}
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
                                        <option
                                            key={subject.id}
                                            value={subject.id}
                                        >
                                            {subject.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        ) : (
                            <span />
                        )}
                        <Button
                            type="submit"
                            disabled={processing || rows.length === 0}
                        >
                            {t('exams.saveDateSheet')}
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}

function Cell({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <label className="grid min-w-0 gap-1 text-xs font-medium">
            {label}
            {children}
        </label>
    );
}
