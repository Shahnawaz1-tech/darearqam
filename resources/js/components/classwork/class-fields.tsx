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
