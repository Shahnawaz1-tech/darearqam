import { isolate } from '@/components/admissions/isolate';
import { useId } from 'react';
import { Field } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useWords } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export type EntryForm = {
    taught_on: string;
    kind: string;
    from: string;
    to: string;
    part: string;
    periods: string;
    minutes: string;
    reference: string;
    quality: string;
    remarks: string;
};
type Fields = {
    form: EntryForm;
    set: (change: Partial<EntryForm>) => void;
    errors: Record<string, string>;
};

/** New teaching always adds to the coverage. */
export const NEW_KINDS = ['lesson', 'sabaq'];
const QUALITY = ['excellent', 'good', 'needs_work', 'weak'];
const PARTS = [25, 50, 75, 100];

/** Large choices that are easy to hit with a thumb. */
function Chips({
    label,
    items,
    value,
    onChange,
    error,
}: {
    label: string;
    items: { value: string; label: string }[];
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    const name = useId();

    return (
        <fieldset className="min-w-0">
            <legend className="mb-1 text-sm font-medium">{label}</legend>
            <div className="flex flex-wrap gap-2">
                {items.map((item) => (
                    <label
                        key={item.value}
                        className="flex min-h-10 cursor-pointer items-center rounded-lg border border-input bg-background px-3.5 text-sm font-medium has-checked:border-brand has-checked:bg-brand has-checked:text-white has-focus-visible:ring-2 has-focus-visible:ring-ring/40"
                    >
                        <input
                            type="radio"
                            name={name}
                            className="sr-only"
                            value={item.value}
                            checked={value === item.value}
                            onChange={() => onChange(item.value)}
                        />
                        {item.label}
                    </label>
                ))}
            </div>
            {error && (
                <p role="alert" className="mt-1 text-sm text-destructive">
                    {error}
                </p>
            )}
        </fieldset>
    );
}

export function KindField({
    form,
    set,
    errors,
    kinds,
}: Fields & { kinds: string[] }) {
    const { t } = useI18n();
    const words = useWords();

    return (
        <Chips
            label={t('miqdar.whatKind')}
            items={kinds.map((kind) => ({
                value: kind,
                label: words.kind(kind),
            }))}
            value={form.kind}
            onChange={(kind) => set({ kind })}
            error={errors.kind}
        />
    );
}

/** From and to in the topic's own numbers, or how much of a single lesson. */
export function AmountFields({
    form,
    set,
    errors,
    range,
}: Fields & {
    /** The first and last number of the topic; null for a single lesson. */
    range: { first: number; last: number; unit: string } | null;
}) {
    const { t, n } = useI18n();
    if (range === null)
        return (
            <Chips
                label={t('miqdar.howMuch')}
                items={PARTS.map((part) => ({
                    value: String(part),
                    label:
                        part === 100
                            ? t('miqdar.wholeTopic')
                            : t('miqdar.upTo', {
                                  percent: isolate(`${n(part)}%`),
                              }),
                }))}
                value={form.part}
                onChange={(part) => set({ part })}
                error={errors.part}
            />
        );
    const number = (name: 'from' | 'to') => (
        <input
            type="number"
            inputMode="numeric"
            dir="ltr"
            required
            min={range.first}
            max={range.last}
            aria-invalid={Boolean(errors[name])}
            className={`${inputClass} text-start`}
            value={form[name]}
            onChange={(event) => set({ [name]: event.target.value })}
        />
    );

    return (
        <div>
            <div className="grid grid-cols-2 gap-3">
                <Field
                    label={t('miqdar.fromUnit', { unit: range.unit })}
                    error={errors.from}
                >
                    {number('from')}
                </Field>
                <Field
                    label={t('miqdar.toUnit', { unit: range.unit })}
                    error={errors.to}
                >
                    {number('to')}
                </Field>
            </div>
            <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                <span>
                    {t('miqdar.topicRange', {
                        from: n(range.first),
                        to: n(range.last),
                    })}
                </span>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => set({ to: String(range.last) })}
                >
                    {t('miqdar.toTheEnd')}
                </Button>
            </div>
        </div>
    );
}

export function DetailFields({
    form,
    set,
    errors,
    hasQuality,
}: Fields & { hasQuality: boolean }) {
    const { t } = useI18n();
    const words = useWords();

    return (
        <>
            {hasQuality && (
                <Field label={t('miqdar.qualityLabel')} error={errors.quality}>
                    <select
                        className={inputClass}
                        value={form.quality}
                        onChange={(event) =>
                            set({ quality: event.target.value })
                        }
                    >
                        <option value="">{t('miqdar.notSaid')}</option>
                        {QUALITY.map((quality) => (
                            <option key={quality} value={quality}>
                                {words.quality(quality)}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
            <div className="grid grid-cols-2 gap-3">
                <Field label={t('miqdar.periods')} error={errors.periods}>
                    <input
                        type="number"
                        inputMode="numeric"
                        dir="ltr"
                        min={1}
                        max={20}
                        className={`${inputClass} text-start`}
                        value={form.periods}
                        onChange={(event) =>
                            set({ periods: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('miqdar.minutes')} error={errors.minutes}>
                    <input
                        type="number"
                        inputMode="numeric"
                        dir="ltr"
                        min={1}
                        max={600}
                        className={`${inputClass} text-start`}
                        value={form.minutes}
                        onChange={(event) =>
                            set({ minutes: event.target.value })
                        }
                    />
                </Field>
            </div>
            <Field
                label={t('miqdar.reference')}
                hint={t('miqdar.referenceHint')}
                error={errors.reference}
            >
                <input
                    className={inputClass}
                    maxLength={150}
                    dir="auto"
                    value={form.reference}
                    onChange={(event) => set({ reference: event.target.value })}
                />
            </Field>
            <Field label={t('miqdar.remarks')} error={errors.remarks}>
                <textarea
                    className={`${inputClass} h-20 py-2`}
                    maxLength={1000}
                    dir="auto"
                    value={form.remarks}
                    onChange={(event) => set({ remarks: event.target.value })}
                />
            </Field>
        </>
    );
}
