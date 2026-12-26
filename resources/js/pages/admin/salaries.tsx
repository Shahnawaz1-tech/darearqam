import { Head, router, usePage } from '@inertiajs/react';
import {
    Banknote,
    CheckCircle2,
    Download,
    FilePlus2,
    Pencil,
    Plus,
    Power,
    PowerOff,
    Printer,
    SlidersHorizontal,
    Trash2,
    UserPlus,
    Users,
    Wallet,
    XCircle,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Empty } from '@/components/academics/empty';
import { RowMenu } from '@/components/academics/row-menu';
import {
    ConfirmDialog,
    Field,
    FormButtons,
    type Option,
} from '@/components/classwork/shared';
import { formatDate, inputClass, percent } from '@/components/exams/shared';
import {
    CancelDialog,
    FormDialog,
    useErrors,
} from '@/components/finance/dialogs';
import {
    FinancePage,
    MonthPicker,
    MoreMenu,
    PartTabs,
    openTab,
    useFunds,
    usePart,
} from '@/components/finance/page';
import {
    AmountInput,
    MethodSelect,
    Money,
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
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import {
    exportMethod,
    index,
    pay as payAll,
    print,
} from '@/routes/admin/salaries';
import {
    destroy as removePerson,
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
    personId: number;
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
    /** Never had a slip, so nothing is lost with it. */
    canRemove: boolean;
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

const PARTS = ['slips', 'people'] as const;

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
    const { errors } = usePage().props;
    const [part, setPart] = usePart(PARTS);
    const [dialog, setDialog] = useState<ReactNode>(null);
    const close = () => setDialog(null);
    const [asking, setAsking] = useState<'make' | Person | null>(null);
    useRefresh(60000, ['slips', 'totals', 'people']);

    const live = slips.filter((slip) => slip.status !== 'cancelled');
    const paid = live.filter((slip) => slip.status === 'paid');
    const payable = slips.filter((slip) => slip.canPay);
    const active = people.filter((person) => person.active);
    const waiting = active.filter(
        (person) =>
            person.amount > 0 &&
            !live.some((slip) => slip.personId === person.id),
    );
    const paidPart = percent(totals.paid, totals.net);
    const addPerson = () =>
        setDialog(
            <PersonForm
                accounts={accounts}
                branches={branches}
                taken={people.map((person) => person.userId)}
                onClose={close}
            />,
        );

    return (
        <FinancePage
            title={t('finance.salaries.title')}
            hint={t('finance.salaries.description')}
            actions={
                part === 'people' ? (
                    canApprove && (
                        <Button onClick={addPerson}>
                            <UserPlus aria-hidden="true" />
                            {t('finance.salaries.addPerson')}
                        </Button>
                    )
                ) : (
                    <>
                        {payable.length > 0 && (
                            <Button
                                onClick={() =>
                                    setDialog(
                                        <PayForm
                                            url={payAll.url()}
                                            extra={{ month }}
                                            funds={funds}
                                            text={t(
                                                'finance.salaries.payAllHint',
                                                {
                                                    count: n(payable.length),
                                                    amount: money(
                                                        payable.reduce(
                                                            (sum, slip) =>
                                                                sum + slip.net,
                                                            0,
                                                        ),
                                                    ),
                                                },
                                            )}
                                            onClose={close}
                                        />,
                                    )
                                }
                            >
                                <Banknote aria-hidden="true" />
                                {t('finance.salaries.payAll')}
                            </Button>
                        )}
                        {slips.length > 0 && (
                            <MoreMenu
                                items={[
                                    {
                                        label: t('finance.salaries.printAll'),
                                        icon: Printer,
                                        print: true,
                                        file: print.url({ query: { month } }),
                                    },
                                    {
                                        label: t('finance.download'),
                                        icon: Download,
                                        file: exportMethod.url({
                                            query: { month },
                                        }),
                                    },
                                ]}
                            />
                        )}
                    </>
                )
            }
        >
            <Head title={t('finance.salaries.title')} />

            <PartTabs
                label={t('finance.salaries.title')}
                value={part}
                onChange={setPart}
                parts={[
                    {
                        key: 'slips',
                        label: t('finance.salaries.slips'),
                        icon: Banknote,
                        count: live.length,
                    },
                    {
                        key: 'people',
                        label: t('finance.salaries.people'),
                        icon: Users,
                        count: active.length,
                    },
                ]}
            />

            {part === 'slips' ? (
                <>
                    <MonthPicker
                        value={month}
                        ahead={1}
                        onChange={(next) =>
                            router.get(
                                index.url(),
                                { month: next, tab: 'slips' },
                                {
                                    preserveState: true,
                                    preserveScroll: true,
                                    replace: true,
                                },
                            )
                        }
                    />
                    {errors.month && (
                        <p role="alert" className="text-sm text-danger-ink">
                            {errors.month}
                        </p>
                    )}

                    <Stats>
                        <Stat
                            icon={Wallet}
                            label={t('finance.salaries.net')}
                            value={<Money value={totals.net} />}
                            hint={monthName(month, locale)}
                        />
                        <Stat
                            icon={CheckCircle2}
                            label={t('finance.paid')}
                            value={<Money value={totals.paid} />}
                            tone="good"
                            bar={paidPart}
                            hint={t('finance.salaries.paidOf', {
                                paid: n(paid.length),
                                total: n(live.length),
                            })}
                        />
                        <Stat
                            icon={Banknote}
                            label={t('finance.left')}
                            value={<Money value={totals.unpaid} />}
                            hint={t('finance.entries', {
                                count: n(live.length - paid.length),
                            })}
                        />
                        <Stat
                            icon={Users}
                            label={t('finance.salaries.without')}
                            value={n(waiting.length)}
                            hint={monthName(month, locale)}
                        />
                    </Stats>

                    {waiting.length > 0 && slips.length > 0 && (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-warning-border bg-warning-soft p-4 text-sm text-warning-ink">
                            <p className="min-w-0">
                                {t('finance.salaries.withoutNames', {
                                    count: n(waiting.length),
                                })}{' '}
                                <bdi className="font-semibold">
                                    {waiting
                                        .slice(0, 4)
                                        .map((person) => person.name)
                                        .join(', ')}
                                    {waiting.length > 4 && '…'}
                                </bdi>
                            </p>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setAsking('make')}
                            >
                                <FilePlus2 aria-hidden="true" />
                                {t('finance.salaries.make')}
                            </Button>
                        </div>
                    )}

                    {slips.length === 0 ? (
                        <Empty
                            icon={Banknote}
                            title={t('finance.salaries.noSlips')}
                            text={
                                active.length === 0
                                    ? t('finance.salaries.noPeople')
                                    : t('finance.salaries.makeHint', {
                                          month: monthName(month, locale),
                                      })
                            }
                        >
                            {active.length > 0 ? (
                                <Button onClick={() => setAsking('make')}>
                                    <FilePlus2 aria-hidden="true" />
                                    {t('finance.salaries.make')}
                                </Button>
                            ) : (
                                canApprove && (
                                    <Button
                                        onClick={() => {
                                            setPart('people');
                                            addPerson();
                                        }}
                                    >
                                        <Plus aria-hidden="true" />
                                        {t('finance.salaries.addPerson')}
                                    </Button>
                                )
                            )}
                        </Empty>
                    ) : (
                        <Slips
                            slips={slips}
                            funds={funds}
                            onDialog={setDialog}
                            onClose={close}
                        />
                    )}
                </>
            ) : people.length === 0 ? (
                <Empty
                    icon={Users}
                    title={t('finance.salaries.noOne')}
                    text={t('finance.salaries.noPeople')}
                >
                    {canApprove && (
                        <Button onClick={addPerson}>
                            <UserPlus aria-hidden="true" />
                            {t('finance.salaries.addPerson')}
                        </Button>
                    )}
                </Empty>
            ) : (
                <People
                    people={people}
                    accounts={accounts}
                    branches={branches}
                    onDialog={setDialog}
                    onClose={close}
                    onRemove={setAsking}
                />
            )}

            {asking === 'make' && (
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
                            options(() => setAsking(null)),
                        )
                    }
                    onClose={() => setAsking(null)}
                />
            )}
            {asking !== null && asking !== 'make' && (
                <ConfirmDialog
                    title={t('finance.salaries.remove')}
                    text={t('finance.salaries.removeHint', {
                        name: asking.name,
                    })}
                    action={t('finance.salaries.remove')}
                    processing={processing}
                    onConfirm={() =>
                        router.delete(
                            removePerson.url(asking.id),
                            options(() => setAsking(null)),
                        )
                    }
                    onClose={() => setAsking(null)}
                />
            )}
            {dialog}
        </FinancePage>
    );
}

function Slips({
    slips,
    funds,
    onDialog,
    onClose,
}: {
    slips: Slip[];
    funds: string[];
    onDialog: (dialog: ReactNode) => void;
    onClose: () => void;
}) {
    const { t, locale } = useI18n();
    const money = useMoney();
    const fund = useFunds();
    const status = {
        draft: { tone: 'wait', label: 'finance.status.pending' },
        paid: { tone: 'good', label: 'finance.status.paid' },
        cancelled: { tone: 'quiet', label: 'finance.status.cancelled' },
    } as const;
    const change = (sign: string, amount: number, note: string | null) =>
        amount > 0 && (
            <p>
                {sign} <Money value={amount} />
                <span className="block text-xs text-muted-foreground">
                    <bdi>{note}</bdi>
                </span>
            </p>
        );

    return (
        <Table
            wide
            label={t('finance.salaries.slips')}
            rows={slips}
            faded={(slip) => slip.status === 'cancelled'}
            columns={[
                {
                    label: t('finance.salaries.name'),
                    main: true,
                    cell: (slip) => (
                        <>
                            <bdi className="font-semibold">{slip.name}</bdi>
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
                    cell: (slip) =>
                        slip.additions || slip.deductions ? (
                            <>
                                {change(
                                    '+',
                                    slip.additions,
                                    slip.additionsNote,
                                )}
                                {change(
                                    '−',
                                    slip.deductions,
                                    slip.deductionsNote,
                                )}
                            </>
                        ) : (
                            '—'
                        ),
                },
                {
                    label: t('finance.salaries.net'),
                    amount: true,
                    cell: (slip) => (
                        <Money value={slip.net} className="font-semibold" />
                    ),
                },
                {
                    label: t('finance.statusLabel'),
                    cell: (slip) => (
                        <>
                            <Pill tone={status[slip.status].tone}>
                                {t(status[slip.status].label)}
                            </Pill>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {[
                                    slip.paidOn &&
                                        formatDate(slip.paidOn, locale),
                                    slip.fund && fund.name(slip.fund),
                                    slip.cancelReason,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </>
                    ),
                },
            ]}
            actions={(slip) => (
                <>
                    {slip.canPay ? (
                        <Button
                            size="sm"
                            onClick={() =>
                                onDialog(
                                    <PayForm
                                        url={pay.url(slip.id)}
                                        funds={funds}
                                        text={t('finance.salaries.payHint', {
                                            name: slip.name ?? '',
                                            amount: money(slip.net),
                                        })}
                                        onClose={onClose}
                                    />,
                                )
                            }
                        >
                            {t('finance.salaries.pay')}
                        </Button>
                    ) : (
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={printSlip.url(slip.id)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer aria-hidden="true" />
                                {t('finance.print')}
                            </a>
                        </Button>
                    )}
                    <RowMenu
                        name={`${slip.name ?? ''} ${slip.number}`}
                        items={[
                            slip.canChange && {
                                label: t('finance.salaries.adjust'),
                                icon: SlidersHorizontal,
                                onSelect: () =>
                                    onDialog(
                                        <AdjustForm
                                            slip={slip}
                                            onClose={onClose}
                                        />,
                                    ),
                            },
                            slip.canPay && {
                                label: t('finance.print'),
                                icon: Printer,
                                onSelect: openTab(printSlip.url(slip.id)),
                            },
                            slip.canCancel && {
                                label: t('finance.cancelEntry'),
                                icon: XCircle,
                                destructive: true,
                                onSelect: () =>
                                    onDialog(
                                        <CancelDialog
                                            url={cancel.url(slip.id)}
                                            title={t('finance.cancelEntry')}
                                            text={t('finance.cancelEntryHint', {
                                                number: slip.number,
                                            })}
                                            action={t('finance.cancelEntry')}
                                            onClose={onClose}
                                        />,
                                    ),
                            },
                        ]}
                    />
                </>
            )}
        />
    );
}

function People({
    people,
    accounts,
    branches,
    onDialog,
    onClose,
    onRemove,
}: {
    people: Person[];
    accounts: Option[];
    branches: Option[];
    onDialog: (dialog: ReactNode) => void;
    onClose: () => void;
    onRemove: (person: Person) => void;
}) {
    const { t } = useI18n();
    const { processing, options } = useMoneySave();

    /** On and off is one press; everything else about the person stays. */
    function turn(person: Person) {
        if (processing) return;
        router.put(
            updatePerson.url(person.id),
            {
                user_id: person.userId,
                name: person.name,
                job_title: person.jobTitle,
                monthly_amount: person.amount,
                branch_id: person.branchId,
                is_active: !person.active,
            },
            options(),
        );
    }

    return (
        <>
            <p className="text-sm text-muted-foreground">
                {t('finance.salaries.peopleHint')}{' '}
                <span className="font-semibold text-foreground">
                    {t('finance.salaries.monthlyTotal')}{' '}
                    <Money
                        value={people
                            .filter((person) => person.active)
                            .reduce((sum, person) => sum + person.amount, 0)}
                    />
                </span>
            </p>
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
                                <bdi className="font-semibold">
                                    {person.name}
                                </bdi>{' '}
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
                            <Money
                                value={person.amount}
                                className="font-semibold"
                            />
                        ),
                    },
                ]}
                actions={(person) =>
                    person.canEdit && (
                        <>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    onDialog(
                                        <PersonForm
                                            person={person}
                                            accounts={accounts}
                                            branches={branches}
                                            taken={people.map(
                                                (other) => other.userId,
                                            )}
                                            onClose={onClose}
                                        />,
                                    )
                                }
                            >
                                <Pencil aria-hidden="true" />
                                {t('finance.setup.change')}
                            </Button>
                            <RowMenu
                                name={person.name}
                                items={[
                                    {
                                        label: t(
                                            person.active
                                                ? 'finance.setup.switchOff'
                                                : 'finance.setup.switchOn',
                                        ),
                                        icon: person.active ? PowerOff : Power,
                                        onSelect: () => turn(person),
                                    },
                                    person.canRemove && {
                                        label: t('finance.salaries.remove'),
                                        icon: Trash2,
                                        destructive: true,
                                        onSelect: () => onRemove(person),
                                    },
                                ]}
                            />
                        </>
                    )
                }
            />
        </>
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
