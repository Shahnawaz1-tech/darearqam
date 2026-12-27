import { useForm, usePage } from '@inertiajs/react';
import { CalendarPlus } from 'lucide-react';
import { useState } from 'react';
import { Suggestions, useQuestion } from '@/components/academics/form';
import { isolate } from '@/components/admissions/isolate';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { newKey, Panel, Pill, Table } from '@/components/finance/shared';
import InputError from '@/components/input-error';
import {
    Detail,
    fileSize,
    GIGABYTES,
    inGigabytes,
    inMegabytes,
    lastDay,
    MB,
    usePeriods,
    usePlanName,
    usePrice,
    type Billing,
    type MadrasaSummary,
    type PlanTerms,
} from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import type { TranslationKey } from '@/lib/i18n';
import { useI18n } from '@/lib/i18n';
import { subscription as change } from '@/routes/platform/madrasas';
import { cancel, renew, resume } from '@/routes/platform/madrasas/subscription';

type Period = {
    id: number;
    plan: string | null;
    trial: boolean;
    billing: Billing | null;
    price: string | null;
    starts_on: string;
    ends_on: string | null;
    status:
        | 'current'
        | 'upcoming'
        | 'ended'
        | 'cancelled'
        | 'changed'
        | 'unused';
    /** Null: written down when this list was started. */
    by: string | null;
    cancelled_by: string | null;
    cancel_reason: string | null;
};

export type Subscription = {
    /** Of the last period, which a renewal goes on with. */
    billing: Billing | null;
    /** As agreed with this madrasa, for one month or one year. */
    price: string | null;
    /** The period that runs today. */
    now: Pick<Period, 'billing' | 'price' | 'starts_on'> | null;
    /** A period that is already added after the one that runs now. */
    renewed_from: string | null;
    /** The first day of a renewal. Null: there is nothing to renew. */
    renews_from: string | null;
    cancelled: { by: string | null; reason: string | null } | null;
    can_cancel: boolean;
    can_resume: boolean;
    periods: Period[];
};

const KINDS = ['student', 'staff', 'branch', 'storage'] as const;
export type LimitKind = (typeof KINDS)[number];

export type PlanOption = { id: number; name: string } & PlanTerms;

type Madrasa = MadrasaSummary & { plan_id: number | null } & Record<
        `${LimitKind}_limit_override`,
        number | null
    >;

type Props = {
    madrasa: Madrasa;
    subscription: Subscription;
    plans: PlanOption[];
    /** What it has now, to compare with the limits of another plan. Files in MB. */
    used: Record<LimitKind, number>;
    /** The date where the madrasa is. */
    today: string;
};

/** The plan a madrasa has now, and everything that can be done with it. */
export function SubscriptionPanel(props: Props) {
    const { madrasa, subscription } = props;
    const { t, locale } = useI18n();
    const seesMoney = usePage().props.auth.can['platform.money'] === true;
    const planName = usePlanName();
    const price = usePrice();
    const { ask, dialog } = useQuestion();
    const [open, setOpen] = useState<'change' | 'renew' | 'cancel' | null>(
        null,
    );
    const close = () => setOpen(null);
    const { cancelled } = subscription;

    return (
        <>
            <Panel title={t('platform.plan')}>
                <dl className="grid gap-x-4 gap-y-3 text-sm sm:grid-cols-2">
                    <Detail label={t('platform.plan')}>
                        <bdi className="font-semibold">{planName(madrasa)}</bdi>{' '}
                        {cancelled && (
                            <Pill tone="bad">
                                {t('platform.period.cancelled')}
                            </Pill>
                        )}
                    </Detail>
                    {seesMoney && (
                        <Detail label={t('platform.field.price')}>
                            {madrasa.plan_id !== null &&
                                subscription.now &&
                                price(
                                    subscription.now.price,
                                    subscription.now.billing,
                                )}
                        </Detail>
                    )}
                    <Detail label={t('platform.sub.began')}>
                        {subscription.now &&
                            formatDate(subscription.now.starts_on, locale)}
                    </Detail>
                    <Detail label={t('platform.endsOn')}>
                        {madrasa.ends_on
                            ? formatDate(madrasa.ends_on, locale)
                            : t('platform.noEnd')}
                    </Detail>
                </dl>
                {cancelled && (
                    <p className="rounded-xl bg-danger-soft p-3 text-sm break-words text-danger-ink">
                        {t('platform.sub.cancelledNote', {
                            date: formatDate(madrasa.ends_on, locale),
                        })}{' '}
                        {t('auth.closed.reason', {
                            reason: isolate(cancelled.reason),
                        })}
                    </p>
                )}
                {subscription.renewed_from && (
                    <p className="rounded-xl bg-info-soft p-3 text-sm text-info-ink">
                        {t('platform.sub.renewedNote', {
                            date: formatDate(subscription.renewed_from, locale),
                        })}
                    </p>
                )}
                {seesMoney && (
                    <div className="flex flex-wrap gap-2">
                        {subscription.renews_from && (
                            <Button onClick={() => setOpen('renew')}>
                                <CalendarPlus aria-hidden="true" />
                                {t('platform.sub.renew')}
                            </Button>
                        )}
                        <Button
                            variant={
                                subscription.renews_from ? 'outline' : 'default'
                            }
                            onClick={() => setOpen('change')}
                        >
                            {t(
                                madrasa.plan_id === null
                                    ? 'platform.sub.choose'
                                    : 'platform.sub.change',
                            )}
                        </Button>
                        {subscription.can_resume && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    ask({
                                        title: t('platform.sub.resume'),
                                        text: t('platform.sub.resumeText'),
                                        action: t('platform.sub.resume'),
                                        url: resume.url(madrasa.id),
                                    })
                                }
                            >
                                {t('platform.sub.resume')}
                            </Button>
                        )}
                        {subscription.can_cancel && (
                            <Button
                                variant="outline"
                                className="text-danger-ink hover:text-danger-ink"
                                onClick={() => setOpen('cancel')}
                            >
                                {t('platform.sub.cancel')}
                            </Button>
                        )}
                    </div>
                )}
            </Panel>

            {dialog}
            {open === 'change' && <ChangePlan {...props} onClose={close} />}
            {open === 'renew' && subscription.renews_from && (
                <RenewPlan
                    {...props}
                    startsOn={subscription.renews_from}
                    onClose={close}
                />
            )}
            {open === 'cancel' && <CancelPlan {...props} onClose={close} />}
        </>
    );
}

const STATUS_TONE = {
    current: 'good',
    upcoming: 'info',
    ended: 'quiet',
    cancelled: 'bad',
    changed: 'quiet',
    unused: 'quiet',
} as const;

/** Every period the madrasa had, the newest first. */
export function PeriodTable({ periods }: { periods: Period[] }) {
    const { t, locale } = useI18n();
    const seesMoney = usePage().props.auth.can['platform.money'] === true;
    const planName = usePlanName();
    const price = usePrice();

    return (
        <Table
            label={t('platform.sub.history')}
            rows={periods}
            faded={(row) => row.status === 'unused'}
            columns={[
                {
                    label: t('platform.plan'),
                    main: true,
                    cell: (row) => (
                        <>
                            <bdi className="font-semibold">{planName(row)}</bdi>{' '}
                            <Pill tone={STATUS_TONE[row.status]}>
                                {t(
                                    `platform.period.${row.status}` as TranslationKey,
                                )}
                            </Pill>
                            {row.cancel_reason && (
                                <p className="text-xs font-normal break-words text-muted-foreground">
                                    <bdi>{row.cancelled_by}</bdi>:{' '}
                                    <bdi>{row.cancel_reason}</bdi>
                                </p>
                            )}
                        </>
                    ),
                },
                {
                    label: t('platform.sub.period'),
                    cell: (row) =>
                        row.ends_on
                            ? t('platform.sub.fromTo', {
                                  from: formatDate(row.starts_on, locale),
                                  to: formatDate(row.ends_on, locale),
                              })
                            : t('platform.sub.from', {
                                  from: formatDate(row.starts_on, locale),
                              }),
                },
                ...(seesMoney
                    ? [
                          {
                              label: t('platform.field.price'),
                              cell: (row: Period) =>
                                  price(row.price, row.billing) ?? '—',
                          },
                      ]
                    : []),
                {
                    label: t('platform.sub.by'),
                    cell: (row) =>
                        row.by ? (
                            <bdi>{row.by}</bdi>
                        ) : (
                            <span className="text-muted-foreground">
                                {t('platform.sub.before')}
                            </span>
                        ),
                },
            ]}
        />
    );
}

export function BillingSelect({
    value,
    onChange,
}: {
    value: Billing;
    onChange: (value: Billing) => void;
}) {
    const { t } = useI18n();

    return (
        <select
            className={inputClass}
            value={value}
            onChange={(event) => onChange(event.target.value as Billing)}
        >
            <option value="monthly">{t('platform.billing.monthly')}</option>
            <option value="yearly">{t('platform.billing.yearly')}</option>
        </select>
    );
}

/** The price for this madrasa. Empty means the usual price of the plan. */
function PriceField({
    value,
    plan,
    billing,
    error,
    onChange,
}: {
    value: string;
    plan: PlanOption | undefined;
    billing: Billing;
    error?: string;
    onChange: (value: string) => void;
}) {
    const { t } = useI18n();
    const usual = usePrice()(plan && usualPrice(plan, billing), billing);

    return (
        <Field
            label={t('platform.sub.price')}
            hint={
                usual
                    ? t('platform.sub.priceHint', { price: usual })
                    : t('platform.sub.noPrice')
            }
            error={error}
        >
            <input
                type="number"
                min={0}
                step="0.01"
                inputMode="decimal"
                dir="ltr"
                className={`${inputClass} text-start`}
                aria-invalid={Boolean(error)}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </Field>
    );
}

const usualPrice = (plan: PlanOption, billing: Billing) =>
    billing === 'yearly' ? plan.yearly_price : plan.monthly_price;

/** The agreed price, or nothing when it is just the usual one. */
function ownPrice(props: Pick<Props, 'madrasa' | 'subscription' | 'plans'>) {
    const { billing, price } = props.subscription;
    const plan = props.plans.find((item) => item.id === props.madrasa.plan_id);

    return plan &&
        billing &&
        price !== null &&
        price !== usualPrice(plan, billing)
        ? price
        : '';
}

function ChangePlan({
    onClose,
    ...props
}: Props & {
    onClose: () => void;
}) {
    const { madrasa, subscription, plans, used, today } = props;
    const { t, n, locale } = useI18n();
    const { options } = useSave();
    const errors = useErrors();
    const saved = {
        plan_id: madrasa.plan_id?.toString() ?? '',
        billing: subscription.billing ?? ('monthly' as Billing),
        price: ownPrice(props),
        access_ends_on: madrasa.ends_on ?? '',
    };
    const form = useForm({
        ...saved,
        student_limit_override:
            madrasa.student_limit_override?.toString() ?? '',
        staff_limit_override: madrasa.staff_limit_override?.toString() ?? '',
        branch_limit_override: madrasa.branch_limit_override?.toString() ?? '',
        storage_limit_override: inGigabytes(madrasa.storage_limit_override),
        note: '',
    });
    const { data } = form;
    const plan = plans.find((item) => String(item.id) === data.plan_id);
    const isNew =
        data.plan_id !== saved.plan_id ||
        (plan !== undefined && data.billing !== saved.billing);

    /** Another plan starts today, so its price and last day start afresh too. */
    function choose(planId: string, billing: Billing) {
        const back =
            planId === saved.plan_id &&
            (planId === '' || billing === saved.billing);

        form.setData((current) => ({
            ...current,
            plan_id: planId,
            billing,
            price: back ? saved.price : '',
            access_ends_on: back
                ? saved.access_ends_on
                : planId === ''
                  ? ''
                  : lastDay(today, billing === 'yearly' ? 12 : 1),
        }));
    }

    const over = KINDS.flatMap((kind) => {
        const own = data[`${kind}_limit_override`];
        const limit =
            Number(kind === 'storage' ? inMegabytes(own) : own) ||
            plan?.[`${kind}_limit`];
        const said = (amount: number) =>
            kind === 'storage' ? fileSize(amount * MB, locale) : n(amount);

        return limit && used[kind] > limit
            ? [
                  t(`platform.sub.over.${kind}` as TranslationKey, {
                      used: said(used[kind]),
                      limit: said(limit),
                  }),
              ]
            : [];
    });

    return (
        <FormDialog
            title={t(
                madrasa.plan_id === null
                    ? 'platform.sub.choose'
                    : 'platform.sub.change',
            )}
            text={isolate(madrasa.name)}
            onClose={onClose}
            onSubmit={() => {
                form.transform((values) => ({
                    ...values,
                    storage_limit_override: inMegabytes(
                        values.storage_limit_override,
                    ),
                }));
                form.put(change.url(madrasa.id), {
                    ...options(onClose),
                    preserveScroll: true,
                });
            }}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('platform.plan')} error={form.errors.plan_id}>
                    <select
                        className={inputClass}
                        value={data.plan_id}
                        onChange={(event) =>
                            choose(event.target.value, data.billing)
                        }
                    >
                        <option value="">
                            {t(
                                madrasa.trial
                                    ? 'platform.trial'
                                    : 'platform.noPlan',
                            )}
                        </option>
                        {plans.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
                {plan && (
                    <>
                        <Field
                            label={t('platform.sub.billing')}
                            error={form.errors.billing}
                        >
                            <BillingSelect
                                value={data.billing}
                                onChange={(billing) =>
                                    choose(data.plan_id, billing)
                                }
                            />
                        </Field>
                        <PriceField
                            value={data.price}
                            plan={plan}
                            billing={data.billing}
                            error={form.errors.price}
                            onChange={(price) => form.setData('price', price)}
                        />
                    </>
                )}
                <Field
                    label={t('platform.endsOn')}
                    hint={t('platform.endsOnHint')}
                    error={form.errors.access_ends_on}
                >
                    <input
                        type="date"
                        className={inputClass}
                        value={data.access_ends_on}
                        onChange={(event) =>
                            form.setData('access_ends_on', event.target.value)
                        }
                    />
                </Field>
            </div>
            {isNew && (
                <p className="rounded-xl bg-info-soft p-3 text-sm text-info-ink">
                    {t('platform.sub.newPeriod')}
                </p>
            )}
            <fieldset className="grid gap-3 sm:grid-cols-2">
                <legend className="mb-1 text-sm font-semibold">
                    {t('platform.sub.ownLimits')}
                </legend>
                {KINDS.map((kind) => {
                    const name = `${kind}_limit_override` as const;

                    return (
                        <Field
                            key={kind}
                            label={t(
                                `platform.sub.limit.${kind}` as TranslationKey,
                            )}
                            error={form.errors[name]}
                        >
                            <input
                                type="number"
                                min={1}
                                inputMode="numeric"
                                {...(kind === 'storage' && GIGABYTES)}
                                dir="ltr"
                                className={`${inputClass} text-start`}
                                value={data[name]}
                                onChange={(event) =>
                                    form.setData(name, event.target.value)
                                }
                            />
                        </Field>
                    );
                })}
            </fieldset>
            <p className="-mt-1 text-xs text-muted-foreground">
                {t('platform.ownLimitHint')}
            </p>
            {over.length > 0 && (
                <div className="rounded-xl bg-warning-soft p-3 text-sm text-warning-ink">
                    {over.map((line) => (
                        <p key={line}>{line}</p>
                    ))}
                    <p>{t('platform.sub.overNote')}</p>
                </div>
            )}
            <Field
                label={t('platform.note')}
                hint={t('platform.noteHint')}
                error={form.errors.note}
            >
                <input
                    maxLength={500}
                    className={inputClass}
                    value={data.note}
                    onChange={(event) =>
                        form.setData('note', event.target.value)
                    }
                />
            </Field>
            <InputError message={errors.action} />
            <FormButtons
                label={t('common.save')}
                cancel={t('classwork.back')}
                processing={form.processing}
                disabled={!form.isDirty}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function RenewPlan({
    startsOn,
    onClose,
    ...props
}: Props & { startsOn: string; onClose: () => void }) {
    const { madrasa, subscription, plans } = props;
    const { t, locale } = useI18n();
    const { options } = useSave();
    const errors = useErrors();
    const periods = usePeriods();
    const saved = subscription.billing ?? 'monthly';
    const form = useForm({
        billing: saved,
        price: ownPrice(props),
        ends_on: lastDay(startsOn, saved === 'yearly' ? 12 : 1),
        note: '',
        request_key: newKey(),
    });
    const { data } = form;

    return (
        <FormDialog
            title={t('platform.sub.renew')}
            text={t('platform.sub.renewText', {
                plan: isolate(madrasa.plan),
                date: formatDate(startsOn, locale),
            })}
            onClose={onClose}
            onSubmit={() =>
                form.post(renew.url(madrasa.id), {
                    ...options(onClose),
                    preserveScroll: true,
                })
            }
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    label={t('platform.sub.billing')}
                    error={form.errors.billing}
                >
                    <BillingSelect
                        value={data.billing}
                        onChange={(billing) =>
                            form.setData((current) => ({
                                ...current,
                                billing,
                                price: billing === saved ? ownPrice(props) : '',
                                ends_on: lastDay(
                                    startsOn,
                                    billing === 'yearly' ? 12 : 1,
                                ),
                            }))
                        }
                    />
                </Field>
                <PriceField
                    value={data.price}
                    plan={plans.find((item) => item.id === madrasa.plan_id)}
                    billing={data.billing}
                    error={form.errors.price}
                    onChange={(price) => form.setData('price', price)}
                />
                <Field
                    label={t('platform.sub.newLastDay')}
                    needed
                    error={form.errors.ends_on}
                >
                    <input
                        type="date"
                        required
                        min={startsOn}
                        className={inputClass}
                        value={data.ends_on}
                        onChange={(event) =>
                            form.setData('ends_on', event.target.value)
                        }
                    />
                </Field>
                <Suggestions
                    label={t('platform.register.duration')}
                    words={periods.map((period) => period.label)}
                    onPick={(label) =>
                        form.setData(
                            'ends_on',
                            lastDay(
                                startsOn,
                                periods.find((period) => period.label === label)
                                    ?.months ?? 1,
                            ),
                        )
                    }
                />
            </div>
            {subscription.can_resume && (
                <p className="rounded-xl bg-info-soft p-3 text-sm text-info-ink">
                    {t('platform.sub.renewLifts')}
                </p>
            )}
            <Field
                label={t('platform.note')}
                hint={t('platform.noteHint')}
                error={form.errors.note}
            >
                <input
                    maxLength={500}
                    className={inputClass}
                    value={data.note}
                    onChange={(event) =>
                        form.setData('note', event.target.value)
                    }
                />
            </Field>
            <p className="text-xs text-muted-foreground">
                {t('platform.sub.renewPayment')}
            </p>
            <InputError message={errors.action} />
            <FormButtons
                label={t('platform.sub.renew')}
                cancel={t('classwork.back')}
                processing={form.processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

function CancelPlan({
    madrasa,
    today,
    onClose,
}: Props & { onClose: () => void }) {
    const { t } = useI18n();
    const { options } = useSave();
    const errors = useErrors();
    const form = useForm({ ends_on: madrasa.ends_on ?? today, reason: '' });

    return (
        <FormDialog
            title={t('platform.sub.cancel')}
            text={t('platform.sub.cancelText')}
            onClose={onClose}
            onSubmit={() =>
                form.post(cancel.url(madrasa.id), {
                    ...options(onClose),
                    preserveScroll: true,
                })
            }
        >
            <Field
                label={t('platform.sub.lastDay')}
                needed
                error={form.errors.ends_on}
            >
                <input
                    type="date"
                    required
                    min={today}
                    max={madrasa.ends_on ?? undefined}
                    className={inputClass}
                    value={form.data.ends_on}
                    onChange={(event) =>
                        form.setData('ends_on', event.target.value)
                    }
                />
            </Field>
            <Field
                label={t('finance.reason')}
                hint={t('platform.sub.reasonHint')}
                needed
                error={form.errors.reason}
            >
                <textarea
                    required
                    minLength={5}
                    maxLength={500}
                    className={`${inputClass} h-20 py-2`}
                    value={form.data.reason}
                    onChange={(event) =>
                        form.setData('reason', event.target.value)
                    }
                />
            </Field>
            <InputError message={errors.action} />
            <FormButtons
                label={t('platform.sub.cancel')}
                cancel={t('classwork.back')}
                processing={form.processing}
                destructive
                onCancel={onClose}
            />
        </FormDialog>
    );
}
