import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

/** Views of one page. Each has its own address, so it can be bookmarked. */
export function ViewTabs({
    label,
    items,
}: {
    label: string;
    items: { key: string; label: string; href: string; active: boolean }[];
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
                    >
                        {item.label}
                    </Link>
                </Button>
            ))}
        </nav>
    );
}
