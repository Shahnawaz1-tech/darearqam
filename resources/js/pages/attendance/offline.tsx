import { Head, Link } from '@inertiajs/react';
import { useQuestion } from '@/components/academics/form';
import { ViewTabs } from '@/components/academics/view-tabs';
import { AttendancePage, StatusPill } from '@/components/attendance/shared';
import {
    EmptyCard,
    formatDateTime,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Panel, Pill, Stat, Stats, Table } from '@/components/finance/shared';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';

const RESULTS = ['accepted', 'conflict', 'rejected'] as const;
type Result = (typeof RESULTS)[number];
type Device = {
    id: number;
    name: string | null;
    person: string | null;
    isOwn: boolean;
    classes: number;
    expires_at: string | null;
    expired: boolean;
    last_sync_at: string | null;
};
type Operation = {
    id: number;
    student: string | null;
    class: string | null;
    person: string;
    date: string;
    session: string;
    status: string;
    result: Result;
    detail: string | null;
    recorded_at: string | null;
    received_at: string;
};

/** The devices that may record without a connection, and what they sent. */
export default function OfflineStatus({
    devices,
    operations,
    counts,
    enabled,
    isOffice,
    filters,
    base,
}: {
    devices: Device[];
    operations: Paginated<Operation>;
    counts: Record<Result, number>;
    enabled: boolean;
    isOffice: boolean;
    filters: { result: string };
    base: string;
}) {
    const { t, n, locale } = useI18n();
    const { ask, dialog } = useQuestion();
    const url = `${base}/offline`;
    const tones = {
        accepted: 'good',
        conflict: 'wait',
        rejected: 'bad',
    } as const;
    useRefresh(60000, ['devices', 'operations', 'counts']);

    return (
        <AttendancePage
            title={t('attendance.offline')}
            hint={t(
                isOffice
                    ? 'attendance.offlineHint'
                    : 'attendance.ownOfflineHint',
            )}
            actions={
                enabled && (
                    <Button asChild variant="outline">
                        <Link href="/offline/setup">
                            {t('attendance.setUpDevice')}
                        </Link>
                    </Button>
                )
            }
        >
            <Head title={t('attendance.offline')} />
            {!enabled && (
                <p
                    role="status"
                    className="rounded-2xl border border-warning-border bg-warning-soft p-3 text-sm text-warning-ink"
                >
                    {t('attendance.offlineOff')}
                </p>
            )}
            <Stats>
                {RESULTS.map((result) => (
                    <Stat
                        key={result}
                        label={t(`attendance.result.${result}`)}
                        value={n(counts[result])}
                        hint={t('attendance.last30')}
                    />
                ))}
                <Stat
                    label={t('attendance.devices')}
                    value={n(devices.filter((item) => !item.expired).length)}
                    hint={t('attendance.devicesActive')}
                />
            </Stats>
            <Panel
                title={t('attendance.devices')}
                hint={t('attendance.devicesHint')}
            >
                {devices.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('attendance.noDevices')}
                    </p>
                ) : (
                    <Table
                        label={t('attendance.devices')}
                        rows={devices}
                        columns={[
                            {
                                label: t('attendance.person'),
                                main: true,
                                cell: (device) => (
                                    <>
                                        <bdi>{device.person ?? '—'}</bdi>{' '}
                                        {device.isOwn && (
                                            <Pill tone="info">
                                                {t('attendance.you')}
                                            </Pill>
                                        )}
                                        <bdi className="block text-xs font-normal text-muted-foreground">
                                            {device.name ??
                                                t('offline.unnamed')}
                                        </bdi>
                                    </>
                                ),
                            },
                            {
                                label: t('offline.classes'),
                                amount: true,
                                cell: (device) => n(device.classes),
                            },
                            {
                                label: t('offline.lastSync'),
                                cell: (device) =>
                                    device.last_sync_at
                                        ? formatDateTime(
                                              device.last_sync_at,
                                              locale,
                                          )
                                        : t('attendance.never'),
                            },
                            {
                                label: t('offline.expires'),
                                cell: (device) => (
                                    <>
                                        {device.expires_at &&
                                            formatDateTime(
                                                device.expires_at,
                                                locale,
                                            )}{' '}
                                        {device.expired && (
                                            <Pill tone="bad">
                                                {t('attendance.expired')}
                                            </Pill>
                                        )}
                                    </>
                                ),
                            },
                        ]}
                        actions={(device) => (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    ask({
                                        title: t('offline.revoke'),
                                        text: t('attendance.revokeText', {
                                            name: device.person ?? '',
                                        }),
                                        action: t('offline.revoke'),
                                        url: `${url}/${device.id}`,
                                        method: 'delete',
                                        destructive: true,
                                    })
                                }
                            >
                                {t('offline.revoke')}
                            </Button>
                        )}
                    />
                )}
            </Panel>
            <section className="grid gap-3" aria-labelledby="sent-records">
                <h2 id="sent-records" className="text-lg font-semibold">
                    {t('attendance.sentRecords')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {t('attendance.sentHint')}
                </p>
                <ViewTabs
                    label={t('attendance.stateOf')}
                    items={(['', ...RESULTS] as const).map((result) => ({
                        key: result || 'all',
                        label:
                            result === ''
                                ? t('leave.status.all')
                                : t(`attendance.result.${result}`),
                        href: address(url, { result }),
                        active: filters.result === result,
                    }))}
                />
                {operations.data.length === 0 ? (
                    <EmptyCard>{t('attendance.nothingSent')}</EmptyCard>
                ) : (
                    <Table
                        label={t('attendance.sentRecords')}
                        rows={operations.data}
                        columns={[
                            {
                                label: t('attendance.student'),
                                main: true,
                                cell: (row) => (
                                    <>
                                        <bdi>
                                            {row.student ??
                                                t('attendance.unknownStudent')}
                                        </bdi>
                                        <bdi className="block text-xs font-normal text-muted-foreground">
                                            {row.class}
                                        </bdi>
                                    </>
                                ),
                            },
                            {
                                label: t('attendance.date'),
                                cell: (row) => (
                                    <>
                                        {formatDate(row.date, locale)}
                                        <bdi className="block text-xs text-muted-foreground">
                                            {row.session}
                                        </bdi>
                                    </>
                                ),
                            },
                            {
                                label: t('offline.status'),
                                cell: (row) => (
                                    <StatusPill status={row.status} />
                                ),
                            },
                            {
                                label: t('attendance.resultOf'),
                                cell: (row) => (
                                    <>
                                        <Pill tone={tones[row.result]}>
                                            {t(
                                                `attendance.result.${row.result}`,
                                            )}
                                        </Pill>
                                        {row.detail && (
                                            <bdi className="mt-1 block text-xs text-muted-foreground">
                                                {row.detail}
                                            </bdi>
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: t('attendance.sentBy'),
                                cell: (row) => (
                                    <>
                                        <bdi>{row.person}</bdi>
                                        <span className="block text-xs text-muted-foreground">
                                            {formatDateTime(
                                                row.received_at,
                                                locale,
                                            )}
                                        </span>
                                    </>
                                ),
                            },
                        ]}
                    />
                )}
                <Pager links={operations.links} />
            </section>
            {dialog}
        </AttendancePage>
    );
}
