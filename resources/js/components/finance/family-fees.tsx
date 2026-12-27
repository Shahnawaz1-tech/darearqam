import { EmptyCard } from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { HowToPay, type PayAccount } from '@/components/finance/how-to-pay';
import { Money, Pill, Stat, Table } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';

export type FamilyBill = {
    id: number;
    title: string;
    amount: number;
    paid: number;
    balance: number;
    late: boolean;
    dueDate: string | null;
    receipts: { number: string; amount: number; paidOn: string }[];
};

/** What a family has to pay: the bills, how to pay them, and the receipts. */
export function FamilyFees({
    total,
    paid,
    bills,
    howToPay,
}: {
    total: number;
    paid: number;
    bills: FamilyBill[];
    howToPay: PayAccount | null;
}) {
    const { t, locale } = useI18n();
    const receipts = bills.flatMap((bill) =>
        bill.receipts.map((receipt) => ({
            ...receipt,
            id: `${bill.id}-${receipt.number}`,
            title: bill.title,
        })),
    );

    return (
        <>
            <dl className="grid gap-3 sm:grid-cols-3">
                <Stat
                    label={t('parent.feesLeft')}
                    value={<Money value={total - paid} />}
                    tone={bills.some((bill) => bill.late) ? 'bad' : 'plain'}
                />
                <Stat
                    label={t('parent.feesPaid')}
                    value={<Money value={paid} />}
                />
                <Stat
                    label={t('finance.billed')}
                    value={<Money value={total} />}
                />
            </dl>
            {howToPay && <HowToPay account={howToPay} />}
            <section className="grid min-w-0 gap-3">
                <h2 className="text-lg font-semibold">
                    {t('finance.bills.title')}
                </h2>
                {bills.length === 0 ? (
                    <EmptyCard>{t('studentHome.noFees')}</EmptyCard>
                ) : (
                    <Table
                        label={t('finance.bills.title')}
                        rows={bills}
                        columns={[
                            {
                                label: t('finance.bill'),
                                main: true,
                                cell: (bill) => <bdi>{bill.title}</bdi>,
                            },
                            {
                                label: t('finance.dueDate'),
                                cell: (bill) =>
                                    formatDate(bill.dueDate, locale),
                            },
                            {
                                label: t('finance.total'),
                                amount: true,
                                cell: (bill) => <Money value={bill.amount} />,
                            },
                            {
                                label: t('finance.paid'),
                                amount: true,
                                cell: (bill) => <Money value={bill.paid} />,
                            },
                            {
                                label: t('finance.left'),
                                amount: true,
                                cell: (bill) => <Money value={bill.balance} />,
                            },
                            {
                                label: t('finance.statusLabel'),
                                cell: (bill) =>
                                    bill.balance === 0 ? (
                                        <Pill tone="good">
                                            {t('finance.status.paid')}
                                        </Pill>
                                    ) : bill.late ? (
                                        <Pill tone="bad">
                                            {t('finance.late')}
                                        </Pill>
                                    ) : (
                                        <Pill tone="wait">
                                            {t(
                                                bill.paid > 0
                                                    ? 'finance.status.partial'
                                                    : 'finance.status.pending',
                                            )}
                                        </Pill>
                                    ),
                            },
                        ]}
                    />
                )}
            </section>
            {receipts.length > 0 && (
                <section className="grid min-w-0 gap-3">
                    <h2 className="text-lg font-semibold">
                        {t('parent.receipts')}
                    </h2>
                    <Table
                        label={t('parent.receipts')}
                        rows={receipts}
                        columns={[
                            {
                                label: t('finance.receipt'),
                                main: true,
                                cell: (receipt) => (
                                    <bdi dir="ltr">{receipt.number}</bdi>
                                ),
                            },
                            {
                                label: t('finance.bill'),
                                cell: (receipt) => <bdi>{receipt.title}</bdi>,
                            },
                            {
                                label: t('finance.paidOn'),
                                cell: (receipt) =>
                                    formatDate(receipt.paidOn, locale),
                            },
                            {
                                label: t('finance.paid'),
                                amount: true,
                                cell: (receipt) => (
                                    <Money value={receipt.amount} />
                                ),
                            },
                        ]}
                    />
                </section>
            )}
        </>
    );
}
