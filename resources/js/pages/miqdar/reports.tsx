import { Head } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { ViewTabs } from '@/components/academics/view-tabs';
import {
    EmptyCard,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { isolate } from '@/components/admissions/isolate';
import { formatDate } from '@/components/exams/shared';
import { Table } from '@/components/finance/shared';
import { MiqdarFilters } from '@/components/miqdar/filters';
import { MiqdarPage } from '@/components/miqdar/shared';
import type { Choices, FilterValues } from '@/components/miqdar/types';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type Cell = string | number | null;

export default function MiqdarReports({
    report,
    reports,
    hasPeriod,
    columns,
    rows,
    filters,
    choices,
    base,
}: {
    report: string;
    reports: string[];
    hasPeriod: boolean;
    columns: { label: string; type: 'text' | 'number' | 'percent' | 'date' }[];
    rows: Paginated<Cell[]>;
    filters: FilterValues;
    choices: Choices;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const url = `${base}/reports`;
    const query = { ...filters, report };
    const show = (value: Cell, type: string) => {
        if (value === null || value === '') return '—';
        if (type === 'date') return formatDate(String(value), locale);
        if (type === 'number') return n(Number(value));
        if (type === 'percent') return `${n(Number(value))}%`;

        // "42–44" keeps its order beside an Urdu word.
        return String(value).replace(/\d+–\d+/g, isolate);
    };

    return (
        <MiqdarPage
            base={base}
            title={t('miqdar.reports')}
            hint={t('academics.reportsHint')}
            actions={
                <>
                    <Button asChild variant="outline">
                        <a
                            href={address(`${url}/print`, query)}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Printer className="size-4" aria-hidden="true" />
                            {t('academics.print')}
                        </a>
                    </Button>
                    <Button asChild>
                        <a href={address(`${url}/export`, query)}>
                            <Download className="size-4" aria-hidden="true" />
                            {t('admissions.download')}
                        </a>
                    </Button>
                </>
            }
        >
            <Head title={t('miqdar.reports')} />
            <ViewTabs
                label={t('miqdar.reports')}
                items={reports.map((item) => ({
                    key: item,
                    label: t(`miqdar.report.${item}` as TranslationKey),
                    href: address(url, {
                        report: item,
                        session: filters.session,
                        department: filters.department,
                        branch: filters.branch,
                        class: filters.class,
                    }),
                    active: item === report,
                }))}
            />
            <MiqdarFilters
                key={report}
                url={url}
                values={filters}
                choices={choices}
                period={hasPeriod}
                day={!hasPeriod}
                keep={{ report }}
            />
            {rows.data.length === 0 ? (
                <EmptyCard>{t('miqdar.reportEmpty')}</EmptyCard>
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {t('academics.found', { count: n(rows.total) })}
                    </p>
                    <Table
                        label={t(`miqdar.report.${report}` as TranslationKey)}
                        rows={rows.data.map((cells, id) => ({ id, cells }))}
                        columns={columns.map((column, at) => ({
                            label: column.label,
                            amount: ['number', 'percent'].includes(column.type),
                            main: at === 0,
                            cell: (row: { cells: Cell[] }) => (
                                <bdi
                                    className={
                                        column.type === 'text'
                                            ? undefined
                                            : 'whitespace-nowrap'
                                    }
                                >
                                    {show(row.cells[at], column.type)}
                                </bdi>
                            ),
                        }))}
                    />
                    <Pager links={rows.links} />
                </>
            )}
        </MiqdarPage>
    );
}
