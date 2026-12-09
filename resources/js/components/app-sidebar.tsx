import { Link, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { ChevronDown } from 'lucide-react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { useAppLocale } from '@/hooks/use-app-locale';
import { buildNavigation, homeHref, isNavItemActive } from '@/lib/navigation';
import { useI18n } from '@/lib/i18n';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
const COLLAPSED_KEY = 'sidebar_collapsed_groups';

function readCollapsed(): string[] {
    if (typeof window === 'undefined') return [];
    try {
        const raw = JSON.parse(window.localStorage.getItem(COLLAPSED_KEY) ?? '[]');
        return Array.isArray(raw) ? raw.filter((v): v is string => typeof v === 'string') : [];
    } catch {
        return [];
    }
}

export function AppSidebar() {
    const page = usePage();
    const { t } = useI18n();
    const { direction } = useAppLocale();
    const isRtl = direction === 'rtl';
    const { auth, tenancy } = page.props;
    const { isMobile, setOpenMobile } = useSidebar();
    const groups = useMemo(() => buildNavigation(auth.can), [auth.can]);
    const [collapsed, setCollapsed] = useState<string[]>(readCollapsed);

    useEffect(() => {
        window.localStorage.setItem(COLLAPSED_KEY, JSON.stringify(collapsed));
    }, [collapsed]);

    const toggleGroup = (key: string) => {
        setCollapsed((current) => current.includes(key)
            ? current.filter((item) => item !== key)
            : [...current, key]);
    };

    return (
        <Sidebar
            collapsible="icon"
            variant="sidebar"
            side={isRtl ? 'right' : 'left'}
            className="border-r border-[#1f2460]/60 !bg-[#181a48] !text-white [&_[data-sidebar=content]]:!bg-[#181a48] [&_[data-sidebar=footer]]:!border-white/10 [&_[data-sidebar=footer]]:!bg-[#181a48] [&_[data-sidebar=header]]:!bg-[#181a48] [&_[data-sidebar=menu-button]]:!text-white [&_[data-sidebar=menu-button]]:hover:!bg-white/8 [&_[data-sidebar=sidebar]]:!bg-[#181a48] [&_[data-sidebar=sidebar]]:!text-white"
        >
            {/* ── Logo / Brand ── */}
            <SidebarHeader className="border-b border-white/10 px-4 py-5">
                <Link
                    href={groups.length ? homeHref(auth.can) : '/'}
                    className="flex flex-col items-center justify-center text-center group-data-[collapsible=icon]:px-0"
                >
                    {/* Logo circle — white ring with mosque+book icon inside */}
                    <div className="relative mb-2.5 flex size-14 items-center justify-center rounded-full border-2 border-white/40 bg-white/10 shadow-lg backdrop-blur-sm">
                        <img
                            src={
                                tenancy.current?.logo_url ?? '/madrasa-logo.png'
                            }
                            alt={`${tenancy.current?.name ?? t('brand.name')} logo`}
                            className="size-10 rounded-full object-contain"
                            onError={(e) => {
                                /* fallback: mosque+book SVG */
                                (e.target as HTMLImageElement).style.display =
                                    'none';
                                (
                                    e.target as HTMLImageElement
                                ).nextElementSibling?.removeAttribute('style');
                            }}
                        />
                        {/* Fallback SVG when logo missing */}
                        <svg
                            style={{ display: 'none' }}
                            viewBox="0 0 48 48"
                            className="size-9"
                            fill="none"
                        >
                            {/* Mosque dome */}
                            <path
                                d="M10 36 L10 24 Q24 10 38 24 L38 36 Z"
                                fill="white"
                                opacity="0.9"
                            />
                            {/* Minarets */}
                            <rect
                                x="6"
                                y="20"
                                width="4"
                                height="16"
                                fill="white"
                                opacity="0.8"
                                rx="1"
                            />
                            <rect
                                x="38"
                                y="20"
                                width="4"
                                height="16"
                                fill="white"
                                opacity="0.8"
                                rx="1"
                            />
                            <path
                                d="M6 20 Q8 14 10 20 Z"
                                fill="white"
                                opacity="0.8"
                            />
                            <path
                                d="M38 20 Q40 14 42 20 Z"
                                fill="white"
                                opacity="0.8"
                            />
                            {/* Book */}
                            <rect
                                x="17"
                                y="28"
                                width="6"
                                height="8"
                                rx="1"
                                fill="#8dbf72"
                            />
                            <rect
                                x="25"
                                y="28"
                                width="6"
                                height="8"
                                rx="1"
                                fill="#8dbf72"
                            />
                            <rect
                                x="22.5"
                                y="27"
                                width="3"
                                height="10"
                                fill="#527840"
                                rx="0.5"
                            />
                        </svg>

                        {/* Live dot */}
                        <span className="absolute -top-0.5 -right-0.5 flex size-3.5">
                            <span className="absolute inline-flex size-full animate-ping rounded-full bg-[#22c55e] opacity-60" />
                            <span className="relative inline-flex size-3.5 rounded-full border-2 border-[#181a48] bg-[#22c55e]" />
                        </span>
                    </div>

                    <div className="group-data-[collapsible=icon]:hidden">
                        <h2 className="text-sm leading-tight font-extrabold tracking-wide text-white">
                            {tenancy.current?.name ?? t('brand.name')}
                        </h2>
                        <p className="mt-0.5 text-[10px] font-medium tracking-wider text-slate-400">
                            {tenancy.current
                                ? t(`role.${tenancy.current.role}` as Parameters<typeof t>[0])
                                : t('brand.place')}
                        </p>
                    </div>
                </Link>
            </SidebarHeader>

            {/* ── Navigation: generated from lib/navigation.ts + server capabilities ── */}
            <SidebarContent className="gap-1 px-3 pt-3 pb-2">
                {groups.map((group) => {
                    const open = !collapsed.includes(group.key);
                    const showLabel = groups.length > 1;
                    return (
                        <SidebarGroup key={group.key} className="p-0">
                            {showLabel && (
                                <SidebarGroupLabel asChild className={`px-2 text-[10px] font-bold tracking-[0.08em] text-slate-400 uppercase hover:text-white ${isRtl ? 'h-auto min-h-10 leading-[2.8]' : 'h-7'}`}>
                                    <button
                                        type="button"
                                        onClick={() => toggleGroup(group.key)}
                                        aria-expanded={open}
                                        className="flex w-full items-center justify-between"
                                    >
                                        {t(group.label)}
                                        <ChevronDown className={`size-3.5 transition-transform ${open ? '' : '-rotate-90 rtl:rotate-90'}`} />
                                    </button>
                                </SidebarGroupLabel>
                            )}
                            {/* In icon-only mode groups are always shown so every link stays reachable. */}
                            <SidebarMenu className={`gap-1 ${open ? '' : 'hidden group-data-[collapsible=icon]:flex'}`}>
                                {group.items.map((item) => {
                                    const active = isNavItemActive(item, page.url);
                                    const label = t(item.label);
                                    return (
                                        <SidebarMenuItem key={item.key}>
                                            <SidebarMenuButton
                                                asChild
                                                isActive={active}
                                                tooltip={{ children: label }}
                                                className={`rounded-xl text-xs font-semibold transition-all duration-150 ${isRtl ? 'h-14 px-2 leading-[2.8]' : 'h-10 px-3'} ${
                                                    active
                                                        ? '!bg-[#1db869] !text-white shadow-md shadow-green-500/30 hover:!bg-[#18a85e] hover:!text-white'
                                                        : 'text-slate-300 hover:!bg-white/10 hover:!text-white'
                                                }`}
                                            >
                                                <Link href={item.href} className="flex items-center gap-3" aria-current={active ? 'page' : undefined}>
                                                    <item.icon className={`size-4 shrink-0 ${active ? 'text-white' : 'text-slate-400'}`} />
                                                    <span className={isRtl ? '!overflow-visible !text-clip !whitespace-nowrap' : 'truncate'}>{label}</span>
                                                </Link>
                                            </SidebarMenuButton>
                                        </SidebarMenuItem>
                                    );
                                })}
                            </SidebarMenu>
                        </SidebarGroup>
                    );
                })}
            </SidebarContent>

            <SidebarFooter className="border-t border-white/10 p-2">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
