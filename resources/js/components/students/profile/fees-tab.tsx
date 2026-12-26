import { Link } from '@inertiajs/react';
import { Printer, ReceiptText, Wallet } from 'lucide-react';
import { useState } from 'react';
import { formatDate } from '@/components/exams/shared';
import { PaymentDialog } from '@/components/finance/dialogs';
import {
    BillPill,
    Money,
    Pill,
    Stat,
    Stats,
    Table,
} from '@/components/finance/shared';
import { Nothing, Section } from '@/components/students/profile/shared';
import type { Can, Fees, Student } from '@/components/students/profile/types';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { show as showBill } from '@/routes/admin/fees';
import { store as pay } from '@/routes/admin/fees/students/payments';

export function FeesTab({
    student,
    fees: { totals, bills, payments },
    can,
}: {
    student: Student;
    fees: Fees;
    can: Can;
}) {
    const { t, n, locale } = useI18n();
    const [isPaying, setIsPaying] = useState(false);

    return (
        <div className="grid gap-5">
            <Stats>
                <Stat
                    label={t('finance.left')}
                    value={<Money value={totals.owed} />}
                    hint={
                        totals.next &&
                        t('studentProfile.nextDue', {
                            date: formatDate(totals.next.due, locale),
                        })
                    }
                    tone={
                        totals.late > 0
                            ? 'bad'
                            : totals.owed === 0 && totals.billed > 0
                              ? 'good'
                              : 'plain'
                    }
                />
                <Stat
                    label={t('finance.late')}
                    value={<Money value={totals.late_amount} />}
                    hint={
                        totals.late > 0 &&
                        t('finance.lateBills', { count: n(totals.late) })
                    }
                    tone={totals.late > 0 ? 'bad' : 'plain'}
                />
                <Stat
                    label={t('finance.paid')}
                    value={<Money value={totals.paid} />}
                />
                <Stat
                    label={t('studentProfile.billed')}
                    value={<Money value={totals.billed} />}
                />
            </Stats>

            <Section
                title={t('finance.bills.title')}
                icon={Wallet}
                actions={
                    can.fees &&
                    totals.owed > 0 && (
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => setIsPaying(true)}
                        >
                            <Wallet aria-hidden="true" />
                            {t('finance.takePayment')}
                        </Button>
                    )
                }
            >
                {bills.length === 0 ? (
                    <Nothing icon={Wallet} title={t('finance.bills.empty')} />
                ) : (
                    <Table
                        label={t('finance.bills.title')}
                        rows={bills}
                        faded={(bill) =>
                            bill.status === 'cancelled' ||
                            bill.status === 'waived'
                        }
                        columns={[
                            {
                                label: t('studentProfile.bill'),
                                main: true,
                                cell: (bill) => (
                                    <>
                                        <bdi className="block font-medium break-words">
                                            {bill.title}
                                        </bdi>
                                        <bdi
                                            dir="ltr"
                                            className="text-xs font-normal text-muted-foreground"
                                        >
                                            {bill.number}
                                        </bdi>
                                    </>
                                ),
                            },
                            {
                                label: t('finance.dueDate'),
                                cell: (bill) => formatDate(bill.due, locale),
                            },
                            {
                                label: t('finance.total'),
                                amount: true,
                                cell: (bill) => <Money value={bill.total} />,
                            },
                            {
                                label: t('finance.paid'),
                                amount: true,
                                cell: (bill) => <Money value={bill.paid} />,
                            },
                            {
                                label: t('finance.left'),
                                amount: true,
                                cell: (bill) => (
                                    <Money
                                        value={bill.left}
                                        className="font-semibold"
                                    />
                                ),
                            },
                            {
                                label: t('finance.statusLabel'),
                                cell: (bill) => (
                                    <BillPill
                                        status={bill.status}
                                        late={bill.late}
                                    />
                                ),
                            },
                        ]}
                        actions={(bill) => (
                            <Button asChild size="sm" variant="outline">
                                <Link
                                    href={showBill.url(bill.id)}
                                    aria-label={`${t('finance.open')}: ${bill.title}`}
                                >
                                    {t('finance.open')}
                                </Link>
                            </Button>
                        )}
                    />
                )}
            </Section>

            <Section title={t('studentProfile.payments')} icon={ReceiptText}>
                {payments.length === 0 ? (
                    <Nothing
                        icon={ReceiptText}
                        title={t('studentProfile.noPayments')}
                    />
                ) : (
                    <Table
                        label={t('studentProfile.payments')}
                        rows={payments}
                        faded={(payment) => payment.reversed >= payment.amount}
                        columns={[
                            {
                                label: t('finance.receipt'),
                                main: true,
                                cell: (payment) => (
                                    <>
                                        <bdi
                                            dir="ltr"
                                            className="block font-medium"
                                        >
                                            {payment.receipt}
                                        </bdi>
                                        {payment.bill && (
                                            <bdi className="text-xs font-normal break-words text-muted-foreground">
                                                {payment.bill}
                                            </bdi>
                                        )}
                                    </>
                                ),
                            },
                            {
                                label: t('finance.paidOn'),
                                cell: (payment) =>
                                    formatDate(payment.on, locale),
                            },
                            {
                                label: t('finance.method'),
                                cell: (payment) =>
                                    t(`finance.method.${payment.method}`),
                            },
                            {
                                label: t('studentProfile.amount'),
                                amount: true,
                                cell: (payment) => (
                                    <span className="inline-flex flex-wrap items-center justify-end gap-2">
                                        <Money
                                            value={payment.amount}
                                            className="font-semibold"
                                        />
                                        {payment.reversed > 0 && (
                                            <Pill tone="bad">
                                                {t('studentProfile.reversed')}:{' '}
                                                <Money
                                                    value={payment.reversed}
                                                />
                                            </Pill>
                                        )}
                                    </span>
                                ),
                            },
                        ]}
                        actions={(payment) => (
                            <Button asChild size="sm" variant="outline">
                                <a
                                    href={payment.print}
                                    target="_blank"
                                    rel="noopener"
                                    aria-label={`${t('finance.print')}: ${payment.receipt}`}
                                >
                                    <Printer aria-hidden="true" />
                                    {t('finance.print')}
                                </a>
                            </Button>
                        )}
                    />
                )}
            </Section>

            {isPaying && (
                <PaymentDialog
                    url={pay.url(student.id)}
                    name={student.name}
                    owed={totals.owed}
                    oldestFirst
                    onClose={() => setIsPaying(false)}
                />
            )}
        </div>
    );
}
