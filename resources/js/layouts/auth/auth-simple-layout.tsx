import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarCheck,
    Languages,
    Moon,
    ShieldCheck,
    Sun,
    Users,
    Wallet,
} from 'lucide-react';
import { useAppearance } from '@/hooks/use-appearance';
import { LOCALES, useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

/** Shared field styling for the auth forms (token based, works in both themes). */
export const authInputClass =
    'h-11 rounded-xl border-border-strong bg-card text-foreground placeholder:text-foreground-faint focus-visible:border-brand focus-visible:ring-brand/30 aria-invalid:border-danger-ink dark:bg-muted';

const FEATURES: { icon: typeof Users; key: TranslationKey }[] = [
    { icon: Users, key: 'auth.feature.students' },
    { icon: CalendarCheck, key: 'auth.feature.attendance' },
    { icon: Wallet, key: 'auth.feature.fees' },
    { icon: ShieldCheck, key: 'auth.feature.secure' },
];

/** At a madrasa's own address: its name and logo. Elsewhere the software's. */
function useHostBrand() {
    const { t } = useI18n();
    const { madrasaHost } = usePage().props;

    return {
        name: madrasaHost?.name ?? t('brand.name'),
        place: madrasaHost ? '' : t('brand.place'),
        logo: madrasaHost?.logo_url ?? '/images/logo.webp',
        // A closed website only leads back to the sign-in page.
        website: madrasaHost?.website ?? true,
    };
}

function Logo({ className }: { className: string }) {
    const { logo } = useHostBrand();

    return (
        <span
            className={`flex shrink-0 items-center justify-center rounded-2xl bg-[#f7f4e8] p-1 shadow-md ring-1 ring-black/5 ${className}`}
        >
            <img
                src={logo}
                alt=""
                width={179}
                height={192}
                className="size-full object-contain"
            />
        </span>
    );
}

/**
 * Split auth layout: brand panel (desktop) beside a single form column.
 * Page titles may be translation keys (e.g. "auth.login.title"); plain strings
 * are shown as-is so existing callers keep working.
 */
export default function AuthSimpleLayout({
    children,
    title = '',
    description = '',
    wide = false,
}: AuthLayoutProps) {
    const { t, locale, setLocale } = useI18n();
    const brand = useHostBrand();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';
    const label = (value: string) =>
        value.startsWith('auth.') ? t(value as TranslationKey) : value;

    return (
        <div className="auth-shell public-site flex min-h-svh bg-page text-foreground">
            <aside className="relative hidden w-[42%] max-w-xl flex-col justify-between overflow-hidden bg-plum-800 p-10 text-white lg:flex">
                {/* Mihrab arches, matching the public website. */}
                <svg
                    aria-hidden="true"
                    viewBox="0 0 400 400"
                    preserveAspectRatio="xMidYMax meet"
                    className="pointer-events-none absolute inset-x-0 bottom-0 h-3/4 w-full text-white opacity-[0.07]"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="2"
                >
                    {[0, 24, 48, 72].map((inset) => (
                        <path
                            key={inset}
                            d={`M${60 + inset} 400V${190 + inset / 2}C${60 + inset} ${110 + inset} ${150 + inset / 2} ${90 + inset} 200 ${30 + inset}C${250 - inset / 2} ${90 + inset} ${340 - inset} ${110 + inset} ${340 - inset} ${190 + inset / 2}V400`}
                        />
                    ))}
                </svg>

                <Link
                    href={home()}
                    className="relative flex items-center gap-3 rounded-lg focus-visible:outline-2 focus-visible:outline-white"
                >
                    <Logo className="size-12" />
                    <span>
                        <span className="block text-base font-bold">
                            <bdi>{brand.name}</bdi>
                        </span>
                        <span className="block text-xs text-white/75">
                            {brand.place}
                        </span>
                    </span>
                </Link>

                <div className="relative space-y-6">
                    <p
                        className="font-arabic text-2xl leading-loose text-amber-200"
                        lang="ar"
                        dir="rtl"
                    >
                        طَلَبُ الْعِلْمِ فَرِيضَةٌ عَلَى كُلِّ مُسْلِمٍ
                    </p>
                    <div className="space-y-3">
                        <p className="text-3xl leading-tight font-bold">
                            {t('auth.panelTitle')}
                        </p>
                        <p className="max-w-md text-sm leading-relaxed text-white/80">
                            {t('auth.panelBody')}
                        </p>
                    </div>
                    <ul className="grid gap-3">
                        {FEATURES.map(({ icon: Icon, key }) => (
                            <li
                                key={key}
                                className="flex items-center gap-3 text-sm text-white/90"
                            >
                                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/10">
                                    <Icon
                                        className="size-4 text-spring-green-300"
                                        aria-hidden
                                    />
                                </span>
                                {t(key)}
                            </li>
                        ))}
                    </ul>
                </div>

                <p className="relative text-xs text-white/60">
                    © {new Date().getFullYear()} <bdi>{brand.name}</bdi>.{' '}
                    {t('auth.rights')}
                </p>
            </aside>

            <div className="flex min-w-0 flex-1 flex-col">
                <header className="flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-8">
                    {brand.website && (
                        <Link
                            href={home()}
                            className="inline-flex min-h-10 items-center gap-2 rounded-lg text-sm font-medium text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring"
                        >
                            <ArrowLeft
                                className="size-4 rtl:rotate-180"
                                aria-hidden
                            />
                            {t('auth.homeLink')}
                        </Link>
                    )}
                    <div className="ms-auto flex items-center gap-2">
                        <label className="relative flex items-center">
                            <span className="sr-only">
                                {t('header.language')}
                            </span>
                            <Languages
                                className="pointer-events-none absolute start-2.5 size-4 text-muted-foreground"
                                aria-hidden
                            />
                            <select
                                value={locale}
                                onChange={(event) =>
                                    setLocale(
                                        event.target.value as typeof locale,
                                    )
                                }
                                className="h-10 appearance-none rounded-xl border border-border-strong bg-card ps-8 pe-3 text-sm font-medium text-foreground focus-visible:ring-2 focus-visible:ring-brand/30 focus-visible:outline-none"
                            >
                                {LOCALES.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.native}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <button
                            type="button"
                            onClick={() =>
                                updateAppearance(isDark ? 'light' : 'dark')
                            }
                            aria-label={
                                isDark
                                    ? t('header.toLight')
                                    : t('header.toDark')
                            }
                            title={
                                isDark
                                    ? t('header.toLight')
                                    : t('header.toDark')
                            }
                            className="flex size-10 items-center justify-center rounded-xl border border-border-strong bg-card text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring"
                        >
                            {isDark ? (
                                <Sun className="size-4" />
                            ) : (
                                <Moon className="size-4" />
                            )}
                        </button>
                    </div>
                </header>

                <main className="flex flex-1 items-center justify-center px-4 pt-2 pb-10 sm:px-8">
                    <div
                        className={`w-full ${wide ? 'max-w-[680px]' : 'max-w-[440px]'}`}
                    >
                        <div className="mb-5 flex items-center justify-center gap-3 lg:hidden">
                            <Logo className="size-14" />
                            <span className="leading-tight">
                                <span className="block text-base font-bold text-brand-ink">
                                    <bdi>{brand.name}</bdi>
                                </span>
                                <span className="block text-xs text-muted-foreground">
                                    {brand.place}
                                </span>
                            </span>
                        </div>

                        <div className="rounded-3xl border border-border bg-card p-5 shadow-[0_24px_60px_-32px_rgba(57,33,57,0.4)] sm:p-8">
                            <div className="mb-6 space-y-1.5">
                                <h1 className="text-2xl font-bold tracking-tight text-foreground">
                                    {label(title)}
                                </h1>
                                {description && (
                                    <p className="text-sm leading-relaxed text-muted-foreground">
                                        {label(description)}
                                    </p>
                                )}
                            </div>
                            {children}
                        </div>
                    </div>
                </main>
            </div>
        </div>
    );
}
