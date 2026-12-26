import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Palette, ShieldCheck, UserRound } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { TranslationKey } from '@/lib/i18n';
import { useI18n } from '@/lib/i18n';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { show as twoFactor } from '@/routes/two-factor';
import type { NavItem } from '@/types';

const tabs: { key: TranslationKey; href: NavItem['href']; icon: LucideIcon }[] =
    [
        { key: 'settings.tab.profile', href: edit(), icon: UserRound },
        {
            key: 'settings.tab.security',
            href: editSecurity(),
            icon: ShieldCheck,
        },
        {
            key: 'settings.tab.appearance',
            href: editAppearance(),
            icon: Palette,
        },
    ];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { t, dir } = useI18n();

    return (
        <div dir={dir} className="mx-auto w-full max-w-5xl px-4 py-6 sm:px-6">
            <header className="mb-6 space-y-1 text-start">
                <h2 className="text-xl font-semibold tracking-tight sm:text-2xl">
                    {t('settings.title')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {t('settings.description')}
                </p>
            </header>

            <nav
                aria-label={t('settings.title')}
                // The row scrolls sideways on a narrow phone, never up and down.
                className="-mx-4 mb-6 overflow-x-auto overflow-y-hidden border-b border-border px-4 sm:mx-0 sm:px-0"
            >
                <ul className="flex min-w-max gap-1">
                    {tabs.map(({ key, href, icon: Icon }) => {
                        const active =
                            isCurrentOrParentUrl(href) ||
                            (key === 'settings.tab.security' &&
                                isCurrentOrParentUrl(twoFactor()));
                        return (
                            <li key={toUrl(href)}>
                                <Link
                                    href={href}
                                    prefetch
                                    aria-current={active ? 'page' : undefined}
                                    className={cn(
                                        'flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium whitespace-nowrap transition-colors sm:px-4',
                                        active
                                            ? 'border-primary text-foreground'
                                            : 'border-transparent text-muted-foreground hover:border-border hover:text-foreground',
                                    )}
                                >
                                    <Icon className="size-4 shrink-0" />
                                    {t(key)}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            </nav>

            <section className="w-full text-start">{children}</section>
        </div>
    );
}
