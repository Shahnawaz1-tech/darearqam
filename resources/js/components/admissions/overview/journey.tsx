import { Link } from '@inertiajs/react';
import {
    BadgeCheck,
    FileWarning,
    GraduationCap,
    Inbox,
    MessagesSquare,
    PenLine,
    Search,
    XCircle,
    type LucideIcon,
} from 'lucide-react';
import type { Count } from '@/components/admissions/overview/types';
import type { ApplicationStatus } from '@/components/admissions/status-badge';
import { cardClass } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

const quiet = 'bg-subtle text-muted-foreground';

/** The way of an application, and the statuses behind each step. */
const STEPS: {
    key: Exclude<Count, 'total' | 'open'>;
    icon: LucideIcon;
    tone: string;
    statuses: ApplicationStatus[];
}[] = [
    {
        key: 'new',
        icon: Inbox,
        tone: 'bg-warning-soft text-warning-ink',
        statuses: ['pending'],
    },
    {
        key: 'review',
        icon: Search,
        tone: 'bg-info-soft text-info-ink',
        statuses: [
            'under_review',
            'assessment_completed',
            'interview_completed',
        ],
    },
    {
        key: 'documents',
        icon: FileWarning,
        tone: 'bg-iris-soft text-iris-ink',
        statuses: ['documents_incomplete', 'correction_requested'],
    },
    {
        key: 'assessment',
        icon: PenLine,
        tone: 'bg-info-soft text-info-ink',
        statuses: ['assessment_scheduled'],
    },
    {
        key: 'interview',
        icon: MessagesSquare,
        tone: 'bg-info-soft text-info-ink',
        statuses: ['interview_scheduled'],
    },
    {
        key: 'approved',
        icon: BadgeCheck,
        tone: 'bg-success-soft text-success-ink',
        statuses: ['approved'],
    },
    {
        key: 'enrolled',
        icon: GraduationCap,
        tone: 'bg-success-soft text-success-ink',
        statuses: ['enrolled'],
    },
    {
        key: 'rejected',
        icon: XCircle,
        tone: 'bg-danger-soft text-danger-ink',
        statuses: ['rejected'],
    },
];

/** Every application is in exactly one step, so the steps add up to the total. */
export function Journey({
    counts,
    href,
}: {
    counts: Record<Count, number>;
    href: (statuses: string) => string;
}) {
    const { t, n } = useI18n();

    return (
        <section className={cardClass}>
            <h2 className="font-semibold">{t('admissions.journey')}</h2>
            <p className="text-sm text-muted-foreground">
                {t('admissions.journeyHint')}
            </p>
            <ol className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4 sm:gap-3 2xl:grid-cols-8">
                {STEPS.map(({ key, icon: Icon, tone, statuses }) => {
                    const share =
                        counts.total === 0
                            ? 0
                            : (counts[key] / counts.total) * 100;

                    return (
                        <li key={key} className="min-w-0">
                            <Link
                                href={href(statuses.join(','))}
                                className="flex h-full flex-col rounded-xl border border-border p-3 transition-colors outline-none hover:border-brand/40 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <span className="flex items-center justify-between gap-2">
                                    <span
                                        className={`flex size-8 shrink-0 items-center justify-center rounded-lg ${counts[key] > 0 ? tone : quiet}`}
                                    >
                                        <Icon
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <span
                                        className={`text-xl font-bold ${counts[key] > 0 ? 'text-foreground' : 'text-muted-foreground'}`}
                                    >
                                        {n(counts[key])}
                                    </span>
                                </span>
                                <span className="mt-2 text-sm leading-snug font-medium">
                                    {t(`admissions.card.${key}`)}
                                </span>
                                <span
                                    aria-hidden="true"
                                    className="mt-auto block pt-2.5"
                                >
                                    <span className="block h-1 overflow-hidden rounded-full bg-subtle">
                                        <span
                                            className="block h-full rounded-full bg-brand transition-[width] duration-500 motion-reduce:transition-none dark:bg-chart-1"
                                            style={{ width: `${share}%` }}
                                        />
                                    </span>
                                </span>
                            </Link>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}
