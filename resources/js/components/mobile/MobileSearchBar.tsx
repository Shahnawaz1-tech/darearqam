import { Search } from 'lucide-react';
import type { InputHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export function MobileSearchBar({
    className,
    ...props
}: InputHTMLAttributes<HTMLInputElement>) {
    return (
        <label
            className={cn(
                'flex h-11 items-center gap-2 rounded-xl border border-border bg-card px-3 shadow-sm focus-within:border-plum',
                className,
            )}
        >
            <Search className="size-4 shrink-0 text-foreground-faint" aria-hidden />
            <input
                type="search"
                {...props}
                className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-foreground-faint"
            />
        </label>
    );
}
