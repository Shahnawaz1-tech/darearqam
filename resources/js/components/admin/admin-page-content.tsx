import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface AdminPageContentProps extends HTMLAttributes<HTMLElement> {
    children: ReactNode;
}

export function AdminPageContent({
    children,
    className,
    ...props
}: AdminPageContentProps) {
    return (
        <main
            className={cn(
                'mx-auto w-full max-w-[1600px] min-w-0 space-y-6 p-4 sm:p-6 lg:p-8',
                className,
            )}
            {...props}
        >
            {children}
        </main>
    );
}
