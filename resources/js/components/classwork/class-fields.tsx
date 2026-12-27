import { Field, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

export type ClassChoice = Option & { sections: Option[]; subjects: Option[] };

/** A labelled list to pick one class, section, subject or student from. */
export function SelectField({
    label,
    value,
    options,
    empty,
    error,
    hint,
    required = false,
    disabled = false,
    onChange,
}: {
    label: string;
    value: string;
    options: Option[];
    empty?: string;
    error?: string;
    hint?: string;
    required?: boolean;
    disabled?: boolean;
    onChange: (value: string) => void;
}) {
    const { t } = useI18n();

    return (
        <Field label={label} error={error} hint={hint}>
            <select
                className={inputClass}
                value={value}
                required={required}
                disabled={disabled}
                aria-invalid={Boolean(error)}
                onChange={(event) => onChange(event.target.value)}
            >
                <option value="">{empty ?? t('classwork.choose')}</option>
                {options.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </select>
        </Field>
    );
}

/** A class with the parts that this person may give work to. */
export type WorkClass = Option & {
    /** False for a teacher who only has single sections. */
    whole: boolean;
    sections: Option[];
    /** "sections": those that learn it, or null for all. */
    subjects: (Option & { sections: number[] | null })[];
};
export type WorkPlace = {
    class_id: string;
    section_id: string;
    subject_id: string;
};

/** The subjects of a class, or only those of one section. */
const learntBy = (item: WorkClass | undefined, sectionId: string) =>
    (item?.subjects ?? []).filter(
        (subject) =>
            subject.sections === null ||
            sectionId === '' ||
            subject.sections.includes(Number(sectionId)),
    );

/** Moves to another class or section, and drops a subject that is not learnt there. */
export function movedTo(
    classes: WorkClass[],
    place: WorkPlace,
    change: Partial<WorkPlace>,
): WorkPlace {
    const next = {
        ...place,
        ...(change.class_id === undefined
            ? {}
            : { section_id: '', subject_id: '' }),
        ...change,
    };
    const item = classes.find((one) => String(one.id) === next.class_id);
    if (item && !item.whole && item.sections.length === 1)
        next.section_id = String(item.sections[0].id);

    return learntBy(item, next.section_id).some(
        (subject) => String(subject.id) === next.subject_id,
    )
        ? next
        : { ...next, subject_id: '' };
}

/** For which class, section and subject the work is. */
export function WorkFields({
    classes,
    value,
    onChange,
    errors,
    noSubject,
    fixed = false,
}: {
    classes: WorkClass[];
    value: WorkPlace;
    onChange: (value: WorkPlace) => void;
    errors: Record<string, string>;
    /** What it means when no subject is chosen. */
    noSubject: string;
    /** The class and the section stay as they are. */
    fixed?: boolean;
}) {
    const { t } = useI18n();
    const chosen = classes.find((item) => String(item.id) === value.class_id);
    const change = (part: Partial<WorkPlace>) =>
        onChange(movedTo(classes, value, part));

    return (
        <>
            <SelectField
                label={t('classwork.class')}
                value={value.class_id}
                options={classes}
                required
                disabled={fixed}
                error={errors.class_id}
                onChange={(class_id) => change({ class_id })}
            />
            {(chosen?.sections.length ?? 0) > 0 && (
                <SelectField
                    label={t('classwork.section')}
                    value={value.section_id}
                    options={chosen?.sections ?? []}
                    empty={t(
                        chosen?.whole
                            ? 'classwork.wholeClass'
                            : 'classwork.choose',
                    )}
                    required={!chosen?.whole}
                    disabled={fixed}
                    error={errors.section_id}
                    onChange={(section_id) => change({ section_id })}
                />
            )}
            <SelectField
                label={t('classwork.subject')}
                value={value.subject_id}
                options={learntBy(chosen, value.section_id)}
                empty={noSubject}
                disabled={!chosen}
                error={errors.subject_id}
                onChange={(subject_id) => change({ subject_id })}
            />
        </>
    );
}

/** The same three as filters, each with a choice for all. */
export function WorkFilters({
    classes,
    value,
    onChange,
}: {
    classes: WorkClass[];
    value: WorkPlace;
    onChange: (value: WorkPlace) => void;
}) {
    const { t } = useI18n();
    const chosen = classes.find((item) => String(item.id) === value.class_id);
    const change = (part: Partial<WorkPlace>) => {
        const next = {
            ...value,
            ...(part.class_id === undefined
                ? {}
                : { section_id: '', subject_id: '' }),
            ...part,
        };
        onChange({
            ...next,
            subject_id: learntBy(chosen, next.section_id).some(
                (subject) => String(subject.id) === next.subject_id,
            )
                ? next.subject_id
                : '',
        });
    };

    return (
        <>
            <SelectField
                label={t('classwork.class')}
                value={value.class_id}
                options={classes}
                empty={t('classwork.allClasses')}
                onChange={(class_id) => change({ class_id })}
            />
            <SelectField
                label={t('classwork.section')}
                value={value.section_id}
                options={chosen?.sections ?? []}
                empty={t('academics.allSections')}
                disabled={!chosen?.sections.length}
                onChange={(section_id) => change({ section_id })}
            />
            <SelectField
                label={t('classwork.subject')}
                value={value.subject_id}
                options={learntBy(chosen, value.section_id)}
                empty={t('classwork.allSubjects')}
                disabled={!chosen}
                onChange={(subject_id) => change({ subject_id })}
            />
        </>
    );
}
