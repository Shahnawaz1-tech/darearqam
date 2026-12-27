import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { Panel } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

/**
 * The panels of a home page. On a wide screen they fill two columns, so a short
 * panel leaves no hole beside a long one. On a phone they follow each other.
 */
export function Panels({ children }: { children: ReactNode }) {
    return (
        <div className="-mb-4 gap-4 lg:columns-2 [&>*]:mb-4 [&>*]:break-inside-avoid">
            {children}
        </div>
    );
}

/** Work that waits. Each line leads to where it is done. */
export function ToDoPanel({
    tasks,
}: {
    tasks: { key: string; label: string; href: string }[];
}) {
    const { t } = useI18n();

    return (
        <Panel title={t('teacherHome.toDo')}>
            {tasks.length === 0 ? (
                <Nothing>{t('teacherHome.allDone')}</Nothing>
            ) : (
                <ul className="divide-y divide-border text-sm">
                    {tasks.map((task) => (
                        <li key={task.key}>
                            <Link
                                href={task.href}
                                className="flex min-h-11 items-center justify-between gap-3 py-2 font-medium hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-brand"
                            >
                                <span className="min-w-0 break-words">
                                    {task.label}
                                </span>
                                <ChevronRight
                                    className="size-4 shrink-0 text-muted-foreground rtl:rotate-180"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}

export function Open({ href }: { href: string }) {
    const { t } = useI18n();

    return (
        <Button asChild size="sm" variant="outline">
            <Link href={href}>{t('classwork.openPage')}</Link>
        </Button>
    );
}

export function Nothing({ children }: { children: ReactNode }) {
    return <p className="py-2 text-sm text-muted-foreground">{children}</p>;
}

/** A short list. Each line has a title, a small text and maybe something at its end. */
export function Lines<Item extends { id: number | string }>({
    items,
    empty,
    href,
    title,
    text,
    end,
}: {
    items: Item[];
    empty: string;
    href?: (item: Item) => string;
    title: (item: Item) => string;
    text: (item: Item) => ReactNode;
    end?: (item: Item) => ReactNode;
}) {
    if (items.length === 0) return <Nothing>{empty}</Nothing>;

    return (
        <ul className="divide-y divide-border text-sm">
            {items.map((item) => (
                <li
                    key={item.id}
                    className="flex items-start justify-between gap-3 py-2.5"
                >
                    <div className="min-w-0">
                        <p className="font-medium break-words">
                            {href ? (
                                <Link
                                    href={href(item)}
                                    className="text-brand-ink underline-offset-4 hover:underline"
                                >
                                    <bdi>{title(item)}</bdi>
                                </Link>
                            ) : (
                                <bdi>{title(item)}</bdi>
                            )}
                        </p>
                        <div className="mt-0.5 text-xs break-words text-muted-foreground">
                            {text(item)}
                        </div>
                    </div>
                    {end && <div className="shrink-0">{end(item)}</div>}
                </li>
            ))}
        </ul>
    );
}
