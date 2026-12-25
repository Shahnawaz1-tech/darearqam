import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cardClass } from '@/components/exams/shared';

/** An empty list that says what it is for, and leads to the next step. */
export function Empty({
    icon: Icon,
    title,
    text,
    children,
}: {
    icon: LucideIcon;
    title: string;
    text?: string;
    /** The buttons that help from here. */
    children?: ReactNode;
}) {
    return (
        <section
            className={`${cardClass} flex flex-col items-center border-dashed !py-12 text-center`}
        >
            <span className="flex size-14 items-center justify-center rounded-2xl bg-brand/10 text-brand-ink">
                <Icon className="size-7" aria-hidden="true" />
            </span>
            <h2 className="mt-4 text-lg font-semibold">{title}</h2>
            {text && (
                <p className="mt-1 max-w-md text-sm text-muted-foreground">
                    {text}
                </p>
            )}
            {children && (
                <div className="mt-5 flex flex-wrap justify-center gap-2">
                    {children}
                </div>
            )}
        </section>
    );
}
