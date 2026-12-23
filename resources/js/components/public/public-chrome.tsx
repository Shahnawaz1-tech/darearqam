import { Link, usePage } from '@inertiajs/react';
import { Menu, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import LanguageSwitcher from '@/components/language-switcher';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { dashboard, login, product, register } from '@/routes';
import { privacy, terms } from '@/routes/legal';
import { create as applyMadrasa } from '@/routes/madrasa-application';
import { site as schoolSite } from '@/routes/madrasa';
import type { SiteContent } from '@/types/site';

type ChromeProps = { site: SiteContent; hasSchoolWebsite: boolean };

const SECTIONS: { id: string; key: TranslationKey }[] = [
    { id: 'home', key: 'site.nav.home' },
    { id: 'features', key: 'site.nav.features' },
    { id: 'modules', key: 'site.nav.modules' },
    { id: 'solutions', key: 'site.nav.solutions' },
    { id: 'about', key: 'site.nav.about' },
    { id: 'contact', key: 'site.nav.contact' },
];

export const primaryButton =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand px-5 text-sm font-semibold text-brand-foreground shadow-md transition-colors hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:opacity-60';
export const secondaryButton =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-border-strong bg-card px-5 text-sm font-semibold text-foreground transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';
const navLink =
    'rounded-lg px-2 py-2 text-sm font-medium text-foreground-tertiary transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring';

/** In-page on the software page; from elsewhere, a link back to that page. */
function useSectionHref() {
    const { component } = usePage();
    const base = component === 'landing' ? '' : product.url();

    return (id: string) => `${base}#${id}`;
}

export function BrandMark() {
    const { t } = useI18n();

    return (
        <Link
            href={product()}
            className="flex min-w-0 items-center gap-2.5 rounded-lg focus-visible:outline-2 focus-visible:outline-ring"
        >
            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#f7f4e8] p-1 ring-1 ring-border">
                <img
                    src="/images/logo.webp"
                    alt=""
                    width={179}
                    height={192}
                    className="size-full object-contain"
                />
            </span>
            <span className="min-w-0 leading-tight">
                <span className="block truncate text-base font-bold text-foreground">
                    {t('site.brand')}
                </span>
                <span className="block truncate text-xs text-muted-foreground">
                    {t('site.brandSub')}
                </span>
            </span>
        </Link>
    );
}

export function PublicHeader({
    hasSchoolWebsite,
}: Pick<ChromeProps, 'hasSchoolWebsite'>) {
    const { t } = useI18n();
    const { auth } = usePage<{ auth: { user: unknown } }>().props;
    const [open, setOpen] = useState(false);
    const toggle = useRef<HTMLButtonElement>(null);
    const sectionHref = useSectionHref();

    useEffect(() => {
        if (!open) return;
        const close = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') return;
            setOpen(false);
            toggle.current?.focus();
        };
        window.addEventListener('keydown', close);

        return () => window.removeEventListener('keydown', close);
    }, [open]);

    const account = auth.user ? (
        <Link href={dashboard()} className={primaryButton}>
            {t('nav.dashboard')}
        </Link>
    ) : (
        <>
            <Link href={login()} className={secondaryButton}>
                {t('site.nav.login')}
            </Link>
            <a
                href={sectionHref('contact')}
                onClick={() => setOpen(false)}
                className={primaryButton}
            >
                {t('site.nav.getStarted')}
            </a>
        </>
    );

    return (
        <header className="sticky top-0 z-40 border-b border-border bg-card/95 backdrop-blur">
            <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-2.5 sm:px-6 lg:px-8">
                <BrandMark />
                <nav
                    aria-label={t('site.nav.label')}
                    className="hidden items-center gap-1 xl:flex"
                >
                    {SECTIONS.map((section) => (
                        <a
                            key={section.id}
                            href={sectionHref(section.id)}
                            className={navLink}
                        >
                            {t(section.key)}
                        </a>
                    ))}
                </nav>
                <div className="flex items-center gap-2">
                    <LanguageSwitcher />
                    <div className="hidden items-center gap-2 md:flex">
                        {account}
                    </div>
                    <button
                        ref={toggle}
                        type="button"
                        onClick={() => setOpen((value) => !value)}
                        aria-expanded={open}
                        aria-controls="public-menu"
                        aria-label={t('site.nav.menu')}
                        className="flex size-11 items-center justify-center rounded-xl border border-border bg-card focus-visible:outline-2 focus-visible:outline-ring xl:hidden"
                    >
                        {open ? (
                            <X className="size-5" aria-hidden />
                        ) : (
                            <Menu className="size-5" aria-hidden />
                        )}
                    </button>
                </div>
            </div>
            {open && (
                <nav
                    id="public-menu"
                    aria-label={t('site.nav.label')}
                    className="max-h-[calc(100svh-4.5rem)] overflow-y-auto border-t border-border bg-card px-4 pt-2 pb-4 xl:hidden"
                >
                    <ul className="grid gap-1">
                        {SECTIONS.map((section) => (
                            <li key={section.id}>
                                <a
                                    href={sectionHref(section.id)}
                                    onClick={() => setOpen(false)}
                                    className={`block ${navLink}`}
                                >
                                    {t(section.key)}
                                </a>
                            </li>
                        ))}
                        {hasSchoolWebsite && (
                            <li>
                                <Link
                                    href={schoolSite()}
                                    className={`block ${navLink}`}
                                >
                                    {t('site.nav.school')}
                                </Link>
                            </li>
                        )}
                    </ul>
                    <div className="mt-3 grid gap-2 md:hidden">{account}</div>
                </nav>
            )}
        </header>
    );
}

export function PublicFooter({ site, hasSchoolWebsite }: ChromeProps) {
    const { t, locale } = useI18n();
    const sectionHref = useSectionHref();
    const has = (text: Record<string, string>) =>
        Object.values(text).some(Boolean);
    const address = site.contact_address[locale] || site.contact_address.en;
    const link =
        'inline-block rounded py-1 text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring';
    const heading = 'mb-2 text-sm font-semibold text-foreground';

    return (
        <footer className="border-t border-border bg-card text-sm">
            <div className="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:grid-cols-2 sm:px-6 lg:grid-cols-4 lg:px-8">
                <div className="space-y-3">
                    <BrandMark />
                    <p className="max-w-xs leading-relaxed text-muted-foreground">
                        {site.footer_text[locale] || t('site.footer.text')}
                    </p>
                </div>
                <div>
                    <h2 className={heading}>{t('site.footer.product')}</h2>
                    <ul>
                        {SECTIONS.slice(1, 5).map((section) => (
                            <li key={section.id}>
                                <a href={sectionHref(section.id)} className={link}>
                                    {t(section.key)}
                                </a>
                            </li>
                        ))}
                    </ul>
                </div>
                <div>
                    <h2 className={heading}>{t('site.footer.account')}</h2>
                    <ul>
                        <li>
                            <Link href={login()} className={link}>
                                {t('site.nav.login')}
                            </Link>
                        </li>
                        <li>
                            <Link href={applyMadrasa()} className={link}>
                                {t('auth.madrasa.title')}
                            </Link>
                        </li>
                        <li>
                            <Link href={register()} className={link}>
                                {t('site.footer.register')}
                            </Link>
                        </li>
                        {hasSchoolWebsite && (
                            <li>
                                <Link href={schoolSite()} className={link}>
                                    {t('site.nav.school')}
                                </Link>
                            </li>
                        )}
                    </ul>
                </div>
                <div>
                    <h2 className={heading}>{t('site.nav.contact')}</h2>
                    <ul>
                        <li>
                            <a href={sectionHref('contact')} className={link}>
                                {t('site.form.type.demo')}
                            </a>
                        </li>
                        {site.contact_email && (
                            <li>
                                <a
                                    href={`mailto:${site.contact_email}`}
                                    dir="ltr"
                                    className={`${link} break-all`}
                                >
                                    {site.contact_email}
                                </a>
                            </li>
                        )}
                        {site.contact_phone && (
                            <li>
                                <a
                                    href={`tel:${site.contact_phone.replace(/[^+\d]/g, '')}`}
                                    dir="ltr"
                                    className={link}
                                >
                                    {site.contact_phone}
                                </a>
                            </li>
                        )}
                        {address && (
                            <li className="py-1 whitespace-pre-line text-muted-foreground">
                                {address}
                            </li>
                        )}
                    </ul>
                </div>
            </div>
            <div className="border-t border-border">
                <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-4 text-xs text-muted-foreground sm:px-6 lg:px-8">
                    <p>
                        © {new Date().getFullYear()} {t('site.brand')}.{' '}
                        {t('auth.rights')}
                    </p>
                    <div className="flex gap-4">
                        {has(site.privacy) && (
                            <Link href={privacy()} className={link}>
                                {t('site.footer.privacy')}
                            </Link>
                        )}
                        {has(site.terms) && (
                            <Link href={terms()} className={link}>
                                {t('site.footer.terms')}
                            </Link>
                        )}
                    </div>
                </div>
            </div>
        </footer>
    );
}

export function SkipLink() {
    const { t } = useI18n();

    return (
        <a
            href="#content"
            className="sr-only rounded-lg bg-brand px-4 py-2 text-brand-foreground focus:not-sr-only focus:fixed focus:start-3 focus:top-3 focus:z-50"
        >
            {t('site.skip')}
        </a>
    );
}
