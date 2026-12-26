import { Field } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

/** One's own password again, before a change that must not be made at someone else's computer. */
export function PasswordField({
    value,
    error,
    hint,
    onChange,
}: {
    value: string;
    error?: string;
    /** Why it is asked. */
    hint: string;
    onChange: (value: string) => void;
}) {
    const { t } = useI18n();

    return (
        <Field label={t('pay.setup.password')} hint={hint} needed error={error}>
            <input
                type="password"
                required
                dir="ltr"
                autoComplete="current-password"
                className={`${inputClass} text-start`}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </Field>
    );
}
