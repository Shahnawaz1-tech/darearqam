import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Field, type Option } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import {
    Money,
    monthName,
    today,
    useMoneySave,
} from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { print, store } from '@/routes/admin/fees/challans';

export type ChallanPlan = {
    students: number;
    total: number;
    off: number;
    already: number;
    without: number;
    withoutNames: string[];
    heads: { name: string; students: number; amount: number }[];
};

type Choice = { month: string; class_id: string; branch_id: string };

function dueDate(month: string, day: number): string {
    return `${month}-${String(day).padStart(2, '0')}`;
}

function WhoFields({
    choice,
    classes,
    branches,
    onChange,
}: {
    choice: Choice;
    classes: Option[];
    branches: Option[];
    onChange: (choice: Choice) => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const select = (
        key: 'class_id' | 'branch_id',
        label: string,
        list: Option[],
    ) => (
        <Field label={label} error={errors[key]}>
            <select
                className={inputClass}
                value={choice[key]}
                onChange={(event) =>
                    onChange({ ...choice, [key]: event.target.value })
                }
            >
                <option value="">{t('finance.all')}</option>
                {list.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </select>
        </Field>
    );

    return (
        <div className="grid gap-3 sm:grid-cols-2">
            <Field label={t('finance.month')} error={errors.month}>
                <input
                    type="month"
                    required
                    className={inputClass}
                    value={choice.month}
                    onChange={(event) =>
                        onChange({ ...choice, month: event.target.value })
                    }
                />
            </Field>
            {select('class_id', t('classwork.class'), classes)}
            {branches.length > 0 &&
                select('branch_id', t('finance.branch'), branches)}
        </div>
    );
}

export function MakeChallans({
    plan,
    dueDay,
    classes,
    branches,
    onClose,
}: {
    plan?: ChallanPlan;
    dueDay: number;
    classes: Option[];
    branches: Option[];
    onClose: () => void;
}) {
    const { t, n, locale } = useI18n();
    const { processing, options } = useMoneySave();
    const [choice, setChoice] = useState<Choice>({
        month: today().slice(0, 7),
        class_id: '',
        branch_id: '',
    });
    const [due, setDue] = useState(() => dueDate(today().slice(0, 7), dueDay));
    // Which choice the figures on screen belong to.
    const [checked, setChecked] = useState('');
    const [checking, setChecking] = useState(false);
    const current = JSON.stringify(choice);
    const fresh = plan && checked === current;

    function change(next: Choice) {
        if (next.month !== choice.month && next.month) {
            setDue(dueDate(next.month, dueDay));
        }
        setChoice(next);
    }

    function check() {
        router.reload({
            only: ['plan'],
            data: {
                plan_month: choice.month,
                plan_class: choice.class_id,
                plan_branch: choice.branch_id,
            },
            preserveUrl: true,
            onStart: () => setChecking(true),
            onSuccess: () => setChecked(current),
            onFinish: () => setChecking(false),
        });
    }

    return (
        <FormDialog
            title={t('finance.challans.make')}
            text={t('finance.challans.makeHint')}
            onClose={onClose}
            onSubmit={() =>
                fresh
                    ? router.post(
                          store.url(),
                          { ...choice, due_date: due },
                          options(onClose),
                      )
                    : check()
            }
        >
            <WhoFields
                choice={choice}
                classes={classes}
                branches={branches}
                onChange={change}
            />
            <Field label={t('finance.dueDate')}>
                <input
                    type="date"
                    className={inputClass}
                    value={due}
                    onChange={(event) => setDue(event.target.value)}
                />
            </Field>

            {fresh && (
                <div
                    className="rounded-lg border border-border p-3 text-sm"
                    aria-live="polite"
                >
                    <p className="font-semibold">
                        {t('finance.challans.will', {
                            count: n(plan.students),
                            month: monthName(choice.month, locale),
                        })}{' '}
                        <Money value={plan.total} />
                    </p>
                    {plan.heads.length > 0 && (
                        <ul className="mt-2 divide-y divide-border">
                            {plan.heads.map((head) => (
                                <li
                                    key={head.name}
                                    className="flex justify-between gap-3 py-1"
                                >
                                    <span className="break-words">
                                        <bdi>{head.name}</bdi> ({n(head.students)}
                                        )
                                    </span>
                                    <Money value={head.amount} />
                                </li>
                            ))}
                        </ul>
                    )}
                    {plan.off > 0 && (
                        <p className="mt-2">
                            {t('finance.challans.concessions')}:{' '}
                            <Money value={plan.off} />
                        </p>
                    )}
                    {plan.already > 0 && (
                        <p className="mt-1 text-muted-foreground">
                            {t('finance.challans.already', {
                                count: n(plan.already),
                            })}
                        </p>
                    )}
                    {plan.without > 0 && (
                        <p className="mt-1 text-warning-ink">
                            {t('finance.challans.without', {
                                count: n(plan.without),
                            })}{' '}
                            <bdi>{plan.withoutNames.join('، ')}</bdi>
                            {plan.without > plan.withoutNames.length && ' …'}
                        </p>
                    )}
                </div>
            )}

            <div className="flex flex-wrap justify-end gap-2 pt-2">
                <Button type="button" variant="outline" onClick={onClose}>
                    {t('classwork.cancel')}
                </Button>
                <Button
                    type="submit"
                    disabled={
                        processing ||
                        checking ||
                        Boolean(fresh && plan.students === 0)
                    }
                >
                    {processing || checking
                        ? t('classwork.loading')
                        : fresh
                          ? t('finance.challans.confirm', {
                                count: n(plan.students),
                            })
                          : t('finance.challans.check')}
                </Button>
            </div>
        </FormDialog>
    );
}

export function PrintChallans({
    month,
    classes,
    branches,
    onClose,
}: {
    month: string;
    classes: Option[];
    branches: Option[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const [choice, setChoice] = useState<Choice>({
        month: month || today().slice(0, 7),
        class_id: '',
        branch_id: '',
    });

    return (
        <FormDialog
            title={t('finance.challans.print')}
            text={t('finance.challans.printHint')}
            onClose={onClose}
            onSubmit={() => {
                const query = Object.fromEntries(
                    Object.entries(choice).filter(([, value]) => value !== ''),
                );
                window.open(print.url({ query }), '_blank');
                onClose();
            }}
        >
            <WhoFields
                choice={choice}
                classes={classes}
                branches={branches}
                onChange={setChoice}
            />
            <div className="flex flex-wrap justify-end gap-2 pt-2">
                <Button type="button" variant="outline" onClick={onClose}>
                    {t('classwork.cancel')}
                </Button>
                <Button type="submit">{t('finance.print')}</Button>
            </div>
        </FormDialog>
    );
}
