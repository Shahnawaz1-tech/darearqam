import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Check } from '@/components/academics/form';
import {
    KIND_OF,
    OUTCOMES,
    type Outcome,
} from '@/components/academics/outcomes';
import { AcademicPage, Facts, KindPill } from '@/components/academics/shared';
import { useSave } from '@/components/classwork/shared';
import { cardClass, formatDate } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { Stat, Stats, Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { confirm, index } from '@/routes/admin/promotions';

export default function PromotionReview({
    planKey,
    review,
    plan,
}: {
    planKey: string;
    review: {
        students: {
            id: number;
            name: string;
            number: string | null;
            from: string | null;
            outcome: Outcome;
            to: string | null;
        }[];
        totals: Record<Outcome, number>;
        seats: {
            place: string;
            capacity: number;
            now: number;
            after: number;
        }[];
    };
    plan: {
        from_session_id: number;
        from_class_id: number;
        from_session: string;
        from_class: string;
        to_session: string | null;
        date: string;
        reason: string | null;
        override: boolean;
    };
}) {
    const { t, n, locale } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [confirmed, setConfirmed] = useState(false);
    const back = index.url({
        query: {
            from_session_id: plan.from_session_id,
            from_class_id: plan.from_class_id,
        },
    });

    return (
        <AcademicPage
            title={t('academics.reviewTitle')}
            hint={t('academics.reviewHint')}
        >
            <Head title={t('academics.reviewTitle')} />
            <Facts
                items={[
                    [
                        t('academics.from'),
                        `${plan.from_class} · ${plan.from_session}`,
                    ],
                    [t('academics.toSession'), plan.to_session],
                    [t('academics.effectiveOn'), formatDate(plan.date, locale)],
                    [t('academics.reason'), plan.reason],
                ]}
            />
            <Stats>
                {OUTCOMES.map((outcome) => (
                    <Stat
                        key={outcome}
                        label={t(`academics.outcome.${outcome}`)}
                        value={n(review.totals[outcome])}
                    />
                ))}
            </Stats>
            {review.seats.length > 0 && (
                <Table
                    label={t('academics.seats')}
                    rows={review.seats.map((seat) => ({
                        ...seat,
                        id: seat.place,
                    }))}
                    columns={[
                        {
                            label: t('academics.place'),
                            main: true,
                            cell: (row) => <bdi>{row.place}</bdi>,
                        },
                        {
                            label: t('academics.capacity'),
                            amount: true,
                            cell: (row) => n(row.capacity),
                        },
                        {
                            label: t('academics.studentsNow'),
                            amount: true,
                            cell: (row) => n(row.now),
                        },
                        {
                            label: t('academics.studentsAfter'),
                            amount: true,
                            cell: (row) => (
                                <span
                                    className={
                                        row.after > row.capacity
                                            ? 'font-semibold text-danger-ink'
                                            : ''
                                    }
                                >
                                    {n(row.after)}
                                </span>
                            ),
                        },
                    ]}
                />
            )}
            <Table
                label={t('nav.students')}
                rows={review.students}
                columns={[
                    {
                        label: t('classwork.student'),
                        main: true,
                        cell: (row) => (
                            <bdi className="font-medium">{row.name}</bdi>
                        ),
                    },
                    {
                        label: t('academics.rollNumber'),
                        cell: (row) => <bdi dir="ltr">{row.number ?? '—'}</bdi>,
                    },
                    {
                        label: t('classwork.section'),
                        cell: (row) => row.from ?? '—',
                    },
                    {
                        label: t('academics.decision'),
                        cell: (row) => <KindPill kind={KIND_OF[row.outcome]} />,
                    },
                    {
                        label: t('academics.to'),
                        cell: (row) => row.to ?? '—',
                    },
                ]}
            />
            <form
                className={`${cardClass} grid gap-3`}
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!processing)
                        router.post(
                            confirm.url(planKey),
                            { confirmed },
                            options(),
                        );
                }}
            >
                {plan.override && (
                    <p className="rounded-lg bg-warning-soft p-3 text-sm text-warning-ink">
                        {t('academics.overrideOn')}
                    </p>
                )}
                <Check
                    label={t('academics.reviewConfirm', {
                        count: n(review.students.length),
                    })}
                    checked={confirmed}
                    error={Object.values(errors).join(' ') || undefined}
                    onChange={setConfirmed}
                />
                <div className="flex flex-wrap justify-end gap-2">
                    <Button asChild variant="outline">
                        <Link href={back}>{t('classwork.back')}</Link>
                    </Button>
                    <Button type="submit" disabled={processing || !confirmed}>
                        {processing
                            ? t('classwork.saving')
                            : t('academics.carryOut')}
                    </Button>
                </div>
            </form>
        </AcademicPage>
    );
}
