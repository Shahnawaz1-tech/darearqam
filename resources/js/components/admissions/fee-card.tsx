import { Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';
import { challan } from '@/routes/admin/admission-applications';
import { store as storeConcession } from '@/routes/admin/fees/concessions';
import { setup as feeSetup, show as showBill } from '@/routes/admin/fees';
import type { Fee } from './types';
import { isolate } from '@/components/admissions/isolate';

/** The first fee of the new student, with the madrasa's ordinary fees and challans. */
export function FeeCard({
    applicationId,
    fee,
}: {
    applicationId: number;
    fee: Fee;
}) {
    const { t, n, locale } = useI18n();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { processing, options } = useSave();
    const [due, setDue] = useState('');
    const [giving, setGiving] = useState(false);
    const rupees = (amount: number) =>
        t('applications.rupees', { amount: n(amount) });
    const today = new Date().toISOString().slice(0, 10);

    return (
        <section className={cardClass}>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-semibold">{t('applications.fee')}</h2>
                {fee.bills.length > 0 && (
                    <span
                        className={`rounded-md px-2 py-0.5 text-xs font-medium ${fee.settled ? 'bg-success-soft text-success-ink' : 'bg-warning-soft text-warning-ink'}`}
                    >
                        {t(
                            fee.settled
                                ? 'applications.feePaid'
                                : 'applications.feeOwing',
                        )}
                    </span>
                )}
            </div>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                <p>
                    {fee.concession
                        ? `${
                              fee.concession.kind === 'full'
                                  ? t('applications.concessionFull')
                                  : fee.concession.kind === 'percent'
                                    ? t('applications.concessionPercent', {
                                          value: fee.concession.value,
                                      })
                                    : t('applications.concessionAmount', {
                                          value: rupees(fee.concession.value),
                                      })
                          } · ${t(fee.concession.applies_to === 'all' ? 'applications.onAllFees' : 'applications.onMonthly')} · ${fee.concession.reason}`
                        : t('applications.noConcession')}
                </p>
                {fee.can_approve && !fee.concession && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => setGiving(true)}
                    >
                        {t('applications.giveConcession')}
                    </Button>
                )}
            </div>
            {fee.bills.length > 0 && (
                <ul className="mb-3 divide-y divide-border text-sm">
                    {fee.bills.map((bill) => (
                        <li
                            key={bill.id}
                            className="flex flex-wrap items-center justify-between gap-2 py-2"
                        >
                            <div className="min-w-0">
                                <p className="font-medium">
                                    {bill.title}{' '}
                                    <bdi className="text-muted-foreground">
                                        {bill.number}
                                    </bdi>
                                </p>
                                <p className="text-muted-foreground">
                                    {[
                                        t('applications.billAmount', {
                                            amount: rupees(bill.amount),
                                        }),
                                        t('applications.billPaid', {
                                            amount: rupees(bill.paid),
                                        }),
                                        bill.dueDate &&
                                            t('applications.billDue', {
                                                date: formatDate(
                                                    bill.dueDate,
                                                    locale,
                                                ),
                                            }),
                                        ...bill.receipts.map((receipt) =>
                                            t('applications.receipt', {
                                                number: receipt.number,
                                            }),
                                        ),
                                    ]
                                        .filter(Boolean)
                                        .map(isolate)
                                        .join(' · ')}
                                </p>
                            </div>
                            <Button asChild size="sm" variant="outline">
                                <Link href={showBill.url(bill.id)}>
                                    {t(
                                        bill.balance > 0
                                            ? 'applications.openChallanPay'
                                            : 'applications.openChallan',
                                    )}
                                </Link>
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            {fee.plan.already === 0 &&
                (fee.plan.heads.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('applications.noFeeSet')}{' '}
                        <Link
                            href={feeSetup.url()}
                            className="text-brand-ink underline"
                        >
                            {t('applications.feeSetup')}
                        </Link>
                    </p>
                ) : (
                    <form
                        className="grid gap-3 border-t border-border pt-3 text-sm"
                        onSubmit={(event: FormEvent) => {
                            event.preventDefault();
                            router.post(
                                challan.url(applicationId),
                                { due_date: due || null },
                                options(),
                            );
                        }}
                    >
                        <h3 className="font-medium">
                            {t('applications.firstChallan')}
                        </h3>
                        <ul>
                            {fee.plan.heads.map((head, index) => (
                                <li
                                    key={index}
                                    className="flex justify-between gap-3 py-1"
                                >
                                    <span>{head.name}</span>
                                    <span className="tabular-nums">
                                        {rupees(head.amount)}
                                    </span>
                                </li>
                            ))}
                            {fee.plan.off > 0 && (
                                <li className="flex justify-between gap-3 py-1 text-success-ink">
                                    <span>{t('applications.takenOff')}</span>
                                    <span className="tabular-nums">
                                        {rupees(fee.plan.off)}
                                    </span>
                                </li>
                            )}
                            <li className="flex justify-between gap-3 border-t border-border py-1 font-semibold">
                                <span>{t('applications.toPay')}</span>
                                <span className="tabular-nums">
                                    {rupees(fee.plan.total)}
                                </span>
                            </li>
                        </ul>
                        <div className="flex flex-wrap items-end gap-3">
                            <Field
                                label={t('applications.dueDate')}
                                error={errors.due_date}
                                hint={t('applications.dueDateHint')}
                                className="w-full sm:w-60"
                            >
                                <input
                                    type="date"
                                    min={today}
                                    className={inputClass}
                                    value={due}
                                    onChange={(event) =>
                                        setDue(event.target.value)
                                    }
                                />
                            </Field>
                            <Button type="submit" disabled={processing}>
                                {t('applications.makeChallan')}
                            </Button>
                        </div>
                    </form>
                ))}
            {errors.message && (
                <p role="alert" className="mt-2 text-sm text-destructive">
                    {errors.message}
                </p>
            )}
            {giving && (
                <ConcessionDialog
                    studentId={fee.student_id}
                    month={fee.month}
                    onClose={() => setGiving(false)}
                />
            )}
        </section>
    );
}

/** Less or no fee for this student, before the first challan is made. */
function ConcessionDialog({
    studentId,
    month,
    onClose,
}: {
    studentId: number;
    month: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        kind: 'full',
        value: '',
        applies_to: 'monthly',
        reason: '',
        starts_on: `${month}-01`,
        ends_on: '',
    });
    const set = (key: keyof typeof form, value: string) =>
        setForm({ ...form, [key]: value });

    return (
        <Dialog open onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {t('applications.giveConcession')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('applications.concessionText')}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-3 sm:grid-cols-2"
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        router.post(
                            storeConcession.url(),
                            {
                                ...form,
                                student_id: studentId,
                                value: form.kind === 'full' ? null : form.value,
                                ends_on: form.ends_on || null,
                            },
                            options(onClose),
                        );
                    }}
                >
                    <Field
                        label={t('applications.concessionKind')}
                        error={errors.kind}
                    >
                        <select
                            className={inputClass}
                            value={form.kind}
                            onChange={(event) =>
                                set('kind', event.target.value)
                            }
                        >
                            <option value="full">
                                {t('applications.kindFull')}
                            </option>
                            <option value="percent">
                                {t('applications.kindPercent')}
                            </option>
                            <option value="amount">
                                {t('applications.kindAmount')}
                            </option>
                        </select>
                    </Field>
                    {form.kind !== 'full' && (
                        <Field
                            label={t(
                                form.kind === 'percent'
                                    ? 'applications.percent'
                                    : 'applications.amount',
                            )}
                            error={errors.value}
                        >
                            <input
                                type="number"
                                required
                                min={1}
                                max={form.kind === 'percent' ? 100 : undefined}
                                className={inputClass}
                                value={form.value}
                                onChange={(event) =>
                                    set('value', event.target.value)
                                }
                            />
                        </Field>
                    )}
                    <Field
                        label={t('applications.comesOff')}
                        error={errors.applies_to}
                    >
                        <select
                            className={inputClass}
                            value={form.applies_to}
                            onChange={(event) =>
                                set('applies_to', event.target.value)
                            }
                        >
                            <option value="monthly">
                                {t('applications.onMonthly')}
                            </option>
                            <option value="all">
                                {t('applications.onAllFees')}
                            </option>
                        </select>
                    </Field>
                    <Field
                        label={t('applications.starts')}
                        error={errors.starts_on}
                    >
                        <input
                            type="date"
                            required
                            className={inputClass}
                            value={form.starts_on}
                            onChange={(event) =>
                                set('starts_on', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t('applications.ends')}
                        error={errors.ends_on}
                        hint={t('applications.endsHint')}
                    >
                        <input
                            type="date"
                            min={form.starts_on}
                            className={inputClass}
                            value={form.ends_on}
                            onChange={(event) =>
                                set('ends_on', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t('applications.reason')}
                        error={errors.reason ?? errors.student_id}
                        className="sm:col-span-2"
                    >
                        <input
                            required
                            minLength={5}
                            maxLength={500}
                            dir="auto"
                            className={inputClass}
                            value={form.reason}
                            onChange={(event) =>
                                set('reason', event.target.value)
                            }
                        />
                    </Field>
                    <div className="sm:col-span-2">
                        <FormButtons
                            label={t('applications.giveConcession')}
                            processing={processing}
                            onCancel={onClose}
                        />
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
