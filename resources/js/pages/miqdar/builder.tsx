import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { useQuestion } from '@/components/academics/form';
import { Facts, linkClass } from '@/components/academics/shared';
import {
    Field,
    FormButtons,
    formatDateTime,
    useSave,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Panel } from '@/components/finance/shared';
import {
    AssignmentsPanel,
    type Assignment,
    type ClassChoice,
} from '@/components/miqdar/assignments-panel';
import { OutlineEditor, type Node } from '@/components/miqdar/outline-editor';
import { ChangeLines, MiqdarPage } from '@/components/miqdar/shared';
import {
    SyllabusPill,
    useProgramName,
    type SyllabusSummary,
} from '@/components/miqdar/syllabus';
import type { Change } from '@/components/miqdar/types';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

type Version = {
    id: number;
    number: number;
    status: 'draft' | 'published' | 'superseded';
    starts_on: string | null;
    target_on: string | null;
    revision_counts: boolean;
    change_note: string | null;
    published_at: string | null;
    published_by: string | null;
};

/** One syllabus: its units and topics, its versions, and the classes that follow it. */
export default function MiqdarBuilder({
    syllabus,
    versions,
    version,
    outline,
    difference,
    assignments,
    classes,
    changes,
    maxDepth,
    canChange,
    base,
}: {
    syllabus: SyllabusSummary & {
        description: string | null;
        archived_at: string | null;
    };
    versions: Version[];
    version: Version;
    outline: Node[];
    difference: {
        added: string[];
        removed: string[];
        changed: string[];
    } | null;
    assignments: Assignment[];
    classes: ClassChoice[];
    changes: Change[];
    maxDepth: number;
    canChange: boolean;
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const programName = useProgramName();
    const { ask, dialog } = useQuestion();
    const [revising, setRevising] = useState(false);
    const url = `${base}/syllabi/${syllabus.id}`;
    const isDraft = version.status === 'draft';
    const isArchived = syllabus.status === 'archived';
    const mayEdit = canChange && !isArchived;
    const topics = outline.filter((node) => node.is_topic && node.in_use);
    const live = assignments.filter((item) => item.status === 'active');

    return (
        <MiqdarPage
            base={base}
            title={syllabus.title}
            hint={syllabus.description ?? undefined}
            actions={
                <>
                    {mayEdit && (
                        <Button asChild variant="outline">
                            <Link href={`${url}/edit`}>
                                {t('miqdar.editSyllabus')}
                            </Link>
                        </Button>
                    )}
                    <Button asChild variant="outline">
                        <Link
                            href={address(`${base}/syllabi/create`, {
                                from: syllabus.id,
                            })}
                        >
                            {t(
                                syllabus.is_template
                                    ? 'miqdar.useTemplate'
                                    : 'miqdar.copy',
                            )}
                        </Link>
                    </Button>
                    {mayEdit && isDraft && !syllabus.is_template && (
                        <Button
                            disabled={topics.length === 0}
                            onClick={() =>
                                ask({
                                    title: t('miqdar.publishTitle', {
                                        number: n(version.number),
                                    }),
                                    text: t(
                                        live.length > 0
                                            ? 'miqdar.publishLiveText'
                                            : 'miqdar.publishText',
                                        { count: n(live.length) },
                                    ),
                                    action: t('miqdar.publish'),
                                    url: `${base}/versions/${version.id}/publish`,
                                })
                            }
                        >
                            {t('miqdar.publish')}
                        </Button>
                    )}
                    {mayEdit && version.status === 'published' && (
                        <Button
                            disabled={versions[0].status === 'draft'}
                            onClick={() => setRevising(true)}
                        >
                            {t('miqdar.revise')}
                        </Button>
                    )}
                    {canChange && isArchived && (
                        <Button
                            onClick={() =>
                                ask({
                                    title: t('miqdar.restore'),
                                    text: t('miqdar.restoreText'),
                                    action: t('miqdar.restore'),
                                    url: `${url}/restore`,
                                })
                            }
                        >
                            {t('miqdar.restore')}
                        </Button>
                    )}
                </>
            }
        >
            <Head title={syllabus.title} />
            <Facts
                items={[
                    [
                        t('miqdar.statusLabel'),
                        <SyllabusPill key="status" status={syllabus.status} />,
                    ],
                    [
                        t('miqdar.programLabel'),
                        programName(syllabus.program, syllabus.program_name),
                    ],
                    [
                        t('academics.session'),
                        syllabus.is_template
                            ? t('miqdar.template')
                            : (syllabus.session ?? '—'),
                    ],
                    [
                        t('academics.department'),
                        syllabus.department ?? t('miqdar.allDepartments'),
                    ],
                    [
                        t('miqdar.startsOn'),
                        formatDate(version.starts_on, locale),
                    ],
                    [
                        t('miqdar.targetOn'),
                        formatDate(version.target_on, locale),
                    ],
                    [t('miqdar.topics'), n(topics.length)],
                    [
                        t('miqdar.counting'),
                        t(
                            version.revision_counts
                                ? 'miqdar.revisionCounted'
                                : 'miqdar.revisionNotCounted',
                        ),
                    ],
                ]}
            />
            <div className="grid items-start gap-4 lg:grid-cols-[3fr_2fr]">
                <Panel
                    title={t('miqdar.outlineOf', {
                        number: n(version.number),
                    })}
                    hint={t(
                        isDraft
                            ? 'miqdar.outlineDraftHint'
                            : version.status === 'published'
                              ? 'miqdar.outlinePublishedHint'
                              : 'miqdar.outlineOldHint',
                    )}
                    actions={
                        <>
                            <SyllabusPill status={version.status} />
                            {mayEdit &&
                                version.status !== 'superseded' &&
                                topics.length > 0 &&
                                version.starts_on &&
                                version.target_on && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            ask({
                                                title: t('miqdar.spread'),
                                                text: t('miqdar.spreadText', {
                                                    from: formatDate(
                                                        version.starts_on,
                                                        locale,
                                                    ),
                                                    to: formatDate(
                                                        version.target_on,
                                                        locale,
                                                    ),
                                                }),
                                                action: t('miqdar.spread'),
                                                url: `${base}/versions/${version.id}/spread`,
                                            })
                                        }
                                    >
                                        {t('miqdar.spread')}
                                    </Button>
                                )}
                        </>
                    }
                >
                    {difference && (
                        <DraftDifference
                            {...difference}
                            onDiscard={
                                mayEdit
                                    ? () =>
                                          ask({
                                              title: t('miqdar.discard'),
                                              text: t('miqdar.discardText'),
                                              action: t('miqdar.discard'),
                                              url: `${base}/versions/${version.id}`,
                                              method: 'delete',
                                              destructive: true,
                                          })
                                    : undefined
                            }
                        />
                    )}
                    <OutlineEditor
                        key={version.id}
                        outline={outline}
                        versionId={version.id}
                        isDraft={isDraft}
                        canChange={mayEdit && version.status !== 'superseded'}
                        maxDepth={maxDepth}
                        base={base}
                    />
                </Panel>
                <div className="grid min-w-0 gap-4">
                    {!syllabus.is_template && (
                        <AssignmentsPanel
                            assignments={assignments}
                            classes={classes}
                            syllabusId={syllabus.id}
                            isOpen={!isArchived}
                            base={base}
                        />
                    )}
                    <Panel
                        title={t('miqdar.versions')}
                        hint={t('miqdar.versionsHint')}
                    >
                        <ul className="divide-y divide-border text-sm">
                            {versions.map((row) => (
                                <li
                                    key={row.id}
                                    className="flex flex-wrap items-start justify-between gap-2 py-2.5 first:pt-0 last:pb-0"
                                >
                                    <div className="min-w-0">
                                        {row.id === version.id ? (
                                            <span
                                                aria-current="true"
                                                className="font-semibold"
                                            >
                                                {t('miqdar.versionNumber', {
                                                    number: n(row.number),
                                                })}
                                            </span>
                                        ) : (
                                            <Link
                                                href={`${url}?version=${row.number}`}
                                                className={linkClass}
                                            >
                                                {t('miqdar.versionNumber', {
                                                    number: n(row.number),
                                                })}
                                            </Link>
                                        )}
                                        <p className="text-xs break-words text-muted-foreground">
                                            {row.published_at &&
                                                formatDateTime(
                                                    row.published_at,
                                                    locale,
                                                )}
                                            {row.published_by && (
                                                <>
                                                    {' · '}
                                                    <bdi>
                                                        {row.published_by}
                                                    </bdi>
                                                </>
                                            )}
                                            {row.change_note && (
                                                <bdi className="block">
                                                    {row.change_note}
                                                </bdi>
                                            )}
                                        </p>
                                    </div>
                                    <SyllabusPill status={row.status} />
                                </li>
                            ))}
                        </ul>
                    </Panel>
                    <Panel title={t('miqdar.changes')}>
                        <ChangeLines
                            changes={changes}
                            empty={t('miqdar.noChanges')}
                        />
                    </Panel>
                    {mayEdit && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    ask({
                                        title: t('miqdar.archive'),
                                        text: t('miqdar.archiveText'),
                                        action: t('miqdar.archive'),
                                        url: `${url}/archive`,
                                        destructive: true,
                                    })
                                }
                            >
                                {t('miqdar.archive')}
                            </Button>
                            {!assignments.some((item) => item.has_entries) && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        ask({
                                            title: t('miqdar.deleteSyllabus'),
                                            text: t(
                                                'miqdar.deleteSyllabusText',
                                                { name: syllabus.title },
                                            ),
                                            action: t('miqdar.delete'),
                                            url,
                                            method: 'delete',
                                            destructive: true,
                                        })
                                    }
                                >
                                    {t('miqdar.deleteSyllabus')}
                                </Button>
                            )}
                        </div>
                    )}
                </div>
            </div>
            {revising && (
                <ReviseDialog url={url} onClose={() => setRevising(false)} />
            )}
            {dialog}
        </MiqdarPage>
    );
}

/** What the draft changes against the version that is being taught. */
function DraftDifference({
    added,
    removed,
    changed,
    onDiscard,
}: {
    added: string[];
    removed: string[];
    changed: string[];
    onDiscard?: () => void;
}) {
    const { t, n } = useI18n();
    const lists = [
        ['miqdar.diff.added', added],
        ['miqdar.diff.removed', removed],
        ['miqdar.diff.changed', changed],
    ] as const;
    const none = lists.every(([, names]) => names.length === 0);

    return (
        <div className="rounded-lg bg-info-soft p-3 text-sm text-info-ink">
            <p className="font-semibold">{t('miqdar.againstPublished')}</p>
            {none && <p>{t('miqdar.diff.none')}</p>}
            {lists.map(
                ([label, names]) =>
                    names.length > 0 && (
                        <p key={label} className="break-words">
                            {t(label, { count: n(names.length) })}:{' '}
                            <bdi>{names.slice(0, 5).join(', ')}</bdi>
                            {names.length > 5 &&
                                ` ${t('miqdar.andMore', { count: n(names.length - 5) })}`}
                        </p>
                    ),
            )}
            {onDiscard && (
                <button
                    type="button"
                    className="mt-1 font-semibold underline underline-offset-4"
                    onClick={onDiscard}
                >
                    {t('miqdar.discard')}
                </button>
            )}
        </div>
    );
}

function ReviseDialog({ url, onClose }: { url: string; onClose: () => void }) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [note, setNote] = useState('');

    return (
        <FormDialog
            title={t('miqdar.revise')}
            text={t('miqdar.reviseText')}
            onClose={onClose}
            onSubmit={() =>
                router.post(`${url}/revise`, { note }, options(onClose))
            }
        >
            <Field label={t('miqdar.whyRevise')} error={errors.note}>
                <textarea
                    className={`${inputClass} h-20 py-2`}
                    maxLength={500}
                    dir="auto"
                    value={note}
                    onChange={(event) => setNote(event.target.value)}
                />
            </Field>
            <FormButtons
                label={t('miqdar.makeDraft')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
