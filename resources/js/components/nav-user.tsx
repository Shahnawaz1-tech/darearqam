import { usePage } from '@inertiajs/react';
import { ChevronsUpDown } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import { useAppLocale } from '@/hooks/use-app-locale';
import { useIsMobile } from '@/hooks/use-mobile';
import { useI18n } from '@/lib/i18n';

export function NavUser() {
    const { t } = useI18n();
    const { auth } = usePage().props;
    const { state } = useSidebar();
    const { direction } = useAppLocale();
    const isMobile = useIsMobile();

    if (!auth.user) {
        return null;
    }

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            aria-label={t('navUser.openAccountMenu')}
                            className="group h-12 border border-transparent text-sidebar-accent-foreground transition-colors group-data-[collapsible=icon]:size-11! group-data-[collapsible=icon]:justify-center hover:border-sidebar-border/70 hover:bg-sidebar-accent data-[state=open]:border-sidebar-border/70 data-[state=open]:bg-sidebar-accent"
                            data-test="sidebar-menu-button"
                        >
                            <UserInfo
                                user={auth.user}
                                showEmail
                                inSidebar
                                collapsed={state === 'collapsed'}
                            />
                            <ChevronsUpDown className="ms-auto size-4 shrink-0 text-sidebar-foreground/65 group-data-[collapsible=icon]:hidden" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-64 rounded-xl p-1.5 shadow-lg"
                        align="end"
                        side={
                            isMobile
                                ? 'top'
                                : state === 'collapsed'
                                  ? direction === 'rtl'
                                      ? 'left'
                                      : 'right'
                                  : 'top'
                        }
                        sideOffset={8}
                    >
                        <UserMenuContent user={auth.user} />
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
