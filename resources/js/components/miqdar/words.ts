import { isolate } from '@/components/admissions/isolate';
import type { Entry, Total } from '@/components/miqdar/types';
import { useI18n, type TranslationKey } from '@/lib/i18n';

/** The words of the module that are put together from data. */
export function useWords() {
    const { t, n } = useI18n();
    const unit = (measure: string, label: string | null) =>
        label || t(`miqdar.unit.${measure}` as TranslationKey);
    const amount = (value: number, measure: string, label: string | null) =>
        `${n(value)} ${unit(measure, label)}`;

    return {
        unit,
        amount,
        /** Kept together, or the sign moves to the other side after an Urdu word. */
        percent: (value: number | null) =>
            value === null ? '—' : isolate(`${n(value)}%`),
        kind: (kind: string) => t(`miqdar.kind.${kind}` as TranslationKey),
        quality: (quality: string) =>
            t(`miqdar.quality.${quality}` as TranslationKey),
        /** "Pages 21–25", or how much of a single lesson. */
        taught: (
            entry: Pick<
                Entry,
                'from' | 'to' | 'part' | 'measure' | 'unit_label'
            >,
        ) =>
            entry.from === null
                ? entry.part === 100
                    ? t('miqdar.wholeTopic')
                    : t('miqdar.partOfTopic', {
                          percent: isolate(`${n(entry.part ?? 0)}%`),
                      })
                : `${unit(entry.measure, entry.unit_label)} ${entry.from === entry.to ? n(entry.from) : isolate(`${n(entry.from)}–${n(entry.to ?? 0)}`)}`,
        totals: (totals: Total[], which: 'planned' | 'done' | 'remaining') =>
            totals.length === 0
                ? '—'
                : totals
                      .map((total) =>
                          amount(total[which], total.measure, total.unit_label),
                      )
                      .join(' · '),
    };
}

/** The class as people say it: "Awwal (A)". */
export const placeName = (row: { class: string; section: string | null }) =>
    row.section ? `${row.class} (${row.section})` : row.class;

/** The days after a date, as the server writes dates. */
export function addDays(date: string, days: number): string {
    const day = new Date(`${date}T00:00:00Z`);
    day.setUTCDate(day.getUTCDate() + days);

    return day.toISOString().slice(0, 10);
}

/** An address with only the parts that say something. */
export function address(
    path: string,
    query: Record<string, string | number | null | undefined> = {},
): string {
    const words = new URLSearchParams(
        Object.entries(query)
            .filter(
                ([, value]) =>
                    value !== '' && value !== null && value !== undefined,
            )
            .map(([name, value]) => [name, String(value)]),
    ).toString();

    return words === '' ? path : `${path}?${words}`;
}
