import { Link } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { NavUser } from '@/components/nav-user';
import { NavBrand } from '@/components/navigation/nav-brand';
import { NavPanel } from '@/components/navigation/nav-panel';
import { NavRail, railButtonClass } from '@/components/navigation/nav-rail';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useNavigation } from '@/hooks/use-navigation';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';

/** The menu on tablets and larger: open with names, or narrow with icons. */
export function AppSidebar() {
    const { t, isRtl } = useI18n();
    const { state, setOpen } = useSidebar();
    const { url, groups, active, home } = useNavigation();
    const isNarrow = state === 'collapsed';
    const searchRef = useRef<HTMLInputElement>(null);
    const [wantsSearch, setWantsSearch] = useState(false);

    // The search box exists only while the sidebar is open, so it is focused after that.
    useEffect(() => {
        if (wantsSearch && !isNarrow) {
            searchRef.current?.focus();
            setWantsSearch(false);
        }
    }, [wantsSearch, isNarrow]);

    return (
        <Sidebar
            collapsible="icon"
            side={isRtl ? 'right' : 'left'}
            // The last class is known to the dialogs: they hide the scrollbar and
            // would otherwise push a sidebar on the right to the side.
            className={cn(
                'border-sidebar-border transition-[width] print:hidden',
                isRtl && 'right-scroll-bar-position',
            )}
        >
            <SidebarHeader
                className={cn('pt-4 pb-3', isNarrow ? 'items-center' : 'px-3')}
            >
                <Link
                    href={home}
                    className="flex min-h-12 min-w-0 items-center gap-3 rounded-xl outline-none focus-visible:ring-2 focus-visible:ring-sidebar-ring"
                >
                    <NavBrand compact={isNarrow} />
                </Link>
                {isNarrow && (
                    <SidebarMenu className="items-center">
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                aria-label={t('nav.searchPlaceholder')}
                                tooltip={{
                                    children: t('nav.searchPlaceholder'),
                                    side: isRtl ? 'left' : 'right',
                                }}
                                className={cn(
                                    railButtonClass,
                                    'border border-sidebar-border bg-sidebar-accent',
                                )}
                                onClick={() => {
                                    setWantsSearch(true);
                                    setOpen(true);
                                }}
                            >
                                <Search aria-hidden />
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
            </SidebarHeader>

            {isNarrow ? (
                <SidebarContent className="[scrollbar-width:none] pb-3 group-data-[collapsible=icon]:overflow-x-hidden group-data-[collapsible=icon]:overflow-y-auto">
                    <NavRail groups={groups} active={active} />
                </SidebarContent>
            ) : (
                <NavPanel
                    groups={groups}
                    active={active}
                    url={url}
                    searchRef={searchRef}
                />
            )}

            <SidebarFooter
                className={cn(
                    'border-t border-sidebar-border',
                    isNarrow && 'items-center',
                )}
            >
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
