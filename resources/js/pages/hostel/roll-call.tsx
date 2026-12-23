import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { EmptyCard, Field, useSave } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { show } from '@/routes/hostel';
import { show as rollCall, store } from '@/routes/hostel/roll-call';

const STATUSES = ['present', 'away', 'missing'] as const;
type Status = (typeof STATUSES)[number];

type Row = {
    studentId: number;
    name: string;
    number: string | null;
    room: string;
    status: Status | null;
    note: string | null;
    by: string | null;
    corrected: boolean;
};
type Props = {
    hostel: { id: number; name: string };
    night: string;
    today: string;
    rows: Row[];
};

export default function RollCall({ hostel, night, today, rows }: Props) {
    const { t } = useI18n();

    return (
        <AdminPageContent>
            <Head title={t('hostel.roll.title', { name: hostel.name })} />
            <Button asChild variant="ghost" size="sm" className="self-start">
                <Link href={show.url(hostel.id)}>
                    <ArrowLeft className="size-4 rtl:rotate-180" />
                    <bdi>{hostel.name}</bdi>
                </Link>
            </Button>
            <AdminPageHeader
                title={t('hostel.roll.title', { name: hostel.name })}
                description={t('hostel.roll.description')}
            />
            <div className={cardClass}>
                <Field label={t('hostel.roll.night')} className="max-w-xs">
                    <input
                        type="date"
                        max={today}
                        className={inputClass}
                        value={night}
                        onChange={(event) =>
                            event.target.value &&
                            router.get(
                                rollCall.url(hostel.id),
                                { night: event.target.value },
                                { preserveScroll: true, replace: true },
                            )
                        }
                    />
                </Field>
            </div>
            {rows.length === 0 ? (
                <EmptyCard>{t('hostel.roll.empty')}</EmptyCard>
            ) : (
                // A new night is a new form.
                <Sheet
                    key={night}
                    hostelId={hostel.id}
                    night={night}
                    rows={rows}
                />
            )}
        </AdminPageContent>
    );
}

function Sheet({
    hostelId,
    night,
    rows,
}: {
    hostelId: number;
    night: string;
    rows: Row[];
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [marks, setMarks] = useState(() =>
        Object.fromEntries(
            rows.map((row) => [
                row.studentId,
                { status: row.status ?? '', note: row.note ?? '' },
            ]),
        ),
    );
    const marked = rows.filter((row) => marks[row.studentId]?.status);
    const set = (id: number, change: { status?: string; note?: string }) =>
        setMarks((current) => ({
            ...current,
            [id]: { ...current[id], ...change },
        }));
    const problem =
        errors.marks ??
        Object.entries(errors).find(([key]) => key.startsWith('marks.'))?.[1] ??
        errors.night;

    return (
        <form
            className="flex flex-col gap-3"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                router.post(
                    store.url(hostelId),
                    {
                        night,
                        marks: marked.map((row) => ({
                            student_id: row.studentId,
                            status: marks[row.studentId].status,
                            note: marks[row.studentId].note || null,
                        })),
                    },
                    options(),
                );
            }}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm text-muted-foreground" aria-live="polite">
                    {t('hostel.roll.left', {
                        count: n(rows.length - marked.length),
                    })}
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() =>
                        rows.forEach(
                            (row) =>
                                marks[row.studentId]?.status ||
                                set(row.studentId, { status: 'present' }),
                        )
                    }
                >
                    {t('hostel.roll.markAll')}
                </Button>
            </div>

            <ul className="grid gap-3 lg:grid-cols-2">
                {rows.map((row) => (
                    <li
                        key={row.studentId}
                        className={`${cardClass} flex min-w-0 flex-col gap-3`}
                    >
                        <fieldset className="min-w-0">
                            <legend className="font-semibold break-words">
                                <bdi>{row.name}</bdi>
                            </legend>
                            <p className="text-xs text-muted-foreground">
                                {[
                                    t('hostel.roomNamed', { name: row.room }),
                                    row.number,
                                    row.by &&
                                        t('hostel.roll.by', { name: row.by }),
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}{' '}
                                {row.corrected && (
                                    <Pill tone="wait">
                                        {t('hostel.roll.corrected')}
                                    </Pill>
                                )}
                            </p>
                            <div className="mt-2 flex flex-wrap gap-2">
                                {STATUSES.map((status) => (
                                    <label
                                        key={status}
                                        className="flex min-h-10 items-center gap-2 rounded-lg border border-border px-3 text-sm has-checked:border-primary has-checked:bg-muted"
                                    >
                                        <input
                                            type="radio"
                                            name={`status-${row.studentId}`}
                                            checked={
                                                marks[row.studentId]?.status ===
                                                status
                                            }
                                            onChange={() =>
                                                set(row.studentId, { status })
                                            }
                                        />
                                        {t(`hostel.roll.${status}`)}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                        <input
                            className={inputClass}
                            maxLength={255}
                            aria-label={`${t('hostel.roll.note')}: ${row.name}`}
                            placeholder={t('hostel.roll.note')}
                            value={marks[row.studentId]?.note ?? ''}
                            onChange={(event) =>
                                set(row.studentId, { note: event.target.value })
                            }
                        />
                    </li>
                ))}
            </ul>

            {problem && (
                <p role="alert" className="text-sm text-danger-ink">
                    {problem}
                </p>
            )}
            <div className="flex justify-end">
                <Button
                    type="submit"
                    disabled={processing || marked.length === 0}
                >
                    {t(processing ? 'classwork.saving' : 'hostel.roll.save')}
                </Button>
            </div>
        </form>
    );
}
