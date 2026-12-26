import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { isolate } from '@/components/admissions/isolate';
import { EmptyCard, Field, FormButtons } from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { useMoneySave } from '@/components/finance/shared';
import {
    AccountDetails,
    type PlatformAccount,
} from '@/components/platform/accounts';
import {
    Gateways,
    OnlinePayments,
    type Gateway,
    type OnlineRow,
} from '@/components/platform/gateways';
import { OnlineResult } from '@/components/platform/online';
import { PasswordField } from '@/components/platform/password-field';
import { PlatformPage } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { destroy, store, update } from '@/routes/platform/accounts';
import { check } from '@/routes/platform/accounts/gateways';
import { index as payments } from '@/routes/platform/payments';

type Account = PlatformAccount & {
    by: string | null;
    changedOn: string | null;
};

/** Where madrasas pay for their plans. */
export default function PlatformAccounts({
    accounts,
    gateways,
    online,
    ready,
}: {
    accounts: Account[];
    gateways: Gateway[];
    online: OnlineRow[];
    ready: boolean;
}) {
    const { t, locale } = useI18n();
    const justMade = online.find((row) => row.now);
    const [editing, setEditing] = useState<Account | 'new' | null>(null);
    const [removing, setRemoving] = useState<Account | null>(null);

    return (
        <>
            <Head title={t('platform.accounts.title')} />
            <PlatformPage
                title={t('platform.accounts.title')}
                description={t('platform.accounts.description')}
                action={
                    <>
                        <Button asChild variant="outline">
                            <Link href={payments()}>
                                <ArrowLeft
                                    className="rtl:rotate-180"
                                    aria-hidden="true"
                                />
                                {t('nav.planPayments')}
                            </Link>
                        </Button>
                        <Button onClick={() => setEditing('new')}>
                            <Plus aria-hidden="true" />
                            {t('pay.setup.add')}
                        </Button>
                    </>
                }
            >
                {justMade && (
                    <OnlineResult
                        test
                        checkout={justMade}
                        checkUrl={check.url(justMade.reference)}
                    />
                )}
                {accounts.length === 0 && (
                    <EmptyCard>{t('platform.accounts.empty')}</EmptyCard>
                )}
                <ul className="grid items-start gap-4 empty:hidden lg:grid-cols-2">
                    {accounts.map((account) => (
                        <li key={account.id} className={`${cardClass} min-w-0`}>
                            <AccountDetails account={account} />
                            <p className="mt-3 text-xs text-muted-foreground">
                                {t('pay.setup.changed', {
                                    name: isolate(account.by),
                                    date: formatDate(account.changedOn, locale),
                                })}
                            </p>
                            <div className="mt-3 flex flex-wrap gap-2">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setEditing(account)}
                                >
                                    <Pencil aria-hidden="true" />
                                    {t('pay.setup.edit')}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    className="text-danger-ink hover:text-danger-ink"
                                    onClick={() => setRemoving(account)}
                                >
                                    <Trash2 aria-hidden="true" />
                                    {t('pay.setup.remove')}
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
                <Gateways gateways={gateways} ready={ready} />
                {online.length > 0 && <OnlinePayments rows={online} />}
            </PlatformPage>

            {editing && (
                <AccountForm
                    account={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
            {removing && (
                <RemoveAccount
                    account={removing}
                    onClose={() => setRemoving(null)}
                />
            )}
        </>
    );
}

function AccountForm({
    account,
    onClose,
}: {
    account: Account | null;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        name: account?.name ?? '',
        account_title: account?.account_title ?? '',
        account_number: account?.account_number ?? '',
        iban: account?.iban ?? '',
        password: '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t(account ? 'pay.setup.edit' : 'pay.setup.add')}
            text={t('platform.accounts.warning')}
            onClose={onClose}
            onSubmit={() =>
                account
                    ? router.patch(update.url(account.id), form, {
                          ...options(onClose),
                      })
                    : router.post(store.url(), form, options(onClose))
            }
        >
            <Field
                label={t('platform.accounts.name')}
                hint={t('platform.accounts.nameHint')}
                needed
                error={errors.name}
            >
                <input
                    required
                    dir="auto"
                    maxLength={100}
                    className={inputClass}
                    value={form.name}
                    onChange={(event) => set({ name: event.target.value })}
                />
            </Field>
            <Field
                label={t('pay.accountTitle')}
                needed
                error={errors.account_title}
            >
                <input
                    required
                    dir="auto"
                    maxLength={100}
                    className={inputClass}
                    value={form.account_title}
                    onChange={(event) =>
                        set({ account_title: event.target.value })
                    }
                />
            </Field>
            <Field
                label={t('pay.accountNumber')}
                hint={t('platform.accounts.numberHint')}
                error={errors.account_number}
            >
                <input
                    dir="ltr"
                    maxLength={40}
                    autoComplete="off"
                    className={`${inputClass} text-start`}
                    value={form.account_number}
                    onChange={(event) =>
                        set({ account_number: event.target.value })
                    }
                />
            </Field>
            <Field label={t('pay.iban')} error={errors.iban}>
                <input
                    dir="ltr"
                    maxLength={40}
                    autoComplete="off"
                    className={`${inputClass} text-start`}
                    value={form.iban}
                    onChange={(event) => set({ iban: event.target.value })}
                />
            </Field>
            <PasswordField
                hint={t('pay.setup.passwordHint')}
                value={form.password}
                error={errors.password}
                onChange={(password) => set({ password })}
            />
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
    onClose,
}: {
    account: Account;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [password, setPassword] = useState('');

    return (
        <FormDialog
            title={`${t('pay.setup.remove')}: ${isolate(account.name)}`}
            text={t('platform.accounts.removeText')}
            onClose={onClose}
            onSubmit={() =>
                router.delete(destroy.url(account.id), {
                    ...options(onClose),
                    data: { password },
                })
            }
        >
            <PasswordField
                hint={t('pay.setup.passwordHint')}
                value={password}
                error={errors.password}
                onChange={setPassword}
            />
            <FormButtons
                label={t('pay.setup.remove')}
                processing={processing}
                destructive
                onCancel={onClose}
            />
        </FormDialog>
    );
}
