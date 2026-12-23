import { Link, usePage } from '@inertiajs/react';
import { ChevronRight, Home } from 'lucide-react';
import { useI18n } from '@/lib/i18n';
import { buildNavigation } from '@/lib/navigation';

/** Where the page sits in the menu, with the menu's own names and links. */
export function AdminBreadcrumb() {
    const page = usePage();
    const { t } = useI18n();
    const path = page.url.split(/[?#]/)[0];

    if (!path.startsWith('/admin')) return null;

    const place = buildNavigation(page.props.auth.can ?? {})
        .flatMap((group) => group.items.map((item) => ({ group, item })))
        .filter(
            ({ item }) =>
                path === item.href || path.startsWith(`${item.href}/`),
        )
        .sort((a, b) => b.item.href.length - a.item.href.length)[0];

    if (!place) return null;

    const { group, item } = place;
    const crumb = 'flex min-w-0 items-center gap-1.5';
    const arrow = (
        <ChevronRight
            className="size-3 shrink-0 text-muted-foreground/60 rtl:rotate-180"
            aria-hidden="true"
        />
    );

    return (
        <nav
            aria-label={t('nav.breadcrumb')}
            className="border-b border-border/70 bg-card px-4 py-2.5 sm:px-6"
        >
            <ol className="flex min-w-0 items-center gap-1.5 overflow-hidden text-xs">
                <li className="shrink-0">
                    <Link
                        href="/admin/dashboard"
                        aria-label={t('nav.dashboard')}
                        className="rounded text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    >
                        <Home className="size-3.5" aria-hidden="true" />
                    </Link>
                </li>
                {group.items.length > 1 && (
                    <li className={`${crumb} text-muted-foreground`}>
                        {arrow}
                        <span className="truncate">{t(group.label)}</span>
                    </li>
                )}
                <li className={crumb}>
                    {arrow}
                    {path === item.href ? (
                        <span
                            aria-current="page"
                            className="truncate font-semibold text-foreground"
                        >
                            {t(item.label)}
                        </span>
                    ) : (
                        <Link
                            href={item.href}
                            className="truncate text-muted-foreground hover:text-foreground"
                        >
                            {t(item.label)}
                        </Link>
                    )}
                </li>
            </ol>
        </nav>
    );
}
