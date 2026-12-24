import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    PaymentAccounts,
    type PaymentSettings,
} from '@/components/finance/payment-accounts';
import {
    ConfirmDialog,
    EmptyCard,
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
import { formatDate, inputClass } from '@/components/exams/shared';
import {
    CancelDialog,
    FormDialog,
    useErrors,
} from '@/components/finance/dialogs';
import {
    AmountInput,
    Money,
    Panel,
    Pill,
    Table,
    today,
    useMoneySave,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { index, setup } from '@/routes/admin/fees';
import {
    end as endConcession,
    store as storeConcession,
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
    ended: boolean;
    endedBy: string | null;
    endReason: string | null;
};
type ClassOption = Option & { branchId: number | null };
type Props = {
    structures: Structure[];
    concessions: Paginated<Concession>;
    filters: { search: string };
    classes: ClassOption[];
    branches: Option[];
    canApprove: boolean;
    canSettings: boolean;
    settings: { dueDay: number; note: string | null };
    payment: PaymentSettings;
    students?: StudentChoice[];
};

export default function FeeSetup({
    structures,
    concessions,
    filters,
    classes,
    branches,
    canApprove,
    canSettings,
    settings,
    payment,
    students,
}: Props) {
    const { t, n, locale } = useI18n();
    const [dialog, setDialog] = useState<ReactNode>(null);
    const close = () => setDialog(null);
    const [adding, setAdding] = useState(false);
    const [search, setSearch] = useState(filters.search);

    const concessionText = (row: Concession) =>
        row.kind === 'full'
            ? t('finance.setup.kind.full')
            : row.kind === 'percent'
              ? `${n(row.value)}%`
              : null;
    const period = (from: string, to: string | null) =>
        to
            ? `${formatDate(from, locale)} – ${formatDate(to, locale)}`
            : t('finance.setup.since', { date: formatDate(from, locale) });

    return (
        <AdminPageContent>
            <Head title={t('finance.setup.title')} />
            <Button asChild variant="ghost" size="sm" className="self-start">
                <Link href={index.url()}>
                    <ArrowLeft className="size-4 rtl:rotate-180" />
                    {t('finance.bills.title')}
                </Link>
            </Button>
            <AdminPageHeader
                title={t('finance.setup.title')}
                description={t('finance.setup.description')}
            />
            {!canApprove && (
                <p className="text-sm text-muted-foreground">
                    {t('finance.setup.readOnly')}
                </p>
            )}

            <Panel
                title={t('finance.setup.fees')}
                hint={t('finance.setup.feesHint')}
                actions={
                    canApprove && (
                        <Button
                            onClick={() =>
                                setDialog(
                                    <FeeForm
                                        classes={classes}
                                        branches={branches}
                                        onClose={close}
                                    />,
                                )
                            }
                        >
                            <Plus className="size-4" />
                            {t('finance.setup.addFee')}
                        </Button>
                    )
                }
            >
                {structures.length === 0 ? (
                    <EmptyCard>{t('finance.setup.noFees')}</EmptyCard>
                ) : (
                    <Table
                        label={t('finance.setup.fees')}
                        rows={structures}
                        faded={(row) => !row.active}
                        columns={[
                            {
                                label: t('finance.setup.name'),
                                main: true,
                                cell: (row) => (
                                    <>
                                        <bdi>{row.name}</bdi>{' '}
                                        {!row.active && (
                                            <Pill tone="quiet">
                                                {t('finance.setup.off')}
                                            </Pill>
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
                                            <p className="text-xs text-muted-foreground">
                                                {t('finance.setup.newOnly')}
                                            </p>
                                        )}
                                        {row.hostelOnly && (
                                            <p className="text-xs text-muted-foreground">
                                                {t('finance.setup.hostelTag')}
                                            </p>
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
                                            setDialog(
                                                <FeeForm
                                                    structure={row}
                                                    classes={classes}
                                                    branches={branches}
                                                    onClose={close}
                                                />,
                                            )
                                        }
                                    >
                                        {t('finance.setup.change')}
                                    </Button>
                                    {!row.used && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setDialog(
                                                    <RemoveFee
                                                        structure={row}
                                                        onClose={close}
                                                    />,
                                                )
                                            }
                                        >
                                            {t('finance.setup.remove')}
                                        </Button>
                                    )}
                                </>
                            )
                        }
                    />
                )}
            </Panel>

            <Panel
                title={t('finance.setup.concessions')}
                hint={t('finance.setup.concessionsHint')}
                actions={
                    canApprove && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus className="size-4" />
                            {t('finance.setup.addConcession')}
                        </Button>
                    )
                }
            >
                <form
                    className="flex flex-wrap gap-2"
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        router.get(setup.url(), search ? { search } : {}, {
                            preserveState: true,
                            preserveScroll: true,
                            replace: true,
                        });
                    }}
                >
                    <input
                        type="search"
                        maxLength={100}
                        aria-label={t('finance.search')}
                        placeholder={t('classwork.student')}
                        className={`${inputClass} max-w-64`}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                    <Button type="submit" variant="outline">
                        {t('finance.search')}
                    </Button>
                </form>
                {concessions.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            filters.search
                                ? 'finance.noMatches'
                                : 'finance.setup.noConcessions',
                        )}
                    </EmptyCard>
                ) : (
                    <Table
                        label={t('finance.setup.concessions')}
                        rows={concessions.data}
                        faded={(row) => row.ended}
                        columns={[
                            {
                                label: t('classwork.student'),
                                main: true,
                                cell: (row) => (
                                    <>
                                        <bdi>{row.student}</bdi>
                                        <p className="text-xs font-normal text-muted-foreground">
                                            <bdi>
                                                {[row.father, row.class]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </bdi>
                                        </p>
                                    </>
                                ),
                            },
                            {
                                label: t('finance.concession'),
                                cell: (row) => (
                                    <>
                                        {concessionText(row) ?? (
                                            <Money value={row.value} />
                                        )}
                                        <p className="text-xs text-muted-foreground">
                                            {t(
                                                `finance.setup.applies.${row.appliesTo}`,
                                            )}
                                        </p>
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
                                        <p className="text-xs text-muted-foreground">
                                            <bdi>{row.approvedBy}</bdi>
                                        </p>
                                    </>
                                ),
                            },
                            {
                                label: t('finance.setup.when'),
                                cell: (row) => (
                                    <>
                                        {period(row.startsOn, row.endsOn)}
                                        {row.ended && (
                                            <p className="mt-1">
                                                <Pill tone="quiet">
                                                    {t('finance.setup.over')}
                                                </Pill>{' '}
                                                <bdi className="text-xs text-muted-foreground">
                                                    {[
                                                        row.endedBy,
                                                        row.endReason,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </bdi>
                                            </p>
                                        )}
                                    </>
                                ),
                            },
                        ]}
                        actions={(row) =>
                            canApprove &&
                            !row.ended && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setDialog(
                                            <CancelDialog
                                                url={endConcession.url(row.id)}
                                                title={t('finance.setup.end')}
                                                text={t(
                                                    'finance.setup.endHint',
                                                    { name: row.student ?? '' },
                                                )}
                                                action={t('finance.setup.end')}
                                                onClose={close}
                                            />,
                                        )
                                    }
                                >
                                    {t('finance.setup.end')}
                                </Button>
                            )
                        }
                    />
                )}
                <Pager links={concessions.links} />
            </Panel>

            <PaymentAccounts payment={payment} branches={branches} />

            {canSettings && <Settings settings={settings} />}

            {adding && (
                <ConcessionForm
                    classes={classes}
                    students={students}
                    onClose={() => setAdding(false)}
                />
            )}
            {dialog}
        </AdminPageContent>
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
    classes,
    branches,
    onClose,
}: {
    structure?: Structure;
    classes: ClassOption[];
    branches: Option[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        name: structure?.name ?? '',
        frequency: structure?.frequency ?? 'monthly',
        amount: structure ? String(structure.amount) : '',
        class_id: String(structure?.classId ?? ''),
        branch_id: String(structure?.branchId ?? ''),
        starts_on: structure?.startsOn ?? `${today().slice(0, 7)}-01`,
        ends_on: structure?.endsOn ?? '',
        new_students_only: structure?.newStudentsOnly ?? false,
        hostel_only: structure?.hostelOnly ?? false,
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
            <Field label={t('finance.setup.name')} error={errors.name}>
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
    classes,
    students,
    onClose,
}: {
    classes: Option[];
    students?: StudentChoice[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        student_id: '',
        kind: 'percent' as Concession['kind'],
        value: '',
        applies_to: 'monthly' as Concession['appliesTo'],
        reason: '',
        starts_on: `${today().slice(0, 7)}-01`,
        ends_on: '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('finance.setup.addConcession')}
            text={t('finance.setup.concessionsHint')}
            onClose={onClose}
            onSubmit={() =>
                router.post(storeConcession.url(), form, options(onClose))
            }
        >
            <StudentPicker
                classes={classes}
                students={students}
                value={form.student_id}
                error={errors.student_id}
                onChange={(student_id) => set({ student_id })}
            />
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
