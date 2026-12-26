import { useState } from 'react';
import { CheckList } from '@/components/academics/form';
import type { ClassOption, SessionOption } from '@/components/academics/types';
import { Field, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

/** The session names, with a word beside the current one. */
export function useSessionLabel() {
    const { t } = useI18n();

    return (session: { name: string; is_current: boolean }) =>
        session.is_current
            ? `${session.name} — ${t('academics.current')}`
            : session.name;
}

/** The session of the chosen class, or else the current one. It only narrows a list; it is not saved. */
function useSession(
    classes: ClassOption[],
    academicSessions: SessionOption[],
    value: string,
) {
    const [session, setSession] = useState(() => {
        const chosen = classes.find((item) => String(item.id) === value);

        return String(
            (chosen
                ? chosen.session_ids[0]
                : academicSessions.find((item) => item.is_current)?.id) ?? '',
        );
    });

    return {
        session,
        setSession,
        fits: (item: ClassOption, of = session) =>
            item.is_active &&
            (of === '' || item.session_ids.includes(Number(of))),
    };
}

function SessionField({
    value,
    onChange,
    academicSessions,
    className,
}: {
    value: string;
    onChange: (value: string) => void;
    academicSessions: SessionOption[];
    className?: string;
}) {
    const { t } = useI18n();
    const sessionLabel = useSessionLabel();

    return (
        <Field label={t('academics.session')} className={className}>
            <select
                className={inputClass}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                {academicSessions
                    .filter(
                        (item) => item.is_active || String(item.id) === value,
                    )
                    .map((item) => (
                        <option key={item.id} value={item.id}>
                            {sessionLabel(item)}
                        </option>
                    ))}
                <option value="">{t('academics.form.allSessions')}</option>
            </select>
        </Field>
    );
}

/** One class, from a list in the order of the departments. */
export function ClassPicker({
    value,
    onChange,
    before,
    fixed,
    hint,
    error,
    classes,
    academicSessions,
    departments,
}: {
    value: string;
    onChange: (value: string) => void;
    /** The class that is saved now. It stays on the list. */
    before: string;
    /** Why the class cannot be changed. */
    fixed?: string;
    hint?: string;
    error?: string;
    classes: ClassOption[];
    academicSessions: SessionOption[];
    departments: Option[];
}) {
    const { t } = useI18n();
    const { session, setSession, fits } = useSession(
        classes,
        academicSessions,
        value,
    );
    const offered = classes.filter(
        (item) => String(item.id) === before || fits(item),
    );
    const list = (items: ClassOption[]) =>
        items.map((item) => (
            <option key={item.id} value={item.id}>
                {session === '' && item.other_session
                    ? `${item.name} — ${item.other_session}`
                    : item.name}
            </option>
        ));
    const known = new Set(departments.map((item) => item.id));

    return (
        <>
            {!fixed && (
                <SessionField
                    value={session}
                    onChange={(next) => {
                        const chosen = classes.find(
                            (item) => String(item.id) === value,
                        );
                        setSession(next);
                        if (chosen && value !== before && !fits(chosen, next))
                            onChange('');
                    }}
                    academicSessions={academicSessions}
                />
            )}
            <Field
                label={t('classwork.class')}
                needed={!fixed}
                className={fixed ? 'sm:col-span-2' : ''}
                error={error}
                hint={
                    fixed ??
                    (offered.length === 0
                        ? t('academics.noClassForChoice')
                        : hint)
                }
            >
                <select
                    required
                    className={inputClass}
                    aria-invalid={Boolean(error)}
                    disabled={fixed !== undefined}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                >
                    <option value="">{t('classwork.choose')}</option>
                    {departments.map((department) => {
                        const own = offered.filter(
                            (item) => item.department_id === department.id,
                        );

                        return (
                            own.length > 0 && (
                                <optgroup
                                    key={department.id}
                                    label={department.name}
                                >
                                    {list(own)}
                                </optgroup>
                            )
                        );
                    })}
                    {list(
                        offered.filter(
                            (item) =>
                                item.department_id === null ||
                                !known.has(item.department_id),
                        ),
                    )}
                </select>
            </Field>
        </>
    );
}

/**
 * The classes of a subject, ticked in one list. The first one ticked is the
 * class the subject belongs to; the others share it.
 */
export function ClassChecks({
    first,
    others,
    onChange,
    before,
    fixed,
    error,
    classes,
    academicSessions,
    departments,
}: {
    first: string;
    others: number[];
    onChange: (first: string, others: number[]) => void;
    /** The classes that are saved now. They stay on the list. */
    before: number[];
    /** Why the first class has to stay. */
    fixed?: string;
    error?: string;
    classes: ClassOption[];
    academicSessions: SessionOption[];
    departments: Option[];
}) {
    const { t } = useI18n();
    const { session, setSession, fits } = useSession(
        classes,
        academicSessions,
        first,
    );
    const chosen = first === '' ? others : [Number(first), ...others];
    const branch = classes.find((item) => chosen.includes(item.id))?.branch_id;
    const order = new Map(departments.map((item, place) => [item.id, place]));
    const place = (item: ClassOption) =>
        order.get(item.department_id ?? 0) ?? departments.length;
    const items = classes
        .filter(
            (item) =>
                chosen.includes(item.id) ||
                before.includes(item.id) ||
                (fits(item) &&
                    // Classes of two branches cannot share a subject.
                    (!branch || !item.branch_id || item.branch_id === branch)),
        )
        .sort((a, b) => place(a) - place(b))
        .map((item) => ({
            id: item.id,
            name: item.name,
            group: departments.find((one) => one.id === item.department_id)
                ?.name,
            note:
                (fixed && String(item.id) === first ? fixed : undefined) ??
                item.other_session ??
                undefined,
            locked: fixed !== undefined && String(item.id) === first,
        }));

    return (
        <>
            <SessionField
                value={session}
                onChange={setSession}
                academicSessions={academicSessions}
                className="sm:col-span-2"
            />
            <CheckList
                label={t('nav.classes')}
                needed
                items={items}
                chosen={chosen}
                onChange={(ids) => {
                    // The first class stays the first as long as it is ticked.
                    const main = ids.includes(Number(first))
                        ? Number(first)
                        : ids[0];
                    onChange(
                        main === undefined ? '' : String(main),
                        ids.filter((id) => id !== main),
                    );
                }}
                empty={t('academics.noClassForChoice')}
                hint={
                    others.length > 0
                        ? t('academics.form.sharedNote')
                        : undefined
                }
                error={error}
            />
        </>
    );
}
