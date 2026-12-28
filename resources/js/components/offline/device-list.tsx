import { router } from '@inertiajs/react';
import { Laptop, PencilLine, Smartphone, Trash2 } from 'lucide-react';
import { useState } from 'react';
import {
    ConfirmDialog,
    Field,
    FormButtons,
    formatDateTime,
    useSave,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Panel, Pill } from '@/components/finance/shared';
import { daysLeft, validity } from '@/components/offline/parts';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { deleteDeviceData } from '@/lib/offline-store';
import type { OfflineProfileRow } from '@/lib/offline-store';
import { isolate } from '@/lib/utils';

export type OwnDevice = {
    deviceId: string;
    name: string | null;
    classIds: number[];
    classes: string[];
    expiresAt: string | null;
    lastSyncAt: string | null;
};

/** Every device this person prepared, to give it a name or to shut it out. */
export function DeviceList({
    devices,
    row,
    waiting,
}: {
    devices: OwnDevice[];
    /** The copy in this browser, if there is one. */
    row: OfflineProfileRow | null;
    waiting: number;
}) {
    const { t, n, locale } = useI18n();
    const [renaming, setRenaming] = useState<OwnDevice | null>(null);
    const [removing, setRemoving] = useState<OwnDevice | null>(null);
    const { processing, options } = useSave();
    const nameOf = (device: OwnDevice) => device.name ?? t('offline.unnamed');
    const isHere = (device: OwnDevice) => device.deviceId === row?.deviceId;
    const tones = { ready: 'good', soon: 'wait', over: 'bad' } as const;

    return (
        <Panel title={t('offline.devices')} hint={t('offline.devicesHint')}>
            <ul className="grid gap-3">
                {devices.map((device) => {
                    const state = validity(device.expiresAt);
                    const Icon = /android|iphone|phone|mobile|فون|موبائل/i.test(
                        device.name ?? '',
                    )
                        ? Smartphone
                        : Laptop;

                    return (
                        <li
                            key={device.deviceId}
                            className="flex min-w-0 flex-wrap items-center gap-3 rounded-xl border border-border p-3"
                        >
                            <Icon
                                aria-hidden="true"
                                className="size-5 shrink-0 text-brand-ink"
                            />
                            <div className="min-w-0 flex-1 basis-56">
                                <p className="flex flex-wrap items-center gap-1.5 font-medium">
                                    <bdi className="break-words">
                                        {nameOf(device)}
                                    </bdi>
                                    {isHere(device) && (
                                        <Pill tone="info">
                                            {t('offline.thisDevice')}
                                        </Pill>
                                    )}
                                    <Pill tone={tones[state]}>
                                        {t(`offline.validity.${state}`)}
                                    </Pill>
                                </p>
                                {device.classes.length > 0 && (
                                    <p className="line-clamp-2 text-sm text-muted-foreground">
                                        <bdi>{device.classes.join('، ')}</bdi>
                                    </p>
                                )}
                                <p className="text-xs text-muted-foreground">
                                    {t('offline.until', {
                                        date: formatDate(
                                            device.expiresAt,
                                            locale,
                                        ),
                                    })}
                                    {state !== 'over' &&
                                        ` (${t('offline.daysLeft', { count: n(daysLeft(device.expiresAt!)) })})`}
                                    {' · '}
                                    {device.lastSyncAt
                                        ? t('offline.lastSent', {
                                              time: formatDateTime(
                                                  device.lastSyncAt,
                                                  locale,
                                              ),
                                          })
                                        : t('offline.neverSent')}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="max-sm:h-11"
                                    aria-label={t('offline.renameOf', {
                                        name: nameOf(device),
                                    })}
                                    onClick={() => setRenaming(device)}
                                >
                                    <PencilLine aria-hidden="true" />
                                    {t('offline.rename')}
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="text-danger-ink max-sm:h-11"
                                    aria-label={t('offline.removeOf', {
                                        name: nameOf(device),
                                    })}
                                    onClick={() => setRemoving(device)}
                                >
                                    <Trash2 aria-hidden="true" />
                                    {t('offline.remove')}
                                </Button>
                            </div>
                        </li>
                    );
                })}
            </ul>
            {renaming && (
                <RenameDialog
                    device={renaming}
                    onClose={() => setRenaming(null)}
                />
            )}
            {removing && (
                <ConfirmDialog
                    title={t('offline.removeTitle', {
                        name: isolate(nameOf(removing)),
                    })}
                    text={[
                        t('offline.removeText'),
                        isHere(removing) && t('offline.removeHere'),
                        isHere(removing) &&
                            waiting > 0 &&
                            t('offline.revokeLoses', { count: n(waiting) }),
                    ]
                        .filter(Boolean)
                        .join(' ')}
                    action={t('offline.remove')}
                    processing={processing}
                    onClose={() => setRemoving(null)}
                    onConfirm={() =>
                        router.delete(
                            `/offline/devices/${encodeURIComponent(removing.deviceId)}`,
                            options(() => {
                                if (isHere(removing))
                                    void deleteDeviceData(row!);
                                setRemoving(null);
                            }),
                        )
                    }
                />
            )}
        </Panel>
    );
}

function RenameDialog({
    device,
    onClose,
}: {
    device: OwnDevice;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [name, setName] = useState(device.name ?? '');

    return (
        <FormDialog
            title={t('offline.renameTitle')}
            text={t('offline.stepNameHint')}
            onClose={onClose}
            onSubmit={() =>
                router.patch(
                    `/offline/devices/${encodeURIComponent(device.deviceId)}`,
                    { name },
                    options(onClose),
                )
            }
        >
            <Field label={t('offline.deviceName')} error={errors.name} needed>
                <input
                    className={`${inputClass} h-11`}
                    dir="auto"
                    maxLength={60}
                    required
                    aria-invalid={Boolean(errors.name)}
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                />
            </Field>
            <FormButtons
                label={t('offline.saveName')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
