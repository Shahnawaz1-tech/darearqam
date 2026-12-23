import type { ReactNode } from 'react';
import type { TranslationKey } from '@/lib/i18n';
import { useI18n } from '@/lib/i18n';

export type MadrasaState =
    | 'pending'
    | 'active'
    | 'grace'
    | 'read_only'
    | 'suspended'
    | 'rejected';

export type MadrasaSummary = {
    id: number;
    name: string;
    city: string | null;
    status: 'pending' | 'active' | 'suspended' | 'rejected';
    state: MadrasaState;
    plan: string | null;
    trial: boolean;
    ends_on: string | null;
    read_only_from: string | null;
    student_limit: number | null;
};

const TONE: Record<MadrasaState, string> = {
    pending: 'bg-info-soft text-info-ink',
    active: 'bg-success-soft text-success-ink',
    grace: 'bg-danger-soft text-danger-ink',
    read_only: 'bg-danger-soft text-danger-ink',
    suspended: 'bg-destructive text-white',
    rejected: 'bg-muted text-muted-foreground',
};

export function StateBadge({ state }: { state: MadrasaState }) {
    const { t } = useI18n();

    return (
        <span
            className={`rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${TONE[state]}`}
        >
            {t(`platform.state.${state}` as TranslationKey)}
        </span>
    );
}

/** Plan name, "Trial", or "No plan" for madrasas from before plans existed. */
export function usePlanName() {
    const { t } = useI18n();

    return (madrasa: Pick<MadrasaSummary, 'plan' | 'trial'>) =>
        madrasa.plan ?? t(madrasa.trial ? 'platform.trial' : 'platform.noPlan');
}

export function PlatformPage({
    title,
    description,
    action,
    children,
}: {
    title: ReactNode;
    description?: ReactNode;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <main className="grid gap-5 bg-page p-3 sm:p-5 lg:p-7">
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold break-words text-brand-ink">
                        {title}
                    </h1>
                    {description && (
                        <div className="mt-1 text-sm text-muted-foreground">
                            {description}
                        </div>
                    )}
                </div>
                {action}
            </header>
            {children}
        </main>
    );
}
