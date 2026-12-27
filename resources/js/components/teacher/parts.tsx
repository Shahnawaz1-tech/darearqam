import { Link } from '@inertiajs/react';
import { Bar } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';
import { index as attendance } from '@/routes/teacher/attendance';

export type ClassToday = {
    id: number;
    name: string;
    studentCount: number;
    /** The registers of today, with how many students are marked. */
    today: { key: string; name: string; marked: number }[];
};

export const registerUrl = (classId: number, date: string, session: string) =>
    attendance.url({ query: { class_id: classId, date, session } });

/** The registers of today of one class, each a click away. */
export function RegisterLinks({
    item,
    date,
}: {
    item: ClassToday;
    date: string;
}) {
    const { n } = useI18n();
    if (item.studentCount === 0) return null;

    return (
        <ul className="flex flex-wrap gap-2">
            {item.today.map((session) => (
                <li key={session.key}>
                    <Link
                        href={registerUrl(item.id, date, session.key)}
                        className="inline-flex min-h-9 items-center gap-2 rounded-lg border border-border px-2.5 text-xs font-medium hover:border-brand focus-visible:outline-2 focus-visible:outline-brand"
                    >
                        <bdi>{session.name}</bdi>
                        <Pill
                            tone={
                                session.marked === 0
                                    ? 'quiet'
                                    : session.marked < item.studentCount
                                      ? 'wait'
                                      : 'good'
                            }
                        >
                            <bdi dir="ltr">
                                {n(session.marked)}/{n(item.studentCount)}
                            </bdi>
                        </Pill>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

/** Names with a percentage, in the order the server sorted them. */
export function Measures({
    items,
    tone,
}: {
    items: {
        id: number | string;
        name: string;
        note?: string | null;
        percent: number;
    }[];
    tone?: 'good' | 'bad';
}) {
    const { n } = useI18n();

    return (
        <ul className="grid gap-3 text-sm">
            {items.map((item) => (
                <li key={item.id}>
                    <p className="mb-1 flex justify-between gap-3">
                        <span className="min-w-0 break-words">
                            <bdi>{item.name}</bdi>
                            {item.note && (
                                <span className="text-muted-foreground">
                                    {' · '}
                                    <bdi>{item.note}</bdi>
                                </span>
                            )}
                        </span>
                        <bdi className="shrink-0 font-medium">
                            {n(item.percent)}%
                        </bdi>
                    </p>
                    <Bar value={item.percent} tone={tone} />
                </li>
            ))}
        </ul>
    );
}
