import { Fragment, useEffect, useRef } from 'react';
import { NavAnchor } from '@/components/navigation/nav-anchor';
import { NavWaiting } from '@/components/navigation/nav-label';
import type { ActiveNav } from '@/components/navigation/nav-tree';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useI18n } from '@/lib/i18n';
import { partAbove, type NavGroup } from '@/lib/navigation';
import { cn } from '@/lib/utils';

/** One size for every button of the narrow sidebar: 44px, enough for a finger. */
export const railButtonClass =
    'justify-center rounded-lg group-data-[collapsible=icon]:size-11! group-data-[collapsible=icon]:p-0! [&>svg]:size-5';

/**
 * The narrow sidebar: one icon for each group. A group with one page opens it;
 * the others show their pages beside the icon, so no page is out of reach.
 */
export function NavRail({
    groups,
    active,
}: {
    groups: NavGroup[];
    active: ActiveNav;
}) {
    const { t, isRtl } = useI18n();
    const side = isRtl ? 'left' : 'right';
    const here = active?.group.key;
    const activeRow = useRef<HTMLLIElement>(null);

    useEffect(() => {
        activeRow.current?.scrollIntoView({ block: 'nearest' });
    }, [here]);

    return (
        <nav aria-label={t('mobile.navigation')}>
            <SidebarMenu className="items-center gap-1">
                {groups.map((group) => {
                    const isHere = here === group.key;
                    const row = isHere ? activeRow : undefined;
                    const only =
                        group.items.length === 1 ? group.items[0] : null;
                    const label = t(only?.label ?? group.label);
                    const Icon = only?.icon ?? group.icon;
                    const look = cn(
                        railButtonClass,
                        isHere
                            ? 'bg-sidebar-primary! text-sidebar-primary-foreground!'
                            : 'text-sidebar-foreground/85',
                    );

                    if (only) {
                        return (
                            <SidebarMenuItem key={group.key} ref={row}>
                                <SidebarMenuButton
                                    asChild
                                    tooltip={{ children: label, side }}
                                    className={look}
                                >
                                    <NavAnchor
                                        item={only}
                                        active={isHere}
                                        aria-label={label}
                                    >
                                        <Icon aria-hidden />
                                    </NavAnchor>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        );
                    }

                    return (
                        <SidebarMenuItem key={group.key} ref={row}>
                            <DropdownMenu modal={false}>
                                <DropdownMenuTrigger asChild>
                                    <SidebarMenuButton
                                        tooltip={{ children: label, side }}
                                        aria-label={label}
                                        className={look}
                                    >
                                        <Icon aria-hidden />
                                    </SidebarMenuButton>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    side={side}
                                    align="start"
                                    sideOffset={12}
                                    className="max-h-(--radix-dropdown-menu-content-available-height) min-w-56 overflow-y-auto rounded-xl p-1.5"
                                >
                                    <DropdownMenuLabel>
                                        {label}
                                    </DropdownMenuLabel>
                                    {group.items.map((item, index) => {
                                        const isActive =
                                            active?.item.key === item.key;
                                        const part = partAbove(
                                            group.items,
                                            index,
                                        );

                                        return (
                                            <Fragment key={item.key}>
                                                {part && (
                                                    <DropdownMenuLabel className="px-3 pt-2 pb-1 text-xs text-muted-foreground">
                                                        {t(part)}
                                                    </DropdownMenuLabel>
                                                )}
                                                <DropdownMenuItem
                                                    asChild
                                                    className={cn(
                                                        'min-h-10 cursor-pointer gap-3 rounded-lg px-3',
                                                        isActive &&
                                                            'bg-accent font-semibold text-accent-foreground',
                                                    )}
                                                >
                                                    <NavAnchor
                                                        item={item}
                                                        active={isActive}
                                                    >
                                                        <item.icon
                                                            aria-hidden
                                                        />
                                                        <span className="flex-1">
                                                            {t(item.label)}
                                                        </span>
                                                        <NavWaiting
                                                            count={item.waiting}
                                                        />
                                                    </NavAnchor>
                                                </DropdownMenuItem>
                                            </Fragment>
                                        );
                                    })}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </nav>
    );
}
