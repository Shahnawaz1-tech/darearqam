import { Link } from '@inertiajs/react';
import { linkClass } from '@/components/academics/shared';
import { Table, type Column } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';
import { show } from '@/routes/admin/students';

export type StudentRow = {
    id: number;
    name: string;
    father: string | null;
    number: string | null;
};

/** Name, father and number, then whatever the page wants to add. */
export function StudentTable<Row extends StudentRow>({
    rows,
    before = [],
    extra = [],
}: {
    rows: Row[];
    before?: Column<Row>[];
    extra?: Column<Row>[];
}) {
    const { t } = useI18n();

    return (
        <Table
            label={t('nav.students')}
            rows={rows}
            columns={[
                ...before,
                {
                    label: t('classwork.student'),
                    main: true,
                    cell: (row) => (
                        <Link href={show.url(row.id)} className={linkClass}>
                            <bdi>{row.name}</bdi>
                        </Link>
                    ),
                },
                {
                    label: t('academics.father'),
                    cell: (row) => row.father ?? '—',
                },
                {
                    label: t('academics.rollNumber'),
                    cell: (row) => <bdi dir="ltr">{row.number ?? '—'}</bdi>,
                },
                ...extra,
            ]}
        />
    );
}
