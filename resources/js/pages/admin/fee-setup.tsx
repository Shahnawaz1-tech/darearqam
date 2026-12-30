import { Head, Link, router } from '@inertiajs/react';
import {
    BadgePercent,
    CalendarClock,
    Check,
    CircleAlert,
    Copy,
    Landmark,
    Layers,
    Pencil,
    Plus,
    Power,
    PowerOff,
    Settings2,
    StopCircle,
    Trash2,
    Users,
} from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Empty } from '@/components/academics/empty';
import { RowMenu } from '@/components/academics/row-menu';
import {
    ConfirmDialog,
    Field,
    FormButtons,
    Pager,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import {
    StudentPicker,
    type StudentChoice,
} from '@/components/classwork/student-picker';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { HijriPreview, type HijriPreviewPeriod } from '@/components/finance/hijri-preview';
import {
    CancelDialog,
    FormDialog,
    useErrors,
} from '@/components/finance/dialogs';
import {
    Choices,
    ClearFilters,
    FilterCard,
    FinancePage,
    PartTabs,
    SearchBox,
    useFilters,
    usePart,
} from '@/components/finance/page';
import {
    PaymentAccounts,
    type PaymentSettings,
} from '@/components/finance/payment-accounts';
import {
    AmountInput,
    Money,
    Panel,
    Pill,
    Stat,
    Stats,
    Table,
    today,
    useMoneySave,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import { index, setup } from '@/routes/admin/fees';
import {
    end as endConcession,
    store as storeConcession,
    update as updateConcession,
} from '@/routes/admin/fees/concessions';
import { update as updateSettings } from '@/routes/admin/fees/settings';
import { destroy, store, update } from '@/routes/admin/fees/structures';

type Frequency = 'monthly' | 'yearly' | 'once';
type Structure = {
    id: number;
    name: string;
    frequency: Frequency;
    amount: number;
    classId: number | null;
    className: string | null;
    branchId: number | null;
    branchName: string | null;
    startsOn: string;
    endsOn: string | null;
    newStudentsOnly: boolean;
    hostelOnly: boolean;
    active: boolean;
    used: boolean;
    canEdit: boolean;
};
type Concession = {
    id: number;
    student: string | null;
    father: string | null;
    class: string | null;
    kind: 'full' | 'percent' | 'amount';
    value: number;
    appliesTo: 'monthly' | 'all';
    reason: string;
    startsOn: string;
    endsOn: string | null;
    approvedBy: string | null;
    canEdit: boolean;
    ended: boolean;
    endedBy: string | null;
    endReason: string | null;
};
type ClassOption = Option & { branchId: number | null; students: number };
type Props = {
    structures: Structure[];
    concessions: Paginated<Concession>;
    /** Students who pay less today. */
    standing: number;
    /** Whether this month already has challans. */
    billed: boolean;
    filters: { search: string };
    classes: ClassOption[];
    branches: Option[];
    canApprove: boolean;
    canSettings: boolean;
    settings: { dueDay: number; note: string | null };
    hijriPreview: HijriPreviewPeriod[] | null;
    payment: PaymentSettings;
    students?: StudentChoice[];
};

const PARTS = ['fees', 'concessions', 'accounts', 'settings'] as const;

/** The usual fees of a madrasa, to begin from. The amount is always typed. */
function usePresets() {
    const { t } = useI18n();
    const preset = (
        name: string,
        frequency: Frequency,
        extra: { newStudentsOnly?: boolean; hostelOnly?: boolean } = {},
    ) => ({
        name,
        frequency,
        newStudentsOnly: extra.newStudentsOnly ?? false,
        hostelOnly: extra.hostelOnly ?? false,
    });

    return [
        preset(t('finance.setup.preset.monthly'), 'monthly'),
        preset(t('finance.setup.preset.admission'), 'once', {
            newStudentsOnly: true,
        }),
        preset(t('finance.setup.preset.annual'), 'yearly'),
        preset(t('finance.setup.preset.exam'), 'yearly'),
        preset(t('finance.setup.preset.hostel'), 'monthly', {
            hostelOnly: true,
        }),
    ];
}

/** Charged today: switched on, begun and not over. */
const running = (structure: Structure, day: string) =>
    structure.active &&
    structure.startsOn.slice(0, 7) <= day.slice(0, 7) &&
    (structure.endsOn === null || structure.endsOn >= day);

const fits = (structure: Structure, place: ClassOption) =>
    (structure.classId === null || structure.classId === place.id) &&
    (structure.branchId === null || structure.branchId === place.branchId);

export default function FeeSetup({
    structures,
    concessions,
    standing,
    billed,
    filters,
    classes,
    branches,
    canApprove,
    canSettings,
    settings,
    hijriPreview,
    payment,
    students,
}: Props) {
    const { t, n } = useI18n();
    const [part, setPart] = usePart(PARTS);
    const [dialog, setDialog] = useState<ReactNode>(null);
    const close = () => setDialog(null);
    const [giving, setGiving] = useState(false);
    useRefresh(60000, ['structures', 'concessions', 'standing', 'billed']);

    const day = today();
    const inUse = structures.filter((row) => running(row, day));
    const perClass = classes.map((place) => {
        const own = inUse.filter((row) => fits(row, place) && !row.hostelOnly);
        const sum = (frequency: Frequency) =>
            own
                .filter((row) => row.frequency === frequency)
                .reduce((total, row) => total + row.amount, 0);

        return {
            ...place,
            monthly: sum('monthly'),
            yearly: sum('yearly'),
            once: sum('once'),
        };
    });
    const missing = perClass.filter((row) => row.monthly === 0);
    const expected = perClass.reduce(
        (total, row) => total + row.monthly * row.students,
        0,
    );
    const addFee = (start?: Partial<Structure>) =>
        setDialog(
            <FeeForm
                start={start}
                classes={classes}
                branches={branches}
                onClose={close}
            />,
        );

    return (
        <FinancePage
            title={t('finance.setup.title')}
            hint={t(
                canApprove
                    ? 'finance.setup.description'
                    : 'finance.setup.readOnly',
            )}
            actions={
                canApprove &&
                (part === 'fees' ? (
                    <Button onClick={() => addFee()}>
                        <Plus aria-hidden="true" />
                        {t('finance.setup.addFee')}
                    </Button>
                ) : (
                    part === 'concessions' && (
                        <Button onClick={() => setGiving(true)}>
                            <Plus aria-hidden="true" />
                            {t('finance.setup.addConcession')}
                        </Button>
                    )
                ))
            }
        >
            <Head title={t('finance.setup.title')} />

            <Steps
                fees={inUse.length > 0}
                account={payment.accounts.length > 0}
                billed={billed}
                onFees={() => setPart('fees')}
                onAccount={() => setPart('accounts')}
            />

            <Stats>
                <Stat
                    icon={Layers}
                    label={t('finance.setup.inUse')}
                    value={n(inUse.length)}
                    hint={t('finance.setup.offCount', {
                        count: n(structures.length - inUse.length),
                    })}
                />
                <Stat
                    icon={CalendarClock}
                    label={t('finance.setup.expected')}
                    value={<Money value={expected} />}
                    hint={t('finance.setup.expectedHint')}
                />
                <Stat
                    icon={CircleAlert}
                    label={t('finance.setup.missing')}
                    value={n(missing.length)}
                    hint={t('finance.setup.ofClasses', {
                        count: n(classes.length),
                    })}
                    tone={missing.length > 0 ? 'bad' : 'plain'}
                />
                <Stat
                    icon={BadgePercent}
                    label={t('finance.setup.payLess')}
                    value={n(standing)}
                    hint={t('finance.setup.concessions')}
                />
            </Stats>

            <PartTabs
                label={t('finance.setup.title')}
                value={part}
                onChange={setPart}
                parts={[
                    {
                        key: 'fees',
                        label: t('finance.setup.fees'),
                        icon: Layers,
                        count: structures.length,
                    },
                    {
                        key: 'concessions',
                        label: t('finance.setup.concessions'),
                        icon: BadgePercent,
                        count: standing,
                    },
                    {
                        key: 'accounts',
                        label: t('pay.setup.title'),
                        icon: Landmark,
                        count: payment.accounts.length,
                    },
                    {
                        key: 'settings',
                        label: t('finance.setup.settings'),
                        icon: Settings2,
                    },
                ]}
            />

            {part === 'fees' && (
                <>
                    <FeeList
                        structures={structures}
                        classes={classes}
                        branches={branches}
                        canApprove={canApprove}
                        day={day}
                        onAdd={addFee}
                        onDialog={setDialog}
                        onClose={close}
                    />
                    {classes.length > 0 && structures.length > 0 && (
                        <Panel
                            title={t('finance.setup.perClass')}
                            hint={t('finance.setup.perClassHint')}
                        >
                            <Table
                                label={t('finance.setup.perClass')}
                                rows={perClass}
                                columns={[
                                    {
                                        label: t('classwork.class'),
                                        main: true,
                                        cell: (row) => (
                                            <>
                                                <bdi className="font-medium">
                                                    {row.name}
                                                </bdi>
                                                <span className="block text-xs font-normal text-muted-foreground">
                                                    {t(
                                                        'finance.setup.studentCount',
                                                        {
                                                            count: n(
                                                                row.students,
                                                            ),
                                                        },
                                                    )}
                                                </span>
                                            </>
                                        ),
                                    },
                                    {
                                        label: t(
                                            'finance.setup.frequency.monthly',
                                        ),
                                        amount: true,
                                        cell: (row) =>
                                            row.monthly > 0 ? (
                                                <Money
                                                    value={row.monthly}
                                                    className="font-semibold"
                                                />
                                            ) : (
                                                <Pill tone="wait">
                                                    {t(
                                                        'finance.setup.noMonthly',
                                                    )}
                                                </Pill>
                                            ),
                                    },
                                    {
                                        label: t(
                                            'finance.setup.frequency.yearly',
                                        ),
                                        amount: true,
                                        cell: (row) =>
                                            row.yearly > 0 ? (
                                                <Money value={row.yearly} />
                                            ) : (
                                                '—'
                                            ),
                                    },
                                    {
                                        label: t(
                                            'finance.setup.frequency.once',
                                        ),
                                        amount: true,
                                        cell: (row) =>
                                            row.once > 0 ? (
                                                <Money value={row.once} />
                                            ) : (
                                                '—'
                                            ),
                                    },
                                ]}
                                actions={
                                    canApprove
                                        ? (row) =>
                                              row.monthly === 0 && (
                                                  <Button
                                                      size="sm"
                                                      variant="outline"
                                                      onClick={() =>
                                                          addFee({
                                                              name: t(
                                                                  'finance.setup.preset.monthly',
                                                              ),
                                                              classId: row.id,
                                                              branchId:
                                                                  branches.length >
                                                                  0
                                                                      ? row.branchId
                                                                      : null,
                                                          })
                                                      }
                                                  >
                                                      <Plus aria-hidden="true" />
                                                      {t(
                                                          'finance.setup.addFee',
                                                      )}
                                                  </Button>
                                              )
                                        : undefined
                                }
                            />
                        </Panel>
                    )}
                </>
            )}

            {part === 'concessions' && (
                <ConcessionList
                    concessions={concessions}
                    search={filters.search}
                    canApprove={canApprove}
                    onGive={() => setGiving(true)}
                    onDialog={setDialog}
                    onClose={close}
                    classes={classes}
                />
            )}

            {part === 'accounts' && (
                <PaymentAccounts payment={payment} branches={branches} />
            )}

            {part === 'settings' &&
                (canSettings ? (
                    <Settings settings={settings} />
                ) : (
                    <Panel
                        title={t('finance.setup.settings')}
                        hint={t('pay.setup.viewOnly')}
                    >
                        <dl className="grid gap-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    {t('finance.setup.dueDay')}
                                </dt>
                                <dd className="font-semibold">
                                    {n(settings.dueDay)}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    {t('finance.setup.note')}
                                </dt>
                                <dd className="break-words">
                                    <bdi>{settings.note ?? '—'}</bdi>
                                </dd>
                            </div>
                        </dl>
                    </Panel>
                ))}

            {part === 'settings' && <HijriPreview periods={hijriPreview} />}

            {giving && (
                <ConcessionForm
                    classes={classes}
                    students={students}
                    onClose={() => setGiving(false)}
                />
            )}
            {dialog}
        </FinancePage>
    );
}

/** What is still needed before fees can be collected. Gone once all of it is there. */
function Steps({
    fees,
    account,
    billed,
    onFees,
    onAccount,
}: {
    fees: boolean;
    account: boolean;
    billed: boolean;
    onFees: () => void;
    onAccount: () => void;
}) {
    const { t, n } = useI18n();
    if (fees && account && billed) return null;
    const steps = [
        { key: 'fees', done: fees, go: onFees },
        { key: 'account', done: account, go: onAccount },
        { key: 'challans', done: billed, go: null },
    ] as const;

    return (
        <section className={`${cardClass} space-y-3`}>
            <h2 className="font-semibold">{t('finance.setup.steps')}</h2>
            <ol className="grid gap-3 md:grid-cols-3">
                {steps.map((step, place) => {
                    const look = `flex h-full w-full items-start gap-3 rounded-xl border p-3 text-start transition-colors focus-visible:outline-2 focus-visible:outline-ring ${step.done ? 'border-border bg-subtle' : 'border-border-strong hover:border-brand'}`;
                    const inside = (
                        <>
                            <span
                                className={`flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-bold ${step.done ? 'bg-success-soft text-success-ink' : 'bg-brand text-white'}`}
                            >
                                {step.done ? (
                                    <Check
                                        className="size-4"
                                        aria-label={t('finance.setup.done')}
                                    />
                                ) : (
                                    n(place + 1)
                                )}
                            </span>
                            <span className="min-w-0 text-sm">
                                <span className="block font-semibold">
                                    {t(`finance.setup.step.${step.key}`)}
                                </span>
                                <span className="block text-xs text-muted-foreground">
                                    {t(`finance.setup.step.${step.key}Text`)}
                                </span>
                            </span>
                        </>
                    );

                    return (
                        <li key={step.key}>
                            {step.go ? (
                                <button
                                    type="button"
                                    className={look}
                                    onClick={step.go}
                                >
                                    {inside}
                                </button>
                            ) : (
                                <Link href={index.url()} className={look}>
                                    {inside}
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}

function usePeriod() {
    const { t, locale } = useI18n();

    return (from: string, to: string | null) =>
        to
            ? `${formatDate(from, locale)} – ${formatDate(to, locale)}`
            : t('finance.setup.since', { date: formatDate(from, locale) });
}

function FeeList({
    structures,
    classes,
    branches,
    canApprove,
    day,
    onAdd,
    onDialog,
    onClose,
}: {
    structures: Structure[];
    classes: ClassOption[];
    branches: Option[];
    canApprove: boolean;
    day: string;
    onAdd: (start?: Partial<Structure>) => void;
    onDialog: (dialog: ReactNode) => void;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const presets = usePresets();
    const period = usePeriod();
    const { processing, options } = useMoneySave();
    const [often, setOften] = useState<Frequency | ''>('');
    const shown = structures.filter(
        (row) => often === '' || row.frequency === often,
    );
    const count = (frequency: Frequency) =>
        structures.filter((row) => row.frequency === frequency).length;

    /** On and off is one press; everything else about the fee stays. */
    function turn(row: Structure) {
        if (processing) return;
        router.put(
            update.url(row.id),
            {
                name: row.name,
                frequency: row.frequency,
                amount: row.amount,
                class_id: row.classId,
                branch_id: row.branchId,
                starts_on: row.startsOn,
                ends_on: row.endsOn,
                new_students_only: row.newStudentsOnly,
                hostel_only: row.hostelOnly,
                is_active: !row.active,
            },
            options(),
        );
    }

    if (structures.length === 0) {
        return (
            <Empty
                icon={Layers}
                title={t('finance.setup.noFeesTitle')}
                text={t(
                    canApprove
                        ? 'finance.setup.noFeesText'
                        : 'finance.setup.readOnly',
                )}
            >
                {canApprove &&
                    presets.map((preset, place) => (
                        <Button
                            key={preset.name}
                            variant={place === 0 ? 'default' : 'outline'}
                            onClick={() => onAdd(preset)}
                        >
                            <Plus aria-hidden="true" />
                            {preset.name}
                        </Button>
                    ))}
            </Empty>
        );
    }

    return (
        <Panel
            title={t('finance.setup.fees')}
            hint={t('finance.setup.feesHint')}
        >
            <Choices
                label={t('finance.setup.often')}
                value={often}
                options={[
                    {
                        value: '',
                        label: t('finance.all'),
                        count: structures.length,
                    },
                    ...(['monthly', 'yearly', 'once'] as const).map(
                        (value) => ({
                            value,
                            label: t(`finance.setup.frequency.${value}`),
                            count: count(value),
                        }),
                    ),
                ]}
                onChange={setOften}
            />
            {shown.length === 0 ? (
                <p className="py-6 text-center text-sm text-muted-foreground">
                    {t('finance.noMatches')}
                </p>
            ) : (
                <Table
                    label={t('finance.setup.fees')}
                    rows={shown}
                    faded={(row) => !row.active}
                    columns={[
                        {
                            label: t('finance.setup.name'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi className="font-semibold">
                                        {row.name}
                                    </bdi>{' '}
                                    {!row.active ? (
                                        <Pill tone="quiet">
                                            {t('finance.setup.off')}
                                        </Pill>
                                    ) : (
                                        !running(row, day) && (
                                            <Pill tone="wait">
                                                {t(
                                                    row.startsOn > day
                                                        ? 'finance.setup.later'
                                                        : 'finance.setup.over',
                                                )}
                                            </Pill>
                                        )
                                    )}
                                </>
                            ),
                        },
                        {
                            label: t('finance.setup.often'),
                            cell: (row) => (
                                <>
                                    {t(
                                        `finance.setup.frequency.${row.frequency}`,
                                    )}
                                    {row.newStudentsOnly && (
                                        <span className="block text-xs text-muted-foreground">
                                            {t('finance.setup.newOnly')}
                                        </span>
                                    )}
                                    {row.hostelOnly && (
                                        <span className="block text-xs text-muted-foreground">
                                            {t('finance.setup.hostelTag')}
                                        </span>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: t('finance.setup.who'),
                            cell: (row) => (
                                <bdi>
                                    {[
                                        row.className ??
                                            t('finance.setup.allClasses'),
                                        row.branchName,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </bdi>
                            ),
                        },
                        {
                            label: t('finance.setup.when'),
                            cell: (row) => period(row.startsOn, row.endsOn),
                        },
                        {
                            label: t('finance.amount'),
                            amount: true,
                            cell: (row) => (
                                <Money
                                    value={row.amount}
                                    className="font-semibold"
                                />
                            ),
                        },
                    ]}
                    actions={(row) =>
                        row.canEdit && (
                            <>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        onDialog(
                                            <FeeForm
                                                structure={row}
                                                classes={classes}
                                                branches={branches}
                                                onClose={onClose}
                                            />,
                                        )
                                    }
                                >
                                    <Pencil aria-hidden="true" />
                                    {t('finance.setup.change')}
                                </Button>
                                <RowMenu
                                    name={row.name}
                                    items={[
                                        {
                                            label: t('finance.setup.copy'),
                                            icon: Copy,
                                            onSelect: () => onAdd(row),
                                        },
                                        {
                                            label: t(
                                                row.active
                                                    ? 'finance.setup.switchOff'
                                                    : 'finance.setup.switchOn',
                                            ),
                                            icon: row.active ? PowerOff : Power,
                                            onSelect: () => turn(row),
                                        },
                                        !row.used && {
                                            label: t('finance.setup.remove'),
                                            icon: Trash2,
                                            destructive: true,
                                            onSelect: () =>
                                                onDialog(
                                                    <RemoveFee
                                                        structure={row}
                                                        onClose={onClose}
                                                    />,
                                                ),
                                        },
                                    ]}
                                />
                            </>
                        )
                    }
                />
            )}
        </Panel>
    );
}

function ConcessionList({
    concessions,
    search,
    canApprove,
    classes,
    onGive,
    onDialog,
    onClose,
}: {
    concessions: Paginated<Concession>;
    search: string;
    canApprove: boolean;
    classes: ClassOption[];
    onGive: () => void;
    onDialog: (dialog: ReactNode) => void;
    onClose: () => void;
}) {
    const { t, n } = useI18n();
    const period = usePeriod();
    const { chosen, loading, apply, type } = useFilters(setup.url(), {
        search,
        tab: 'concessions' as string,
    });

    if (concessions.data.length === 0 && search === '' && !chosen.search) {
        return (
            <Empty
                icon={BadgePercent}
                title={t('finance.setup.noConcessions')}
                text={t('finance.setup.concessionsHint')}
            >
                {canApprove && (
                    <Button onClick={onGive}>
                        <Plus aria-hidden="true" />
                        {t('finance.setup.addConcession')}
                    </Button>
                )}
            </Empty>
        );
    }

    return (
        <div className="space-y-3">
            <FilterCard loading={loading}>
                <div className="flex flex-col gap-2 sm:flex-row">
                    <SearchBox
                        value={chosen.search}
                        placeholder={t('classwork.student')}
                        onType={type}
                    />
                    {search !== '' && (
                        <ClearFilters onClear={() => apply({ search: '' })} />
                    )}
                </div>
            </FilterCard>
            {concessions.data.length === 0 ? (
                <Empty
                    icon={Users}
                    title={t('finance.noMatches')}
                    text={t('finance.noMatchesHint')}
                />
            ) : (
                <Table
                    wide
                    label={t('finance.setup.concessions')}
                    rows={concessions.data}
                    faded={(row) => row.ended}
                    columns={[
                        {
                            label: t('classwork.student'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi className="font-semibold">
                                        {row.student}
                                    </bdi>
                                    <span className="block text-xs font-normal text-muted-foreground">
                                        <bdi>
                                            {[row.father, row.class]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
                                    </span>
                                </>
                            ),
                        },
                        {
                            label: t('finance.concession'),
                            cell: (row) => (
                                <>
                                    <span className="font-semibold">
                                        {row.kind === 'full' ? (
                                            t('finance.setup.kind.full')
                                        ) : row.kind === 'percent' ? (
                                            <bdi>{n(row.value)}%</bdi>
                                        ) : (
                                            <Money value={row.value} />
                                        )}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {t(
                                            `finance.setup.applies.${row.appliesTo}`,
                                        )}
                                    </span>
                                </>
                            ),
                        },
                        {
                            label: t('finance.reason'),
                            cell: (row) => (
                                <>
                                    <bdi className="break-words">
                                        {row.reason}
                                    </bdi>
                                    <span className="block text-xs text-muted-foreground">
                                        <bdi>{row.approvedBy}</bdi>
                                    </span>
                                </>
                            ),
                        },
                        {
                            label: t('finance.setup.when'),
                            cell: (row) => period(row.startsOn, row.endsOn),
                        },
                        {
                            label: t('finance.statusLabel'),
                            cell: (row) => (
                                <>
                                    <Pill tone={row.ended ? 'quiet' : 'good'}>
                                        {t(
                                            row.ended
                                                ? 'finance.setup.over'
                                                : 'finance.setup.running',
                                        )}
                                    </Pill>
                                    {row.ended && row.endReason && (
                                        <bdi className="mt-1 block text-xs text-muted-foreground">
                                            {[row.endedBy, row.endReason]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
                                    )}
                                </>
                            ),
                        },
                    ]}
                    actions={(row) =>
                        row.canEdit && (
                            <RowMenu
                                name={row.student ?? ''}
                                items={[
                                    {
                                        label: t('finance.setup.change'),
                                        icon: Pencil,
                                        onSelect: () =>
                                            onDialog(
                                                <ConcessionForm
                                                    concession={row}
                                                    classes={classes}
                                                    onClose={onClose}
                                                />,
                                            ),
                                    },
                                    !row.ended && {
                                        label: t('finance.setup.end'),
                                        icon: StopCircle,
                                        destructive: true,
                                        onSelect: () =>
                                            onDialog(
                                                <CancelDialog
                                                    url={endConcession.url(
                                                        row.id,
                                                    )}
                                                    title={t(
                                                        'finance.setup.end',
                                                    )}
                                                    text={t(
                                                        'finance.setup.endHint',
                                                        {
                                                            name:
                                                                row.student ??
                                                                '',
                                                        },
                                                    )}
                                                    action={t(
                                                        'finance.setup.end',
                                                    )}
                                                    onClose={onClose}
                                                />,
                                            ),
                                    },
                                ]}
                            />
                        )
                    }
                />
            )}
            <Pager
                // The list was made before its tab was in the address.
                links={concessions.links.map((link) => ({
                    ...link,
                    url:
                        link.url && !link.url.includes('tab=')
                            ? `${link.url}&tab=concessions`
                            : link.url,
                }))}
            />
        </div>
    );
}

function RemoveFee({
    structure,
    onClose,
}: {
    structure: Structure;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { processing, options } = useMoneySave();

    return (
        <ConfirmDialog
            title={t('finance.setup.remove')}
            text={t('finance.setup.removeHint', { name: structure.name })}
            action={t('finance.setup.remove')}
            processing={processing}
            onConfirm={() =>
                router.delete(destroy.url(structure.id), options(onClose))
            }
            onClose={onClose}
        />
    );
}

function FeeForm({
    structure,
    start,
    classes,
    branches,
    onClose,
}: {
    /** The fee that is changed; without it a new one is made. */
    structure?: Structure;
    /** What a new one begins with: a quick choice, or a copy. */
    start?: Partial<Structure>;
    classes: ClassOption[];
    branches: Option[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const presets = usePresets();
    const from = structure ?? start;
    const [form, setForm] = useState({
        name: from?.name ?? '',
        frequency: from?.frequency ?? 'monthly',
        amount: from?.amount ? String(from.amount) : '',
        class_id: String(from?.classId ?? ''),
        branch_id: String(from?.branchId ?? ''),
        starts_on: from?.startsOn ?? `${today().slice(0, 7)}-01`,
        ends_on: from?.endsOn ?? '',
        new_students_only: from?.newStudentsOnly ?? false,
        hostel_only: from?.hostelOnly ?? false,
        is_active: structure?.active ?? true,
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const offered = classes.filter(
        (item) =>
            form.branch_id === '' ||
            item.branchId === null ||
            String(item.branchId) === form.branch_id,
    );

    return (
        <FormDialog
            title={t(
                structure ? 'finance.setup.changeFee' : 'finance.setup.addFee',
            )}
            text={structure ? t('finance.setup.changeHint') : undefined}
            onClose={onClose}
            onSubmit={() =>
                structure
                    ? router.put(
                          update.url(structure.id),
                          form,
                          options(onClose),
                      )
                    : router.post(store.url(), form, options(onClose))
            }
        >
            {!structure && (
                <div
                    role="group"
                    aria-label={t('finance.setup.quick')}
                    className="flex flex-wrap gap-2"
                >
                    {presets.map((preset) => (
                        <button
                            key={preset.name}
                            type="button"
                            aria-pressed={form.name === preset.name}
                            onClick={() =>
                                set({
                                    name: preset.name,
                                    frequency: preset.frequency,
                                    new_students_only: preset.newStudentsOnly,
                                    hostel_only: preset.hostelOnly,
                                })
                            }
                            className="min-h-8 rounded-full border border-border px-3 text-xs font-semibold text-foreground-tertiary transition-colors hover:bg-subtle focus-visible:outline-2 focus-visible:outline-ring aria-pressed:border-brand aria-pressed:bg-brand/10 aria-pressed:text-brand-ink"
                        >
                            {preset.name}
                        </button>
                    ))}
                </div>
            )}
            <Field label={t('finance.setup.name')} error={errors.name} needed>
                <input
                    className={inputClass}
                    required
                    maxLength={100}
                    placeholder={t('finance.setup.nameHint')}
                    value={form.name}
                    onChange={(event) => set({ name: event.target.value })}
                />
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('finance.amount')} error={errors.amount}>
                    <AmountInput
                        value={form.amount}
                        invalid={Boolean(errors.amount)}
                        onChange={(amount) => set({ amount })}
                    />
                </Field>
                <Field
                    label={t('finance.setup.often')}
                    error={errors.frequency}
                >
                    <select
                        className={inputClass}
                        value={form.frequency}
                        onChange={(event) =>
                            set({
                                frequency: event.target.value as Frequency,
                            })
                        }
                    >
                        {(['monthly', 'yearly', 'once'] as const).map(
                            (value) => (
                                <option key={value} value={value}>
                                    {t(`finance.setup.frequency.${value}`)}
                                </option>
                            ),
                        )}
                    </select>
                </Field>
                {branches.length > 0 && (
                    <Field label={t('finance.branch')} error={errors.branch_id}>
                        <select
                            className={inputClass}
                            value={form.branch_id}
                            onChange={(event) =>
                                set({
                                    branch_id: event.target.value,
                                    class_id: '',
                                })
                            }
                        >
                            <option value="">{t('finance.all')}</option>
                            {branches.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
                <Field label={t('classwork.class')} error={errors.class_id}>
                    <select
                        className={inputClass}
                        value={form.class_id}
                        onChange={(event) =>
                            set({ class_id: event.target.value })
                        }
                    >
                        <option value="">
                            {t('finance.setup.allClasses')}
                        </option>
                        {offered.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('finance.setup.from')} error={errors.starts_on}>
                    <input
                        type="date"
                        required
                        className={inputClass}
                        value={form.starts_on}
                        onChange={(event) =>
                            set({ starts_on: event.target.value })
                        }
                    />
                </Field>
                <Field
                    label={t('finance.setup.until')}
                    hint={t('finance.setup.untilHint')}
                    error={errors.ends_on}
                >
                    <input
                        type="date"
                        min={form.starts_on}
                        className={inputClass}
                        value={form.ends_on}
                        onChange={(event) =>
                            set({ ends_on: event.target.value })
                        }
                    />
                </Field>
            </div>
            {form.frequency === 'once' && (
                <label className="flex items-start gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="mt-1 size-4 accent-primary"
                        checked={form.new_students_only}
                        onChange={(event) =>
                            set({ new_students_only: event.target.checked })
                        }
                    />
                    {t('finance.setup.newOnlyLabel')}
                </label>
            )}
            <label className="flex items-start gap-2 text-sm">
                <input
                    type="checkbox"
                    className="mt-1 size-4 accent-primary"
                    checked={form.hostel_only}
                    onChange={(event) =>
                        set({ hostel_only: event.target.checked })
                    }
                />
                {t('finance.setup.hostelOnly')}
            </label>
            {structure && (
                <label className="flex items-start gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="mt-1 size-4 accent-primary"
                        checked={form.is_active}
                        onChange={(event) =>
                            set({ is_active: event.target.checked })
                        }
                    />
                    {t('finance.setup.activeLabel')}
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

function ConcessionForm({
    concession,
    classes,
    students,
    onClose,
}: {
    /** The one that is changed; without it a new one is given. */
    concession?: Concession;
    classes: Option[];
    students?: StudentChoice[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        student_id: '',
        kind: concession?.kind ?? ('percent' as Concession['kind']),
        value: concession?.value ? String(concession.value) : '',
        applies_to:
            concession?.appliesTo ?? ('monthly' as Concession['appliesTo']),
        reason: concession?.reason ?? '',
        starts_on: concession?.startsOn ?? `${today().slice(0, 7)}-01`,
        ends_on: concession?.endsOn ?? '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={
                concession
                    ? `${t('finance.setup.changeConcession')}: ${concession.student ?? ''}`
                    : t('finance.setup.addConcession')
            }
            text={t(
                concession
                    ? 'finance.setup.changeConcessionHint'
                    : 'finance.setup.concessionsHint',
            )}
            onClose={onClose}
            onSubmit={() =>
                concession
                    ? router.put(
                          updateConcession.url(concession.id),
                          form,
                          options(onClose),
                      )
                    : router.post(storeConcession.url(), form, options(onClose))
            }
        >
            {!concession && (
                <StudentPicker
                    classes={classes}
                    students={students}
                    value={form.student_id}
                    error={errors.student_id}
                    onChange={(student_id) => set({ student_id })}
                />
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('finance.setup.kind')} error={errors.kind}>
                    <select
                        className={inputClass}
                        value={form.kind}
                        onChange={(event) =>
                            set({
                                kind: event.target.value as Concession['kind'],
                                value: '',
                            })
                        }
                    >
                        {(['percent', 'amount', 'full'] as const).map(
                            (value) => (
                                <option key={value} value={value}>
                                    {t(`finance.setup.kind.${value}`)}
                                </option>
                            ),
                        )}
                    </select>
                </Field>
                {form.kind !== 'full' && (
                    <Field
                        label={t(
                            form.kind === 'percent'
                                ? 'finance.setup.percent'
                                : 'finance.amount',
                        )}
                        error={errors.value}
                    >
                        <AmountInput
                            value={form.value}
                            max={form.kind === 'percent' ? 100 : undefined}
                            invalid={Boolean(errors.value)}
                            onChange={(value) => set({ value })}
                        />
                    </Field>
                )}
                <Field
                    label={t('finance.setup.appliesLabel')}
                    error={errors.applies_to}
                >
                    <select
                        className={inputClass}
                        value={form.applies_to}
                        onChange={(event) =>
                            set({
                                applies_to: event.target
                                    .value as Concession['appliesTo'],
                            })
                        }
                    >
                        {(['monthly', 'all'] as const).map((value) => (
                            <option key={value} value={value}>
                                {t(`finance.setup.applies.${value}`)}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('finance.setup.from')} error={errors.starts_on}>
                    <input
                        type="date"
                        required
                        className={inputClass}
                        value={form.starts_on}
                        onChange={(event) =>
                            set({ starts_on: event.target.value })
                        }
                    />
                </Field>
                <Field
                    label={t('finance.setup.until')}
                    hint={t('finance.setup.untilHint')}
                    error={errors.ends_on}
                >
                    <input
                        type="date"
                        min={form.starts_on}
                        className={inputClass}
                        value={form.ends_on}
                        onChange={(event) =>
                            set({ ends_on: event.target.value })
                        }
                    />
                </Field>
            </div>
            <Field label={t('finance.reason')} error={errors.reason}>
                <textarea
                    className={`${inputClass} h-20 py-2`}
                    required
                    minLength={5}
                    maxLength={255}
                    value={form.reason}
                    onChange={(event) => set({ reason: event.target.value })}
                />
            </Field>
            <FormButtons
                label={t('finance.saveChanges')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function Settings({
    settings,
}: {
    settings: { dueDay: number; note: string | null };
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [dueDay, setDueDay] = useState(String(settings.dueDay));
    const [note, setNote] = useState(settings.note ?? '');

    return (
        <Panel title={t('finance.setup.settings')}>
            <form
                className="grid max-w-xl gap-3"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    router.put(
                        updateSettings.url(),
                        { due_day: dueDay, challan_note: note },
                        options(),
                    );
                }}
            >
                <Field
                    label={t('finance.setup.dueDay')}
                    hint={t('finance.setup.dueDayHint')}
                    error={errors.due_day}
                >
                    <AmountInput
                        value={dueDay}
                        max={28}
                        invalid={Boolean(errors.due_day)}
                        onChange={setDueDay}
                    />
                </Field>
                <Field
                    label={t('finance.setup.note')}
                    error={errors.challan_note}
                >
                    <textarea
                        className={`${inputClass} h-20 py-2`}
                        maxLength={500}
                        value={note}
                        onChange={(event) => setNote(event.target.value)}
                    />
                </Field>
                <div>
                    <Button type="submit" disabled={processing}>
                        {t('finance.saveChanges')}
                    </Button>
                </div>
            </form>
        </Panel>
    );
}
