import { Link } from '@inertiajs/react';
import type { MouseEvent } from 'react';
import { Button } from '@/components/ui/button';

/** Views of one page. Each has its own address, so it can be bookmarked. */
export function ViewTabs({
    label,
    items,
    onOpen,
}: {
    label: string;
    items: { key: string; label: string; href: string; active: boolean }[];
    /** For a page that has the views already and opens them without the server. */
    onOpen?: (event: MouseEvent, key: string) => void;
}) {
    return (
        <nav aria-label={label} className="flex flex-wrap gap-2">
            {items.map((item) => (
                <Button
                    key={item.key}
                    asChild
                    size="sm"
                    variant={item.active ? 'default' : 'outline'}
                >
                    <Link
                        href={item.href}
                        aria-current={item.active ? 'page' : undefined}
                        onClick={(event) => onOpen?.(event, item.key)}
                    >
                        {item.label}
                    </Link>
                </Button>
            ))}
        </nav>
    );
}
