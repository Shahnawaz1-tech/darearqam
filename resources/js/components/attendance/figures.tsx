import { useAttendanceWords } from '@/components/attendance/shared';
import { BARS, COLORS, type Status } from '@/components/attendance/types';
import { useI18n } from '@/lib/i18n';

const ORDER: Status[] = [
    'present',
    'late',
    'half_day',
    'absent',
    'leave',
    'excused',
];
/** Always shown, also when there is nobody. */
const USUAL: Status[] = ['present', 'late', 'absent', 'leave'];

/** How many are present, late, absent and so on, as one row of numbers. */
export function Figures({
    people,
    counts,
    percentage,
    label,
    overTime = false,
}: {
    people: number;
    counts: Partial<Record<Status, number>>;
    /** Worked out by the server from what is saved. */
    percentage?: number | null;
    label: string;
    /** Marks of many days: more than there are people, so nobody is “not marked”. */
    overTime?: boolean;
}) {
    const { t, n } = useI18n();
    const words = useAttendanceWords();
    const marked = ORDER.reduce((sum, key) => sum + (counts[key] ?? 0), 0);
    const tile = 'min-w-0 flex-1 basis-24 rounded-xl px-2.5 py-2 sm:px-3';
    const shown = ORDER.filter(
        (key) => USUAL.includes(key) || (counts[key] ?? 0) > 0,
    );
    // On a phone no number stands alone in the last row.
    const all =
        shown.length + (percentage === undefined ? 1 : 2) + (overTime ? 0 : 1);

    return (
        <dl
            className={`grid gap-2 sm:flex sm:flex-wrap ${all % 3 === 0 ? 'grid-cols-3' : 'grid-cols-4'}`}
        >
            <div className={`${tile} border border-border bg-card`}>
                <dt className="text-xs text-muted-foreground">{label}</dt>
                <dd className="text-xl font-bold tabular-nums">{n(people)}</dd>
            </div>
            {shown.map((key) => (
                <div key={key} className={`${tile} ${COLORS[key]}`}>
                    <dt className="text-xs font-medium">{words.status(key)}</dt>
                    <dd className="text-xl font-bold tabular-nums">
                        {n(counts[key] ?? 0)}
                    </dd>
                </div>
            ))}
            {!overTime && (
                <div
                    className={`${tile} border border-dashed border-border-strong`}
                >
                    <dt className="text-xs text-muted-foreground">
                        {words.status(null)}
                    </dt>
                    <dd className="text-xl font-bold tabular-nums">
                        {n(Math.max(0, people - marked))}
                    </dd>
                </div>
            )}
            {percentage !== undefined && (
                <div className={`${tile} bg-brand text-white`}>
                    <dt className="text-xs font-medium text-white/85">
                        {t('nav.attendance')}
                    </dt>
                    <dd className="text-xl font-bold tabular-nums">
                        {words.percent(percentage)}
                    </dd>
                </div>
            )}
        </dl>
    );
}

/** Other numbers in the same row of small tiles. */
export function Tiles({ tiles }: { tiles: [label: string, value: string][] }) {
    return (
        <dl className="flex flex-wrap gap-2">
            {tiles.map(([label, value]) => (
                <div
                    key={label}
                    className="min-w-0 flex-1 basis-32 rounded-xl border border-border bg-card px-3 py-2"
                >
                    <dt className="text-xs text-muted-foreground">{label}</dt>
                    <dd className="text-xl font-bold tabular-nums">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

/** The same numbers as one bar. The words beside it say what it shows. */
export function CountBar({
    people,
    counts,
}: {
    people: number;
    counts: Partial<Record<Status, number>>;
}) {
    return (
        <div
            aria-hidden="true"
            className="flex h-2 overflow-hidden rounded-full bg-muted"
        >
            {ORDER.map((key) => (
                <span
                    key={key}
                    className={BARS[key]}
                    style={{
                        width: `${people === 0 ? 0 : ((counts[key] ?? 0) / people) * 100}%`,
                    }}
                />
            ))}
        </div>
    );
}
