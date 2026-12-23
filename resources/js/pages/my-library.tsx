import { Head } from '@inertiajs/react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    EmptyCard,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Pill, Table } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';

type Row = {
    id: number;
    title: string;
    author: string | null;
    number: string;
    borrowedOn: string;
    dueOn: string;
    returnedOn: string | null;
    outcome: 'returned' | 'lost' | null;
    late: boolean;
};

export default function MyLibrary({ rows }: { rows: Paginated<Row> }) {
    const { t, locale } = useI18n();

    return (
        <AdminPageContent>
            <Head title={t('library.myTitle')} />
            <AdminPageHeader
                title={t('library.myTitle')}
                description={t('library.myDescription')}
            />
            {rows.data.length === 0 ? (
                <EmptyCard>{t('library.myEmpty')}</EmptyCard>
            ) : (
                <Table
                    label={t('library.myTitle')}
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
                                        {row.author && (
                                            <>
                                                {' · '}
                                                <bdi>{row.author}</bdi>
                                            </>
                                        )}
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
                />
            )}
            <Pager links={rows.links} />
        </AdminPageContent>
    );
}
