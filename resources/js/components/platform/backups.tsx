import { router } from '@inertiajs/react';
import { DatabaseBackup, LoaderCircle } from 'lucide-react';
import { isolate } from '@/components/admissions/isolate';
import { formatDateTime, useSave } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import { backup } from '@/routes/platform/server';

export type Backups = {
    /** Whether a worker is there that would do it. */
    possible: boolean;
    /** One is being made or tried at this moment. */
    running: boolean;
    /** Whether a second place is set up at all. */
    second: boolean;
    days: number;
    weeks: number;
    list: {
        name: string;
        date: string;
        /** Sizes in bytes. */
        database: number;
        files: number;
        bytes: number;
        copied: boolean;
        /** Null: it was never brought back as a test. */
        tried: boolean | null;
    }[];
};

const UNITS = ['byte', 'kilobyte', 'megabyte', 'gigabyte', 'terabyte'];

function size(bytes: number, locale: string): string {
    const step = Math.min(
        bytes < 1 ? 0 : Math.floor(Math.log(bytes) / Math.log(1024)),
        UNITS.length - 1,
    );

    return isolate(
        new Intl.NumberFormat(locale, {
            style: 'unit',
            unit: UNITS[step],
            maximumFractionDigits: 1,
            numberingSystem: 'latn',
        }).format(bytes / 1024 ** step),
    );
}

/** The backups on this server. They are brought back on the server only, never from a page. */
export function BackupList({ backups }: { backups: Backups }) {
    const { t, n, locale } = useI18n();
    const { processing, options } = useSave();
    const { list, possible, running, second, days, weeks } = backups;

    return (
        <section aria-labelledby="backups" className={`${cardClass} min-w-0`}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 flex-1 basis-72">
                    <h2 id="backups" className="font-semibold">
                        {t('platform.backups.title')}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('platform.backups.text', {
                            days: n(days),
                            weeks: n(weeks),
                        })}
                    </p>
                </div>
                <Button
                    disabled={processing || running || !possible}
                    aria-describedby={possible ? undefined : 'no-worker'}
                    onClick={() => router.post(backup.url(), {}, options())}
                >
                    {running ? (
                        <LoaderCircle
                            aria-hidden="true"
                            className="animate-spin"
                        />
                    ) : (
                        <DatabaseBackup aria-hidden="true" />
                    )}
                    {t(
                        running
                            ? 'platform.backups.running'
                            : 'platform.backups.make',
                    )}
                </Button>
            </div>
            {running && <Watch />}
            {!possible && (
                <p
                    id="no-worker"
                    className="mt-3 rounded-xl bg-warning-soft p-3 text-sm text-warning-ink"
                >
                    {t('platform.backups.noWorker', {
                        command: isolate('php artisan backup:run'),
                    })}
                </p>
            )}

            {list.length === 0 ? (
                <p className="mt-4 rounded-xl bg-muted p-4 text-sm text-muted-foreground">
                    {t('platform.backups.none')}
                </p>
            ) : (
                <ul className="mt-3 divide-y divide-border">
                    {list.map((item) => (
                        <li
                            key={item.name}
                            className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 py-3 text-sm"
                        >
                            <div className="min-w-0">
                                <p className="font-medium">
                                    {formatDateTime(item.date, locale)}
                                </p>
                                <p className="mt-0.5 text-muted-foreground">
                                    {t('platform.backups.sizes', {
                                        database: size(item.database, locale),
                                        count: n(item.files),
                                        files: size(item.bytes, locale),
                                    })}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {second && (
                                    <Mark look={item.copied ? 'good' : 'warn'}>
                                        {t(
                                            item.copied
                                                ? 'platform.backups.copied'
                                                : 'platform.backups.notCopied',
                                        )}
                                    </Mark>
                                )}
                                {item.tried !== null && (
                                    <Mark look={item.tried ? 'good' : 'bad'}>
                                        {t(
                                            item.tried
                                                ? 'platform.backups.triedWell'
                                                : 'platform.backups.triedBadly',
                                        )}
                                    </Mark>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/** Looks often while a backup is on its way. */
function Watch() {
    useRefresh(5000, ['items', 'backups']);

    return null;
}

const LOOKS = {
    good: 'bg-success-soft text-success-ink',
    // Also one from before the second place was set up.
    warn: 'bg-warning-soft text-warning-ink',
    bad: 'bg-danger-soft text-danger-ink',
};

function Mark({
    look,
    children,
}: {
    look: keyof typeof LOOKS;
    children: string;
}) {
    return (
        <span
            className={`rounded-full px-2 py-0.5 text-xs font-medium ${LOOKS[look]}`}
        >
            {children}
        </span>
    );
}
