import { Head } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { Filters, filterQuery } from '@/components/academics/filters';
import { AcademicPage } from '@/components/academics/shared';
import type {
    ClassOption,
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { ViewTabs } from '@/components/academics/view-tabs';
import {
    EmptyCard,
    Pager,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { reports as address } from '@/routes/admin/academics';
import { exportMethod, print } from '@/routes/admin/academics/reports';

type Cell = string | number | null;
type Name =
    | 'academic_session_id'
    | 'department_id'
    | 'branch_id'
    | 'class_id'
    | 'section_id'
    | 'teacher_id';

const PLACE: Name[] = ['academic_session_id', 'department_id', 'branch_id'];
/** Only the filters a report really uses are shown. */
const USES: Record<string, { filters: Name[]; search: boolean }> = {
    sessions: { filters: [], search: false },
    departments: { filters: PLACE, search: true },
    classes: { filters: [...PLACE, 'class_id'], search: false },
    sections: {
        filters: [...PLACE, 'class_id', 'section_id', 'teacher_id'],
        search: true,
    },
    capacity: {
        filters: [...PLACE, 'class_id', 'section_id', 'teacher_id'],
        search: false,
    },
    students: {
        filters: [...PLACE, 'class_id', 'section_id'],
        search: true,
    },
    subjects: {
        filters: [...PLACE, 'class_id', 'teacher_id'],
        search: true,
    },
    teachers: {
        filters: [...PLACE, 'class_id', 'section_id', 'teacher_id'],
        search: true,
    },
    promotions: {
        filters: [...PLACE, 'class_id', 'section_id'],
        search: true,
    },
    history: { filters: [...PLACE, 'class_id', 'section_id'], search: true },
};

export default function AcademicReportsPage({
    report,
    reports,
    filters,
    columns,
    rows,
    classes,
    academicSessions,
    departments,
    branches,
    staffUsers,
}: {
    report: string;
    reports: string[];
    filters: Record<Name | 'search', string>;
    columns: { label: string; type: 'text' | 'number' | 'date' }[];
    rows: Paginated<Cell[]>;
    classes: ClassOption[];
    academicSessions: SessionOption[];
    departments: Option[];
    branches: Option[];
    staffUsers: TeacherOption[];
}) {
    const { t, n, locale } = useI18n();
    const uses = USES[report];
    const query = { ...filterQuery(filters), report };
    const offered = classes.filter(
        (item) =>
            (!filters.academic_session_id ||
                item.session_ids.includes(
                    Number(filters.academic_session_id),
                )) &&
            (!filters.department_id ||
                item.department_id === Number(filters.department_id)),
    );
    const sections =
        classes.find((item) => String(item.id) === filters.class_id)
            ?.sections ?? [];
    const lists: Record<Name, [TranslationKey, Option[], Name[]]> = {
        academic_session_id: [
            'academics.session',
            academicSessions,
            ['class_id', 'section_id'],
        ],
        department_id: [
            'academics.department',
            departments,
            ['class_id', 'section_id'],
        ],
        branch_id: ['academics.branch', branches, []],
        class_id: ['classwork.class', offered, ['section_id']],
        section_id: ['classwork.section', sections, []],
        teacher_id: ['academics.teacher', staffUsers, []],
    };
    const show = (value: Cell, type: string) =>
        value === null || value === ''
            ? '—'
            : type === 'date'
              ? formatDate(String(value), locale)
              : type === 'number'
                ? n(Number(value))
                : String(value);

    return (
        <AcademicPage
            title={t('academics.reports')}
            hint={t('academics.reportsHint')}
            actions={
                <>
                    <Button asChild variant="outline">
                        <a
                            href={print.url({ query })}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Printer className="size-4" aria-hidden="true" />
                            {t('academics.print')}
                        </a>
                    </Button>
                    <Button asChild>
                        <a href={exportMethod.url({ query })}>
                            <Download className="size-4" aria-hidden="true" />
                            {t('admissions.download')}
                        </a>
                    </Button>
                </>
            }
        >
            <Head title={t('academics.reports')} />
            <ViewTabs
                label={t('academics.reports')}
                items={reports.map((item) => ({
                    key: item,
                    label: t(`academics.report.${item}` as TranslationKey),
                    href: address.url({
                        query: {
                            report: item,
                            // The place stays when another report is opened.
                            ...filterQuery({
                                academic_session_id:
                                    filters.academic_session_id,
                                department_id: filters.department_id,
                                branch_id: filters.branch_id,
                                class_id: filters.class_id,
                            }),
                        },
                    }),
                    active: item === report,
                }))}
            />
            {uses.filters.length > 0 && (
                <Filters
                    key={report}
                    url={address.url()}
                    values={filters}
                    keep={{ report }}
                    search={uses.search ? t('academics.search') : undefined}
                    fields={uses.filters.map((name) => {
                        const [label, items, clears] = lists[name];

                        return {
                            name,
                            label: t(label),
                            clears,
                            options: items.map((item) => ({
                                value: item.id,
                                label: item.name,
                            })),
                        };
                    })}
                />
            )}
            {rows.data.length === 0 ? (
                <EmptyCard>{t('admissions.nothing')}</EmptyCard>
            ) : (
                <>
                    <p className="text-sm text-muted-foreground">
                        {t('academics.found', { count: n(rows.total) })}
                    </p>
                    <Table
                        label={t(
                            `academics.report.${report}` as TranslationKey,
                        )}
                        rows={rows.data.map((cells, id) => ({ id, cells }))}
                        columns={columns.map((column, at) => ({
                            label: column.label,
                            amount: column.type === 'number',
                            main: at === 0,
                            cell: (row: { cells: Cell[] }) => (
                                <bdi>{show(row.cells[at], column.type)}</bdi>
                            ),
                        }))}
                    />
                    <Pager links={rows.links} />
                </>
            )}
        </AcademicPage>
    );
}
