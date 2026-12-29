import { Link } from '@inertiajs/react';
import { ArrowLeft, ChevronRight, Home } from 'lucide-react';
import { useI18n } from '@/lib/i18n';
import { stepBack } from '@/lib/navigation';
import { useNavigation } from '@/hooks/use-navigation';

const link =
    'rounded text-muted-foreground underline-offset-4 hover:text-foreground hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

/**
 * Where the page sits in the menu, with the menu's own names and links, and a
 * way one step back. A phone does not need it on the start page.
 */
export function AdminBreadcrumb({ phone = false }: { phone?: boolean }) {
    const { t } = useI18n();
    const { url, active, home } = useNavigation();
    const path = url.split(/[?#]/)[0];

    if (!/^\/(admin|platform)(\/|$)/.test(path) || !active) return null;

    const { group, item } = active;
    const back =
        item.key === 'admission-settings' ? null : stepBack(active, url, home);

    if (phone && !back) return null;

    // The group opens on its first page, unless that is the page already open.
    const start = group.items[0];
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
            className="flex min-w-0 items-center gap-3 border-b border-border/70 bg-card px-3 py-1.5 text-xs sm:px-5 print:hidden"
        >
            {back && (
                <Link
                    href={back.href}
                    title={t('nav.backTo', { page: t(back.label) })}
                    aria-label={t('nav.backTo', { page: t(back.label) })}
                    className="group inline-flex h-8 shrink-0 items-center gap-1.5 rounded-lg border border-border bg-background px-2.5 font-semibold text-foreground transition-colors hover:border-brand/40 hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <span className="rtl:rotate-180">
                        <ArrowLeft
                            className="size-3.5 transition-transform group-hover:-translate-x-0.5 motion-reduce:transition-none"
                            aria-hidden="true"
                        />
                    </span>
                    {t('mobile.back')}
                </Link>
            )}
            <ol className="flex min-h-8 min-w-0 items-center gap-1.5 overflow-hidden">
                {/* A phone has Home in the bar below, and needs the room for the names. */}
                <li className={phone ? 'hidden' : 'shrink-0'}>
                    <Link
                        href={home}
                        aria-label={t('nav.dashboard')}
                        className={`${link} block p-1.5`}
                    >
                        <Home className="size-3.5" aria-hidden="true" />
                    </Link>
                </li>
                {group.items.length > 1 && (
                    <li className={crumb}>
                        {!phone && arrow}
                        {path === start.href ? (
                            <span className="truncate text-muted-foreground">
                                {t(group.label)}
                            </span>
                        ) : (
                            <Link
                                href={start.href}
                                className={`${link} truncate py-1`}
                            >
                                {t(group.label)}
                            </Link>
                        )}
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
                            className={`${link} truncate py-1`}
                        >
                            {t(item.label)}
                        </Link>
                    )}
                </li>
            </ol>
        </nav>
    );
}
