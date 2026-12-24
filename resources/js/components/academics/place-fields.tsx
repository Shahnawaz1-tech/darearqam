import type { ClassOption, SessionOption } from '@/components/academics/types';
import { Field } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

export type PlaceValue = {
    academic_session_id: string;
    class_id: string;
    section_id: string;
};

/** "Hifz A — 3 seats left", in the words of the reader. */
export function useSeatLabel() {
    const { t, n } = useI18n();

    return (place: { name: string; seats: number | null }) =>
        place.seats === null
            ? place.name
            : `${place.name} — ${
                  place.seats === 0
                      ? t('academics.full')
                      : t('academics.seatsLeft', { count: n(place.seats) })
              }`;
}

/**
 * Session, then the classes of that session, then the sections of that class.
 * Only open ones are offered; the server checks the choice again.
 */
export function PlaceFields({
    value,
    onChange,
    classes,
    sessions,
    branchId,
    errors,
    names = { class_id: 'class_id', section_id: 'section_id' },
}: {
    value: PlaceValue;
    onChange: (value: PlaceValue) => void;
    classes: ClassOption[];
    /** Without sessions the session is already decided. */
    sessions?: SessionOption[];
    /** Only classes that students of this branch can join. */
    branchId?: number | null;
    errors: Record<string, string>;
    /** What the server calls the two fields, for its messages. */
    names?: { class_id: string; section_id: string };
}) {
    const { t } = useI18n();
    const seatLabel = useSeatLabel();
    const open = classes.filter(
        (item) =>
            item.is_active &&
            (value.academic_session_id === '' ||
                item.session_ids.includes(Number(value.academic_session_id))) &&
            (branchId === undefined ||
                item.branch_id === null ||
                item.branch_id === branchId),
    );
    const sections =
        open
            .find((item) => String(item.id) === value.class_id)
            ?.sections.filter((section) => section.is_active) ?? [];

    return (
        <>
            {sessions && (
                <Field
                    label={t('academics.session')}
                    error={errors.academic_session_id}
                >
                    <select
                        required
                        className={inputClass}
                        value={value.academic_session_id}
                        onChange={(event) =>
                            onChange({
                                academic_session_id: event.target.value,
                                class_id: '',
                                section_id: '',
                            })
                        }
                    >
                        <option value="">{t('classwork.choose')}</option>
                        {sessions
                            .filter((session) => session.is_active)
                            .map((session) => (
                                <option key={session.id} value={session.id}>
                                    {session.name}
                                </option>
                            ))}
                    </select>
                </Field>
            )}
            <Field
                label={t('classwork.class')}
                error={errors[names.class_id]}
                hint={
                    open.length === 0 ? t('academics.noOpenClass') : undefined
                }
            >
                <select
                    required
                    className={inputClass}
                    disabled={open.length === 0}
                    value={value.class_id}
                    onChange={(event) =>
                        onChange({
                            ...value,
                            class_id: event.target.value,
                            section_id: '',
                        })
                    }
                >
                    <option value="">{t('classwork.choose')}</option>
                    {open.map((item) => (
                        <option key={item.id} value={item.id}>
                            {seatLabel(item)}
                        </option>
                    ))}
                </select>
            </Field>
            <Field
                label={t('classwork.section')}
                error={errors[names.section_id]}
                hint={
                    value.class_id !== '' && sections.length === 0
                        ? t('academics.noSections')
                        : undefined
                }
            >
                <select
                    className={inputClass}
                    required={sections.length > 0}
                    disabled={sections.length === 0}
                    value={value.section_id}
                    onChange={(event) =>
                        onChange({ ...value, section_id: event.target.value })
                    }
                >
                    <option value="">{t('classwork.choose')}</option>
                    {sections.map((section) => (
                        <option key={section.id} value={section.id}>
                            {seatLabel(section)}
                        </option>
                    ))}
                </select>
            </Field>
        </>
    );
}

/** Only a madrasa administrator may go over the limit, and must say so. */
export function OverrideField({
    allowed,
    checked,
    onChange,
    error,
}: {
    allowed: boolean;
    checked: boolean;
    onChange: (checked: boolean) => void;
    error?: string;
}) {
    const { t } = useI18n();
    if (!allowed) return null;

    return (
        <div>
            <label className="flex min-h-8 items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    className="size-4"
                    checked={checked}
                    onChange={(event) => onChange(event.target.checked)}
                />
                {t('academics.override')}
            </label>
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}
