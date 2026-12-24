import { isolate } from '@/components/admissions/isolate';
import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useQuestion } from '@/components/academics/form';
import {
    AcademicPage,
    SessionPill,
    linkClass,
    usePeriod,
} from '@/components/academics/shared';
import { EmptyCard } from '@/components/classwork/shared';
import { Pill, Stat, Stats, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import {
    create,
    current,
    destroy,
    edit,
    show,
} from '@/routes/admin/academic-sessions';

export type AcademicSession = {
    id: number;
    name: string;
    code: string;
    hijri_label: string | null;
    starts_at: string | null;
    ends_at: string | null;
    admissions_open_at: string | null;
    admissions_close_at: string | null;
    description: string | null;
    is_active: boolean;
    is_current: boolean;
    closed_at: string | null;
    archived_at: string | null;
    operational_status: string;
    classes_count: number;
    enrollments_count: number;
    open_places_count: number;
};

export default function AcademicSessionsPage({
    sessions,
    overview,
}: {
    sessions: AcademicSession[];
    overview: {
        current_session: string | null;
        active_sessions: number;
        classes: number;
        sections: number;
        subjects: number;
        active_students: number;
    };
}) {
    const { t, n } = useI18n();
    const period = usePeriod();
    const { ask, dialog } = useQuestion();

    return (
        <AcademicPage
            title={t('academicSessions.academicSessions')}
            hint={t('academics.sessionsHint')}
            actions={
                <Button asChild>
                    <Link href={create.url()}>
                        <Plus className="size-4" aria-hidden="true" />
                        {t('academicSessions.addSession')}
                    </Link>
                </Button>
            }
        >
            <Head title={t('academicSessions.academicSessions')} />
            <Stats>
                <Stat
                    label={t('academics.currentSession')}
                    value={overview.current_session ?? '—'}
                    hint={t('academics.activeSessions', {
                        count: n(overview.active_sessions),
                    })}
                />
                <Stat
                    label={t('academicSessions.classesSections')}
                    value={`${n(overview.classes)} / ${n(overview.sections)}`}
                />
                <Stat label={t('nav.subjects')} value={n(overview.subjects)} />
                <Stat
                    label={t('classes.activeStudents')}
                    value={n(overview.active_students)}
                />
            </Stats>
            {sessions.length === 0 ? (
                <EmptyCard>{t('academics.noSessions')}</EmptyCard>
            ) : (
                <Table
                    label={t('academicSessions.academicSessions')}
                    rows={sessions}
                    faded={(row) => row.archived_at !== null}
                    columns={[
                        {
                            label: t('academics.session'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <Link
                                        href={show.url(row.id)}
                                        className={linkClass}
                                    >
                                        <bdi>{row.name}</bdi>
                                    </Link>
                                    <bdi
                                        dir="ltr"
                                        className="block font-mono text-xs text-muted-foreground"
                                    >
                                        {row.code}
                                    </bdi>
                                </>
                            ),
                        },
                        {
                            label: t('academics.statusLabel'),
                            cell: (row) => (
                                <span className="inline-flex flex-wrap gap-1">
                                    <SessionPill
                                        status={row.operational_status}
                                    />
                                    {row.is_current && (
                                        <Pill tone="info">
                                            {t('academics.current')}
                                        </Pill>
                                    )}
                                </span>
                            ),
                        },
                        {
                            label: t('academics.period'),
                            cell: (row) =>
                                row.starts_at || row.ends_at
                                    ? period(row.starts_at, row.ends_at)
                                    : t('academicSessions.notSet'),
                        },
                        {
                            label: t('nav.classes'),
                            amount: true,
                            cell: (row) => n(row.classes_count),
                        },
                        {
                            label: t('academics.studentsNow'),
                            amount: true,
                            cell: (row) => n(row.open_places_count),
                        },
                    ]}
                    actions={(row) => (
                        <>
                            {row.is_active && !row.is_current && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        ask({
                                            title: t('academics.makeCurrent'),
                                            text: t(
                                                'academics.makeCurrentText',
                                                { name: isolate(row.name) },
                                            ),
                                            action: t('academics.makeCurrent'),
                                            url: current.url(row.id),
                                        })
                                    }
                                >
                                    {t('academics.makeCurrent')}
                                </Button>
                            )}
                            {!row.closed_at && (
                                <Button asChild size="sm" variant="outline">
                                    <Link href={edit.url(row.id)}>
                                        {t('classwork.edit')}
                                    </Link>
                                </Button>
                            )}
                            {row.classes_count === 0 &&
                                row.enrollments_count === 0 && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            ask({
                                                title: t('classwork.delete'),
                                                text: t(
                                                    'academics.deleteText',
                                                    { name: isolate(row.name) },
                                                ),
                                                action: t('classwork.delete'),
                                                url: destroy.url(row.id),
                                                method: 'delete',
                                                destructive: true,
                                            })
                                        }
                                    >
                                        {t('classwork.delete')}
                                    </Button>
                                )}
                        </>
                    )}
                />
            )}
            {dialog}
        </AcademicPage>
    );
}
