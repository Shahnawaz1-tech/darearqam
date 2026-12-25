import type { ReactNode } from 'react';

interface AdminPageHeaderProps {
    title: string;
    description?: string;
    actions?: ReactNode;
    eyebrow?: string;
}

export function AdminPageHeader({
    title,
    description,
    actions,
    eyebrow,
}: AdminPageHeaderProps) {
    return (
        <header className="flex flex-col gap-4 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between">
            {/* The title keeps a readable width; buttons that do not fit beside it drop below. */}
            <div className="min-w-0 sm:min-w-64 sm:flex-1">
                {eyebrow && (
                    <p className="mb-1 text-xs font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-300">
                        {eyebrow}
                    </p>
                )}
                <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                    {title}
                </h1>
                {description && (
                    <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {actions && (
                <div className="flex flex-wrap items-center gap-2 empty:hidden">
                    {actions}
                </div>
            )}
        </header>
    );
}
