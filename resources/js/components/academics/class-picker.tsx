import { useState } from 'react';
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

/** One class. The session and the department only narrow the list; they are not saved. */
export function ClassPicker({
    label,
    value,
    onChange,
    before,
    fixed,
    error,
    classes,
    academicSessions,
    departments,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    /** The class that is saved now. It stays on the list. */
    before: string;
    /** Why the class cannot be changed. */
    fixed?: string;
    error?: string;
    classes: ClassOption[];
    academicSessions: SessionOption[];
    departments: Option[];
}) {
    const { t } = useI18n();
    const sessionLabel = useSessionLabel();
    const [narrow, setNarrow] = useState(() => {
        const chosen = classes.find((item) => String(item.id) === value);

        return {
            session: String(
                (chosen
                    ? chosen.session_ids[0]
                    : academicSessions.find((item) => item.is_current)?.id) ??
                    '',
            ),
            department: String(chosen?.department_id ?? ''),
        };
    });
    const fits = (item: ClassOption, by: typeof narrow) =>
        item.is_active &&
        (by.session === '' || item.session_ids.includes(Number(by.session))) &&
        (by.department === '' || item.department_id === Number(by.department));
    const offered = classes.filter(
        (item) => String(item.id) === before || fits(item, narrow),
    );
    const change = (by: Partial<typeof narrow>) => {
        const next = { ...narrow, ...by };
        const chosen = classes.find((item) => String(item.id) === value);
        setNarrow(next);
        if (chosen && value !== before && !fits(chosen, next)) onChange('');
    };
    const list = (
        name: string,
        chosen: string,
        items: Option[],
        choose: (id: string) => void,
    ) => (
        <Field label={name}>
            <select
                className={inputClass}
                value={chosen}
                onChange={(event) => choose(event.target.value)}
            >
                <option value="">{t('applications.all')}</option>
                {items.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </select>
        </Field>
    );

    return (
        <>
            {!fixed && (
                <>
                    {list(
                        t('academics.session'),
                        narrow.session,
                        academicSessions.map((item) => ({
                            id: item.id,
                            name: sessionLabel(item),
                        })),
                        (session) => change({ session }),
                    )}
                    {departments.length > 0 &&
                        list(
                            t('academics.department'),
                            narrow.department,
                            departments,
                            (department) => change({ department }),
                        )}
                </>
            )}
            <Field
                label={label}
                className="sm:col-span-2"
                error={error}
                hint={
                    fixed ??
                    (offered.length === 0
                        ? t('academics.noClassForChoice')
                        : undefined)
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
                    {offered.map((item) => (
                        <option key={item.id} value={item.id}>
                            {narrow.session === '' && item.other_session
                                ? `${item.name} — ${item.other_session}`
                                : item.name}
                        </option>
                    ))}
                </select>
            </Field>
        </>
    );
}
