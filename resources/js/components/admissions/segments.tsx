import { cn } from '@/lib/utils';

/** A few choices side by side, one of them on. On a narrow screen they scroll. */
export function Segments<T extends string>({
    label,
    items,
    value,
    onChange,
    className,
}: {
    label: string;
    items: { value: T; label: string }[];
    value: T;
    onChange: (value: T) => void;
    className?: string;
}) {
    return (
        <div
            role="group"
            aria-label={label}
            className={cn(
                'flex max-w-full [scrollbar-width:none] gap-1 overflow-x-auto rounded-xl border border-border bg-subtle p-1',
                className,
            )}
        >
            {items.map((item) => (
                <button
                    key={item.value}
                    type="button"
                    aria-pressed={item.value === value}
                    onClick={() => onChange(item.value)}
                    className={cn(
                        'min-h-8 shrink-0 rounded-lg px-3 text-sm font-medium whitespace-nowrap transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring rtl:py-1 rtl:leading-loose',
                        item.value === value
                            ? 'bg-brand text-brand-foreground shadow-xs'
                            : 'text-muted-foreground hover:bg-card hover:text-foreground',
                    )}
                >
                    {item.label}
                </button>
            ))}
        </div>
    );
}
