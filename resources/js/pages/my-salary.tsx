import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { EmptyCard } from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Money, Table, monthName } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { print } from '@/routes/my/salary';

type Slip = {
    id: number;
    number: string;
    month: string;
    basic: number;
    additions: number;
    deductions: number;
    net: number;
    paidOn: string | null;
};

export default function MySalary({ slips }: { slips: Slip[] }) {
    const { t, locale } = useI18n();

    return (
        <AdminPageContent>
            <Head title={t('finance.mySalary.title')} />
            <AdminPageHeader
                title={t('finance.mySalary.title')}
                description={t('finance.mySalary.description')}
            />
            {slips.length === 0 ? (
                <EmptyCard>{t('finance.mySalary.none')}</EmptyCard>
            ) : (
                <Table
                    label={t('finance.mySalary.title')}
                    rows={slips}
                    columns={[
                        {
                            label: t('finance.month'),
                            main: true,
                            cell: (slip) => monthName(slip.month, locale),
                        },
                        {
                            label: t('finance.salaries.salary'),
                            amount: true,
                            cell: (slip) => <Money value={slip.basic} />,
                        },
                        {
                            label: t('finance.salaries.additions'),
                            amount: true,
                            cell: (slip) => <Money value={slip.additions} />,
                        },
                        {
                            label: t('finance.salaries.deductions'),
                            amount: true,
                            cell: (slip) => <Money value={slip.deductions} />,
                        },
                        {
                            label: t('finance.salaries.net'),
                            amount: true,
                            cell: (slip) => (
                                <Money
                                    value={slip.net}
                                    className="font-semibold"
                                />
                            ),
                        },
                        {
                            label: t('finance.paidOn'),
                            cell: (slip) => formatDate(slip.paidOn, locale),
                        },
                    ]}
                    actions={(slip) => (
                        <Button asChild size="sm" variant="outline">
                            <a
                                href={print.url(slip.id)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer className="size-4" />
                                {t('finance.print')}
                            </a>
                        </Button>
                    )}
                />
            )}
        </AdminPageContent>
    );
}
