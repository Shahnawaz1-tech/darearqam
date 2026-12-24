import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { SelectField } from '@/components/classwork/class-fields';
import {
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import {
    StudentPicker,
    type StudentChoice,
} from '@/components/classwork/student-picker';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill, Table } from '@/components/finance/shared';
import { ReturnDialog, type Closing } from '@/components/library/return-dialog';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { index } from '@/routes/library';
import { index as loans, store } from '@/routes/library/loans';

const SHOWN = ['out', 'late', 'closed'] as const;

type Row = {
    id: number;
    title: string;
    number: string;
    borrower: string;
    who: string | null;
    staff: boolean;
    borrowedOn: string;
    dueOn: string;
    returnedOn: string | null;
    outcome: 'returned' | 'lost' | null;
    late: boolean;
};
type Filters = { show: (typeof SHOWN)[number]; search: string };
type Props = {
    rows: Paginated<Row>;
    filters: Filters;
    lend: string;
    lateCount: number;
    classes: Option[];
    students?: StudentChoice[];
    staff: Option[];
    today: string;
};

export default function Loans({
    rows,
    filters,
    lend,
    lateCount,
    classes,
    students,
    staff,
    today,
}: Props) {
    const { t, n, locale } = useI18n();
    const [search, setSearch] = useState(filters.search);
    // A copy chosen on the book's page opens the form at once.
    const [lending, setLending] = useState<string | null>(lend || null);
    const [closing, setClosing] = useState<Closing | null>(null);

    function apply(next: Filters) {
        router.get(
            loans.url(),
            {
                show: next.show,
                ...(next.search ? { search: next.search } : {}),
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <AdminPageContent>
            <Head title={t('library.loans')} />
            <Button asChild variant="ghost" size="sm" className="self-start">
                <Link href={index.url()}>
                    <ArrowLeft className="size-4 rtl:rotate-180" />
                    {t('library.books')}
                </Link>
            </Button>
            <AdminPageHeader
                title={t('library.loans')}
                description={t('library.loansDescription')}
                actions={
                    <Button onClick={() => setLending('')}>
                        <Plus className="size-4" />
                        {t('library.lendTitle')}
                    </Button>
                }
            />

            <nav
                aria-label={t('library.loans')}
                className="flex flex-wrap gap-2"
            >
                {SHOWN.map((show) => (
                    <Button
                        key={show}
                        size="sm"
                        variant={filters.show === show ? 'default' : 'outline'}
                        aria-current={
                            filters.show === show ? 'page' : undefined
                        }
                        onClick={() => apply({ ...filters, show })}
                    >
                        {t(`library.show.${show}`, { count: n(lateCount) })}
                    </Button>
                ))}
            </nav>

            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    apply({ ...filters, search });
                }}
                className={`${cardClass} flex flex-wrap items-end gap-3`}
            >
                <Field label={t('finance.search')} className="min-w-0 flex-1">
                    <input
                        type="search"
                        maxLength={100}
                        className={inputClass}
                        placeholder={t('library.loanSearch')}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                </Field>
                <Button type="submit">{t('finance.show')}</Button>
            </form>

            {rows.data.length === 0 ? (
                <EmptyCard>{t('library.noLoans')}</EmptyCard>
            ) : (
                <Table
                    label={t('library.loans')}
                    rows={rows.data}
                    columns={[
                        {
                            label: t('library.bookTitle'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi className="break-words">
                                        {row.title}
                                    </bdi>
                                    <p className="text-xs font-normal text-muted-foreground">
                                        <bdi dir="ltr">{row.number}</bdi>
                                    </p>
                                </>
                            ),
                        },
                        {
                            label: t('library.borrowerName'),
                            cell: (row) => (
                                <>
                                    <bdi>{row.borrower}</bdi>
                                    <p className="text-xs text-muted-foreground">
                                        {row.staff
                                            ? t('library.staffMember')
                                            : row.who}
                                    </p>
                                </>
                            ),
                        },
                        {
                            label: t('library.borrowedOn'),
                            cell: (row) => formatDate(row.borrowedOn, locale),
                        },
                        {
                            label: t('library.dueOn'),
                            cell: (row) => (
                                <>
                                    {formatDate(row.dueOn, locale)}{' '}
                                    {row.late && (
                                        <Pill tone="bad">
                                            {t('library.late')}
                                        </Pill>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: t('library.returnedOn'),
                            cell: (row) => (
                                <>
                                    {row.returnedOn
                                        ? formatDate(row.returnedOn, locale)
                                        : '—'}{' '}
                                    {row.outcome === 'lost' && (
                                        <Pill tone="bad">
                                            {t('library.lost')}
                                        </Pill>
                                    )}
                                </>
                            ),
                        },
                    ]}
                    actions={(row) =>
                        row.returnedOn === null && (
                            <>
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        setClosing({
                                            id: row.id,
                                            title: row.title,
                                            outcome: 'return',
                                        })
                                    }
                                >
                                    {t('library.return')}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setClosing({
                                            id: row.id,
                                            title: row.title,
                                            outcome: 'lost',
                                        })
                                    }
                                >
                                    {t('library.markLost')}
                                </Button>
                            </>
                        )
                    }
                />
            )}
            <Pager links={rows.links} />

            {lending !== null && (
                <LendForm
                    number={lending}
                    classes={classes}
                    students={students}
                    staff={staff}
                    today={today}
                    onClose={() => setLending(null)}
                />
            )}
            {closing && (
                <ReturnDialog
                    loan={closing}
                    today={today}
                    onClose={() => setClosing(null)}
                />
            )}
        </AdminPageContent>
    );
}

const inTwoWeeks = (day: string) => {
    const date = new Date(`${day}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + 14);

    return date.toISOString().slice(0, 10);
};

function LendForm({
    number,
    classes,
    students,
    staff,
    today,
    onClose,
}: {
    number: string;
    classes: Option[];
    students?: StudentChoice[];
    staff: Option[];
    today: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [to, setTo] = useState<'student' | 'staff'>('student');
    const [form, setForm] = useState({
        number,
        student_id: '',
        user_id: '',
        borrowed_on: today,
        due_on: inTwoWeeks(today),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('library.lendTitle')}
            onClose={onClose}
            onSubmit={() => router.post(store.url(), form, options(onClose))}
        >
            <Field label={t('library.number')} error={errors.number}>
                <input
                    className={inputClass}
                    required
                    maxLength={30}
                    dir="ltr"
                    value={form.number}
                    onChange={(event) => set({ number: event.target.value })}
                />
            </Field>
            <fieldset>
                <legend className="mb-1 text-sm font-medium">
                    {t('library.borrower')}
                </legend>
                <div className="flex flex-wrap gap-2">
                    {(['student', 'staff'] as const).map((kind) => (
                        <label
                            key={kind}
                            className="flex min-h-10 items-center gap-2 rounded-lg border border-border px-3 text-sm has-checked:border-primary has-checked:bg-muted"
                        >
                            <input
                                type="radio"
                                name="borrower"
                                checked={to === kind}
                                onChange={() => {
                                    setTo(kind);
                                    set({ student_id: '', user_id: '' });
                                }}
                            />
                            {t(
                                kind === 'student'
                                    ? 'library.student'
                                    : 'library.staffMember',
                            )}
                        </label>
                    ))}
                </div>
            </fieldset>
            {to === 'student' ? (
                <StudentPicker
                    classes={classes}
                    students={students}
                    value={form.student_id}
                    error={errors.student_id}
                    onChange={(student_id) => set({ student_id })}
                />
            ) : (
                <SelectField
                    label={t('library.staffMember')}
                    value={form.user_id}
                    options={staff}
                    required
                    error={errors.user_id ?? errors.student_id}
                    onChange={(user_id) => set({ user_id })}
                />
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    label={t('library.borrowedOn')}
                    error={errors.borrowed_on}
                >
                    <input
                        type="date"
                        required
                        max={today}
                        className={inputClass}
                        value={form.borrowed_on}
                        onChange={(event) =>
                            set({ borrowed_on: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('library.dueOn')} error={errors.due_on}>
                    <input
                        type="date"
                        required
                        min={form.borrowed_on}
                        className={inputClass}
                        value={form.due_on}
                        onChange={(event) =>
                            set({ due_on: event.target.value })
                        }
                    />
                </Field>
            </div>
            <FormButtons
                label={t('library.lend')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
