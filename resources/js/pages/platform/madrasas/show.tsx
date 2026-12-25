import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import {
    ConfirmDialog,
    Field,
    formatDateTime,
    Pager,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { Money, Panel } from '@/components/finance/shared';
import InputError from '@/components/input-error';
import {
    PaymentForm,
    PaymentTable,
    type PlanPayment,
} from '@/components/platform/payments';
import type { MadrasaSummary } from '@/components/platform/shared';
import {
    PlatformPage,
    StateBadge,
    usePlanName,
} from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { index, status, subscription } from '@/routes/platform/madrasas';

type Action = 'approve' | 'reject' | 'suspend' | 'reactivate';
type Usage = 'students' | 'staff' | 'parents' | 'branches';

type Props = {
    madrasa: MadrasaSummary & {
        reason: string | null;
        email: string | null;
        phone: string | null;
        plan_id: number | null;
        student_limit_override: number | null;
        applied_on: string | null;
        approved_on: string | null;
    };
    usage: Record<Usage, number>;
    owners: {
        name: string;
        email: string;
        phone: string | null;
        verified: boolean;
    }[];
    plans: {
        id: number;
        name: string;
        student_limit: number | null;
        monthly_price: string | null;
    }[];
    trialDays: number;
    paid: number;
    payments: Paginated<PlanPayment>;
    history: {
        id: number;
        action: string;
        note: string | null;
        changes: Record<string, [unknown, unknown]>;
        by: string | null;
        at: string | null;
    }[];
};

const ACTIONS: Record<MadrasaSummary['status'], Action[]> = {
    pending: ['approve', 'reject'],
    active: ['suspend'],
    suspended: ['reactivate'],
    rejected: ['approve'],
};

export default function MadrasaDetail({
    madrasa,
    usage,
    owners,
    plans,
    trialDays,
    paid,
    payments,
    history,
}: Props) {
    const { t, locale } = useI18n();
    const planName = usePlanName();
    const { processing, options } = useSave();
    const [asking, setAsking] = useState<Action | null>(null);
    const [paying, setPaying] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const needsReason = asking === 'reject' || asking === 'suspend';
    const decided =
        madrasa.status === 'active' || madrasa.status === 'suspended';

    function run(action: Action, reason = '') {
        const base = options(() => setAsking(null));
        setErrors({});
        router.patch(
            status.url(madrasa.id),
            { action, reason },
            {
                ...base,
                onError: (failed) => {
                    setErrors(failed);
                    if (failed.action) setAsking(null);
                },
            },
        );
    }

    function shown(key: string, value: unknown): string {
        if (key === 'trial') return t(value ? 'platform.yes' : 'platform.no');
        if (value === null || value === '') return t('platform.none');
        if (key === 'access_ends_on') return formatDate(String(value), locale);

        return String(value);
    }

    return (
        <>
            <Head title={madrasa.name} />
            <PlatformPage
                title={madrasa.name}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <StateBadge state={madrasa.state} />
                        {madrasa.city}
                    </span>
                }
                action={
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={index()}>
                                <ArrowLeft
                                    className="size-4 rtl:rotate-180"
                                    aria-hidden="true"
                                />
                                {t('nav.madrasas')}
                            </Link>
                        </Button>
                        {ACTIONS[madrasa.status].map((action) => (
                            <Button
                                key={action}
                                variant={
                                    action === 'reject' || action === 'suspend'
                                        ? 'destructive'
                                        : 'default'
                                }
                                disabled={processing}
                                onClick={() => {
                                    setErrors({});
                                    setAsking(action);
                                }}
                            >
                                {t(
                                    `platform.action.${action}` as TranslationKey,
                                )}
                            </Button>
                        ))}
                    </div>
                }
            >
                <InputError message={errors.action} />
                {madrasa.reason && (
                    <p className="rounded-xl border border-danger-border bg-danger-soft p-3 text-sm break-words text-danger-ink">
                        {t('auth.closed.reason', { reason: madrasa.reason })}
                    </p>
                )}

                <ul className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {(Object.keys(usage) as Usage[]).map((key) => (
                        <li key={key} className={cardClass}>
                            <bdi dir="ltr" className="text-2xl font-bold">
                                {usage[key]}
                                {key === 'students' &&
                                    madrasa.student_limit !== null &&
                                    ` / ${madrasa.student_limit}`}
                            </bdi>
                            <p className="text-sm text-muted-foreground">
                                {t(`platform.usage.${key}` as TranslationKey)}
                            </p>
                        </li>
                    ))}
                </ul>

                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <section className={cardClass}>
                        <h2 className="font-semibold">
                            {t('platform.contact')}
                        </h2>
                        {owners.length === 0 && (
                            <p className="mt-2 text-sm text-muted-foreground">
                                {t('platform.noOwner')}
                            </p>
                        )}
                        <ul className="mt-2 grid gap-3 text-sm">
                            {owners.map((owner) => (
                                <li key={owner.email} className="break-words">
                                    <p className="font-medium">{owner.name}</p>
                                    <p>
                                        <a
                                            href={`mailto:${owner.email}`}
                                            className="text-brand-ink underline"
                                        >
                                            <bdi>{owner.email}</bdi>
                                        </a>{' '}
                                        <span className="text-xs text-muted-foreground">
                                            {t(
                                                owner.verified
                                                    ? 'platform.emailConfirmed'
                                                    : 'platform.emailNotConfirmed',
                                            )}
                                        </span>
                                    </p>
                                    {owner.phone && (
                                        <a
                                            href={`tel:${owner.phone}`}
                                            className="text-brand-ink underline"
                                        >
                                            <bdi dir="ltr">{owner.phone}</bdi>
                                        </a>
                                    )}
                                </li>
                            ))}
                        </ul>
                        <dl className="mt-4 grid grid-cols-2 gap-3 border-t border-border pt-3 text-sm">
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    {t('platform.appliedOn')}
                                </dt>
                                <dd>
                                    {formatDate(madrasa.applied_on, locale)}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    {t('platform.approvedOn')}
                                </dt>
                                <dd>
                                    {formatDate(madrasa.approved_on, locale)}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    {decided && (
                        <SubscriptionForm
                            key={`${madrasa.plan_id}-${madrasa.ends_on}-${madrasa.student_limit_override}`}
                            madrasa={madrasa}
                            plans={plans}
                            current={planName(madrasa)}
                        />
                    )}
                </div>

                {decided && (
                    <Panel
                        title={t('platform.payments.title')}
                        actions={
                            <Button onClick={() => setPaying(true)}>
                                <Plus className="size-4" aria-hidden="true" />
                                {t('platform.payments.add')}
                            </Button>
                        }
                    >
                        {payments.data.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('platform.payments.empty')}
                            </p>
                        ) : (
                            <>
                                <p className="text-sm">
                                    {t('platform.payments.received')}:{' '}
                                    <Money
                                        value={paid}
                                        className="font-semibold"
                                    />
                                </p>
                                <PaymentTable rows={payments.data} />
                                <Pager links={payments.links} />
                            </>
                        )}
                    </Panel>
                )}

                <section className={cardClass}>
                    <h2 className="font-semibold">{t('platform.history')}</h2>
                    {history.length === 0 && (
                        <p className="mt-2 text-sm text-muted-foreground">
                            {t('platform.noHistory')}
                        </p>
                    )}
                    <ol className="mt-2 divide-y divide-border">
                        {history.map((entry) => (
                            <li key={entry.id} className="py-3 text-sm">
                                <p className="font-medium">
                                    {t(
                                        `platform.log.${entry.action}` as TranslationKey,
                                    )}
                                </p>
                                {Object.entries(entry.changes).map(
                                    ([key, [before, after]]) => (
                                        <p key={key}>
                                            {t('platform.changed', {
                                                field: t(
                                                    `platform.field.${key}` as TranslationKey,
                                                ),
                                                before: shown(key, before),
                                                after: shown(key, after),
                                            })}
                                        </p>
                                    ),
                                )}
                                {entry.note && (
                                    <p className="break-words">{entry.note}</p>
                                )}
                                <p className="text-xs text-muted-foreground">
                                    {entry.by ?? t('platform.removedUser')}
                                    {entry.at &&
                                        ` · ${formatDateTime(entry.at, locale)}`}
                                </p>
                            </li>
                        ))}
                    </ol>
                </section>
            </PlatformPage>

            {paying && (
                <PaymentForm
                    madrasa={madrasa}
                    price={
                        plans.find((plan) => plan.id === madrasa.plan_id)
                            ?.monthly_price ?? null
                    }
                    onClose={() => setPaying(false)}
                />
            )}
            {asking && needsReason && (
                <ReasonDialog
                    open
                    title={t(`platform.action.${asking}` as TranslationKey)}
                    description={t(
                        `platform.confirm.${asking}` as TranslationKey,
                    )}
                    confirmLabel={t(
                        `platform.action.${asking}` as TranslationKey,
                    )}
                    error={errors.reason}
                    processing={processing}
                    onClose={() => setAsking(null)}
                    onConfirm={(reason) => run(asking, reason)}
                />
            )}
            {asking && !needsReason && (
                <ConfirmDialog
                    title={t(`platform.action.${asking}` as TranslationKey)}
                    text={t(`platform.confirm.${asking}` as TranslationKey, {
                        count: trialDays,
                    })}
                    action={t(`platform.action.${asking}` as TranslationKey)}
                    processing={processing}
                    destructive={false}
                    onConfirm={() => run(asking)}
                    onClose={() => setAsking(null)}
                />
            )}
        </>
    );
}

function SubscriptionForm({
    madrasa,
    plans,
    current,
}: Pick<Props, 'madrasa' | 'plans'> & { current: string }) {
    const { t } = useI18n();
    const { options } = useSave();
    const form = useForm({
        plan_id: madrasa.plan_id?.toString() ?? '',
        access_ends_on: madrasa.ends_on ?? '',
        student_limit_override:
            madrasa.student_limit_override?.toString() ?? '',
        note: '',
    });

    function save(event: FormEvent) {
        event.preventDefault();
        form.put(
            subscription.url(madrasa.id),
            options(() => form.setData('note', '')),
        );
    }

    return (
        <section className={cardClass}>
            <h2 className="font-semibold">{t('platform.plan')}</h2>
            <p className="mt-1 text-sm text-muted-foreground">
                {t('platform.currentPlan', { plan: current })}
            </p>
            <form onSubmit={save} className="mt-3 grid gap-3 sm:grid-cols-2">
                <Field label={t('platform.plan')} error={form.errors.plan_id}>
                    <select
                        className={inputClass}
                        value={form.data.plan_id}
                        onChange={(event) =>
                            form.setData('plan_id', event.target.value)
                        }
                    >
                        <option value="">
                            {t(
                                madrasa.trial
                                    ? 'platform.trial'
                                    : 'platform.noPlan',
                            )}
                        </option>
                        {plans.map((plan) => (
                            <option key={plan.id} value={plan.id}>
                                {plan.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    label={t('platform.endsOn')}
                    hint={t('platform.endsOnHint')}
                    error={form.errors.access_ends_on}
                >
                    <input
                        type="date"
                        className={inputClass}
                        value={form.data.access_ends_on}
                        onChange={(event) =>
                            form.setData('access_ends_on', event.target.value)
                        }
                    />
                </Field>
                <Field
                    label={t('platform.ownLimit')}
                    hint={t('platform.ownLimitHint')}
                    error={form.errors.student_limit_override}
                >
                    <input
                        type="number"
                        min={1}
                        inputMode="numeric"
                        className={inputClass}
                        value={form.data.student_limit_override}
                        onChange={(event) =>
                            form.setData(
                                'student_limit_override',
                                event.target.value,
                            )
                        }
                    />
                </Field>
                <Field
                    label={t('platform.note')}
                    hint={t('platform.noteHint')}
                    error={form.errors.note}
                >
                    <input
                        maxLength={500}
                        className={inputClass}
                        value={form.data.note}
                        onChange={(event) =>
                            form.setData('note', event.target.value)
                        }
                    />
                </Field>
                <div className="sm:col-span-2">
                    <Button disabled={form.processing || !form.isDirty}>
                        {form.processing
                            ? t('classwork.saving')
                            : t('common.save')}
                    </Button>
                </div>
            </form>
        </section>
    );
}
