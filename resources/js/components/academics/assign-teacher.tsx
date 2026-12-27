import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useSessionLabel } from '@/components/academics/class-picker';
import { CheckList, TeacherSelect } from '@/components/academics/form';
import type { BoardClass } from '@/components/academics/teacher-board';
import type {
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { useI18n } from '@/lib/i18n';
import { assign } from '@/routes/admin/teacher-assignments';

const ROLES = [
    'subject_teacher',
    'section_teacher',
    'assistant_teacher',
    'class_teacher',
    'teacher',
] as const;
type RoleName = (typeof ROLES)[number];
type Chosen = { sections: number[]; subjects: number[] };

/** The first message about a field or about one of its parts. */
const about = (errors: Record<string, string>, start: string) =>
    Object.entries(errors).find(
        ([name]) => name === start || name.startsWith(`${start}.`),
    )?.[1];

/** One teacher, one role, and every class, section and subject it is for. */
export function AssignTeacher({
    classes,
    start,
    academicSessions,
    teachers,
    onClose,
}: {
    classes: BoardClass[];
    /** The class that is ticked at first. */
    start: string;
    academicSessions: SessionOption[];
    teachers: TeacherOption[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const sessionLabel = useSessionLabel();
    const first = classes.find((item) => String(item.id) === start);
    const [session, setSession] = useState(
        String(
            (first
                ? first.session_ids[0]
                : academicSessions.find((item) => item.is_current)?.id) ?? '',
        ),
    );
    const [teacher, setTeacher] = useState('');
    const [role, setRole] = useState<RoleName>('subject_teacher');
    const [chosen, setChosen] = useState<Record<number, Chosen>>(
        first ? { [first.id]: { sections: [], subjects: [] } } : {},
    );
    const [replace, setReplace] = useState(false);
    const [sent, setSent] = useState<string | null>(null);

    const branch = teachers.find(
        (item) => String(item.id) === teacher,
    )?.branch_id;
    const offered = classes.filter(
        (item) =>
            (session === '' || item.session_ids.includes(Number(session))) &&
            (branch == null ||
                item.branch_id === null ||
                item.branch_id === branch),
    );
    const places = offered.filter((item) => chosen[item.id] !== undefined);
    const withSections = role !== 'class_teacher' && role !== 'teacher';
    const data = {
        role,
        user_id: teacher,
        places: places.map((item) => ({
            class_id: item.id,
            section_ids: withSections ? chosen[item.id].sections : [],
            subject_ids:
                role === 'subject_teacher' ? chosen[item.id].subjects : [],
        })),
    };
    const complete =
        teacher !== '' &&
        data.places.length > 0 &&
        data.places.every(
            (place) =>
                (role !== 'subject_teacher' || place.subject_ids.length > 0) &&
                (!['section_teacher', 'assistant_teacher'].includes(role) ||
                    place.section_ids.length > 0),
        );
    // What the server said is about the choice that was sent.
    const said = sent === JSON.stringify(data) ? errors : {};
    const change = (id: number, part: Partial<Chosen>) =>
        setChosen((now) => ({ ...now, [id]: { ...now[id], ...part } }));

    return (
        <FormDialog
            wide
            title={t('academics.assign.title')}
            text={t('academics.assign.hint')}
            onClose={onClose}
            onSubmit={() => {
                if (!complete) return;
                setSent(JSON.stringify(data));
                router.post(
                    assign.url(),
                    { ...data, replace: said.replace ? replace : false },
                    options(onClose),
                );
            }}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('academics.session')}>
                    <select
                        className={inputClass}
                        value={session}
                        onChange={(event) => setSession(event.target.value)}
                    >
                        {academicSessions
                            .filter((item) =>
                                classes.some((one) =>
                                    one.session_ids.includes(item.id),
                                ),
                            )
                            .map((item) => (
                                <option key={item.id} value={item.id}>
                                    {sessionLabel(item)}
                                </option>
                            ))}
                        <option value="">
                            {t('academics.form.allSessions')}
                        </option>
                    </select>
                </Field>
                <TeacherSelect
                    label={t('academics.teacher')}
                    value={teacher}
                    onChange={setTeacher}
                    teachers={teachers}
                    nobody={t('classwork.choose')}
                    error={said.user_id}
                />
                <Field
                    label={t('academics.roleLabel')}
                    hint={t(`academics.assign.${role}`)}
                    error={said.role}
                    className="sm:col-span-2"
                >
                    <select
                        className={inputClass}
                        value={role}
                        onChange={(event) =>
                            setRole(event.target.value as RoleName)
                        }
                    >
                        {ROLES.map((name) => (
                            <option key={name} value={name}>
                                {t(`academics.role.${name}`)}
                            </option>
                        ))}
                    </select>
                </Field>
                <CheckList
                    label={t('nav.classes')}
                    needed
                    items={offered.map((item) => ({
                        id: item.id,
                        name: item.name,
                        group: item.department ?? undefined,
                        note:
                            session === ''
                                ? (item.other_session ?? undefined)
                                : undefined,
                    }))}
                    chosen={places.map((item) => item.id)}
                    onChange={(ids) =>
                        setChosen((now) =>
                            Object.fromEntries(
                                ids.map((id) => [
                                    id,
                                    now[id] ?? { sections: [], subjects: [] },
                                ]),
                            ),
                        )
                    }
                    empty={t('academics.noClassForChoice')}
                    error={said.places}
                />
            </div>
            {withSections &&
                places.map((item, at) => {
                    const { sections, subjects } = chosen[item.id];
                    // Only what each of the ticked sections learns.
                    const learnt = item.subjects.filter(
                        (one) =>
                            one.only === null ||
                            sections.every((id) => one.only?.includes(id)),
                    );

                    return (
                        <fieldset
                            key={item.id}
                            className="grid min-w-0 gap-3 rounded-xl border border-border p-3"
                        >
                            <legend className="px-1 text-sm font-semibold">
                                <bdi>{item.name}</bdi>
                            </legend>
                            {(item.sections.length > 0 ||
                                role !== 'subject_teacher') && (
                                <CheckList
                                    label={t('nav.sections')}
                                    needed={role !== 'subject_teacher'}
                                    items={item.sections}
                                    chosen={sections}
                                    onChange={(ids) =>
                                        change(item.id, {
                                            sections: ids,
                                            subjects: subjects.filter((id) => {
                                                const only =
                                                    item.subjects.find(
                                                        (one) => one.id === id,
                                                    )?.only ?? null;

                                                return (
                                                    only === null ||
                                                    ids.every((one) =>
                                                        only.includes(one),
                                                    )
                                                );
                                            }),
                                        })
                                    }
                                    empty={t('academics.noSections')}
                                    hint={
                                        role === 'subject_teacher' &&
                                        sections.length === 0
                                            ? t('academics.assign.allSections')
                                            : undefined
                                    }
                                    error={about(
                                        said,
                                        `places.${at}.section_ids`,
                                    )}
                                />
                            )}
                            {role === 'subject_teacher' && (
                                <CheckList
                                    label={t('nav.subjects')}
                                    needed
                                    items={learnt}
                                    chosen={subjects}
                                    onChange={(ids) =>
                                        change(item.id, { subjects: ids })
                                    }
                                    empty={t('academics.noSubjectsYet')}
                                    error={about(
                                        said,
                                        `places.${at}.subject_ids`,
                                    )}
                                />
                            )}
                            {about(said, `places.${at}.class_id`) && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {about(said, `places.${at}.class_id`)}
                                </p>
                            )}
                        </fieldset>
                    );
                })}
            {said.replace && (
                <div
                    role="alert"
                    className="rounded-xl border border-border bg-warning-soft p-3 text-sm text-warning-ink"
                >
                    <p className="break-words">{said.replace}</p>
                    <label className="mt-2 flex min-h-8 items-center gap-2 font-medium">
                        <input
                            type="checkbox"
                            className="size-4 shrink-0 accent-brand"
                            checked={replace}
                            onChange={(event) =>
                                setReplace(event.target.checked)
                            }
                        />
                        {t('academics.assign.replace')}
                    </label>
                </div>
            )}
            <FormButtons
                label={t('academics.assign.save')}
                processing={processing}
                disabled={!complete || (Boolean(said.replace) && !replace)}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
