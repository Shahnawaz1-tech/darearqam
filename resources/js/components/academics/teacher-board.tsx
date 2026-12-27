import { Link, router } from '@inertiajs/react';
import { Check, ChevronDown, LoaderCircle, Search, X } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { TeacherSelect } from '@/components/academics/form';
import { linkClass } from '@/components/academics/shared';
import type {
    SessionOption,
    TeacherOption,
} from '@/components/academics/types';
import { isolate } from '@/components/admissions/isolate';
import {
    ConfirmDialog,
    EmptyCard,
    useSave,
    type Option,
} from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';
import { show as showClass } from '@/routes/admin/classes';
import { create as addSection } from '@/routes/admin/sections';
import { create as addSubject } from '@/routes/admin/subjects';
import { store, withdraw } from '@/routes/admin/teacher-assignments';

type Holder = Option | null;
export type BoardClass = {
    id: number;
    name: string;
    session_ids: number[];
    other_session: string | null;
    department: string | null;
    department_id: number | null;
    branch: string | null;
    branch_id: number | null;
    teacher: Holder;
    sections: {
        id: number;
        name: string;
        teacher: Holder;
        assistant: Holder;
    }[];
    subjects: {
        id: number;
        name: string;
        teacher: Holder;
        periods: number | null;
        /** Other classes that share the subject, and so its teacher. */
        also_in: string[];
        /** The sections that learn it. Null: all of them. */
        only: number[] | null;
        /** Sections with a teacher of their own. */
        own: { section_id: number; teacher: Holder }[];
    }[];
    /** Who may work in the class without a role in it. */
    extra: Option[];
};

/** Which role of which class a teacher gets. */
type Post = {
    role:
        | 'class_teacher'
        | 'section_teacher'
        | 'assistant_teacher'
        | 'subject_teacher';
    class_id: number;
    section_id?: number;
    subject_id?: number;
};
type Mark = {
    value: string;
    state: 'saving' | 'saved' | 'failed';
    /** Why the server refused it. Missing when no answer came. */
    reason?: string;
};

const keyOf = (post: Post) =>
    [post.role, post.class_id, post.section_id, post.subject_id].join('-');

/** Nobody is missing where every section has a teacher of its own. */
const withoutTeacher = (
    item: BoardClass,
    one: BoardClass['subjects'][number],
) =>
    one.teacher === null &&
    (one.own.length === 0 ||
        item.sections.some(
            (section) =>
                (one.only === null || one.only.includes(section.id)) &&
                !one.own.some((row) => row.section_id === section.id),
        ));

/** An assistant is a help, so only the other roles count as open. */
const openRoles = (item: BoardClass) =>
    [item.teacher, ...item.sections.map((one) => one.teacher)].filter(
        (one) => one === null,
    ).length + item.subjects.filter((one) => withoutTeacher(item, one)).length;

/**
 * Saves each choice at once, one after the other: a second choice never stops
 * the first one half way.
 */
function useAssign() {
    const line = useRef<Promise<void>>(Promise.resolve());
    const [marks, setMarks] = useState<Record<string, Mark>>({});
    const mark = (key: string, value: Mark) =>
        setMarks((now) => ({ ...now, [key]: value }));

    return {
        marks,
        assign: (post: Post, value: string) => {
            const key = keyOf(post);
            mark(key, { value, state: 'saving' });
            line.current = line.current.then(
                () =>
                    new Promise<void>((done) => {
                        // Without an answer, a lost connection for example, it is not saved.
                        let answered = false;
                        router.post(
                            store.url(),
                            { ...post, user_id: value },
                            {
                                preserveScroll: true,
                                preserveState: true,
                                onSuccess: () => {
                                    answered = true;
                                    mark(key, { value, state: 'saved' });
                                },
                                onError: (errors) => {
                                    answered = true;
                                    mark(key, {
                                        value,
                                        state: 'failed',
                                        reason: Object.values(errors).join(' '),
                                    });
                                },
                                onFinish: () => {
                                    if (!answered)
                                        mark(key, { value, state: 'failed' });
                                    done();
                                },
                            },
                        );
                    }),
            );
        },
    };
}

/** Every class with its roles. Who has none yet can be named right there. */
export function TeacherBoard({
    classes,
    start,
    academicSessions,
    departments,
    teachers,
    loads,
    canManage,
}: {
    classes: BoardClass[];
    /** The class that is open at first. */
    start: string;
    academicSessions: SessionOption[];
    departments: Option[];
    teachers: TeacherOption[];
    /** What each teacher does already, in words: it stands beside the names in the open list. */
    loads: Map<number, string>;
    canManage: boolean;
}) {
    const { t, n } = useI18n();
    const { marks, assign } = useAssign();
    const { processing, options } = useSave();
    const [leaving, setLeaving] = useState<{
        item: BoardClass;
        teacher: Option;
    } | null>(null);
    const asked = classes.find((item) => String(item.id) === start);
    const [filter, setFilter] = useState(() => ({
        words: '',
        session: String(
            (asked
                ? asked.session_ids[0]
                : academicSessions.find((item) => item.is_current)?.id) ?? '',
        ),
        department: '',
        open: false,
    }));
    const narrow = (change: Partial<typeof filter>) =>
        setFilter((now) => ({ ...now, ...change }));
    const words = filter.words.trim().toLowerCase();
    const ofSession = classes.filter(
        (item) =>
            filter.session === '' ||
            item.session_ids.includes(Number(filter.session)),
    );
    // Those that were open when the filter was set stay, or a class would vanish while it is filled in.
    const [wanted, setWanted] = useState<number[]>([]);
    const shown = ofSession.filter(
        (item) =>
            (filter.department === '' ||
                String(item.department_id) === filter.department) &&
            (!filter.open || wanted.includes(item.id)) &&
            (words === '' ||
                [
                    item.name,
                    item.teacher?.name,
                    ...item.sections.flatMap((one) => [
                        one.name,
                        one.teacher?.name,
                        one.assistant?.name,
                    ]),
                    ...item.subjects.flatMap((one) => [
                        one.name,
                        one.teacher?.name,
                        ...one.own.map((row) => row.teacher?.name),
                    ]),
                    ...item.extra.map((one) => one.name),
                ].some((name) => name?.toLowerCase().includes(words))),
    );
    const [unfolded, setUnfolded] = useState<number[]>(() => {
        const first =
            asked ??
            ofSession.find((item) => openRoles(item) > 0) ??
            ofSession[0];

        return first ? [first.id] : [];
    });
    // Who comes from the page of a class does not have to look for it in a long list.
    const askedRow = useRef<HTMLLIElement>(null);
    useEffect(() => {
        const frame = requestAnimationFrame(() =>
            askedRow.current?.scrollIntoView({ block: 'start' }),
        );

        return () => cancelAnimationFrame(frame);
    }, []);
    const missing = ofSession.reduce((sum, item) => sum + openRoles(item), 0);
    const sessions = academicSessions.filter((session) =>
        classes.some((item) => item.session_ids.includes(session.id)),
    );

    return (
        <div className="grid gap-4">
            <div className="grid gap-3 rounded-2xl border border-border bg-card p-3 sm:grid-cols-2 sm:p-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
                <label className="relative block">
                    <span className="sr-only">
                        {t('academics.board.search')}
                    </span>
                    <Search
                        aria-hidden="true"
                        className="pointer-events-none absolute start-3 top-3 size-4 text-muted-foreground"
                    />
                    <input
                        type="search"
                        className={`${inputClass} ps-9`}
                        placeholder={t('academics.board.search')}
                        value={filter.words}
                        onChange={(event) =>
                            narrow({ words: event.target.value })
                        }
                    />
                </label>
                <select
                    aria-label={t('academics.session')}
                    className={inputClass}
                    value={filter.session}
                    onChange={(event) =>
                        narrow({ session: event.target.value, open: false })
                    }
                >
                    <option value="">{t('academics.form.allSessions')}</option>
                    {sessions.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}
                        </option>
                    ))}
                </select>
                <select
                    aria-label={t('academics.department')}
                    className={inputClass}
                    value={filter.department}
                    onChange={(event) =>
                        narrow({ department: event.target.value })
                    }
                >
                    <option value="">
                        {t('academics.board.allDepartments')}
                    </option>
                    {departments
                        .filter((one) =>
                            classes.some(
                                (item) => item.department_id === one.id,
                            ),
                        )
                        .map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                </select>
                <label className="flex min-h-10 items-center gap-2 text-sm font-medium">
                    <input
                        type="checkbox"
                        className="size-4 shrink-0 accent-brand"
                        checked={filter.open}
                        onChange={(event) => {
                            setWanted(
                                ofSession
                                    .filter((item) => openRoles(item) > 0)
                                    .map((item) => item.id),
                            );
                            narrow({ open: event.target.checked });
                        }}
                    />
                    {t('academics.board.onlyOpen')}
                    <Pill tone={missing > 0 ? 'wait' : 'good'}>
                        {n(missing)}
                    </Pill>
                </label>
            </div>
            {shown.length === 0 && (
                <EmptyCard>
                    {filter.open && wanted.length === 0
                        ? t('academics.noVacancies')
                        : t('academics.noClassForChoice')}
                </EmptyCard>
            )}
            <ul className="grid gap-3">
                {shown.map((item) => {
                    const open = unfolded.includes(item.id);
                    const left = openRoles(item);
                    const id = `roles-${item.id}`;
                    const role = (
                        label: string,
                        post: Omit<Post, 'class_id'>,
                        holder: Holder,
                        more: {
                            without?: Holder;
                            hint?: string;
                            nobody?: string;
                        } = {},
                    ) => {
                        const full = { ...post, class_id: item.id };

                        return (
                            <Role
                                key={keyOf(full)}
                                label={label}
                                hint={more.hint}
                                nobody={more.nobody}
                                holder={holder}
                                without={more.without ?? null}
                                mark={marks[keyOf(full)]}
                                teachers={teachers}
                                loads={loads}
                                branchId={item.branch_id}
                                onChoose={
                                    canManage
                                        ? (value) => assign(full, value)
                                        : undefined
                                }
                            />
                        );
                    };

                    return (
                        <li
                            key={item.id}
                            ref={item.id === asked?.id ? askedRow : undefined}
                            className="min-w-0 scroll-mt-32 rounded-2xl border border-border bg-card"
                        >
                            <h2>
                                <button
                                    type="button"
                                    aria-expanded={open}
                                    aria-controls={id}
                                    onClick={() =>
                                        setUnfolded((now) =>
                                            open
                                                ? now.filter(
                                                      (one) => one !== item.id,
                                                  )
                                                : [...now, item.id],
                                        )
                                    }
                                    className="flex w-full items-center gap-3 rounded-[inherit] p-4 text-start outline-none hover:bg-subtle focus-visible:ring-2 focus-visible:ring-ring/40 sm:px-5"
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                            <bdi className="font-semibold break-words">
                                                {item.name}
                                            </bdi>
                                            <Pill
                                                tone={
                                                    left > 0 ? 'wait' : 'good'
                                                }
                                            >
                                                {left > 0
                                                    ? t(
                                                          'academics.board.open',
                                                          { count: n(left) },
                                                      )
                                                    : t(
                                                          'academics.board.complete',
                                                      )}
                                            </Pill>
                                        </span>
                                        <span className="mt-0.5 block text-xs font-normal text-muted-foreground">
                                            {[
                                                item.department,
                                                item.other_session,
                                                item.branch,
                                                item.teacher &&
                                                    `${t('academics.role.class_teacher')}: ${isolate(item.teacher.name)}`,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </span>
                                    <ChevronDown
                                        aria-hidden="true"
                                        className={`size-4 shrink-0 text-muted-foreground transition-transform ${open ? 'rotate-180' : ''}`}
                                    />
                                </button>
                            </h2>
                            {open && (
                                <div
                                    id={id}
                                    className="grid gap-5 border-t border-border p-4 sm:p-5"
                                >
                                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                        {role(
                                            t('academics.role.class_teacher'),
                                            { role: 'class_teacher' },
                                            item.teacher,
                                        )}
                                    </div>
                                    <Part
                                        title={t('nav.sections')}
                                        add={
                                            canManage && {
                                                label: t('sections.addSection'),
                                                href: addSection.url({
                                                    query: {
                                                        class_id: item.id,
                                                    },
                                                }),
                                            }
                                        }
                                    >
                                        {item.sections.length > 0 ? (
                                            <ul className="grid gap-3 lg:grid-cols-2">
                                                {item.sections.map((one) => (
                                                    <li
                                                        key={one.id}
                                                        className="min-w-0 rounded-xl border border-border p-3"
                                                    >
                                                        <p className="mb-2 text-sm font-semibold">
                                                            <bdi>
                                                                {one.name}
                                                            </bdi>
                                                        </p>
                                                        <div className="grid gap-3 sm:grid-cols-2">
                                                            {role(
                                                                t(
                                                                    'academics.role.section_teacher',
                                                                ),
                                                                {
                                                                    role: 'section_teacher',
                                                                    section_id:
                                                                        one.id,
                                                                },
                                                                one.teacher,
                                                                {
                                                                    without:
                                                                        one.assistant,
                                                                },
                                                            )}
                                                            {role(
                                                                t(
                                                                    'academics.role.assistant_teacher',
                                                                ),
                                                                {
                                                                    role: 'assistant_teacher',
                                                                    section_id:
                                                                        one.id,
                                                                },
                                                                one.assistant,
                                                                {
                                                                    without:
                                                                        one.teacher,
                                                                },
                                                            )}
                                                        </div>
                                                    </li>
                                                ))}
                                            </ul>
                                        ) : (
                                            <p className="text-sm text-muted-foreground">
                                                {t('academics.noSections')}
                                            </p>
                                        )}
                                    </Part>
                                    <Part
                                        title={t('nav.subjects')}
                                        add={
                                            canManage && {
                                                label: t('subjects.addSubject'),
                                                href: addSubject.url({
                                                    query: {
                                                        class_id: item.id,
                                                    },
                                                }),
                                            }
                                        }
                                    >
                                        {item.subjects.length > 0 ? (
                                            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                                {item.subjects.map((one) => (
                                                    <div
                                                        key={one.id}
                                                        className="grid min-w-0 content-start gap-2"
                                                    >
                                                        {role(
                                                            one.periods === null
                                                                ? one.name
                                                                : t(
                                                                      'academics.board.subjectPeriods',
                                                                      {
                                                                          name: isolate(
                                                                              one.name,
                                                                          ),
                                                                          count: n(
                                                                              one.periods,
                                                                          ),
                                                                      },
                                                                  ),
                                                            {
                                                                role: 'subject_teacher',
                                                                subject_id:
                                                                    one.id,
                                                            },
                                                            one.teacher,
                                                            {
                                                                hint:
                                                                    [
                                                                        one.only &&
                                                                            t(
                                                                                'subjects.onlySections',
                                                                                {
                                                                                    names: item.sections
                                                                                        .filter(
                                                                                            (
                                                                                                section,
                                                                                            ) =>
                                                                                                one.only?.includes(
                                                                                                    section.id,
                                                                                                ),
                                                                                        )
                                                                                        .map(
                                                                                            (
                                                                                                section,
                                                                                            ) =>
                                                                                                isolate(
                                                                                                    section.name,
                                                                                                ),
                                                                                        )
                                                                                        .join(
                                                                                            ', ',
                                                                                        ),
                                                                                },
                                                                            ),
                                                                        one
                                                                            .also_in
                                                                            .length >
                                                                            0 &&
                                                                            t(
                                                                                'academics.board.alsoIn',
                                                                                {
                                                                                    names: one.also_in
                                                                                        .map(
                                                                                            isolate,
                                                                                        )
                                                                                        .join(
                                                                                            ', ',
                                                                                        ),
                                                                                },
                                                                            ),
                                                                    ]
                                                                        .filter(
                                                                            Boolean,
                                                                        )
                                                                        .join(
                                                                            ' ',
                                                                        ) ||
                                                                    undefined,
                                                            },
                                                        )}
                                                        {one.own.length > 0 && (
                                                            <div className="grid gap-2 border-s-2 border-border ps-3">
                                                                {one.own.map(
                                                                    (row) =>
                                                                        role(
                                                                            t(
                                                                                'academics.board.inSection',
                                                                                {
                                                                                    name: isolate(
                                                                                        item.sections.find(
                                                                                            (
                                                                                                section,
                                                                                            ) =>
                                                                                                section.id ===
                                                                                                row.section_id,
                                                                                        )
                                                                                            ?.name ??
                                                                                            '—',
                                                                                    ),
                                                                                },
                                                                            ),
                                                                            {
                                                                                role: 'subject_teacher',
                                                                                subject_id:
                                                                                    one.id,
                                                                                section_id:
                                                                                    row.section_id,
                                                                            },
                                                                            row.teacher,
                                                                            {
                                                                                nobody: t(
                                                                                    'academics.form.sameTeacher',
                                                                                ),
                                                                            },
                                                                        ),
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                ))}
                                            </div>
                                        ) : (
                                            <p className="text-sm text-muted-foreground">
                                                {t('academics.noSubjectsYet')}
                                            </p>
                                        )}
                                    </Part>
                                    {item.extra.length > 0 && (
                                        <Part
                                            title={t('academics.role.teacher')}
                                            add={false}
                                        >
                                            <ul className="flex flex-wrap gap-2">
                                                {item.extra.map((one) => (
                                                    <li
                                                        key={one.id}
                                                        className="flex min-h-9 items-center gap-1 rounded-lg border border-border ps-3 pe-1 text-sm"
                                                    >
                                                        <bdi className="pe-2">
                                                            {one.name}
                                                        </bdi>
                                                        {canManage && (
                                                            <button
                                                                type="button"
                                                                aria-label={t(
                                                                    'academics.board.withdraw',
                                                                    {
                                                                        name: one.name,
                                                                    },
                                                                )}
                                                                onClick={() =>
                                                                    setLeaving({
                                                                        item,
                                                                        teacher:
                                                                            one,
                                                                    })
                                                                }
                                                                className="grid size-7 place-items-center rounded-md text-muted-foreground outline-none hover:bg-subtle hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/40"
                                                            >
                                                                <X
                                                                    aria-hidden="true"
                                                                    className="size-4"
                                                                />
                                                            </button>
                                                        )}
                                                    </li>
                                                ))}
                                            </ul>
                                        </Part>
                                    )}
                                    <p className="text-sm">
                                        <Link
                                            href={showClass.url(item.id)}
                                            className={linkClass}
                                        >
                                            {t('academics.board.openClass')}
                                        </Link>
                                    </p>
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>
            {leaving && (
                <ConfirmDialog
                    title={t('academics.board.withdraw', {
                        name: isolate(leaving.teacher.name),
                    })}
                    text={t('academics.board.withdrawText', {
                        name: isolate(leaving.teacher.name),
                        class: isolate(leaving.item.name),
                    })}
                    action={t('academics.board.withdrawDo')}
                    processing={processing}
                    onClose={() => setLeaving(null)}
                    onConfirm={() =>
                        router.delete(
                            withdraw.url({
                                class: leaving.item.id,
                                teacher: leaving.teacher.id,
                            }),
                            options(() => setLeaving(null)),
                        )
                    }
                />
            )}
        </div>
    );
}

function Part({
    title,
    add,
    children,
}: {
    title: string;
    add: { label: string; href: string } | false;
    children: ReactNode;
}) {
    return (
        <section className="grid gap-2.5" aria-label={title}>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-sm font-semibold text-muted-foreground">
                    {title}
                </h3>
                {add && (
                    <Link
                        href={add.href}
                        className={`${linkClass} inline-flex min-h-8 items-center text-sm`}
                    >
                        {add.label}
                    </Link>
                )}
            </div>
            {children}
        </section>
    );
}

/** One role. Choosing somebody saves it, and what became of it stands below. */
function Role({
    label,
    hint,
    nobody,
    holder,
    without,
    mark,
    teachers,
    loads,
    branchId,
    onChoose,
}: {
    label: string;
    hint?: string;
    /** What it means when nobody is chosen. */
    nobody?: string;
    holder: Holder;
    without: Holder;
    mark?: Mark;
    teachers: TeacherOption[];
    loads: Map<number, string>;
    branchId: number | null;
    /** Missing for someone who may only look. */
    onChoose?: (value: string) => void;
}) {
    const { t } = useI18n();
    if (!onChoose)
        return (
            <div className="min-w-0 text-sm">
                <p className="text-xs text-muted-foreground">{label}</p>
                <p className="mt-0.5 font-medium break-words">
                    {holder ? (
                        <bdi>{holder.name}</bdi>
                    ) : (
                        (nobody ?? t('academics.form.nobodyYet'))
                    )}
                </p>
            </div>
        );

    // Only what is stored is shown as chosen, so a choice that failed can be made again.
    const value =
        mark?.state === 'saving' ? mark.value : String(holder?.id ?? '');

    return (
        <div className="min-w-0">
            <TeacherSelect
                label={label}
                hint={hint}
                nobody={nobody}
                error={
                    mark?.state === 'failed'
                        ? mark.reason || t('academics.board.notSaved')
                        : undefined
                }
                value={value}
                onChange={onChoose}
                teachers={teachers.map((teacher) =>
                    String(teacher.id) === value
                        ? teacher
                        : {
                              ...teacher,
                              name: loads.get(teacher.id) ?? teacher.name,
                          },
                )}
                branchId={branchId}
                without={String(without?.id ?? '')}
                current={{ id: holder?.id ?? null, name: holder?.name ?? null }}
            />
            <p
                role="status"
                className="mt-1 flex min-h-4 items-center gap-1 text-xs text-muted-foreground"
            >
                {mark?.state === 'saving' && (
                    <>
                        <LoaderCircle
                            aria-hidden="true"
                            className="size-3 animate-spin"
                        />
                        {t('classwork.saving')}
                    </>
                )}
                {mark?.state === 'saved' && (
                    <span className="flex items-center gap-1 text-success-ink">
                        <Check aria-hidden="true" className="size-3" />
                        {t('academics.board.saved')}
                    </span>
                )}
            </p>
        </div>
    );
}
