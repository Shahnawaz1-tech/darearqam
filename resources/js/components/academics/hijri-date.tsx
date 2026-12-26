import { useId } from 'react';
import { isDate } from '@/components/academics/session-dates';
import { isolate } from '@/components/admissions/isolate';
import { inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import {
    hijriMonths,
    monthLength,
    toGregorian,
    toHijri,
    type HijriDay,
} from '@/lib/hijri';
import { useI18n } from '@/lib/i18n';

const range = (from: number, until: number) =>
    Array.from({ length: until - from + 1 }, (_, index) => from + index);

/**
 * One day, chosen in the Islamic calendar or in the Gregorian one. Each side
 * follows the other.
 */
export function HijriDateField({
    label,
    hint,
    error,
    value,
    near,
    offset,
    min,
    max,
    onChange,
}: {
    label: string;
    hint?: string;
    error?: string;
    value: string;
    /** Where the choice begins while nothing is chosen. */
    near: string;
    offset: number;
    min?: string;
    max?: string;
    onChange: (date: string) => void;
}) {
    const { t, locale } = useI18n();
    const id = useId();
    const months = hijriMonths(locale);
    const day = isDate(value) ? toHijri(value, offset) : null;
    const base = toHijri(near, offset);
    const change = (part: Partial<HijriDay>) =>
        onChange(
            toGregorian({ ...(day ?? { ...base, day: 1 }), ...part }, offset),
        );
    const years = range(base.year - 3, base.year + 5);
    if (day && !years.includes(day.year)) years.unshift(day.year);
    const part = (
        name: keyof HijriDay,
        words: string,
        options: { value: number; label: string }[],
    ) => (
        <select
            aria-label={`${label}: ${words}`}
            className={`${inputClass} !px-2`}
            value={day?.[name] ?? ''}
            onChange={(event) => change({ [name]: Number(event.target.value) })}
        >
            {day === null && (
                <option value="" disabled>
                    {words}
                </option>
            )}
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    );
    const numbers = (all: number[]) =>
        all.map((number) => ({ value: number, label: String(number) }));

    return (
        <div
            role="group"
            aria-labelledby={id}
            className="grid min-w-0 content-start gap-2 rounded-xl border border-border p-3"
        >
            <p id={id} className="text-sm font-medium">
                {label}
            </p>
            <div className="grid grid-cols-[4rem_minmax(0,1fr)_5rem] gap-2">
                {part(
                    'day',
                    t('academics.hijri.day'),
                    numbers(
                        range(1, day ? monthLength(day.year, day.month) : 30),
                    ),
                )}
                {part(
                    'month',
                    t('academics.hijri.month'),
                    months.map((name, index) => ({
                        value: index + 1,
                        label: name,
                    })),
                )}
                {part('year', t('academics.hijri.year'), numbers(years))}
            </div>
            <label className="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-2 text-xs text-muted-foreground">
                {t('academics.hijri.gregorian')}
                <input
                    type="date"
                    className={inputClass}
                    min={min && isDate(min) ? min : undefined}
                    max={max && isDate(max) ? max : undefined}
                    aria-invalid={Boolean(error)}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                />
            </label>
            {(isDate(value) || hint) && (
                <p className="text-xs text-muted-foreground">
                    {isDate(value)
                        ? isolate(
                              new Intl.DateTimeFormat(
                                  `${locale}-PK-u-ca-gregory-nu-latn`,
                                  { dateStyle: 'full', timeZone: 'UTC' },
                              ).format(new Date(`${value}T00:00:00Z`)),
                          )
                        : hint}
                </p>
            )}
            <InputError message={error} />
        </div>
    );
}
