import { Head, Link } from '@inertiajs/react';
import {
    BookOpen,
    CalendarPlus,
    Eye,
    Layers,
    Pencil,
    Plus,
    School,
    Star,
    Trash2,
    Users,
} from 'lucide-react';
import { Empty } from '@/components/academics/empty';
import { useQuestion } from '@/components/academics/form';
import { RowMenu, type MenuItem } from '@/components/academics/row-menu';
import { SessionHero } from '@/components/academics/session-hero';
import { SessionSetup, type Setup } from '@/components/academics/session-setup';
import {
    AcademicPage,
    SessionPill,
    linkClass,
    useHijriPeriod,
    usePeriod,
} from '@/components/academics/shared';
import { StatCard } from '@/components/admin/stat-card';
import { isolate } from '@/components/admissions/isolate';
import { cardClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import {
    create,
    current as makeCurrent,
    destroy,
    edit,
    show,
} from '@/routes/admin/academic-sessions';
import { index as classesIndex } from '@/routes/admin/classes';
import { index as enrollments } from '@/routes/admin/enrollments';
import { index as sectionsIndex } from '@/routes/admin/sections';
import { index as subjectsIndex } from '@/routes/admin/subjects';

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
    setup,
    today,
    hijriOffset,
}: {
    sessions: AcademicSession[];
    /** What the current session has; nothing without one. */
    setup: Setup | null;
    today: string;
    hijriOffset: number;
}) {
    const { t, n } = useI18n();
    const period = usePeriod();
    const hijri = useHijriPeriod(hijriOffset);
    const { ask, dialog } = useQuestion();
    const now = sessions.find((session) => session.is_current);
    const others = sessions.filter((session) => !session.is_current);
    const query = { academic_session_id: now?.id };

    const items = (row: AcademicSession): (MenuItem | false)[] => [
        { label: t('classwork.show'), icon: Eye, href: show.url(row.id) },
        !row.closed_at && {
            label: t('admission.form.edit'),
            icon: Pencil,
            href: edit.url(row.id),
        },
        row.is_active &&
            !row.is_current && {
                label: t('academics.makeCurrent'),
                icon: Star,
                onSelect: () =>
                    ask({
                        title: t('academics.makeCurrent'),
                        text: t('academics.makeCurrentText', {
                            name: isolate(row.name),
                        }),
                        action: t('academics.makeCurrent'),
                        url: makeCurrent.url(row.id),
                    }),
            },
        row.classes_count === 0 &&
            row.enrollments_count === 0 && {
                label: t('classwork.delete'),
                icon: Trash2,
                destructive: true,
                onSelect: () =>
                    ask({
                        title: t('classwork.delete'),
                        text: t('academics.deleteText', {
                            name: isolate(row.name),
                        }),
                        action: t('classwork.delete'),
                        url: destroy.url(row.id),
                        method: 'delete',
                        destructive: true,
                    }),
            },
    ];

    return (
        <AcademicPage
            title={t('academicSessions.academicSessions')}
            hint={t('academics.sessionsHint')}
            actions={
                sessions.length > 0 && (
                    <Button asChild>
                        <Link href={create.url()}>
                            <Plus className="size-4" aria-hidden="true" />
                            {t('academicSessions.addSession')}
                        </Link>
                    </Button>
                )
            }
        >
            <Head title={t('academicSessions.academicSessions')} />
            {sessions.length === 0 && (
                <Empty
                    icon={CalendarPlus}
                    title={t('academics.empty.sessions')}
                    text={t('academics.empty.sessionsText')}
                >
                    <Button asChild>
                        <Link href={create.url()}>
                            <Plus className="size-4" aria-hidden="true" />
                            {t('academicSessions.addSession')}
                        </Link>
                    </Button>
                </Empty>
            )}
            {now && setup && (
                <>
                    <SessionHero
                        session={now}
                        today={today}
                        offset={hijriOffset}
                        actions={
                            <>
                                <Button asChild size="sm" variant="secondary">
                                    <Link href={show.url(now.id)}>
                                        <Eye aria-hidden="true" />
                                        {t('academics.openSession')}
                                    </Link>
                                </Button>
                                <Button asChild size="sm" variant="secondary">
                                    <Link href={edit.url(now.id)}>
                                        <Pencil aria-hidden="true" />
                                        {t('admission.form.edit')}
                                    </Link>
                                </Button>
                            </>
                        }
                    />
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <StatCard
                            label={t('nav.classes')}
                            value={n(setup.classes)}
                            icon={School}
                            tone="info"
                            href={classesIndex.url({ query })}
                        />
                        <StatCard
                            label={t('nav.sections')}
                            value={n(setup.sections)}
                            icon={Layers}
                            tone="iris"
                            href={sectionsIndex.url({ query })}
                        />
                        <StatCard
                            label={t('nav.subjects')}
                            value={n(setup.subjects)}
                            icon={BookOpen}
                            tone="success"
                            href={subjectsIndex.url({ query })}
                        />
                        <StatCard
                            label={t('classes.activeStudents')}
                            value={n(setup.students)}
                            icon={Users}
                            href={enrollments.url({ query })}
                        />
                    </div>
                    <SessionSetup sessionId={now.id} setup={setup} />
                </>
            )}
            {!now && sessions.length > 0 && (
                <p
                    role="status"
                    className="rounded-2xl bg-warning-soft p-4 text-sm text-warning-ink"
                >
                    {t('academics.noCurrentSession')}
                </p>
            )}
            {others.length > 0 && (
                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">
                        {t(
                            now
                                ? 'academics.otherSessions'
                                : 'academicTabs.sessions',
                        )}
                    </h2>
                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {others.map((row) => (
                            <li
                                key={row.id}
                                className={`${cardClass} flex min-w-0 flex-col gap-3 ${row.archived_at ? 'opacity-70' : ''}`}
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <Link
                                            href={show.url(row.id)}
                                            className={`${linkClass} text-lg !font-bold break-words`}
                                        >
                                            <bdi>{row.name}</bdi>
                                        </Link>
                                        <div className="mt-1">
                                            <SessionPill
                                                status={row.operational_status}
                                            />
                                        </div>
                                    </div>
                                    <RowMenu
                                        name={row.name}
                                        items={items(row)}
                                    />
                                </div>
                                <div className="text-sm">
                                    <p className="font-medium">
                                        {hijri(row.starts_at, row.ends_at) ??
                                            t('academicSessions.notSet')}
                                    </p>
                                    {(row.starts_at ?? row.ends_at) && (
                                        <p className="text-muted-foreground">
                                            {period(row.starts_at, row.ends_at)}
                                        </p>
                                    )}
                                </div>
                                <dl className="mt-auto flex gap-6 border-t border-border pt-3 text-sm">
                                    <div>
                                        <dt className="text-xs text-muted-foreground">
                                            {t('nav.classes')}
                                        </dt>
                                        <dd className="font-semibold tabular-nums">
                                            {n(row.classes_count)}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted-foreground">
                                            {t('academics.studentsNow')}
                                        </dt>
                                        <dd className="font-semibold tabular-nums">
                                            {n(row.open_places_count)}
                                        </dd>
                                    </div>
                                </dl>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            {dialog}
        </AcademicPage>
    );
}
