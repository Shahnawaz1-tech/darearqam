import { Link, usePage } from '@inertiajs/react';
import { CalendarClock, Lock } from 'lucide-react';
import { formatDate } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';
import { index as madrasaPlan } from '@/routes/admin/plan';

/** Says when the trial or plan ends, and that records are read-only after that. */
export function AccessBanner() {
    const { auth, tenancy } = usePage().props;
    const { t, locale } = useI18n();
    const access = tenancy?.current?.access;

    if (!access) {
        return null;
    }

    const locked = access.state === 'read_only';
    const Icon = locked ? Lock : CalendarClock;
    const date = formatDate(access.ends_on, locale);
    const text = locked
        ? t('access.readOnly', { date })
        : access.state === 'grace'
          ? t('access.grace', {
                date,
                stop: formatDate(access.read_only_from, locale),
            })
          : t(
                access.trial
                    ? 'access.trialEnds'
                    : access.cancelled
                      ? 'access.planCancelled'
                      : 'access.planEnds',
                { date },
            );

    return (
        <div
            role="status"
            className={`flex items-start gap-3 border-b px-4 py-3 text-sm sm:px-6 print:hidden ${
                locked || access.state === 'grace'
                    ? 'border-danger-border bg-danger-soft text-danger-ink'
                    : 'border-info-border bg-info-soft text-info-ink'
            }`}
        >
            <Icon className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span className="min-w-0">
                {text}{' '}
                {auth.can['plan.view'] && (
                    <Link
                        href={madrasaPlan()}
                        className="font-semibold underline underline-offset-2"
                    >
                        {t('access.openPlan')}
                    </Link>
                )}
            </span>
        </div>
    );
}
