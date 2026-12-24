import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Field, FormButtons } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { PayDetails, type PayAccount } from '@/components/finance/how-to-pay';
import { Panel, useMoneySave } from '@/components/finance/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { destroy, store } from '@/routes/admin/fees/payment-accounts';

export type PaymentSettings = {
    canEdit: boolean;
    accounts: (PayAccount & {
        id: number;
        branchId: number | null;
        branchName: string | null;
        changedBy: string | null;
        changedOn: string | null;
    })[];
};
type Account = PaymentSettings['accounts'][number];
type Branch = { id: number; name: string };

/** Where parents pay: the madrasa's account, and a branch's own where it has one. */
export function PaymentAccounts({
    payment,
    branches,
}: {
    payment: PaymentSettings;
    branches: Branch[];
}) {
    const { t, locale } = useI18n();
    const [editing, setEditing] = useState<Account | 'new' | null>(null);
    const [removing, setRemoving] = useState<Account | null>(null);

    const taken = payment.accounts.map((account) => account.branchId);
    // Places that do not have an account of their own yet.
    const open = [
        { value: '', label: t('pay.setup.whole') },
        ...branches.map((branch) => ({
            value: String(branch.id),
            label: branch.name,
        })),
    ].filter(
        (place) =>
            !taken.includes(place.value === '' ? null : Number(place.value)),
    );
    const name = (account: Account) =>
        account.branchId === null
            ? t('pay.setup.whole')
            : (account.branchName ?? '');

    return (
        <Panel
            title={t('pay.setup.title')}
            hint={t('pay.setup.hint')}
            actions={
                payment.canEdit &&
                open.length > 0 && (
                    <Button size="sm" onClick={() => setEditing('new')}>
                        <Plus className="size-4" />
                        {t('pay.setup.add')}
                    </Button>
                )
            }
        >
            {!payment.canEdit && (
                <p className="text-sm text-muted-foreground">
                    {t('pay.setup.viewOnly')}
                </p>
            )}
            {payment.accounts.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('pay.setup.empty')}
                </p>
            ) : (
                <ul className="grid gap-3 lg:grid-cols-2">
                    {payment.accounts.map((account) => (
                        <li
                            key={account.id}
                            className="flex min-w-0 flex-col gap-3 rounded-lg border border-border p-3"
                        >
                            <h3 className="font-semibold">
                                <bdi>{name(account)}</bdi>
                            </h3>
                            <PayDetails account={account} />
                            {account.changedBy && account.changedOn && (
                                <p className="text-xs text-muted-foreground">
                                    {t('pay.setup.changed', {
                                        name: account.changedBy,
                                        date: formatDate(
                                            account.changedOn,
                                            locale,
                                        ),
                                    })}
                                </p>
                            )}
                            {payment.canEdit && (
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setEditing(account)}
                                    >
                                        {t('pay.setup.edit')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => setRemoving(account)}
                                    >
                                        {t('pay.setup.remove')}
                                    </Button>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {editing && (
                <AccountForm
                    account={editing === 'new' ? null : editing}
                    places={open}
                    name={editing === 'new' ? '' : name(editing)}
                    onClose={() => setEditing(null)}
                />
            )}
            {removing && (
                <RemoveAccount
                    account={removing}
                    name={name(removing)}
                    onClose={() => setRemoving(null)}
                />
            )}
        </Panel>
    );
}

function AccountForm({
    account,
    places,
    name,
    onClose,
}: {
    account: Account | null;
    places: { value: string; label: string }[];
    name: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        branch_id: account
            ? String(account.branchId ?? '')
            : (places[0]?.value ?? ''),
        bank_name: account?.bankName ?? '',
        account_title: account?.title ?? '',
        account_number: account?.accountNumber ?? '',
        iban: account?.iban ?? '',
        raast_id: account?.raastId ?? '',
        remove_qr: false,
        password: '',
    });
    const [qr, setQr] = useState<File | null>(null);
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const box = (
        key: 'bank_name' | 'account_title',
        label: string,
        required = false,
    ) => (
        <Field label={label} error={errors[key]}>
            <input
                className={inputClass}
                dir="auto"
                maxLength={100}
                required={required}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );
    const numberBox = (
        key: 'account_number' | 'iban' | 'raast_id',
        label: string,
        hint?: string,
    ) => (
        <Field label={label} hint={hint} error={errors[key]}>
            <input
                className={inputClass}
                dir="ltr"
                maxLength={40}
                autoComplete="off"
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );

    return (
        <FormDialog
            title={
                account ? `${t('pay.setup.edit')}: ${name}` : t('pay.setup.add')
            }
            text={t('pay.setup.warning')}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    store.url(),
                    { ...form, qr },
                    { ...options(onClose), forceFormData: true },
                )
            }
        >
            {!account && (
                <Field label={t('pay.setup.for')} error={errors.branch_id}>
                    <select
                        className={inputClass}
                        value={form.branch_id}
                        onChange={(event) =>
                            set({ branch_id: event.target.value })
                        }
                    >
                        {places.map((place) => (
                            <option key={place.value} value={place.value}>
                                {place.label}
                            </option>
                        ))}
                    </select>
                </Field>
            )}
            {box('bank_name', t('pay.bank'))}
            {box('account_title', t('pay.accountTitle'), true)}
            {numberBox('account_number', t('pay.accountNumber'))}
            {numberBox('iban', t('pay.iban'))}
            {numberBox('raast_id', t('pay.raastId'), t('pay.setup.raastHint'))}
            <Field
                label={t('pay.setup.qrFile')}
                hint={t('pay.setup.qrHint')}
                error={errors.qr}
            >
                <input
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    className={inputClass}
                    onChange={(event) => setQr(event.target.files?.[0] ?? null)}
                />
            </Field>
            {account?.qrUrl && !qr && (
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={form.remove_qr}
                        onChange={(event) =>
                            set({ remove_qr: event.target.checked })
                        }
                    />
                    {t('pay.setup.removeQr')}
                </label>
            )}
            <Field
                label={t('pay.setup.password')}
                hint={t('pay.setup.passwordHint')}
                error={errors.password}
            >
                <input
                    type="password"
                    className={inputClass}
                    dir="ltr"
                    autoComplete="current-password"
                    required
                    value={form.password}
                    onChange={(event) => set({ password: event.target.value })}
                />
            </Field>
            <InputError message={errors.madrasa} />
            <FormButtons
                label={t('pay.setup.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function RemoveAccount({
    account,
    name,
    onClose,
}: {
    account: Account;
    name: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [password, setPassword] = useState('');

    return (
        <FormDialog
            title={`${t('pay.setup.remove')}: ${name}`}
            text={t('pay.setup.removeText')}
            onClose={onClose}
            onSubmit={() =>
                router.delete(destroy.url(account.id), {
                    ...options(onClose),
                    data: { password },
                })
            }
        >
            <Field label={t('pay.setup.password')} error={errors.password}>
                <input
                    type="password"
                    className={inputClass}
                    dir="ltr"
                    autoComplete="current-password"
                    required
                    value={password}
                    onChange={(event) => setPassword(event.target.value)}
                />
            </Field>
            <InputError message={errors.madrasa} />
            <FormButtons
                label={t('pay.setup.remove')}
                processing={processing}
                onCancel={onClose}
                destructive
            />
        </FormDialog>
    );
}
