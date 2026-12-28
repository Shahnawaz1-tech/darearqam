import { useState } from 'react';
import { STATUSES } from '@/components/attendance/types';
import { cardClass } from '@/components/exams/shared';
import { StatusBadge } from '@/components/offline/badges';
import { Empty } from '@/components/offline/register';
import { useOfflineWords } from '@/components/offline/words';
import { Button } from '@/components/ui/button';
import type { OfflineSnapshot } from '@/lib/offline-store';

type Row = { date: string; session: string; status: string };

const FIRST = 7;

/** For a student or a family: the recent attendance of each one, to read. */
export function OwnRecords({ snapshot }: { snapshot: OfflineSnapshot }) {
    const { t } = useOfflineWords();
    const people =
        snapshot.role === 'student'
            ? snapshot.students.map((student) => ({
                  ...student,
                  attendance: snapshot.attendance as Row[],
              }))
            : snapshot.children;
    if (people.length === 0) return <Empty>{t('offline.noRoster')}</Empty>;

    return (
        <div className="grid items-start gap-4 lg:grid-cols-2">
            {people.map((person) => (
                <Person
                    key={person.id}
                    name={person.name}
                    about={[
                        person.className ?? snapshot.classes[0]?.name,
                        person.sectionName,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                    rows={person.attendance}
                    sessionNames={snapshot.sessionNames ?? {}}
                />
            ))}
        </div>
    );
}

function Person({
    name,
    about,
    rows,
    sessionNames,
}: {
    name: string;
    about: string;
    rows: Row[];
    sessionNames: Record<string, string>;
}) {
    const { t, n, word, day } = useOfflineWords();
    const [isAll, setIsAll] = useState(false);

    return (
        <section className={`${cardClass} grid gap-4`} aria-label={name}>
            <div>
                <h2 className="text-lg font-semibold">
                    <bdi>{name}</bdi>
                </h2>
                <p className="text-sm text-muted-foreground">
                    <bdi>{about}</bdi>
                </p>
            </div>
            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('offline.noRecords')}
                </p>
            ) : (
                <>
                    <dl className="flex flex-wrap gap-2">
                        {STATUSES.map((status) => ({
                            status,
                            count: rows.filter((row) => row.status === status)
                                .length,
                        }))
                            .filter(({ count }) => count > 0)
                            .map(({ status, count }) => (
                                <div
                                    key={status}
                                    className="min-w-20 rounded-xl border border-border bg-subtle px-3 py-2"
                                >
                                    <dt className="text-xs text-muted-foreground">
                                        {word(status)}
                                    </dt>
                                    <dd className="font-bold">{n(count)}</dd>
                                </div>
                            ))}
                    </dl>
                    <ul className="divide-y divide-border rounded-xl border border-border">
                        {(isAll ? rows : rows.slice(0, FIRST)).map((row) => (
                            <li
                                key={`${row.date}-${row.session}`}
                                className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 text-sm"
                            >
                                <span>
                                    {day(row.date)}
                                    <span className="text-muted-foreground">
                                        {' · '}
                                        <bdi>
                                            {sessionNames[row.session] ??
                                                word(row.session)}
                                        </bdi>
                                    </span>
                                </span>
                                <StatusBadge status={row.status} />
                            </li>
                        ))}
                    </ul>
                    {rows.length > FIRST && !isAll && (
                        <Button
                            type="button"
                            variant="outline"
                            className="h-11 w-fit"
                            onClick={() => setIsAll(true)}
                        >
                            {t('offline.showAll', { count: n(rows.length) })}
                        </Button>
                    )}
                </>
            )}
        </section>
    );
}
