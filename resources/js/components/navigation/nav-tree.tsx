import { ChevronDown } from 'lucide-react';
import { Fragment, useEffect, useRef, useState } from 'react';
import { NavAnchor } from '@/components/navigation/nav-anchor';
import { NavLabel, NavWaiting } from '@/components/navigation/nav-label';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { useI18n } from '@/lib/i18n';
import { partAbove, type NavGroup, type NavLink } from '@/lib/navigation';
import { cn } from '@/lib/utils';

export type ActiveNav = { group: NavGroup; item: NavLink } | null;

const rowClass =
    'flex w-full min-w-0 items-center gap-3 rounded-lg px-3 py-1.5 text-start text-[13px] leading-snug outline-none transition-colors focus-visible:ring-2 focus-visible:ring-sidebar-ring motion-reduce:transition-none';
const restClass =
    'text-sidebar-foreground/85 hover:bg-sidebar-accent hover:text-sidebar-foreground';
const activeClass =
    'bg-sidebar-primary font-semibold text-sidebar-primary-foreground shadow-sm';

/**
 * The menu as a list of groups, used in the open sidebar and the phone drawer.
 * The group of the open page opens by itself; opening another closes the rest.
 */
export function NavTree({
    groups,
    active,
    url,
    query,
    searching,
    touch = false,
    onOpen,
}: {
    groups: NavGroup[];
    active: ActiveNav;
    url: string;
    query: string;
    searching: boolean;
    /** Taller rows, for a finger. */
    touch?: boolean;
    /** Runs when a link is pressed, also for the page that is already open. */
    onOpen?: () => void;
}) {
    const { t } = useI18n();
    const here = active?.group.key;
    const [open, setOpen] = useState<Record<string, boolean>>(
        here ? { [here]: true } : {},
    );
    const [openedUrl, setOpenedUrl] = useState(url);
    const activeRow = useRef<HTMLAnchorElement>(null);
    const showActive = () =>
        activeRow.current?.scrollIntoView({ block: 'nearest' });

    // Another page: show its group again, even when it had been closed by hand.
    if (openedUrl !== url) {
        setOpenedUrl(url);
        if (here) setOpen({ [here]: true });
    }

    useEffect(() => {
        activeRow.current?.scrollIntoView({ block: 'nearest' });
    }, [active?.item.key]);

    const toggle = (key: string, next: boolean) =>
        setOpen((now) =>
            next
                ? { ...(here ? { [here]: now[here] } : {}), [key]: true }
                : { ...now, [key]: false },
        );

    const link = (item: NavLink, nested: boolean) => {
        const isActive = active?.item.key === item.key;

        return (
            <li key={item.key}>
                <NavAnchor
                    item={item}
                    active={isActive}
                    ref={isActive ? activeRow : undefined}
                    onClick={onOpen}
                    data-nav-row
                    className={cn(
                        rowClass,
                        touch
                            ? 'min-h-11 text-sm'
                            : nested
                              ? 'min-h-9'
                              : 'min-h-10',
                        nested ? 'font-normal' : 'font-medium',
                        isActive ? activeClass : restClass,
                    )}
                >
                    <item.icon className="size-4 shrink-0" aria-hidden />
                    <span className="min-w-0 flex-1 break-words">
                        <NavLabel text={t(item.label)} query={query} />
                    </span>
                    <NavWaiting count={item.waiting} />
                </NavAnchor>
            </li>
        );
    };

    return (
        <ul className="grid gap-1">
            {groups.map((group) => {
                // A group with one page is that page's link, unless a search cut it down.
                if (group.items.length === 1 && !searching)
                    return link(group.items[0], false);

                const isHere = here === group.key;
                const isOpen = searching || Boolean(open[group.key]);
                const waiting = group.items.reduce(
                    (sum, item) => sum + (item.waiting ?? 0),
                    0,
                );
                const heading = (
                    <>
                        <group.icon className="size-4 shrink-0" aria-hidden />
                        <span className="min-w-0 flex-1 break-words">
                            <NavLabel text={t(group.label)} query={query} />
                        </span>
                    </>
                );
                const items = (
                    <ul className="ms-5 grid gap-0.5 border-s border-sidebar-border py-1 ps-2">
                        {group.items.map((item, index) => {
                            const part = partAbove(group.items, index);

                            return (
                                <Fragment key={item.key}>
                                    {part && (
                                        <li className="px-3 pt-2.5 pb-1 text-[11px] font-semibold text-sidebar-foreground/60">
                                            {t(part)}
                                        </li>
                                    )}
                                    {link(item, true)}
                                </Fragment>
                            );
                        })}
                    </ul>
                );

                // Every group with a result is open, so there is nothing to press.
                if (searching) {
                    return (
                        <li key={group.key}>
                            <div
                                className={cn(
                                    rowClass,
                                    'min-h-9 font-semibold text-sidebar-foreground',
                                )}
                            >
                                {heading}
                            </div>
                            {items}
                        </li>
                    );
                }

                return (
                    <Collapsible
                        key={group.key}
                        asChild
                        open={isOpen}
                        onOpenChange={(next) => toggle(group.key, next)}
                    >
                        <li>
                            <CollapsibleTrigger
                                data-nav-row
                                className={cn(
                                    rowClass,
                                    restClass,
                                    touch ? 'min-h-11 text-sm' : 'min-h-10',
                                    isHere
                                        ? 'font-semibold text-sidebar-foreground'
                                        : 'font-medium',
                                )}
                            >
                                {heading}
                                {!isOpen && <NavWaiting count={waiting} />}
                                {isHere && !isOpen && (
                                    <span
                                        aria-hidden
                                        className="size-2 shrink-0 rounded-full bg-sidebar-primary"
                                    />
                                )}
                                <ChevronDown
                                    aria-hidden
                                    className={cn(
                                        'size-4 shrink-0 opacity-70 transition-transform duration-200 motion-reduce:transition-none',
                                        isOpen && 'rotate-180',
                                    )}
                                />
                            </CollapsibleTrigger>
                            <CollapsibleContent
                                onAnimationEnd={isHere ? showActive : undefined}
                                className="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down motion-reduce:animate-none!"
                            >
                                {items}
                            </CollapsibleContent>
                        </li>
                    </Collapsible>
                );
            })}
        </ul>
    );
}
