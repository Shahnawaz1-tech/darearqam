import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { SelectField } from '@/components/classwork/class-fields';
import {
    ConfirmDialog,
    EmptyCard,
    Field,
    FormButtons,
    useSave,
    type Option,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { destroy, show, store, update } from '@/routes/hostel';
import { show as rollCall } from '@/routes/hostel/roll-call';

type Hostel = {
    id: number;
    name: string;
    gender: 'male' | 'female';
    branchId: number | null;
    branch: string | null;
    wardenId: number | null;
    warden: string | null;
    isActive: boolean;
    canManage: boolean;
    rooms: number;
    beds: number;
    residents: number;
    marked: number;
    missing: number;
};
type Props = {
    hostels: Hostel[];
    canManage: boolean;
    branches: Option[];
    staff: Option[];
};

export default function Hostels({
    hostels,
    canManage,
    branches,
    staff,
}: Props) {
    const { t, n } = useI18n();
    const [editing, setEditing] = useState<Hostel | 'new' | null>(null);
    const [removing, setRemoving] = useState<Hostel | null>(null);
    const { processing, options } = useSave();

    return (
        <AdminPageContent>
            <Head title={t('hostel.title')} />
            <AdminPageHeader
                title={t('hostel.title')}
                description={t('hostel.description')}
                actions={
                    canManage && (
                        <Button onClick={() => setEditing('new')}>
                            <Plus className="size-4" />
                            {t('hostel.add')}
                        </Button>
                    )
                }
            />

            {hostels.length === 0 ? (
                <EmptyCard>
                    {t(canManage ? 'hostel.empty' : 'hostel.emptyWarden')}
                </EmptyCard>
            ) : (
                <ul className="grid gap-3 lg:grid-cols-2">
                    {hostels.map((hostel) => (
                        <li
                            key={hostel.id}
                            className={`${cardClass} flex min-w-0 flex-col gap-3 ${hostel.isActive ? '' : 'opacity-70'}`}
                        >
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <h2 className="text-lg font-semibold break-words">
                                        <Link
                                            href={show.url(hostel.id)}
                                            className="hover:underline"
                                        >
                                            <bdi>{hostel.name}</bdi>
                                        </Link>
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        <bdi>
                                            {hostel.branch ??
                                                t('hostel.allBranches')}
                                        </bdi>
                                        {' · '}
                                        {hostel.warden ? (
                                            <>
                                                {t('hostel.warden')}:{' '}
                                                <bdi>{hostel.warden}</bdi>
                                            </>
                                        ) : (
                                            t('hostel.noWarden')
                                        )}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-1">
                                    <Pill tone="info">
                                        {t(`hostel.${hostel.gender}`)}
                                    </Pill>
                                    {!hostel.isActive && (
                                        <Pill tone="quiet">
                                            {t('hostel.closed')}
                                        </Pill>
                                    )}
                                </div>
                            </div>

                            <dl className="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                                {(
                                    [
                                        ['hostel.rooms', hostel.rooms],
                                        ['hostel.beds', hostel.beds],
                                        ['hostel.residents', hostel.residents],
                                        [
                                            'hostel.freeBeds',
                                            Math.max(
                                                hostel.beds - hostel.residents,
                                                0,
                                            ),
                                        ],
                                    ] as const
                                ).map(([label, value]) => (
                                    <div key={label} className="min-w-0">
                                        <dt className="text-xs text-muted-foreground">
                                            {t(label)}
                                        </dt>
                                        <dd className="text-base font-semibold">
                                            {n(value)}
                                        </dd>
                                    </div>
                                ))}
                            </dl>

                            {hostel.residents > 0 && (
                                <p className="flex flex-wrap items-center gap-2 text-sm">
                                    {hostel.marked === 0
                                        ? t('hostel.tonightNone')
                                        : t('hostel.tonight', {
                                              marked: hostel.marked,
                                              total: hostel.residents,
                                          })}
                                    {hostel.missing > 0 && (
                                        <Pill tone="bad">
                                            {t('hostel.missingCount', {
                                                count: hostel.missing,
                                            })}
                                        </Pill>
                                    )}
                                </p>
                            )}

                            <div className="mt-auto flex flex-wrap gap-2">
                                <Button asChild size="sm">
                                    <Link href={show.url(hostel.id)}>
                                        {t('hostel.view')}
                                    </Link>
                                </Button>
                                <Button asChild size="sm" variant="outline">
                                    <Link href={rollCall.url(hostel.id)}>
                                        {t('hostel.rollCall')}
                                    </Link>
                                </Button>
                                {hostel.canManage && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setEditing(hostel)}
                                    >
                                        {t('hostel.change')}
                                    </Button>
                                )}
                                {hostel.canManage && hostel.residents === 0 && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setRemoving(hostel)}
                                    >
                                        {t('hostel.delete')}
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            {editing && (
                <HostelForm
                    hostel={editing === 'new' ? undefined : editing}
                    branches={branches}
                    staff={staff}
                    onClose={() => setEditing(null)}
                />
            )}
            {removing && (
                <ConfirmDialog
                    title={t('hostel.delete')}
                    text={t('hostel.deleteHint', { name: removing.name })}
                    action={t('hostel.delete')}
                    processing={processing}
                    onConfirm={() =>
                        router.delete(
                            destroy.url(removing.id),
                            options(() => setRemoving(null)),
                        )
                    }
                    onClose={() => setRemoving(null)}
                />
            )}
        </AdminPageContent>
    );
}

function HostelForm({
    hostel,
    branches,
    staff,
    onClose,
}: {
    hostel?: Hostel;
    branches: Option[];
    staff: Option[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        name: hostel?.name ?? '',
        gender: hostel?.gender ?? 'male',
        branch_id: String(hostel?.branchId ?? ''),
        warden_id: String(hostel?.wardenId ?? ''),
        is_active: hostel?.isActive ?? true,
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t(hostel ? 'hostel.change' : 'hostel.add')}
            onClose={onClose}
            onSubmit={() =>
                hostel
                    ? router.put(update.url(hostel.id), form, options(onClose))
                    : router.post(store.url(), form, options(onClose))
            }
        >
            <Field label={t('hostel.name')} error={errors.name}>
                <input
                    className={inputClass}
                    required
                    maxLength={100}
                    value={form.name}
                    onChange={(event) => set({ name: event.target.value })}
                />
            </Field>
            <Field label={t('hostel.gender')} error={errors.gender}>
                <select
                    className={inputClass}
                    value={form.gender}
                    onChange={(event) =>
                        set({
                            gender: event.target.value as 'male' | 'female',
                        })
                    }
                >
                    <option value="male">{t('hostel.male')}</option>
                    <option value="female">{t('hostel.female')}</option>
                </select>
            </Field>
            {branches.length > 0 && (
                <Field label={t('hostel.branch')} error={errors.branch_id}>
                    <select
                        className={inputClass}
                        value={form.branch_id}
                        onChange={(event) =>
                            set({ branch_id: event.target.value })
                        }
                    >
                        <option value="">{t('hostel.allBranches')}</option>
                        {branches.map((branch) => (
                            <option key={branch.id} value={branch.id}>
                                {branch.name}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
            <SelectField
                label={t('hostel.warden')}
                value={form.warden_id}
                options={staff}
                empty={t('hostel.noWarden')}
                hint={t('hostel.wardenHint')}
                error={errors.warden_id}
                onChange={(warden_id) => set({ warden_id })}
            />
            {hostel && (
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="size-4"
                        checked={form.is_active}
                        onChange={(event) =>
                            set({ is_active: event.target.checked })
                        }
                    />
                    {t('hostel.open')}
                </label>
            )}
            {errors.is_active && (
                <p className="text-sm text-danger-ink">{errors.is_active}</p>
            )}
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
