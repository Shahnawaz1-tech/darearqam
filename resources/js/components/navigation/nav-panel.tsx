import { useRef, type KeyboardEvent } from 'react';
import { NavTree, type ActiveNav } from '@/components/navigation/nav-tree';
import { useI18n } from '@/lib/i18n';
import type { NavGroup } from '@/lib/navigation';
import { cn } from '@/lib/utils';

/** The shared menu for the desktop sidebar and phone drawer. */
export function NavPanel({
    groups,
    active,
    url,
    touch = false,
    onOpen,
}: {
    groups: NavGroup[];
    active: ActiveNav;
    url: string;
    touch?: boolean;
    onOpen?: () => void;
}) {
    const { t } = useI18n();
    const list = useRef<HTMLElement>(null);

    const onListKey = (event: KeyboardEvent<HTMLElement>) => {
        const rows = Array.from(
            list.current?.querySelectorAll<HTMLElement>('[data-nav-row]') ?? [],
        );
        const at = rows.indexOf(document.activeElement as HTMLElement);
        if (at === -1) return;
        const next = {
            ArrowDown: at + 1,
            ArrowUp: at - 1,
            Home: 0,
            End: rows.length - 1,
        }[event.key];
        if (next === undefined) return;
        event.preventDefault();
        rows[next]?.focus();
    };

    return (
        <nav
            ref={list}
            aria-label={t('mobile.navigation')}
            onKeyDown={onListKey}
            className={cn(
                'min-h-0 flex-1 overflow-x-hidden overflow-y-auto overscroll-contain ps-3 pt-1 pb-4 [scrollbar-width:thin] [scrollbar-color:var(--sidebar-border)_transparent]',
                touch ? 'pe-3' : '[scrollbar-gutter:stable] pe-0.5',
            )}
        >
            <NavTree
                groups={groups}
                active={active}
                url={url}
                query=""
                searching={false}
                touch={touch}
                onOpen={onOpen}
            />
        </nav>
    );
}
