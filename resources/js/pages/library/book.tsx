import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useState } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    ConfirmDialog,
    EmptyCard,
    Field,
    FormButtons,
    useSave,
    type Option,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Panel, Pill, Table } from '@/components/finance/shared';
import { BookForm, type Book } from '@/components/library/book-form';
import { ReturnDialog, type Closing } from '@/components/library/return-dialog';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { index } from '@/routes/library';
import { destroy as deleteBook } from '@/routes/library/books';
import {
    destroy as deleteCopy,
    store as addCopies,
    update as updateCopy,
} from '@/routes/library/copies';
import { index as loans } from '@/routes/library/loans';

type Copy = {
    id: number;
    number: string;
    status: 'available' | 'lost' | 'withdrawn';
    everLent: boolean;
    loan: { id: number; borrower: string; due: string } | null;
};
type Past = {
    id: number;
    number: string;
    borrower: string;
    borrowedOn: string;
    returnedOn: string | null;
    outcome: 'returned' | 'lost' | null;
};
type Props = {
    book: Book;
    copies: Copy[];
    history: Past[];
    branches: Option[];
    today: string;
};

type Open =
    | { kind: 'change' }
    | { kind: 'delete' }
    | { kind: 'copies' }
    | { kind: 'deleteCopy'; copy: Copy }
    | { kind: 'close'; loan: Closing };

export default function BookPage({
    book,
    copies,
    history,
    branches,
    today,
}: Props) {
    const { t, locale } = useI18n();
    const [open, setOpen] = useState<Open | null>(null);
    const { processing, options } = useSave();
    const close = () => setOpen(null);
    const setStatus = (copy: Copy, status: Copy['status']) =>
        router.put(updateCopy.url(copy.id), { status }, options());

    return (
        <AdminPageContent>
            <Head title={book.title} />
            <Button asChild variant="ghost" size="sm" className="self-start">
                <Link href={index.url()}>
                    <ArrowLeft className="size-4 rtl:rotate-180" />
                    {t('library.books')}
                </Link>
            </Button>
            <AdminPageHeader
                title={book.title}
                description={[
                    book.author,
                    book.category,
                    book.language,
                    book.publisher,
                    book.shelf && `${t('library.shelf')}: ${book.shelf}`,
                    book.branch,
                ]
                    .filter(Boolean)
                    .join(' · ')}
                actions={
                    <>
                        <Button onClick={() => setOpen({ kind: 'copies' })}>
                            <Plus className="size-4" />
                            {t('library.addCopy')}
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => setOpen({ kind: 'change' })}
                        >
                            {t('library.changeBook')}
                        </Button>
                        {copies.every((copy) => !copy.everLent) && (
                            <Button
                                variant="outline"
                                onClick={() => setOpen({ kind: 'delete' })}
                            >
                                {t('library.deleteBook')}
                            </Button>
                        )}
                    </>
                }
            />

            {copies.length === 0 ? (
                <EmptyCard>{t('finance.noMatches')}</EmptyCard>
            ) : (
                <Table
                    label={t('library.copies')}
                    rows={copies}
                    faded={(copy) => copy.status !== 'available'}
                    columns={[
                        {
                            label: t('library.copy'),
                            main: true,
                            cell: (copy) => <bdi dir="ltr">{copy.number}</bdi>,
                        },
                        {
                            label: t('library.status'),
                            cell: (copy) =>
                                copy.loan ? (
                                    <>
                                        <Pill tone="info">
                                            {t('library.status.lent', {
                                                name: copy.loan.borrower,
                                            })}
                                        </Pill>
                                        <p className="text-xs text-muted-foreground">
                                            {t('library.dueOn')}:{' '}
                                            {formatDate(copy.loan.due, locale)}
                                        </p>
                                    </>
                                ) : (
                                    <Pill
                                        tone={
                                            copy.status === 'available'
                                                ? 'good'
                                                : copy.status === 'lost'
                                                  ? 'bad'
                                                  : 'quiet'
                                        }
                                    >
                                        {t(`library.status.${copy.status}`)}
                                    </Pill>
                                ),
                        },
                    ]}
                    actions={(copy) =>
                        copy.loan ? (
                            <>
                                {(['return', 'lost'] as const).map(
                                    (outcome) => (
                                        <Button
                                            key={outcome}
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setOpen({
                                                    kind: 'close',
                                                    loan: {
                                                        id: copy.loan!.id,
                                                        title: book.title,
                                                        outcome,
                                                    },
                                                })
                                            }
                                        >
                                            {t(
                                                outcome === 'lost'
                                                    ? 'library.markLost'
                                                    : 'library.return',
                                            )}
                                        </Button>
                                    ),
                                )}
                            </>
                        ) : (
                            <>
                                {copy.status === 'available' ? (
                                    <>
                                        <Button asChild size="sm">
                                            <Link
                                                href={loans.url({
                                                    query: {
                                                        lend: copy.number,
                                                    },
                                                })}
                                            >
                                                {t('library.lend')}
                                            </Link>
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={processing}
                                            onClick={() =>
                                                setStatus(copy, 'withdrawn')
                                            }
                                        >
                                            {t('library.withdraw')}
                                        </Button>
                                    </>
                                ) : (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={processing}
                                        onClick={() =>
                                            setStatus(copy, 'available')
                                        }
                                    >
                                        {t('library.markAvailable')}
                                    </Button>
                                )}
                                {!copy.everLent && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() =>
                                            setOpen({
                                                kind: 'deleteCopy',
                                                copy,
                                            })
                                        }
                                    >
                                        {t('library.deleteCopy')}
                                    </Button>
                                )}
                            </>
                        )
                    }
                />
            )}

            {history.length > 0 && (
                <Panel title={t('library.history')}>
                    <Table
                        label={t('library.history')}
                        rows={history}
                        columns={[
                            {
                                label: t('library.borrowerName'),
                                main: true,
                                cell: (row) => <bdi>{row.borrower}</bdi>,
                            },
                            {
                                label: t('library.copy'),
                                cell: (row) => (
                                    <bdi dir="ltr">{row.number}</bdi>
                                ),
                            },
                            {
                                label: t('library.borrowedOn'),
                                cell: (row) =>
                                    formatDate(row.borrowedOn, locale),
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
                    />
                </Panel>
            )}

            {open?.kind === 'change' && (
                <BookForm book={book} branches={branches} onClose={close} />
            )}
            {open?.kind === 'copies' && (
                <CopiesForm bookId={book.id} onClose={close} />
            )}
            {open?.kind === 'close' && (
                <ReturnDialog loan={open.loan} today={today} onClose={close} />
            )}
            {open?.kind === 'delete' && (
                <ConfirmDialog
                    title={t('library.deleteBook')}
                    text={t('library.deleteBookHint', { title: book.title })}
                    action={t('library.deleteBook')}
                    processing={processing}
                    onConfirm={() =>
                        router.delete(deleteBook.url(book.id), options(close))
                    }
                    onClose={close}
                />
            )}
            {open?.kind === 'deleteCopy' && (
                <ConfirmDialog
                    title={t('library.deleteCopy')}
                    text={t('library.deleteCopyHint', {
                        number: open.copy.number,
                    })}
                    action={t('library.deleteCopy')}
                    processing={processing}
                    onConfirm={() =>
                        router.delete(
                            deleteCopy.url(open.copy.id),
                            options(close),
                        )
                    }
                    onClose={close}
                />
            )}
        </AdminPageContent>
    );
}

function CopiesForm({
    bookId,
    onClose,
}: {
    bookId: number;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({ copies: '1', number: '' });

    return (
        <FormDialog
            title={t('library.addCopy')}
            text={t('library.copiesHint')}
            onClose={onClose}
            onSubmit={() =>
                router.post(addCopies.url(bookId), form, options(onClose))
            }
        >
            <Field
                label={t('library.number')}
                hint={t('library.numberHint')}
                error={errors.number}
            >
                <input
                    className={inputClass}
                    maxLength={30}
                    dir="ltr"
                    value={form.number}
                    onChange={(event) =>
                        setForm({ ...form, number: event.target.value })
                    }
                />
            </Field>
            {form.number === '' && (
                <Field label={t('library.howMany')} error={errors.copies}>
                    <input
                        type="number"
                        inputMode="numeric"
                        dir="ltr"
                        min={1}
                        max={100}
                        required
                        className={`${inputClass} text-start`}
                        value={form.copies}
                        onChange={(event) =>
                            setForm({ ...form, copies: event.target.value })
                        }
                    />
                </Field>
            )}
            <FormButtons
                label={t('library.addCopy')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
