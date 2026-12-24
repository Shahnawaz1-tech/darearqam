import { Link, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { BookOpen, ChevronDown, Search, X } from 'lucide-react';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarHeader,
    SidebarInput,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { useAppLocale } from '@/hooks/use-app-locale';
import { useI18n } from '@/lib/i18n';
import { buildNavigation, homeHref, isNavItemActive } from '@/lib/navigation';

export function AppSidebar() {
    const page = usePage();
    const { t } = useI18n();
    const { direction } = useAppLocale();
    const { state } = useSidebar();
    const isRtl = direction === 'rtl';
    const isCollapsed = state === 'collapsed';
    const { auth, tenancy } = page.props;
    const onPlatform = page.url.startsWith('/platform');
    const groups = useMemo(
        () => buildNavigation(auth.can, onPlatform ? '/platform' : ''),
        [auth.can, onPlatform],
    );
    const [search, setSearch] = useState('');
    const activeGroup = groups.find((group) =>
        group.items.some((item) => isNavItemActive(item, page.url)),
    )?.key;
    const [openGroups, setOpenGroups] = useState<Record<string, boolean>>(() =>
        Object.fromEntries(
            groups.map((group) => [group.key, group.key === activeGroup]),
        ),
    );
    const query = search.trim().toLocaleLowerCase();

    useEffect(() => {
        if (activeGroup) {
            setOpenGroups(
                Object.fromEntries(
                    groups.map((g) => [g.key, g.key === activeGroup]),
                ),
            );
        }
    }, [activeGroup]);

    const filteredGroups = groups
        .map((group) => {
            const groupMatches =
                query.length > 0 &&
                t(group.label).toLocaleLowerCase().includes(query);
            const items = groupMatches
                ? group.items
                : group.items.filter((item) =>
                      t(item.label).toLocaleLowerCase().includes(query),
                  );

            return { ...group, items };
        })
        .filter((group) => group.items.length > 0);

    return (
        <Sidebar
            collapsible="icon"
            variant="sidebar"
            side={isRtl ? 'right' : 'left'}
            className="border-r border-white/8 !bg-[#111b2e] !text-white [&_[data-sidebar=content]]:!bg-[#111b2e] [&_[data-sidebar=footer]]:!border-white/10 [&_[data-sidebar=footer]]:!bg-[#111b2e] [&_[data-sidebar=header]]:!bg-[#111b2e] [&_[data-sidebar=menu-button]]:!text-white [&_[data-sidebar=menu-button]]:hover:!bg-white/8 [&_[data-sidebar=sidebar]]:!bg-[#111b2e] [&_[data-sidebar=sidebar]]:!text-white"
        >
            <SidebarHeader className="gap-4 px-3 pt-5 pb-3">
                <Link
                    href={groups.length ? homeHref(auth.can) : '/'}
                    className="flex min-h-12 items-center gap-3 rounded-xl px-1 outline-none focus-visible:ring-2 focus-visible:ring-emerald-400"
                >
                    <span className="relative flex size-11 shrink-0 items-center justify-center rounded-xl bg-white/10 ring-1 ring-white/15">
                        <BookOpen
                            aria-hidden="true"
                            className="absolute size-6 text-emerald-300"
                        />
                        <img
                            src={
                                tenancy.current?.logo_url ?? '/madrasa-logo.png'
                            }
                            alt={t('branding.logoValue', { value: tenancy.current?.name ?? t('brand.name') })}
                            className="relative size-8 rounded-lg object-contain"
                            onError={(event) => {
                                event.currentTarget.style.display = 'none';
                            }}
                        />
                    </span>
                    <span className="min-w-0 group-data-[collapsible=icon]:hidden">
                        <span className="line-clamp-2 text-sm leading-tight font-bold tracking-tight text-white">
                            {tenancy.current?.name ?? t('brand.name')}
                        </span>
                        <span className="mt-0.5 block truncate text-[11px] font-medium text-white">
                            {tenancy.current
                                ? t(
                                      `role.${tenancy.current.role}` as Parameters<
                                          typeof t
                                      >[0],
                                  )
                                : t('brand.place')}
                        </span>
                    </span>
                </Link>

                <label className="relative block group-data-[collapsible=icon]:hidden">
                    <Search
                        aria-hidden="true"
                        className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-white"
                    />
                    <SidebarInput
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder={t('nav.searchPlaceholder')}
                        aria-label={t('nav.searchPlaceholder')}
                        className="h-10 rounded-xl border-white/10 bg-white/5 ps-9 pe-9 text-sm text-white placeholder:text-white focus-visible:border-emerald-400 focus-visible:ring-emerald-400/30"
                    />
                    {search && (
                        <button
                            type="button"
                            onClick={() => setSearch('')}
                            aria-label={t('nav.clearSearch')}
                            className="absolute end-2 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-400 hover:text-white focus-visible:ring-2 focus-visible:ring-emerald-400 focus-visible:outline-none"
                        >
                            <X className="size-3.5" />
                        </button>
                    )}
                </label>
            </SidebarHeader>

            <SidebarContent className="gap-1 px-2 pt-1 pb-3">
                {filteredGroups.length === 0 ? (
                    <p className="px-3 py-6 text-center text-xs text-white group-data-[collapsible=icon]:hidden">
                        {t('nav.noMatches')}
                    </p>
                ) : (
                    filteredGroups.map((group) => {
                        const active = group.items.some((item) =>
                            isNavItemActive(item, page.url),
                        );

                        // The dashboard, and a group with one page, are plain links.
                        if (
                            group.key === 'overview' ||
                            group.items.length === 1
                        ) {
                            return (
                                <SidebarGroup key={group.key} className="p-0">
                                    <SidebarMenu className="gap-1 py-1">
                                        {group.items.map((item) => {
                                            const itemActive = isNavItemActive(
                                                item,
                                                page.url,
                                            );
                                            const label = t(item.label);
                                            return (
                                                <SidebarMenuItem key={item.key}>
                                                    <SidebarMenuButton
                                                        asChild
                                                        isActive={itemActive}
                                                        tooltip={{
                                                            children: label,
                                                        }}
                                                        className={`h-10 rounded-xl px-3 text-[13px] font-medium transition-colors ${
                                                            itemActive
                                                                ? '!bg-emerald-600 !text-white shadow-sm shadow-emerald-950/20 hover:!bg-emerald-500 hover:!text-white'
                                                                : 'text-white hover:!bg-white/8 hover:!text-white'
                                                        }`}
                                                    >
                                                        <Link
                                                            href={item.href}
                                                            aria-current={
                                                                itemActive
                                                                    ? 'page'
                                                                    : undefined
                                                            }
                                                        >
                                                            <item.icon
                                                                className={`size-4 shrink-0 ${itemActive ? 'text-white' : 'text-slate-400'}`}
                                                            />
                                                            <span className="truncate">
                                                                {label}
                                                            </span>
                                                        </Link>
                                                    </SidebarMenuButton>
                                                </SidebarMenuItem>
                                            );
                                        })}
                                    </SidebarMenu>
                                </SidebarGroup>
                            );
                        }

                        const open =
                            isCollapsed ||
                            Boolean(query) ||
                            Boolean(openGroups[group.key]) ||
                            active;

                        return (
                            <SidebarGroup key={group.key} className="p-0">
                                <Collapsible
                                    open={open}
                                    onOpenChange={(nextOpen) =>
                                        setOpenGroups((current) =>
                                            Object.fromEntries(
                                                groups.map((g) => [
                                                    g.key,
                                                    g.key === group.key
                                                        ? nextOpen
                                                        : false,
                                                ]),
                                            ),
                                        )
                                    }
                                >
                                    <CollapsibleTrigger asChild>
                                        <button
                                            type="button"
                                            aria-label={t(group.label)}
                                            aria-expanded={open}
                                            className="group/section flex min-h-9 w-full items-center gap-2 rounded-lg px-3 py-1.5 text-start text-[11px] font-bold tracking-[0.05em] text-white uppercase transition-colors group-data-[collapsible=icon]:hidden hover:bg-white/5 hover:text-white focus-visible:ring-2 focus-visible:ring-emerald-400 focus-visible:outline-none"
                                        >
                                            <group.icon className="size-3.5 shrink-0 text-emerald-300/80" />
                                            <span className="min-w-0 flex-1 leading-snug">
                                                {t(group.label)}
                                            </span>
                                            <ChevronDown
                                                className={`size-3.5 shrink-0 transition-transform duration-200 ${open ? 'rotate-180' : ''}`}
                                            />
                                        </button>
                                    </CollapsibleTrigger>

                                    <CollapsibleContent className="overflow-hidden data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0">
                                        <SidebarMenu className="gap-1 pt-1 pb-2">
                                            {group.items.map((item) => {
                                                const itemActive =
                                                    isNavItemActive(
                                                        item,
                                                        page.url,
                                                    );
                                                const label = t(item.label);

                                                return (
                                                    <SidebarMenuItem
                                                        key={item.key}
                                                    >
                                                        <SidebarMenuButton
                                                            asChild
                                                            isActive={
                                                                itemActive
                                                            }
                                                            tooltip={{
                                                                children: label,
                                                            }}
                                                            className={`h-10 rounded-xl px-3 text-[13px] font-medium transition-colors ${
                                                                itemActive
                                                                    ? '!bg-emerald-600 !text-white shadow-sm shadow-emerald-950/20 hover:!bg-emerald-500 hover:!text-white'
                                                                    : 'text-white hover:!bg-white/8 hover:!text-white'
                                                            }`}
                                                        >
                                                            <Link
                                                                href={item.href}
                                                                aria-current={
                                                                    itemActive
                                                                        ? 'page'
                                                                        : undefined
                                                                }
                                                            >
                                                                <item.icon
                                                                    className={`size-4 shrink-0 ${itemActive ? 'text-white' : 'text-slate-400'}`}
                                                                />
                                                                <span className="truncate">
                                                                    {label}
                                                                </span>
                                                            </Link>
                                                        </SidebarMenuButton>
                                                    </SidebarMenuItem>
                                                );
                                            })}
                                        </SidebarMenu>
                                    </CollapsibleContent>
                                </Collapsible>
                            </SidebarGroup>
                        );
                    })
                )}
            </SidebarContent>

            <SidebarFooter className="border-t border-white/10 p-2">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
