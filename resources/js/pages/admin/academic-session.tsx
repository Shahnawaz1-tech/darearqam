import { isolate } from '@/components/admissions/isolate';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { SessionSetup, type Setup } from '@/components/academics/session-setup';
import { Check, CheckList, useQuestion } from '@/components/academics/form';
import { Small } from '@/components/academics/outlook';
import {
    AcademicPage,
    ActivityList,
    Facts,
    RecordPill,
    Seats,
    SessionPill,
    linkClass,
    useHijriPeriod,
    usePeriod,
} from '@/components/academics/shared';
import type { Activity, RecordStatus } from '@/components/academics/types';
import {
    EmptyCard,
    Field,
    FormButtons,
    useSave,
    type Option,
} from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Panel, Pill, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { AcademicSession } from '@/pages/admin/academic-sessions';
import {
    archive,
    close,
    current,
    edit,
    prepare,
    reopen,
    restore,
} from '@/routes/admin/academic-sessions';
import {
    create as createClass,
    show as showClass,
} from '@/routes/admin/classes';
import { index as enrollments } from '@/routes/admin/enrollments';
import { index as promotions } from '@/routes/admin/promotions';

type ClassRow = {
    id: number;
    name: string;
    code: string | null;
    department: string | null;
    branch: string | null;
    teacher: string | null;
    sections: number;
    students: number;
    capacity: number | null;
    status: RecordStatus;
};
type Source = Option & {
    classes: (Option & { branch: string | null; exists: boolean })[];
};

export default function AcademicSessionPage({
    session,
    classes,
    outcomes,
    nextSessions,
    sources,
    activities,
    setup,
    hijriOffset,
}: {
    session: AcademicSession;
    classes: ClassRow[];
    outcomes: Record<string, number>;
    promotions: number;
    nextSessions: Option[];
    sources: Source[];
    activities: Activity[];
    /** What it has so far; nothing once it is closed. */
    setup: Setup | null;
    hijriOffset: number;
}) {
    const { t, n } = useI18n();
    const period = usePeriod();
    const hijri = useHijriPeriod(hijriOffset);
    /** The Islamic dates first, the others below them. */
    const both = (from: string | null, until: string | null) => (
        <>
            {hijri(from, until) ?? period(from, until)}
            {from && until && <Small>{period(from, until)}</Small>}
        </>
    );
    const { ask, dialog } = useQuestion();
    const [open, setOpen] = useState<'close' | 'prepare' | null>(null);
    const closed = session.closed_at !== null;
    const archived = session.archived_at !== null;
    const simple = (
        key: 'makeCurrent' | 'reopen' | 'archiveSession' | 'restoreSession',
        url: string,
    ) => (
        <Button
            variant="outline"
            onClick={() =>
                ask({
                    title: t(`academics.${key}`),
                    text: t(`academics.${key}Text`, {
                        name: isolate(session.name),
                    }),
                    action: t(`academics.${key}`),
                    url,
                })
            }
        >
            {t(`academics.${key}`)}
        </Button>
    );

    return (
        <AcademicPage
            title={session.name}
            hint={session.description ?? undefined}
            actions={
                <>
                    {session.is_active &&
                        !session.is_current &&
                        simple('makeCurrent', current.url(session.id))}
                    {!closed && (
                        <>
                            <Button asChild variant="outline">
                                <Link href={edit.url(session.id)}>
                                    {t('classwork.edit')}
                                </Link>
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => setOpen('close')}
                            >
                                {t('academics.closeSession')}
                            </Button>
                        </>
                    )}
                    {closed && !archived && (
                        <>
                            {simple('reopen', reopen.url(session.id))}
                            {simple('archiveSession', archive.url(session.id))}
                        </>
                    )}
                    {archived &&
                        simple('restoreSession', restore.url(session.id))}
                </>
            }
        >
            <Head title={session.name} />
            <Facts
                items={[
                    [
                        t('academics.statusLabel'),
                        <span
                            key="status"
                            className="inline-flex flex-wrap gap-1"
                        >
                            <SessionPill status={session.operational_status} />
                            {session.is_current && (
                                <Pill tone="info">
                                    {t('academics.current')}
                                </Pill>
                            )}
                        </span>,
                    ],
                    [
                        t('academics.code'),
                        <bdi key="code" dir="ltr">
                            {session.code}
                        </bdi>,
                    ],
                    [
                        t('academics.period'),
                        both(session.starts_at, session.ends_at),
                    ],
                    [
                        t('academicSessions.admissionDates'),
                        session.admissions_open_at ||
                        session.admissions_close_at
                            ? both(
                                  session.admissions_open_at,
                                  session.admissions_close_at,
                              )
                            : t('academics.sessionForm.admission.always'),
                    ],
                ]}
            />
            {setup && <SessionSetup sessionId={session.id} setup={setup} />}
            <Panel
                title={t('academics.places')}
                hint={
                    session.open_places_count > 0
                        ? t('academics.openPlaces', {
                              count: n(session.open_places_count),
                          })
                        : t('academics.noOpenPlaces')
                }
                actions={
                    <>
                        <Button asChild size="sm" variant="outline">
                            <Link
                                href={enrollments.url({
                                    query: { academic_session_id: session.id },
                                })}
                            >
                                {t('academics.enrollment')}
                            </Link>
                        </Button>
                        {session.open_places_count > 0 && (
                            <Button asChild size="sm">
                                <Link
                                    href={promotions.url({
                                        query: { from_session_id: session.id },
                                    })}
                                >
                                    {t('academics.promotion')}
                                </Link>
                            </Button>
                        )}
                    </>
                }
            >
                {Object.keys(outcomes).length > 0 && (
                    <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3 lg:grid-cols-6">
                        {Object.entries(outcomes).map(([status, total]) => (
                            <div key={status}>
                                <dt className="text-xs text-muted-foreground">
                                    {t(
                                        `academics.placeStatus.${status}` as TranslationKey,
                                    )}
                                </dt>
                                <dd className="text-lg font-bold tabular-nums">
                                    {n(total)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}
            </Panel>
            <section className="grid gap-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-lg font-semibold">
                        {t('nav.classes')}
                    </h2>
                    {!closed && (
                        <div className="flex flex-wrap gap-2">
                            {sources.length > 0 && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setOpen('prepare')}
                                >
                                    {t('academics.copyClasses')}
                                </Button>
                            )}
                            <Button asChild size="sm" variant="outline">
                                <Link
                                    href={createClass.url({
                                        query: {
                                            academic_session_id: session.id,
                                        },
                                    })}
                                >
                                    {t('classes.addClass')}
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>
                {classes.length === 0 ? (
                    <EmptyCard>{t('academics.noClassesInSession')}</EmptyCard>
                ) : (
                    <Table
                        label={t('nav.classes')}
                        rows={classes}
                        faded={(row) => row.status === 'archived'}
                        columns={[
                            {
                                label: t('classwork.class'),
                                main: true,
                                cell: (row) => (
                                    <Link
                                        href={showClass.url(row.id)}
                                        className={linkClass}
                                    >
                                        <bdi>{row.name}</bdi>
                                    </Link>
                                ),
                            },
                            {
                                label: t('academics.department'),
                                cell: (row) => row.department ?? '—',
                            },
                            {
                                label: t('academics.branch'),
                                cell: (row) => row.branch ?? '—',
                            },
                            {
                                label: t('academics.role.class_teacher'),
                                cell: (row) => row.teacher ?? '—',
                            },
                            {
                                label: t('nav.sections'),
                                amount: true,
                                cell: (row) => n(row.sections),
                            },
                            {
                                label: t('nav.students'),
                                cell: (row) => (
                                    <Seats
                                        students={row.students}
                                        capacity={row.capacity}
                                    />
                                ),
                            },
                            {
                                label: t('academics.statusLabel'),
                                cell: (row) => (
                                    <RecordPill status={row.status} />
                                ),
                            },
                        ]}
                    />
                )}
            </section>
            <Panel title={t('academics.recent')}>
                <ActivityList items={activities} />
            </Panel>
            {open === 'close' && (
                <CloseDialog
                    session={session}
                    next={nextSessions}
                    onClose={() => setOpen(null)}
                />
            )}
            {open === 'prepare' && (
                <PrepareDialog
                    session={session}
                    sources={sources}
                    onClose={() => setOpen(null)}
                />
            )}
            {dialog}
        </AcademicPage>
    );
}

function CloseDialog({
    session,
    next,
    onClose,
}: {
    session: AcademicSession;
    next: Option[];
    onClose: () => void;
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        next_session_id: '',
        archive_classes: false,
        confirmed: false,
    });
    const blocked = session.open_places_count > 0;

    return (
        <FormDialog
            title={t('academics.closeSession')}
            text={t('academics.closeSessionText', {
                name: isolate(session.name),
            })}
            onClose={onClose}
            onSubmit={() =>
                router.post(close.url(session.id), form, options(onClose))
            }
        >
            {blocked ? (
                <p
                    role="alert"
                    className="rounded-lg bg-warning-soft p-3 text-sm text-warning-ink"
                >
                    {t('academics.closeBlocked', {
                        count: n(session.open_places_count),
                    })}{' '}
                    <Link
                        className="font-semibold underline"
                        href={promotions.url({
                            query: { from_session_id: session.id },
                        })}
                    >
                        {t('academics.promotion')}
                    </Link>
                </p>
            ) : (
                <>
                    <Field
                        label={t('academics.nextSession')}
                        hint={t('academics.nextSessionHint')}
                        error={errors.next_session_id}
                    >
                        <select
                            className={inputClass}
                            value={form.next_session_id}
                            onChange={(event) =>
                                setForm({
                                    ...form,
                                    next_session_id: event.target.value,
                                })
                            }
                        >
                            <option value="">{t('academics.notNow')}</option>
                            {next.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Check
                        label={t('academics.archiveClasses')}
                        hint={t('academics.archiveClassesHint')}
                        checked={form.archive_classes}
                        onChange={(archive_classes) =>
                            setForm({ ...form, archive_classes })
                        }
                    />
                    <Check
                        label={t('academics.closeConfirm')}
                        checked={form.confirmed}
                        error={errors.confirmed ?? errors.session}
                        onChange={(confirmed) =>
                            setForm({ ...form, confirmed })
                        }
                    />
                </>
            )}
            <FormButtons
                label={t('academics.closeSession')}
                processing={processing}
                disabled={blocked || !form.confirmed}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function PrepareDialog({
    session,
    sources,
    onClose,
}: {
    session: AcademicSession;
    sources: Source[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const missing = (source: Source) =>
        source.classes.filter((item) => !item.exists).map((item) => item.id);
    const [source, setSource] = useState(sources[0]);
    const [chosen, setChosen] = useState(missing(sources[0]));
    const [parts, setParts] = useState({
        sections: true,
        subjects: true,
        teachers: true,
    });

    return (
        <FormDialog
            title={t('academics.copyClasses')}
            text={t('academics.copyClassesText', {
                name: isolate(session.name),
            })}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    prepare.url(session.id),
                    {
                        from_session_id: source.id,
                        class_ids: chosen,
                        ...parts,
                    },
                    options(onClose),
                )
            }
        >
            <Field
                label={t('academics.copyFrom')}
                error={errors.from_session_id}
            >
                <select
                    className={inputClass}
                    value={source.id}
                    onChange={(event) => {
                        const picked =
                            sources.find(
                                (item) =>
                                    String(item.id) === event.target.value,
                            ) ?? sources[0];
                        setSource(picked);
                        setChosen(missing(picked));
                    }}
                >
                    {sources.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}
                        </option>
                    ))}
                </select>
            </Field>
            <CheckList
                key={source.id}
                label={t('nav.classes')}
                items={source.classes.map((item) => ({
                    id: item.id,
                    name: item.name,
                    note:
                        [item.branch, item.exists && t('academics.alreadyHere')]
                            .filter(Boolean)
                            .join(' · ') || undefined,
                }))}
                chosen={chosen}
                onChange={setChosen}
                empty={t('academics.noClasses')}
                error={errors.class_ids}
            />
            {(['sections', 'subjects', 'teachers'] as const).map((part) => (
                <Check
                    key={part}
                    label={t(`academics.copy.${part}`)}
                    checked={parts[part]}
                    onChange={(on) => setParts({ ...parts, [part]: on })}
                />
            ))}
            <FormButtons
                label={t('academics.copyClasses')}
                processing={processing}
                disabled={chosen.length === 0}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
