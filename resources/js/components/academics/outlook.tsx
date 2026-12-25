import type { ReactNode } from 'react';
import { cardClass } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

/** What a form says so far, in short. It stands beside the fields and changes with them. */
export function Outlook({
    label,
    name,
    pills,
    figure,
    children,
}: {
    label: string;
    name: string;
    pills: ReactNode;
    figure?: ReactNode;
    children: ReactNode;
}) {
    const { t } = useI18n();

    return (
        <section aria-label={label} className={`${cardClass} grid gap-4`}>
            <div className="min-w-0">
                <p className="text-xs font-medium text-muted-foreground">
                    {label}
                </p>
                <p className="mt-0.5 text-lg font-bold break-words">
                    {name.trim() ? (
                        <bdi>{name}</bdi>
                    ) : (
                        <span className="font-medium text-muted-foreground">
                            {t('academics.form.unnamed')}
                        </span>
                    )}
                </p>
                <div className="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                    {pills}
                </div>
            </div>
            {figure}
            <dl className="grid gap-3 text-sm @sm:grid-cols-2 @4xl:grid-cols-1">
                {children}
            </dl>
        </section>
    );
}

/** A label and its value. Without a value it says that nothing is chosen yet. */
export function Fact({
    label,
    mark,
    children,
}: {
    label: string;
    /** The colour of its bar in a figure. */
    mark?: string;
    children: ReactNode;
}) {
    const { t } = useI18n();
    const empty = children == null || children === '' || children === false;

    return (
        <div className="min-w-0">
            <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                {mark && (
                    <span
                        aria-hidden="true"
                        className={`size-2 rounded-full ${mark}`}
                    />
                )}
                {label}
            </dt>
            <dd
                className={`mt-0.5 break-words ${empty ? 'text-muted-foreground' : 'font-medium'}`}
            >
                {empty ? t('academics.form.notChosen') : children}
            </dd>
        </div>
    );
}

export function Small({ children }: { children: ReactNode }) {
    return (
        <span className="block text-xs font-normal text-muted-foreground">
            {children}
        </span>
    );
}
