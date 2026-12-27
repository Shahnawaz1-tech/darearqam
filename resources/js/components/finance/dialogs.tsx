import { router, usePage } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Field, FormButtons } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import {
    AmountInput,
    MethodSelect,
    newKey,
    today,
    useMoney,
    useMoneySave,
} from '@/components/finance/shared';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

export function useErrors(): Record<string, string> {
    return usePage().props.errors as Record<string, string>;
}

/** For closing a form, when another one on the page would show the same errors. */
export function useForgetErrors(): () => void {
    const errors = useErrors();

    return () => {
        if (Object.keys(errors).length > 0) router.replaceProp('errors', {});
    };
}

export function FormDialog({
    title,
    text,
    wide = false,
    children,
    onClose,
    onSubmit,
}: {
    title: string;
    text?: string;
    /** For a form with parts of its own. */
    wide?: boolean;
    children: ReactNode;
    onClose: () => void;
    onSubmit: () => void;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                className={`max-h-[90svh] overflow-y-auto ${wide ? 'sm:max-w-2xl' : ''}`}
            >
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription className={text ? '' : 'sr-only'}>
                        {text ?? title}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-3"
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        onSubmit();
                    }}
                >
                    {children}
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Take a payment, for one bill or for everything a student owes. */
export function PaymentDialog({
    url,
    name,
    owed,
    oldestFirst = false,
    onClose,
}: {
    url: string;
    name: string;
    owed: number;
    oldestFirst?: boolean;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const money = useMoney();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        amount: String(owed),
        paid_at: today(),
        method: 'cash',
        reference: '',
        note: '',
        request_key: newKey(),
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('finance.takePayment')}
            text={t(
                oldestFirst
                    ? 'finance.takePaymentAll'
                    : 'finance.takePaymentOne',
                { name, amount: money(owed) },
            )}
            onClose={onClose}
            onSubmit={() => router.post(url, form, options(onClose))}
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('finance.amount')} error={errors.amount}>
                    <AmountInput
                        value={form.amount}
                        max={owed}
                        invalid={Boolean(errors.amount)}
                        onChange={(amount) => set({ amount })}
                    />
                </Field>
                <Field label={t('finance.paidOn')} error={errors.paid_at}>
                    <input
                        type="date"
                        required
                        max={today()}
                        className={inputClass}
                        value={form.paid_at}
                        onChange={(event) =>
                            set({ paid_at: event.target.value })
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
                    label={t('finance.reference')}
                    error={errors.reference}
                    hint={t('finance.referenceHint')}
                >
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
            <Field label={t('finance.note')} error={errors.note}>
                <input
                    className={inputClass}
                    maxLength={500}
                    value={form.note}
                    onChange={(event) => set({ note: event.target.value })}
                />
            </Field>
            <FormButtons
                label={t('finance.savePayment')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

/** An amount and the reason for it: a reversal, or money taken off a bill. */
export function AmountReasonDialog({
    url,
    title,
    text,
    action,
    max,
    amount = '',
    destructive = false,
    onClose,
}: {
    url: string;
    title: string;
    text: string;
    action: string;
    max: number;
    amount?: string;
    destructive?: boolean;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        amount,
        reason: '',
        request_key: newKey(),
    });

    return (
        <FormDialog
            title={title}
            text={text}
            onClose={onClose}
            onSubmit={() => router.post(url, form, options(onClose))}
        >
            <Field label={t('finance.amount')} error={errors.amount}>
                <AmountInput
                    value={form.amount}
                    max={max}
                    invalid={Boolean(errors.amount)}
                    onChange={(value) => setForm({ ...form, amount: value })}
                />
            </Field>
            <Field label={t('finance.reason')} error={errors.reason}>
                <textarea
                    className={`${inputClass} h-20 py-2`}
                    required
                    minLength={5}
                    maxLength={255}
                    value={form.reason}
                    onChange={(event) =>
                        setForm({ ...form, reason: event.target.value })
                    }
                />
            </Field>
            <FormButtons
                label={action}
                processing={processing}
                destructive={destructive}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

/** Cancel something, with the reason that stays in the history. */
export function CancelDialog({
    url,
    title,
    text,
    action,
    onClose,
    onDone,
}: {
    url: string;
    title: string;
    text: string;
    action: string;
    onClose: () => void;
    /** What comes after it worked, such as entering it again. */
    onDone?: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [reason, setReason] = useState('');

    return (
        <FormDialog
            title={title}
            text={text}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    url,
                    { reason },
                    options(() => {
                        onClose();
                        onDone?.();
                    }),
                )
            }
        >
            <Field label={t('finance.reason')} error={errors.reason}>
                <textarea
                    className={`${inputClass} h-20 py-2`}
                    required
                    minLength={5}
                    maxLength={255}
                    value={reason}
                    onChange={(event) => setReason(event.target.value)}
                />
            </Field>
            <FormButtons
                label={action}
                processing={processing}
                destructive
                onCancel={onClose}
            />
        </FormDialog>
    );
}
