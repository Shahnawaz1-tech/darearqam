import { PencilLine, RotateCcw, Send, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { cardClass } from '@/components/exams/shared';
import { StateBadge, StatusBadge } from '@/components/offline/badges';
import { Empty, type Place } from '@/components/offline/register';
import { useOfflineWords } from '@/components/offline/words';
import { Button } from '@/components/ui/button';
import type { OfflineWorkspace } from '@/hooks/use-offline-workspace';
import { syncState } from '@/lib/offline-attendance';
import type { OfflineSnapshot, QueuedAttendance } from '@/lib/offline-store';

const VIEWS = ['all', 'waiting', 'refused', 'saved'] as const;
type View = (typeof VIEWS)[number];

const viewOf = ({ result }: QueuedAttendance): View =>
    !result ? 'waiting' : result.status === 'accepted' ? 'saved' : 'refused';

/** Every mark made on this device and what became of it. What was not taken in can be changed or removed. */
export function SendingList({
    snapshot,
    work,
    onChange,
}: {
    snapshot: OfflineSnapshot;
    work: OfflineWorkspace;
    onChange: (place: Place) => void;
}) {
    const { t, n, word, day } = useOfflineWords(snapshot.timezone);
    const [view, setView] = useState<View>('all');
    const { queue, sending, working, online } = work;
    const count = (one: View) =>
        one === 'all'
            ? queue.length
            : queue.filter((item) => viewOf(item) === one).length;
    const shown = queue
        .filter((item) => view === 'all' || viewOf(item) === view)
        .toReversed();

    return (
        <div className="grid min-w-0 gap-4">
            <section
                className={`${cardClass} flex flex-wrap items-center justify-between gap-3`}
            >
                <div className="min-w-0">
                    <h2 className="text-lg font-semibold">
                        {work.waiting === 0
                            ? t('offline.nothingWaits')
                            : t('offline.waitingCount', {
                                  count: n(work.waiting),
                              })}
                    </h2>
                    {work.waiting > 0 && (
                        <p className="text-sm text-muted-foreground">
                            {t(
                                online
                                    ? 'offline.sentByItself'
                                    : 'offline.keepOpen',
                            )}
                        </p>
                    )}
                </div>
                <div className="flex flex-wrap gap-2">
                    {work.cleared.length > 0 && (
                        <Button
                            type="button"
                            variant="outline"
                            className="h-11"
                            disabled={sending || working}
                            onClick={() => void work.clear(work.cleared)}
                        >
                            {t('offline.clearResults')}
                        </Button>
                    )}
                    {work.waiting > 0 && (
                        <Button
                            type="button"
                            className="h-11"
                            disabled={!online || sending}
                            onClick={() => void work.send()}
                        >
                            <Send aria-hidden="true" />
                            {t(sending ? 'offline.syncing' : 'offline.sync')}
                        </Button>
                    )}
                </div>
            </section>
            {queue.length > 0 && (
                <div
                    role="group"
                    aria-label={t('offline.outbox')}
                    className="flex flex-wrap gap-2"
                >
                    {VIEWS.map((one) => (
                        <Button
                            key={one}
                            type="button"
                            size="sm"
                            className="max-sm:h-11"
                            variant={one === view ? 'default' : 'outline'}
                            aria-pressed={one === view}
                            onClick={() => setView(one)}
                        >
                            {t(`offline.view.${one}`)} ({n(count(one))})
                        </Button>
                    ))}
                </div>
            )}
            {shown.length === 0 ? (
                <Empty>
                    {t(
                        queue.length === 0
                            ? 'offline.noMarks'
                            : 'offline.noneOfView',
                    )}
                </Empty>
            ) : (
                <ul
                    className={`${cardClass} divide-y divide-border overflow-hidden !p-0`}
                >
                    {shown.map((item) => {
                        const student = snapshot.students.find(
                            (one) => one.id === item.student_id,
                        );
                        const kind = viewOf(item);
                        const detail = item.result?.detail ?? item.lastError;

                        return (
                            <li
                                key={item.operation_id}
                                className="flex min-w-0 flex-wrap items-center gap-3 p-3 sm:px-4"
                            >
                                <div className="min-w-0 flex-1 basis-60">
                                    <p className="flex flex-wrap items-center gap-1.5 font-semibold">
                                        <bdi className="break-words">
                                            {student?.name ??
                                                t('offline.goneStudent')}
                                        </bdi>
                                        <StatusBadge status={item.status} />
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {[
                                            snapshot.classes.find(
                                                (one) =>
                                                    one.id === item.class_id,
                                            )?.name,
                                            day(item.date),
                                            snapshot.sessionNames?.[
                                                item.session
                                            ] ?? word(item.session),
                                        ]
                                            .filter(Boolean)
                                            .map((part, index) => (
                                                <span key={index}>
                                                    {index > 0 && ' · '}
                                                    <bdi>{part}</bdi>
                                                </span>
                                            ))}
                                    </p>
                                    {detail && kind !== 'saved' && (
                                        <p className="mt-1 text-sm text-danger-ink">
                                            {detail}
                                        </p>
                                    )}
                                </div>
                                <StateBadge
                                    state={syncState(
                                        item,
                                        sending && !item.result,
                                    )}
                                />
                                {kind !== 'saved' && (
                                    <div className="flex flex-wrap gap-2 max-sm:w-full max-sm:[&>button]:h-11 max-sm:[&>button]:flex-1">
                                        {item.result?.status === 'rejected' && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={
                                                    !online ||
                                                    sending ||
                                                    working
                                                }
                                                onClick={() =>
                                                    void work.tryAgain(item)
                                                }
                                            >
                                                <RotateCcw aria-hidden="true" />
                                                {t('offline.tryAgain')}
                                            </Button>
                                        )}
                                        {kind === 'waiting' && student && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={sending}
                                                onClick={() =>
                                                    onChange({
                                                        classId: item.class_id,
                                                        date: item.date,
                                                        session: item.session,
                                                        search: student.name,
                                                    })
                                                }
                                            >
                                                <PencilLine aria-hidden="true" />
                                                {t('offline.change')}
                                            </Button>
                                        )}
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="text-danger-ink"
                                            disabled={sending || working}
                                            onClick={() =>
                                                void work.remove([
                                                    item.operation_id,
                                                ])
                                            }
                                        >
                                            <Trash2 aria-hidden="true" />
                                            {t('offline.remove')}
                                        </Button>
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}
