import { Head, Link } from '@inertiajs/react';
import {
    CircleOff,
    CloudDownload,
    Lock,
    Send,
    ShieldCheck,
    WifiOff,
} from 'lucide-react';
import { useState } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { EmptyCard } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { Panel } from '@/components/finance/shared';
import { DeviceList, type OwnDevice } from '@/components/offline/device-list';
import { Notice } from '@/components/offline/parts';
import {
    PrepareForm,
    type ClassToTake,
} from '@/components/offline/prepare-form';
import { ThisDevice } from '@/components/offline/this-device';
import { useOwnDevice } from '@/hooks/use-own-device';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import type { OfflineProfile } from '@/lib/offline-device';

/** Prepares this browser to work without a connection, and lists the devices that can. */
export default function OfflineSetup({
    classes,
    profile,
    rules,
    existingDevices,
    historyUrl,
}: {
    classes: ClassToTake[];
    profile: OfflineProfile;
    rules: {
        enabled: boolean;
        deviceDays: number;
        days: number;
        mostClasses: number;
    };
    existingDevices: OwnDevice[];
    historyUrl: string | null;
}) {
    const { t, n } = useI18n();
    const device = useOwnDevice(profile);
    const [updating, setUpdating] = useState(false);
    const { support, found } = device;
    const row = found?.row ?? null;
    const listed = existingDevices.find(
        (item) => item.deviceId === row?.deviceId,
    );
    const canRecord = profile.canRecordAttendance;
    // A family keeps its own records and has no class to choose.
    const needsClasses = !['student', 'parent'].includes(profile.role);
    // Without the form and without devices the explanation has the whole width.
    const hasMain = support === 'ok' || existingDevices.length > 0;
    useRefresh(30_000, ['existingDevices']);

    return (
        <AdminPageContent className="offline-page space-y-5">
            <Head title={t('offline.setupTitle')} />
            <AdminPageHeader
                title={t('offline.setupTitle')}
                description={t(
                    canRecord
                        ? 'offline.setupDescription'
                        : 'offline.setupReads',
                )}
            />
            {!rules.enabled && (
                <Notice
                    tone="wait"
                    icon={CircleOff}
                    title={t('attendance.offlineOff')}
                />
            )}
            {support === 'insecure' && (
                <Notice
                    tone="wait"
                    icon={Lock}
                    title={t('offline.insecureTitle')}
                >
                    <p>{t('offline.insecureText')}</p>
                    <p>{t('offline.insecureHelp')}</p>
                    {window.location.hostname.endsWith('.test') && (
                        <p>{t('offline.insecureLocal')}</p>
                    )}
                </Notice>
            )}
            {support === 'unsupported' && (
                <Notice
                    tone="wait"
                    icon={CircleOff}
                    title={t('offline.unsupportedTitle')}
                >
                    <p>{t('offline.unsupportedText')}</p>
                </Notice>
            )}
            <div
                className={`grid items-start gap-5 ${hasMain ? 'xl:grid-cols-[minmax(0,1fr)_22rem]' : ''}`}
            >
                <div className="grid min-w-0 gap-5 empty:hidden">
                    {support === 'ok' && found === null && (
                        <div
                            aria-hidden="true"
                            className={`${cardClass} h-56 motion-safe:animate-pulse`}
                        />
                    )}
                    {support === 'ok' && row && !updating && (
                        <ThisDevice
                            row={row}
                            device={device}
                            name={listed?.name ?? t('offline.thisDevice')}
                            classes={listed?.classes ?? []}
                            isListed={listed !== undefined}
                            canRecord={canRecord}
                            onUpdate={() => setUpdating(true)}
                        />
                    )}
                    {support === 'ok' &&
                        found !== null &&
                        rules.enabled &&
                        (row === null || updating) &&
                        (needsClasses && classes.length === 0 ? (
                            <EmptyCard>{t('offline.noClasses')}</EmptyCard>
                        ) : (
                            <PrepareForm
                                classes={classes}
                                profile={profile}
                                mostClasses={rules.mostClasses}
                                row={row}
                                before={listed ?? null}
                                onDone={() => {
                                    setUpdating(false);
                                    void device.refresh();
                                    window.scrollTo({ top: 0 });
                                }}
                                onCancel={
                                    updating
                                        ? () => setUpdating(false)
                                        : undefined
                                }
                            />
                        ))}
                    {existingDevices.length > 0 && (
                        <DeviceList
                            devices={existingDevices}
                            row={row}
                            waiting={found?.waiting ?? 0}
                        />
                    )}
                </div>
                <Panel title={t('offline.how')}>
                    <ol className="grid gap-4 text-sm">
                        <Step icon={CloudDownload} title={t('offline.how1')}>
                            {t(canRecord ? 'offline.how1Text' : 'offline.how1Reads')}
                        </Step>
                        <Step icon={WifiOff} title={t('offline.how2')}>
                            {t('offline.how2Text')}
                        </Step>
                        {canRecord && (
                            <Step icon={Send} title={t('offline.how3')}>
                                {t('offline.how3Text')}
                            </Step>
                        )}
                    </ol>
                    <div className="grid gap-2 border-t border-border pt-3 text-xs text-muted-foreground">
                        <p className="flex gap-2">
                            <ShieldCheck
                                aria-hidden="true"
                                className="mt-0.5 size-4 shrink-0 text-brand-ink"
                            />
                            {t('offline.studentPrivacy')}
                        </p>
                        {rules.enabled && (
                            <p>
                                {t(
                                    canRecord
                                        ? 'offline.rules'
                                        : 'offline.rulesReads',
                                    {
                                        deviceDays: n(rules.deviceDays),
                                        days: n(rules.days),
                                    },
                                )}
                            </p>
                        )}
                    </div>
                    {historyUrl && (
                        <Link
                            href={historyUrl}
                            className="w-fit text-sm font-medium text-brand-ink underline underline-offset-4"
                        >
                            {t('offline.history')}
                        </Link>
                    )}
                </Panel>
            </div>
        </AdminPageContent>
    );
}

function Step({
    icon: Icon,
    title,
    children,
}: {
    icon: typeof Send;
    title: string;
    children: string;
}) {
    return (
        <li className="flex gap-3">
            <span
                aria-hidden="true"
                className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-iris-soft text-iris-ink"
            >
                <Icon className="size-4" />
            </span>
            <span className="min-w-0">
                <span className="block font-medium">{title}</span>
                <span className="block text-muted-foreground">{children}</span>
            </span>
        </li>
    );
}
