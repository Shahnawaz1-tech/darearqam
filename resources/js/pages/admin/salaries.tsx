import { Head, router } from '@inertiajs/react';
import { Download, Plus, Printer } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    ConfirmDialog,
    EmptyCard,
    Field,
    FormButtons,
    type Option,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import {
    CancelDialog,
    FormDialog,
    useErrors,
} from '@/components/finance/dialogs';
import {
    AmountInput,
    MethodSelect,
    Money,
    Panel,
    Pill,
    Stat,
    Stats,
    Table,
    monthName,
    today,
    useMoney,
    useMoneySave,
    type Method,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import {
    exportMethod,
    index,
    pay as payAll,
    print,
} from '@/routes/admin/salaries';
import {
    store as storePerson,
    update as updatePerson,
} from '@/routes/admin/salaries/people';
import {
    cancel,
    pay,
    print as printSlip,
    store as makeSlips,
    update,
} from '@/routes/admin/salaries/slips';

type Slip = {
    id: number;
    number: string;
    name: string | null;
    jobTitle: string | null;
    basic: number;
    additions: number;
    additionsNote: string | null;
    deductions: number;
    deductionsNote: string | null;
    net: number;
    status: 'draft' | 'paid' | 'cancelled';
    paidOn: string | null;
    method: Method | null;
    fund: string | null;
    cancelReason: string | null;
    canPay: boolean;
    canChange: boolean;
    canCancel: boolean;
};
type Person = {
    id: number;
    name: string;
    jobTitle: string | null;
    userId: number | null;
    branchId: number | null;
    branch: string | null;
    amount: number;
    active: boolean;
    canEdit: boolean;
};
type Props = {
    month: string;
    slips: Slip[];
    totals: { net: number; paid: number; unpaid: number };
    people: Person[];
    accounts: Option[];
    canApprove: boolean;
    funds: string[];
    branches: Option[];
};

export default function Salaries({
    month,
    slips,
    totals,
    people,
    accounts,
    canApprove,
    funds,
    branches,
}: Props) {
    const { t, n, locale } = useI18n();
    const money = useMoney();
    const { processing, options } = useMoneySave();
    const errors = useErrors();
    const [dialog, setDialog] = useState<ReactNode>(null);
    const close = () => setDialog(null);
    const [making, setMaking] = useState(false);
    const payable = slips.filter((slip) => slip.canPay);
    const statusPill = (slip: Slip) => (
        <Pill
            tone={
                slip.status === 'paid'
                    ? 'good'
                    : slip.status === 'draft'
                      ? 'wait'
                      : 'quiet'
            }
        >
            {t(
                slip.status === 'draft'
                    ? 'finance.status.pending'
                    : slip.status === 'paid'
                      ? 'finance.status.paid'
                      : 'finance.status.cancelled',
            )}
        </Pill>
    );

    return (
        <AdminPageContent>
            <Head title={t('finance.salaries.title')} />
            <AdminPageHeader
                title={t('finance.salaries.title')}
                description={t('finance.salaries.description')}
            />

            <div className="flex flex-wrap items-end gap-3">
                <Field label={t('finance.month')} error={errors.month}>
                    <input
                        type="month"
                        className={inputClass}
                        value={month}
                        onChange={(event) =>
                            event.target.value &&
                            router.get(
                                index.url(),
                                { month: event.target.value },
                                { preserveState: true, replace: true },
                            )
                        }
                    />
                </Field>
                <Button
                    onClick={() => setMaking(true)}
                    disabled={people.length === 0}
                >
                    {t('finance.salaries.make')}
                </Button>
                {payable.length > 0 && (
                    <Button
                        variant="outline"
                        onClick={() =>
                            setDialog(
                                <PayForm
                                    url={payAll.url()}
                                    extra={{ month }}
                                    funds={funds}
                                    text={t('finance.salaries.payAllHint', {
                                        count: n(payable.length),
                                        amount: money(
                                            payable.reduce(
                                                (sum, slip) => sum + slip.net,
                                                0,
                                            ),
                                        ),
                                    })}
                                    onClose={close}
                                />,
                            )
                        }
                    >
                        {t('finance.salaries.payAll')}
                    </Button>
                )}
                {slips.length > 0 && (
                    <>
                        <Button asChild variant="outline">
                            <a
                                href={print.url({ query: { month } })}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer className="size-4" />
                                {t('finance.salaries.printAll')}
                            </a>
                        </Button>
                        <Button asChild variant="outline">
                            <a href={exportMethod.url({ query: { month } })}>
                                <Download className="size-4" />
                                {t('finance.download')}
                            </a>
                        </Button>
                    </>
                )}
            </div>

            <Stats>
                <Stat
                    label={t('finance.salaries.net')}
                    value={<Money value={totals.net} />}
                />
                <Stat
                    label={t('finance.paid')}
                    value={<Money value={totals.paid} />}
                    tone="good"
                />
                <Stat
                    label={t('finance.left')}
                    value={<Money value={totals.unpaid} />}
                />
            </Stats>

            <Panel title={monthName(month, locale)}>
                {slips.length === 0 ? (
                    <EmptyCard>{t('finance.salaries.noSlips')}</EmptyCard>
                ) : (
                    <Table
                        label={t('finance.salaries.title')}
                        rows={slips}
                        faded={(slip) => slip.status === 'cancelled'}
                        columns={[
                            {
                                label: t('finance.salaries.name'),
                                main: true,
                                cell: (slip) => (
                                    <>
                                        <bdi className="font-medium">
                                            {slip.name}
                                        </bdi>
                                        <p className="text-xs font-normal text-muted-foreground">
                                            <bdi dir="ltr">{slip.number}</bdi>
                                            {slip.jobTitle && (
                                                <>
                                                    {' · '}
                                                    <bdi>{slip.jobTitle}</bdi>
                                                </>
                                            )}
                                        </p>
                                    </>
                                ),
                            },
                            {
                                label: t('finance.salaries.salary'),
                                amount: true,
                                cell: (slip) => <Money value={slip.basic} />,
                            },
                            {
                                label: t('finance.salaries.changes'),
                                amount: true,
                                cell: (slip) => (
                                    <>
                                        {slip.additions > 0 && (
                                            <p>
                                                +{' '}
                                                <Money value={slip.additions} />
                                                <span className="block text-xs text-muted-foreground">
                                                    <bdi>
                                                        {slip.additionsNote}
                                                    </bdi>
                                                </span>
                                            </p>
                                        )}
                                        {slip.deductions > 0 && (
                                            <p>
                                                −{' '}
                                                <Money
                                                    value={slip.deductions}
                                                />
                                                <span className="block text-xs text-muted-foreground">
                                                    <bdi>
                                                        {slip.deductionsNote}
                                                    </bdi>
                                                </span>
                                            </p>
                                        )}
                                        {!slip.additions &&
                                            !slip.deductions &&
                                            '—'}
                                    </>
                                ),
                            },
                            {
                                label: t('finance.salaries.net'),
                                amount: true,
                                cell: (slip) => (
                                    <Money
                                        value={slip.net}
                                        className="font-semibold"
                                    />
                                ),
                            },
                            {
                                label: t('finance.statusLabel'),
                                cell: (slip) => (
                                    <>
                                        {statusPill(slip)}
                                        <p className="text-xs text-muted-foreground">
                                            {slip.paidOn &&
                                                formatDate(slip.paidOn, locale)}
                                            {slip.fund &&
                                                ` · ${t(`finance.fund.${slip.fund}` as TranslationKey)}`}
                                            <bdi>{slip.cancelReason}</bdi>
                                        </p>
                                    </>
                                ),
                            },
                        ]}
                        actions={(slip) => (
                            <>
                                {slip.canPay && (
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            setDialog(
                                                <PayForm
                                                    url={pay.url(slip.id)}
                                                    funds={funds}
                                                    text={t(
                                                        'finance.salaries.payHint',
                                                        {
                                                            name:
                                                                slip.name ?? '',
                                                            amount: money(
                                                                slip.net,
                                                            ),
                                                        },
                                                    )}
                                                    onClose={close}
                                                />,
                                            )
                                        }
                                    >
                                        {t('finance.salaries.pay')}
                                    </Button>
                                )}
                                {slip.canChange && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setDialog(
                                                <AdjustForm
                                                    slip={slip}
                                                    onClose={close}
                                                />,
                                            )
                                        }
                                    >
                                        {t('finance.salaries.adjust')}
                                    </Button>
                                )}
                                <Button asChild size="sm" variant="outline">
                                    <a
                                        href={printSlip.url(slip.id)}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        {t('finance.print')}
                                    </a>
                                </Button>
                                {slip.canCancel && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setDialog(
                                                <CancelDialog
                                                    url={cancel.url(slip.id)}
                                                    title={t(
                                                        'finance.cancelEntry',
                                                    )}
                                                    text={t(
                                                        'finance.cancelEntryHint',
                                                        {
                                                            number: slip.number,
                                                        },
                                                    )}
                                                    action={t(
                                                        'finance.cancelEntry',
                                                    )}
                                                    onClose={close}
                                                />,
                                            )
                                        }
                                    >
                                        {t('finance.cancelEntry')}
                                    </Button>
                                )}
                            </>
                        )}
                    />
                )}
            </Panel>

            <Panel
                title={t('finance.salaries.people')}
                hint={t('finance.salaries.peopleHint')}
                actions={
                    canApprove && (
                        <Button
                            onClick={() =>
                                setDialog(
                                    <PersonForm
                                        accounts={accounts}
                                        branches={branches}
                                        taken={people.map((p) => p.userId)}
                                        onClose={close}
                                    />,
                                )
                            }
                        >
                            <Plus className="size-4" />
                            {t('finance.salaries.addPerson')}
                        </Button>
                    )
                }
            >
                {people.length === 0 ? (
                    <EmptyCard>{t('finance.salaries.noPeople')}</EmptyCard>
                ) : (
                    <Table
                        label={t('finance.salaries.people')}
                        rows={people}
                        faded={(person) => !person.active}
                        columns={[
                            {
                                label: t('finance.salaries.name'),
                                main: true,
                                cell: (person) => (
                                    <>
                                        <bdi>{person.name}</bdi>{' '}
                                        {!person.active && (
                                            <Pill tone="quiet">
                                                {t('finance.setup.off')}
                                            </Pill>
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: t('finance.salaries.job'),
                                cell: (person) => (
                                    <bdi>
                                        {[person.jobTitle, person.branch]
                                            .filter(Boolean)
                                            .join(' · ') || '—'}
                                    </bdi>
                                ),
                            },
                            {
                                label: t('finance.salaries.monthly'),
                                amount: true,
                                cell: (person) => (
                                    <Money value={person.amount} />
                                ),
                            },
                        ]}
                        actions={(person) =>
                            person.canEdit && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setDialog(
                                            <PersonForm
                                                person={person}
                                                accounts={accounts}
                                                branches={branches}
                                                taken={people.map(
                                                    (p) => p.userId,
                                                )}
                                                onClose={close}
                                            />,
                                        )
                                    }
                                >
                                    {t('finance.setup.change')}
                                </Button>
                            )
                        }
                    />
                )}
            </Panel>

            {making && (
                <ConfirmDialog
                    title={t('finance.salaries.make')}
                    text={t('finance.salaries.makeHint', {
                        month: monthName(month, locale),
                    })}
                    action={t('finance.salaries.make')}
                    processing={processing}
                    destructive={false}
                    onConfirm={() =>
                        router.post(
                            makeSlips.url(),
                            { month },
                            options(() => setMaking(false)),
                        )
                    }
                    onClose={() => setMaking(false)}
                />
            )}
            {dialog}
        </AdminPageContent>
    );
}

function PayForm({
    url,
    extra = {},
    funds,
    text,
    onClose,
}: {
    url: string;
    extra?: Record<string, string>;
    funds: string[];
    text: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        paid_on: today(),
        method: 'cash',
        fund: 'general',
        reference: '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('finance.salaries.pay')}
            text={text}
            onClose={onClose}
            onSubmit={() =>
                router.post(url, { ...extra, ...form }, options(onClose))
            }
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('finance.paidOn')} error={errors.paid_on}>
                    <input
                        type="date"
                        required
                        max={today()}
                        className={inputClass}
                        value={form.paid_on}
                        onChange={(event) =>
                            set({ paid_on: event.target.value })
                        }
                    />
                </Field>
                <Field label={t('finance.method')} error={errors.method}>
                    <MethodSelect
                        value={form.method}
                        onChange={(method) => set({ method })}
                    />
                </Field>
                <Field
                    label={t('finance.fundLabel')}
                    error={errors.fund || errors.amount}
                >
                    <select
                        className={inputClass}
                        value={form.fund}
                        onChange={(event) => set({ fund: event.target.value })}
                    >
                        {funds.map((fund) => (
                            <option key={fund} value={fund}>
                                {t(`finance.fund.${fund}` as TranslationKey)}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('finance.reference')} error={errors.reference}>
                    <input
                        className={inputClass}
                        maxLength={100}
                        value={form.reference}
                        onChange={(event) =>
                            set({ reference: event.target.value })
                        }
                    />
                </Field>
            </div>
            <FormButtons
                label={t('finance.salaries.pay')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function AdjustForm({ slip, onClose }: { slip: Slip; onClose: () => void }) {
    const { t } = useI18n();
    const money = useMoney();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        additions: String(slip.additions),
        additions_note: slip.additionsNote ?? '',
        deductions: String(slip.deductions),
        deductions_note: slip.deductionsNote ?? '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const net =
        slip.basic +
        (Number(form.additions) || 0) -
        (Number(form.deductions) || 0);
    const part = (key: 'additions' | 'deductions') => (
        <div className="grid gap-3 sm:grid-cols-2">
            <Field label={t(`finance.salaries.${key}`)} error={errors[key]}>
                <AmountInput
                    min={0}
                    value={form[key]}
                    invalid={Boolean(errors[key])}
                    onChange={(value) => set({ [key]: value })}
                />
            </Field>
            <Field label={t('finance.reason')} error={errors[`${key}_note`]}>
                <input
                    className={inputClass}
                    maxLength={255}
                    required={Number(form[key]) > 0}
                    value={form[`${key}_note`]}
                    onChange={(event) =>
                        set({ [`${key}_note`]: event.target.value })
                    }
                />
            </Field>
        </div>
    );

    return (
        <FormDialog
            title={t('finance.salaries.adjust')}
            text={t('finance.salaries.adjustHint', {
                name: slip.name ?? '',
                amount: money(slip.basic),
            })}
            onClose={onClose}
            onSubmit={() =>
                router.put(update.url(slip.id), form, options(onClose))
            }
        >
            {part('additions')}
            {part('deductions')}
            <p className="font-semibold" aria-live="polite">
                {t('finance.salaries.net')}: <Money value={net} />
            </p>
            <FormButtons
                label={t('finance.saveChanges')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function PersonForm({
    person,
    accounts,
    branches,
    taken,
    onClose,
}: {
    person?: Person;
    accounts: Option[];
    branches: Option[];
    taken: (number | null)[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        user_id: String(person?.userId ?? ''),
        name: person?.name ?? '',
        job_title: person?.jobTitle ?? '',
        monthly_amount: person ? String(person.amount) : '',
        branch_id: String(person?.branchId ?? ''),
        is_active: person?.active ?? true,
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const free = accounts.filter(
        (account) =>
            account.id === person?.userId || !taken.includes(account.id),
    );

    return (
        <FormDialog
            title={t(
                person
                    ? 'finance.salaries.changePerson'
                    : 'finance.salaries.addPerson',
            )}
            text={t('finance.salaries.peopleHint')}
            onClose={onClose}
            onSubmit={() =>
                person
                    ? router.put(
                          updatePerson.url(person.id),
                          form,
                          options(onClose),
                      )
                    : router.post(storePerson.url(), form, options(onClose))
            }
        >
            <Field
                label={t('finance.salaries.account')}
                hint={t('finance.salaries.accountHint')}
                error={errors.user_id}
            >
                <select
                    className={inputClass}
                    value={form.user_id}
                    onChange={(event) => {
                        const id = event.target.value;
                        const account = accounts.find(
                            (item) => String(item.id) === id,
                        );
                        set({
                            user_id: id,
                            name: account?.name ?? form.name,
                        });
                    }}
                >
                    <option value="">{t('finance.salaries.noAccount')}</option>
                    {free.map((account) => (
                        <option key={account.id} value={account.id}>
                            {account.name}
                        </option>
                    ))}
                </select>
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('finance.salaries.name')} error={errors.name}>
                    <input
                        className={inputClass}
                        required
                        maxLength={120}
                        value={form.name}
                        onChange={(event) => set({ name: event.target.value })}
                    />
                </Field>
                <Field
                    label={t('finance.salaries.job')}
                    error={errors.job_title}
                >
                    <input
                        className={inputClass}
                        maxLength={100}
                        value={form.job_title}
                        onChange={(event) =>
                            set({ job_title: event.target.value })
                        }
                    />
                </Field>
                <Field
                    label={t('finance.salaries.monthly')}
                    error={errors.monthly_amount}
                >
                    <AmountInput
                        value={form.monthly_amount}
                        invalid={Boolean(errors.monthly_amount)}
                        onChange={(monthly_amount) => set({ monthly_amount })}
                    />
                </Field>
                {branches.length > 0 && (
                    <Field label={t('finance.branch')} error={errors.branch_id}>
                        <select
                            className={inputClass}
                            value={form.branch_id}
                            onChange={(event) =>
                                set({ branch_id: event.target.value })
                            }
                        >
                            <option value="">
                                {t('finance.wholeMadrasa')}
                            </option>
                            {branches.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
            </div>
            {person && (
                <label className="flex items-start gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="mt-1 size-4 accent-primary"
                        checked={form.is_active}
                        onChange={(event) =>
                            set({ is_active: event.target.checked })
                        }
                    />
                    {t('finance.salaries.activeLabel')}
                </label>
            )}
            <FormButtons
                label={t('finance.saveChanges')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
