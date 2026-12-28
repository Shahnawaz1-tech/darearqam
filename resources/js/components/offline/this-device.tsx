import {
    CircleAlert,
    CircleCheck,
    ClipboardList,
    RefreshCw,
    Send,
} from 'lucide-react';
import { formatDateTime } from '@/components/classwork/shared';
import { cardClass, formatDate } from '@/components/exams/shared';
import {
    daysLeft,
    IconBox,
    validity,
    type Validity,
} from '@/components/offline/parts';
import { Button } from '@/components/ui/button';
import type { useOwnDevice } from '@/hooks/use-own-device';
import { useI18n } from '@/lib/i18n';
import type { OfflineProfileRow } from '@/lib/offline-store';

/** The state of the copy in this browser, and the next thing to do with it. */
export function ThisDevice({
    row,
    device,
    name,
    classes,
    isListed,
    canRecord,
    onUpdate,
}: {
    row: OfflineProfileRow;
    device: ReturnType<typeof useOwnDevice>;
    name: string;
    classes: string[];
    /** Whether the madrasa still knows it. */
    isListed: boolean;
    canRecord: boolean;
    onUpdate: () => void;
}) {
    const { t, n, locale } = useI18n();
    const { found, online, sending, error } = device;
    const waiting = found?.waiting ?? 0;
    const state: Validity | 'removed' = isListed
        ? validity(row.expiresAt)
        : 'removed';
    const isOpen = state === 'ready' || state === 'soon';
    const texts = {
        ready: ['offline.readyTitle', 'offline.readyText'],
        soon: ['offline.soonTitle', 'offline.soonText'],
        over: ['offline.overTitle', 'offline.againText'],
        removed: ['offline.removedTitle', 'offline.againText'],
    } as const;
    const [title, text] = texts[state];

    return (
        <section
            aria-labelledby="this-device"
            className={`${cardClass} grid gap-5`}
        >
            <div className="flex items-start gap-3">
                <IconBox
                    icon={state === 'ready' ? CircleCheck : CircleAlert}
                    tone={state === 'ready' ? 'good' : isOpen ? 'wait' : 'bad'}
                />
                <div className="min-w-0">
                    <h2 id="this-device" className="text-lg font-semibold">
                        {t(title)}
                    </h2>
                    <p className="text-sm text-muted-foreground">{t(text)}</p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        <bdi>{name}</bdi> ·{' '}
                        {t('offline.copyFrom', {
                            time: formatDateTime(row.updatedAt, locale),
                        })}
                    </p>
                </div>
            </div>
            <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {canRecord && (
                    <Fact label={t('offline.classes')}>
                        <bdi>{classes.join('، ') || '—'}</bdi>
                    </Fact>
                )}
                <Fact label={t('offline.students')}>
                    {row.students === undefined ? '—' : n(row.students)}
                </Fact>
                {canRecord && (
                    <Fact label={t('offline.pending')} strong={waiting > 0}>
                        {n(waiting)}
                    </Fact>
                )}
                <Fact label={t('offline.expires')}>
                    {formatDate(row.expiresAt, locale)}
                    {isOpen && (
                        <span className="block text-xs font-normal text-muted-foreground">
                            {t('offline.daysLeft', {
                                count: n(daysLeft(row.expiresAt)),
                            })}
                        </span>
                    )}
                </Fact>
            </dl>
            {(found?.refused ?? 0) > 0 && (
                <p className="text-sm text-danger-ink">
                    {t('offline.refusedHere', { count: n(found!.refused) })}
                </p>
            )}
            {isOpen && found && !found.isPageStored && (
                <p role="status" className="text-sm text-warning-ink">
                    {t('offline.pageMissing')}
                </p>
            )}
            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            <div className="flex flex-wrap gap-2 max-sm:flex-col">
                <Button
                    asChild
                    className="h-11"
                    variant={isOpen ? 'default' : 'outline'}
                >
                    <a href="/offline-shell">
                        <ClipboardList aria-hidden="true" />
                        {t(
                            canRecord
                                ? 'offline.openRegister'
                                : 'offline.openRecords',
                        )}
                    </a>
                </Button>
                {waiting > 0 && (
                    <Button
                        type="button"
                        variant="outline"
                        className="h-11"
                        disabled={!online || sending}
                        onClick={() => void device.send()}
                    >
                        <Send aria-hidden="true" />
                        {t(sending ? 'offline.syncing' : 'offline.sync')}
                    </Button>
                )}
                <Button
                    type="button"
                    variant={isOpen ? 'outline' : 'default'}
                    className="h-11"
                    disabled={!online}
                    onClick={onUpdate}
                >
                    <RefreshCw aria-hidden="true" />
                    {t(
                        !isOpen
                            ? 'offline.prepareAgain'
                            : canRecord
                              ? 'offline.updateOrChange'
                              : 'offline.updateTitle',
                    )}
                </Button>
            </div>
        </section>
    );
}

function Fact({
    label,
    strong = false,
    children,
}: {
    label: string;
    strong?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div
            data-slot="stat"
            className={`min-w-0 rounded-xl border p-3 ${strong ? 'border-warning-border bg-warning-soft' : 'border-border bg-subtle'}`}
        >
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 line-clamp-3 font-semibold break-words">
                {children}
            </dd>
        </div>
    );
}
