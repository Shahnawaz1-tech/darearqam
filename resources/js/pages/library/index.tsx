import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeftRight, Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { SelectField } from '@/components/classwork/class-fields';
import {
    ConfirmDialog,
    EmptyCard,
    Field,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Panel, Table } from '@/components/finance/shared';
import { BookForm, type Book } from '@/components/library/book-form';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { index } from '@/routes/library';
import { show } from '@/routes/library/books';
import {
    destroy as removeLibrarian,
    store as addLibrarian,
} from '@/routes/library/librarians';
import { index as loans } from '@/routes/library/loans';

type Row = Book & { copies: number; available: number; out: number };
type Filters = { search: string; category: string; branch_id: string };
type Props = {
    rows: Paginated<Row>;
    filters: Filters;
    categories: string[];
    branches: Option[];
    canName: boolean;
    librarians: Option[];
    staff: Option[];
};

const used = (filters: Filters) =>
    Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value !== ''),
    );

export default function Library({
    rows,
    filters,
    categories,
    branches,
    canName,
    librarians,
    staff,
}: Props) {
    const { t, n } = useI18n();
    const [draft, setDraft] = useState(filters);
    const [adding, setAdding] = useState(false);
    const filtered = Object.values(filters).some(Boolean);

    function apply(next: Filters) {
        setDraft(next);
        router.get(index.url(), used(next), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <AdminPageContent>
            <Head title={t('library.title')} />
            <AdminPageHeader
                title={t('library.title')}
                description={t('library.description')}
                actions={
                    <>
                        <Button onClick={() => setAdding(true)}>
                            <Plus className="size-4" />
                            {t('library.addBook')}
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={loans.url()}>
                                <ArrowLeftRight className="size-4" />
                                {t('library.loans')}
                            </Link>
                        </Button>
                    </>
                }
            />

            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    apply(draft);
                }}
                className={`${cardClass} grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4`}
            >
                <Field label={t('finance.search')}>
                    <input
                        type="search"
                        maxLength={100}
                        className={inputClass}
                        placeholder={t('library.searchHint')}
                        value={draft.search}
                        onChange={(event) =>
                            setDraft({ ...draft, search: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('library.category')}>
                    <select
                        className={inputClass}
                        value={draft.category}
                        onChange={(event) =>
                            apply({ ...draft, category: event.target.value })
                        }
                    >
                        <option value="">{t('finance.all')}</option>
                        {categories.map((category) => (
                            <option key={category} value={category}>
                                {category}
                            </option>
                        ))}
                    </select>
                </Field>
                {branches.length > 0 && (
                    <Field label={t('library.branch')}>
                        <select
                            className={inputClass}
                            value={draft.branch_id}
                            onChange={(event) =>
                                apply({
                                    ...draft,
                                    branch_id: event.target.value,
                                })
                            }
                        >
                            <option value="">{t('finance.all')}</option>
                            {branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>
                                    {branch.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
                <div>
                    <Button type="submit">{t('finance.show')}</Button>
                </div>
            </form>

            {rows.data.length === 0 ? (
                <EmptyCard>
                    {t(filtered ? 'library.noMatches' : 'library.empty')}
                </EmptyCard>
            ) : (
                <Table
                    label={t('library.books')}
                    rows={rows.data}
                    columns={[
                        {
                            label: t('library.bookTitle'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <Link
                                        href={show.url(row.id)}
                                        className="font-semibold hover:underline"
                                    >
                                        <bdi>{row.title}</bdi>
                                    </Link>
                                    <p className="text-xs font-normal text-muted-foreground">
                                        {[
                                            row.author,
                                            row.shelf &&
                                                `${t('library.shelf')}: ${row.shelf}`,
                                            row.branch,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                </>
                            ),
                        },
                        {
                            label: t('library.category'),
                            cell: (row) => <bdi>{row.category ?? '—'}</bdi>,
                        },
                        {
                            label: t('library.copies'),
                            amount: true,
                            cell: (row) => n(row.copies),
                        },
                        {
                            label: t('library.available'),
                            amount: true,
                            cell: (row) => n(row.available),
                        },
                        {
                            label: t('library.out'),
                            amount: true,
                            cell: (row) => n(row.out),
                        },
                    ]}
                    actions={(row) => (
                        <Button asChild size="sm" variant="outline">
                            <Link href={show.url(row.id)}>
                                {t('library.open')}
                            </Link>
                        </Button>
                    )}
                />
            )}
            <Pager links={rows.links} />

            {canName && <Librarians librarians={librarians} staff={staff} />}

            {adding && (
                <BookForm
                    branches={branches}
                    onClose={() => setAdding(false)}
                />
            )}
        </AdminPageContent>
    );
}

function Librarians({
    librarians,
    staff,
}: {
    librarians: Option[];
    staff: Option[];
}) {
    const { t } = useI18n();
    const { processing, options } = useSave();
    const [userId, setUserId] = useState('');
    const [removing, setRemoving] = useState<Option | null>(null);

    return (
        <Panel
            title={t('library.librarians')}
            hint={t('library.librariansHint')}
        >
            {librarians.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('library.noLibrarians')}
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {librarians.map((librarian) => (
                        <li
                            key={librarian.id}
                            className="flex flex-wrap items-center justify-between gap-2 py-2"
                        >
                            <bdi className="break-words">{librarian.name}</bdi>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setRemoving(librarian)}
                            >
                                {t('library.remove')}
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    router.post(
                        addLibrarian.url(),
                        { user_id: userId },
                        options(() => setUserId('')),
                    );
                }}
            >
                <div className="min-w-0 flex-1">
                    <SelectField
                        label={t('library.staffMember')}
                        value={userId}
                        options={staff}
                        required
                        onChange={setUserId}
                    />
                </div>
                <Button type="submit" disabled={processing || userId === ''}>
                    {t('library.addLibrarian')}
                </Button>
            </form>
            {removing && (
                <ConfirmDialog
                    title={t('library.remove')}
                    text={removing.name}
                    action={t('library.remove')}
                    processing={processing}
                    onConfirm={() =>
                        router.delete(
                            removeLibrarian.url(removing.id),
                            options(() => setRemoving(null)),
                        )
                    }
                    onClose={() => setRemoving(null)}
                />
            )}
        </Panel>
    );
}
