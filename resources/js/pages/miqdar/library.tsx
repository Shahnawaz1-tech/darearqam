import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Filters } from '@/components/academics/filters';
import { linkClass } from '@/components/academics/shared';
import { ViewTabs } from '@/components/academics/view-tabs';
import {
    EmptyCard,
    Pager,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { Pill, Table } from '@/components/finance/shared';
import { MiqdarPage } from '@/components/miqdar/shared';
import {
    SyllabusPill,
    useProgramName,
    type SyllabusSummary,
} from '@/components/miqdar/syllabus';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

type Row = SyllabusSummary & {
    topics: number;
    has_draft: boolean;
    classes: string[];
    can_change: boolean;
};

export default function MiqdarLibrary({
    syllabi,
    show,
    filters,
    sessions,
    departments,
    programs,
    base,
}: {
    syllabi: Paginated<Row>;
    show: 'syllabi' | 'templates' | 'archived';
    filters: {
        session: string;
        department: string;
        program: string;
        search: string;
    };
    sessions: Option[];
    departments: Option[];
    programs: string[];
    base: string;
}) {
    const { t, n } = useI18n();
    const programName = useProgramName();
    const url = `${base}/syllabi`;

    return (
        <MiqdarPage
            base={base}
            title={t('miqdar.library')}
            hint={t('miqdar.libraryHint')}
            actions={
                <Button asChild>
                    <Link
                        href={address(
                            `${url}/create`,
                            show === 'templates' ? { template: 1 } : {},
                        )}
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        {t(
                            show === 'templates'
                                ? 'miqdar.newTemplate'
                                : 'miqdar.newSyllabus',
                        )}
                    </Link>
                </Button>
            }
        >
            <Head title={t('miqdar.library')} />
            <ViewTabs
                label={t('miqdar.library')}
                items={(['syllabi', 'templates', 'archived'] as const).map(
                    (key) => ({
                        key,
                        label: t(`miqdar.show.${key}`),
                        href: address(url, { show: key }),
                        active: key === show,
                    }),
                )}
            />
            <Filters
                key={show}
                url={url}
                values={filters}
                keep={{ show }}
                search={t('miqdar.searchTitle')}
                fields={[
                    ...(show === 'syllabi'
                        ? [
                              {
                                  name: 'session',
                                  label: t('academics.session'),
                                  options: sessions.map((item) => ({
                                      value: item.id,
                                      label: item.name,
                                  })),
                              },
                          ]
                        : []),
                    {
                        name: 'department',
                        label: t('academics.department'),
                        options: departments.map((item) => ({
                            value: item.id,
                            label: item.name,
                        })),
                    },
                    {
                        name: 'program',
                        label: t('miqdar.programLabel'),
                        options: programs.map((program) => ({
                            value: program,
                            label: programName(program),
                        })),
                    },
                ]}
            />
            {syllabi.data.length === 0 ? (
                <EmptyCard>{t(`miqdar.empty.${show}`)}</EmptyCard>
            ) : (
                <>
                    <Table
                        label={t('miqdar.library')}
                        rows={syllabi.data}
                        columns={[
                            {
                                label: t('miqdar.syllabus'),
                                main: true,
                                cell: (row) => (
                                    <>
                                        <Link
                                            href={`${url}/${row.id}`}
                                            className={linkClass}
                                        >
                                            <bdi>{row.title}</bdi>
                                        </Link>
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            {programName(
                                                row.program,
                                                row.program_name,
                                            )}
                                        </span>
                                    </>
                                ),
                            },
                            {
                                label: t('academics.session'),
                                cell: (row) => <bdi>{row.session ?? '—'}</bdi>,
                            },
                            {
                                label: t('academics.department'),
                                cell: (row) => (
                                    <bdi>{row.department ?? '—'}</bdi>
                                ),
                            },
                            {
                                label: t('miqdar.topics'),
                                amount: true,
                                cell: (row) => n(row.topics),
                            },
                            {
                                label: t('miqdar.followedBy'),
                                cell: (row) =>
                                    row.classes.length === 0 ? (
                                        '—'
                                    ) : (
                                        <span className="block min-w-32">
                                            {row.classes
                                                .slice(0, 3)
                                                .map((name) => (
                                                    <bdi
                                                        key={name}
                                                        className="block"
                                                    >
                                                        {name}
                                                    </bdi>
                                                ))}
                                            {row.classes.length > 3 &&
                                                t('miqdar.andMore', {
                                                    count: n(
                                                        row.classes.length - 3,
                                                    ),
                                                })}
                                        </span>
                                    ),
                            },
                            {
                                label: t('miqdar.statusLabel'),
                                cell: (row) => (
                                    <span className="inline-flex flex-wrap gap-1">
                                        <SyllabusPill status={row.status} />
                                        {row.has_draft &&
                                            row.status !== 'draft' && (
                                                <Pill tone="wait">
                                                    {t('miqdar.draftOpen')}
                                                </Pill>
                                            )}
                                    </span>
                                ),
                            },
                        ]}
                        actions={(row) => (
                            <Button asChild size="sm" variant="outline">
                                <Link
                                    href={address(`${url}/create`, {
                                        from: row.id,
                                    })}
                                >
                                    {t('miqdar.copy')}
                                </Link>
                            </Button>
                        )}
                    />
                    <Pager links={syllabi.links} />
                </>
            )}
        </MiqdarPage>
    );
}
