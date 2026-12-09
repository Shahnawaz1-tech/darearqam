import { Link } from '@inertiajs/react';
import { BookOpenCheck, CalendarCheck, Languages, Moon, ShieldCheck, Sun, Users, Wallet } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { useAppearance } from '@/hooks/use-appearance';
import { LOCALES, useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

/** Shared field styling for the auth forms (token based, works in both themes). */
export const authInputClass =
    'h-11 rounded-xl border-border bg-card text-foreground placeholder:text-foreground-faint focus-visible:border-brand focus-visible:ring-brand/20 dark:bg-muted';

const FEATURES: { icon: typeof Users; key: TranslationKey }[] = [
    { icon: Users, key: 'auth.feature.students' },
    { icon: CalendarCheck, key: 'auth.feature.attendance' },
    { icon: Wallet, key: 'auth.feature.fees' },
    { icon: ShieldCheck, key: 'auth.feature.secure' },
];


/** Faint Islamic skyline (dome and minarets) behind the mobile login. */
function MosqueSkyline() {
    return (
        <svg
            aria-hidden="true"
            viewBox="0 0 400 120"
            preserveAspectRatio="xMidYMax slice"
            className="pointer-events-none absolute inset-x-0 top-0 h-40 w-full text-plum opacity-[0.09] sm:hidden"
            fill="currentColor"
        >
            <path d="M20 120V50l8-16 8 16v70zM364 120V50l8-16 8 16v70zM70 120V70l6-12 6 12v50zM318 120V70l6-12 6 12v50z" />
            <path d="M130 120V80a70 70 0 0 1 140 0v40z" />
            <path d="M200 6c4 8 10 12 10 22h-20c0-10 6-14 10-22z" />
        </svg>
    );
}

/**
 * Split auth layout: brand panel (desktop) + form card.
 * Page titles may be translation keys (e.g. "auth.login.title"); plain strings
 * are shown as-is so existing callers keep working.
 */
export default function AuthSimpleLayout({ children, title = '', description = '', wide = false }: AuthLayoutProps) {
    const { t, locale, setLocale } = useI18n();
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';
    const label = (value: string) => (value.startsWith('auth.') ? t(value as TranslationKey) : value);

    return (
        <div className="flex min-h-svh bg-page text-foreground">
            {/* ── Brand panel ── */}
            <aside className="relative hidden w-[44%] max-w-xl flex-col justify-between overflow-hidden bg-[#6b1f7c] p-10 text-white lg:flex">
                <div
                    aria-hidden="true"
                    className="absolute inset-0 opacity-[0.07]"
                    style={{
                        backgroundImage:
                            'linear-gradient(135deg, #fff 25%, transparent 25%), linear-gradient(225deg, #fff 25%, transparent 25%), linear-gradient(45deg, #fff 25%, transparent 25%), linear-gradient(315deg, #fff 25%, transparent 25%)',
                        backgroundPosition: '14px 0, 14px 0, 0 0, 0 0',
                        backgroundSize: '28px 28px',
                    }}
                />
                <div aria-hidden="true" className="absolute -end-24 -bottom-24 size-80 rounded-full bg-emerald-400/10 blur-2xl" />

                <Link href={home()} className="relative flex items-center gap-3">
                    <span className="flex size-12 items-center justify-center overflow-hidden rounded-2xl bg-[#f7f4e8] p-1 shadow-md ring-1 ring-white/30">
                        <AppLogoIcon className="size-full object-contain" />
                    </span>
                    <span>
                        <span className="block text-base font-bold tracking-wide">{t('brand.name')}</span>
                        <span className="block text-xs font-medium text-emerald-100/80">{t('brand.place')}</span>
                    </span>
                </Link>

                <div className="relative space-y-6">
                    <p className="font-arabic text-2xl leading-loose text-amber-200" lang="ar" dir="rtl">
                        طَلَبُ الْعِلْمِ فَرِيضَةٌ عَلَى كُلِّ مُسْلِمٍ
                    </p>
                    <div className="space-y-3">
                        <h2 className="text-3xl leading-tight font-black">{t('auth.panelTitle')}</h2>
                        <p className="max-w-md text-sm leading-relaxed text-emerald-50/80">{t('auth.panelBody')}</p>
                    </div>
                    <ul className="grid gap-3 sm:grid-cols-2">
                        {FEATURES.map(({ icon: Icon, key }) => (
                            <li key={key} className="flex items-center gap-2.5 rounded-xl border border-white/10 bg-white/5 px-3 py-2.5 text-sm">
                                <Icon className="size-4 shrink-0 text-emerald-300" aria-hidden />
                                {t(key)}
                            </li>
                        ))}
                    </ul>
                </div>

                <p className="relative text-xs text-emerald-100/60">
                    © {new Date().getFullYear()} {t('brand.name')}. {t('auth.rights')}
                </p>
            </aside>

            {/* ── Form side ── */}
            <div className="flex flex-1 flex-col">
                <header className="relative flex items-center justify-between gap-3 overflow-hidden px-4 py-4 sm:px-8">
                    <Link href={home()} className="relative z-10 inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground">
                        <BookOpenCheck className="size-4" aria-hidden />
                        {t('auth.homeLink')}
                    </Link>
                    <div
                        aria-hidden="true"
                        className="absolute -bottom-5 left-[-10%] h-10 w-[120%] rounded-[50%] bg-card"
                    />
                    <div className="z-10 flex items-center gap-2">
                        <label className="relative flex items-center">
                            <span className="sr-only">{t('header.language')}</span>
                            <Languages className="pointer-events-none absolute start-2.5 size-4 text-muted-foreground" aria-hidden />
                            <select
                                value={locale}
                                onChange={(event) => setLocale(event.target.value as typeof locale)}
                                className="h-9 appearance-none rounded-xl border border-border bg-card ps-8 pe-3 text-sm font-medium text-foreground shadow-xs focus-visible:ring-2 focus-visible:ring-brand/30 focus-visible:outline-none"
                            >
                                {LOCALES.map((item) => <option key={item.value} value={item.value}>{item.native}</option>)}
                            </select>
                        </label>
                        <button
                            type="button"
                            onClick={() => updateAppearance(isDark ? 'light' : 'dark')}
                            aria-label={isDark ? t('header.toLight') : t('header.toDark')}
                            title={isDark ? t('header.toLight') : t('header.toDark')}
                            className="flex size-9 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground shadow-xs transition hover:text-foreground"
                        >
                            {isDark ? <Sun className="size-4" /> : <Moon className="size-4" />}
                        </button>
                    </div>
                </header>

                <main className="relative flex flex-1 items-center justify-center overflow-hidden bg-butter-cream-100 px-4 pb-24 sm:bg-background sm:px-8 sm:pb-10">
                    <MosqueSkyline />
                    <div className={`relative z-10 w-full ${wide ? 'max-w-[680px]' : 'max-w-[420px]'}`}>
                        {/* Compact brand for small screens */}
                        <div className="mb-6 flex flex-col items-center gap-2 pt-2 text-center lg:hidden">
                            <span className="flex size-16 items-center justify-center overflow-hidden rounded-2xl bg-[#f7f4e8] p-1 shadow-md ring-1 ring-border">
                                <AppLogoIcon className="size-full object-contain" />
                            </span>
                            <span className="text-base leading-tight font-bold text-[#4a174f]">{t('brand.name')}</span>
                            <span className="text-xs text-muted-foreground">{t('brand.place')}</span>
                        </div>

                        <div className="rounded-3xl border-0 bg-transparent p-0 sm:border sm:border-border sm:bg-card sm:p-8 sm:shadow-[0_24px_60px_-28px_rgba(18,61,48,0.35)]">
                            <div className="mb-6 space-y-1.5">
                                <h1 className="text-2xl font-bold tracking-tight text-foreground">{label(title)}</h1>
                                {description && <p className="text-sm leading-relaxed text-muted-foreground">{label(description)}</p>}
                            </div>
                            {children}
                        </div>
                    </div>
                    <div aria-hidden="true" className="pointer-events-none absolute inset-x-0 bottom-0 h-20 sm:hidden">
                        <div className="absolute -bottom-10 left-[-15%] h-24 w-[130%] rounded-[50%] bg-spring-green-500/70" />
                        <div className="absolute -bottom-12 left-[-15%] h-24 w-[130%] rounded-[50%] bg-plum" />
                    </div>
                </main>

                <footer
                    className={`border-t border-border bg-subtle px-4 text-center text-xs text-muted-foreground ${wide ? 'py-[15px]' : 'py-3'}`}
                >
                    Madrasa Dar-e-Arqam · {new Date().getFullYear()}
                </footer>
            </div>
        </div>
    );
}
