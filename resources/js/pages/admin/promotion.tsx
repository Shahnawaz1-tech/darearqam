import { Head, Link } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import {
    AcademicPage,
    KindPill,
    linkClass,
    placeText,
} from '@/components/academics/shared';
import type { Placement } from '@/components/academics/types';
import { cardClass, formatDate } from '@/components/exams/shared';
import { Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { index } from '@/routes/admin/promotions';
import { show as showStudent } from '@/routes/admin/students';

/** What one promotion did, for as long as the records are kept. */
export default function PromotionPage({ rows }: { rows: Placement[] }) {
    const { t, n, locale } = useI18n();
    const kinds = [...new Set(rows.map((row) => row.kind))];
    const first = rows[0];

    return (
        <AcademicPage
            title={t('academics.promotionOf', {
                date: formatDate(first.on, locale),
            })}
            hint={[first.by, first.reason].filter(Boolean).join(' · ')}
            actions={
                <Button asChild variant="outline">
                    <Link href={index.url()}>{t('academics.promotion')}</Link>
                </Button>
            }
        >
            <Head title={t('academics.promotion')} />
            <p
                className={`${cardClass} flex flex-wrap items-center gap-2 text-sm`}
            >
                <CheckCircle2
                    className="size-5 text-success-ink"
                    aria-hidden="true"
                />
                {kinds
                    .map(
                        (kind) =>
                            `${t(`academics.kind.${kind}` as TranslationKey)}: ${n(rows.filter((row) => row.kind === kind).length)}`,
                    )
                    .join(' · ')}
            </p>
            <Table
                label={t('nav.students')}
                rows={rows}
                columns={[
                    {
                        label: t('classwork.student'),
                        main: true,
                        cell: (row) => (
                            <Link
                                href={showStudent.url(row.student_id)}
                                className={linkClass}
                            >
                                <bdi>{row.student ?? '—'}</bdi>
                            </Link>
                        ),
                    },
                    {
                        label: t('academics.rollNumber'),
                        cell: (row) => <bdi dir="ltr">{row.number ?? '—'}</bdi>,
                    },
                    {
                        label: t('academics.event'),
                        cell: (row) => <KindPill kind={row.kind} />,
                    },
                    {
                        label: t('academics.from'),
                        cell: (row) => placeText(row.from),
                    },
                    {
                        label: t('academics.to'),
                        cell: (row) => placeText(row.to),
                    },
                ]}
            />
        </AcademicPage>
    );
}
