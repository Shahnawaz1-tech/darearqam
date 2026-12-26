import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Field, FormButtons, type Option } from '@/components/classwork/shared';
import {
    StudentPicker,
    type StudentChoice,
} from '@/components/classwork/student-picker';
import { inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import {
    AmountInput,
    useMoneySave,
    type BillStatus,
} from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';
import { store, update } from '@/routes/admin/fees';

export type BillRow = {
    id: number;
    number: string;
    title: string;
    month: string | null;
    dueDate: string | null;
    subtotal: number;
    total: number;
    paid: number;
    balance: number;
    status: BillStatus;
    late: boolean;
    /** Made from the fee setup, so the amount follows from there. */
    fixedAmount: boolean;
    note: string | null;
    student: {
        id: number;
        name: string;
        father: string | null;
        number: string | null;
        class: string | null;
    } | null;
};

/** One bill for one student, outside the monthly challans. */
export function AddBill({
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
        title: '',
        amount: '',
        due_date: '',
        month: '',
        note: '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t('finance.bills.add')}
            text={t('finance.bills.addHint')}
            onClose={onClose}
            onSubmit={() => router.post(store.url(), form, options(onClose))}
        >
            <StudentPicker
                classes={classes}
                students={students}
                value={form.student_id}
                error={errors.student_id}
                onChange={(student_id) => set({ student_id })}
            />
            <Field label={t('finance.bills.what')} error={errors.title}>
                <input
                    className={inputClass}
                    required
                    maxLength={100}
                    placeholder={t('finance.bills.whatHint')}
                    value={form.title}
                    onChange={(event) => set({ title: event.target.value })}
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
                <Field label={t('finance.dueDate')} error={errors.due_date}>
                    <input
                        type="date"
                        className={inputClass}
                        value={form.due_date}
                        onChange={(event) =>
                            set({ due_date: event.target.value })
                        }
                    />
                </Field>
            </div>
            <Field
                label={t('finance.bills.forMonth')}
                hint={t('finance.bills.forMonthHint')}
                error={errors.month}
            >
                <input
                    type="month"
                    className={inputClass}
                    value={form.month}
                    onChange={(event) => set({ month: event.target.value })}
                />
            </Field>
            <Field label={t('finance.note')} error={errors.note}>
                <input
                    className={inputClass}
                    maxLength={500}
                    value={form.note}
                    onChange={(event) => set({ note: event.target.value })}
                />
            </Field>
            <FormButtons
                label={t('finance.bills.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}

/** The wording and dates; the amount only for who may approve it. */
export function CorrectBill({
    bill,
    canApprove,
    onClose,
}: {
    bill: BillRow;
    canApprove: boolean;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useMoneySave();
    const [form, setForm] = useState({
        title: bill.title,
        amount: String(bill.subtotal),
        due_date: bill.dueDate ?? '',
        note: bill.note ?? '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const locked = !canApprove || bill.fixedAmount;

    return (
        <FormDialog
            title={t('finance.bills.correct')}
            onClose={onClose}
            onSubmit={() =>
                router.patch(update.url(bill.id), form, options(onClose))
            }
        >
            <Field label={t('finance.bills.what')} error={errors.title}>
                <input
                    className={inputClass}
                    required
                    maxLength={100}
                    value={form.title}
                    onChange={(event) => set({ title: event.target.value })}
                />
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field
                    label={t('finance.amount')}
                    error={errors.amount}
                    hint={
                        locked
                            ? t(
                                  bill.fixedAmount
                                      ? 'finance.bills.amountFixed'
                                      : 'finance.bills.amountLocked',
                              )
                            : undefined
                    }
                >
                    {locked ? (
                        <input
                            className={inputClass}
                            readOnly
                            disabled
                            value={form.amount}
                        />
                    ) : (
                        <AmountInput
                            value={form.amount}
                            invalid={Boolean(errors.amount)}
                            onChange={(amount) => set({ amount })}
                        />
                    )}
                </Field>
                <Field label={t('finance.dueDate')} error={errors.due_date}>
                    <input
                        type="date"
                        className={inputClass}
                        value={form.due_date}
                        onChange={(event) =>
                            set({ due_date: event.target.value })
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
                label={t('finance.saveChanges')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
