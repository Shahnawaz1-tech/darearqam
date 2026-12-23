import { Head, router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import {
    ConfirmDialog,
    EmptyCard,
    Field,
    FormButtons,
    useSave,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { PlatformPage } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';
import {
    destroy,
    settings as rules,
    store,
    update,
} from '@/routes/platform/plans';

type Plan = {
    id: number;
    name: string;
    description: string | null;
    student_limit: number | null;
    monthly_price: string | null;
    is_active: boolean;
    madrasas: number;
};

type Props = {
    plans: Plan[];
    settings: {
        trial_days: number;
        grace_days: number;
        trial_student_limit: number | null;
    };
};

export default function Plans({ plans, settings }: Props) {
    const { t } = useI18n();
    const { processing, options } = useSave();
    const [editing, setEditing] = useState<Plan | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Plan | null>(null);

    return (
        <>
            <Head title={t('nav.plans')} />
            <PlatformPage
                title={t('nav.plans')}
                description={t('platform.plans.description')}
                action={
                    <Button onClick={() => setEditing('new')}>
                        <Plus className="size-4" aria-hidden="true" />
                        {t('platform.plans.add')}
                    </Button>
                }
            >
                {plans.length === 0 ? (
                    <EmptyCard>{t('platform.plans.empty')}</EmptyCard>
                ) : (
                    <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {plans.map((plan) => (
                            <li key={plan.id} className={cardClass}>
                                <h2 className="flex items-start justify-between gap-2 font-semibold">
                                    <span className="min-w-0 break-words">
                                        {plan.name}
                                    </span>
                                    {!plan.is_active && (
                                        <span className="rounded-md bg-muted px-2 py-0.5 text-xs text-muted-foreground">
                                            {t('platform.plans.inactive')}
                                        </span>
                                    )}
                                </h2>
                                {plan.description && (
                                    <p className="mt-1 text-sm break-words text-muted-foreground">
                                        {plan.description}
                                    </p>
                                )}
                                <ul className="mt-3 grid gap-1 text-sm">
                                    <li>
                                        {plan.student_limit === null
                                            ? t('platform.plans.noLimit')
                                            : t('platform.plans.limit', {
                                                  count: plan.student_limit,
                                              })}
                                    </li>
                                    {plan.monthly_price !== null && (
                                        <li>
                                            {t('platform.plans.price', {
                                                amount: Number(
                                                    plan.monthly_price,
                                                ).toLocaleString('en-PK'),
                                            })}
                                        </li>
                                    )}
                                    <li className="text-muted-foreground">
                                        {t('platform.plans.used', {
                                            count: plan.madrasas,
                                        })}
                                    </li>
                                </ul>
                                <div className="mt-4 flex flex-wrap gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setEditing(plan)}
                                    >
                                        {t('platform.plans.edit')}
                                    </Button>
                                    {plan.madrasas === 0 && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            className="text-danger-ink"
                                            onClick={() => setDeleting(plan)}
                                        >
                                            {t('platform.plans.delete')}
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                <TrialRules settings={settings} />
            </PlatformPage>

            {editing && (
                <PlanDialog
                    plan={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
            {deleting && (
                <ConfirmDialog
                    title={t('platform.plans.delete')}
                    text={t('platform.plans.deleteText', {
                        name: deleting.name,
                    })}
                    action={t('platform.plans.delete')}
                    processing={processing}
                    onConfirm={() =>
                        router.delete(
                            destroy.url(deleting.id),
                            options(() => setDeleting(null)),
                        )
                    }
                    onClose={() => setDeleting(null)}
                />
            )}
        </>
    );
}

function PlanDialog({
    plan,
    onClose,
}: {
    plan: Plan | null;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { options } = useSave();
    const form = useForm({
        name: plan?.name ?? '',
        description: plan?.description ?? '',
        student_limit: plan?.student_limit?.toString() ?? '',
        monthly_price: plan?.monthly_price ?? '',
        is_active: plan?.is_active ?? true,
    });

    function save(event: FormEvent) {
        event.preventDefault();
        if (plan) form.patch(update.url(plan.id), options(onClose));
        else form.post(store.url(), options(onClose));
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {t(plan ? 'platform.plans.edit' : 'platform.plans.add')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('platform.plans.formHint')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={save} className="grid gap-3">
                    <Field
                        label={t('platform.plans.name')}
                        error={form.errors.name}
                    >
                        <input
                            required
                            maxLength={100}
                            className={inputClass}
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t('platform.plans.about')}
                        error={form.errors.description}
                    >
                        <textarea
                            maxLength={500}
                            className={`${inputClass} h-20 py-2`}
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                        />
                    </Field>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field
                            label={t('platform.plans.limitLabel')}
                            hint={t('platform.plans.limitHint')}
                            error={form.errors.student_limit}
                        >
                            <input
                                type="number"
                                min={1}
                                inputMode="numeric"
                                className={inputClass}
                                value={form.data.student_limit}
                                onChange={(event) =>
                                    form.setData(
                                        'student_limit',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label={t('platform.plans.priceLabel')}
                            hint={t('platform.plans.priceHint')}
                            error={form.errors.monthly_price}
                        >
                            <input
                                type="number"
                                min={0}
                                step="0.01"
                                inputMode="decimal"
                                className={inputClass}
                                value={form.data.monthly_price}
                                onChange={(event) =>
                                    form.setData(
                                        'monthly_price',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                    </div>
                    <label className="flex items-center gap-2 text-sm font-medium">
                        <input
                            type="checkbox"
                            className="size-4"
                            checked={form.data.is_active}
                            onChange={(event) =>
                                form.setData('is_active', event.target.checked)
                            }
                        />
                        {t('platform.plans.canChoose')}
                    </label>
                    <FormButtons
                        label={t('common.save')}
                        processing={form.processing}
                        onCancel={onClose}
                    />
                </form>
            </DialogContent>
        </Dialog>
    );
}

function TrialRules({ settings }: Pick<Props, 'settings'>) {
    const { t } = useI18n();
    const { options } = useSave();
    const form = useForm({
        trial_days: settings.trial_days.toString(),
        grace_days: settings.grace_days.toString(),
        trial_student_limit: settings.trial_student_limit?.toString() ?? '',
    });
    const fields = [
        ['trial_days', 'platform.rules.trialDays', 1],
        ['grace_days', 'platform.rules.graceDays', 0],
        ['trial_student_limit', 'platform.rules.trialLimit', 1],
    ] as const;

    function save(event: FormEvent) {
        event.preventDefault();
        form.put(rules.url(), {
            ...options(),
            onSuccess: (page) => {
                options().onSuccess(page);
                form.setDefaults();
            },
        });
    }

    return (
        <section className={cardClass}>
            <h2 className="font-semibold">{t('platform.rules.title')}</h2>
            <p className="mt-1 text-sm text-muted-foreground">
                {t('platform.rules.body')}
            </p>
            <form onSubmit={save} className="mt-3 grid gap-3 sm:grid-cols-3">
                {fields.map(([name, label, min]) => (
                    <Field
                        key={name}
                        label={t(label)}
                        error={form.errors[name]}
                    >
                        <input
                            type="number"
                            min={min}
                            inputMode="numeric"
                            required={name !== 'trial_student_limit'}
                            className={inputClass}
                            value={form.data[name]}
                            onChange={(event) =>
                                form.setData(name, event.target.value)
                            }
                        />
                    </Field>
                ))}
                <div className="sm:col-span-3">
                    <Button disabled={form.processing || !form.isDirty}>
                        {t('common.save')}
                    </Button>
                </div>
            </form>
        </section>
    );
}
