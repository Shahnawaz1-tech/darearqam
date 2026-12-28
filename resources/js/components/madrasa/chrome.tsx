import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowUp,
    ChevronDown,
    Mail,
    Menu,
    MessageCircle,
    Phone,
    Search,
    X,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useEffect, useState } from 'react';
import LanguageSwitcher from '@/components/language-switcher';
import { useI18n } from '@/lib/i18n';
import { dashboard, login } from '@/routes';
import type { NavItem, Site } from './types';
import { BTN, FIELD, Ornament, SmartLink, useLabel, useSiteHref } from './ui';

/** Whether an address of the menu is the page now open, or leads to it. */
function useIsHere() {
    const siteHref = useSiteHref();
    const path = decodeURI(usePage().url.split(/[?#]/)[0]);
    const home = siteHref('/madrasa');

    return (address: string) => {
        const href = siteHref(address);
        if (href === home) return path === home || path === '/';

        return path === href || path.startsWith(`${href}/`);
    };
}

/** Where a family starts: the online form when it is open, else how admission works. */
function useAdmission(site: Site) {
    const { t } = useI18n();

    return site.apply
        ? { href: '/madrasa/apply', label: t('apply.title') }
        : { href: '/madrasa/page/admissions', label: t('madrasa.inquiry') };
}

export const telHref = (number: string) =>
    `tel:${number.replace(/[^+\d]/g, '')}`;
export const whatsappHref = (number: string) =>
    `https://wa.me/${number.replace(/\D/g, '').replace(/^00/, '')}`;

/** Umm al-Qura calendar, shifted by the madrasa's moon-sighting adjustment. */
export function useToday(timezone: string, hijriOffset: number) {
    const { locale } = useI18n();
    const [dates, setDates] = useState({ hijri: '', gregorian: '' });

    useEffect(() => {
        const update = () => {
            const tag =
                locale === 'ur' ? 'ur-PK' : locale === 'ar' ? 'ar-SA' : 'en-GB';
            const options: Intl.DateTimeFormatOptions = {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
                timeZone: timezone,
            };
            const now = new Date();
            setDates({
                hijri: new Intl.DateTimeFormat(
                    `${tag}-u-ca-islamic-umalqura-nu-latn`,
                    options,
                ).format(new Date(now.getTime() + hijriOffset * 86_400_000)),
                gregorian: new Intl.DateTimeFormat(
                    `${tag}-u-ca-gregory-nu-latn`,
                    options,
                ).format(now),
            });
        };
        update();
        const id = setInterval(update, 60_000);

        return () => clearInterval(id);
    }, [locale, timezone, hijriOffset]);

    return dates;
}

function TopBar({ site }: { site: Site }) {
    const label = useLabel();
    const { hijri, gregorian } = useToday(site.timezone, site.hijriOffset);

    return (
        <div className="bg-forest-deep text-xs text-white/85">
            <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-1.5 sm:px-6 lg:px-8">
                <div className="flex min-w-0 flex-wrap items-center gap-x-3">
                    <span className="text-gold">{hijri}</span>
                    <span>{gregorian}</span>
                    {site.announcement &&
                        (site.announcement.url ? (
                            <SmartLink
                                href={site.announcement.url}
                                className="underline underline-offset-4 hover:text-white"
                            >
                                {site.announcement.text}
                            </SmartLink>
                        ) : (
                            <span>{site.announcement.text}</span>
                        ))}
                </div>
                <div className="flex items-center gap-3">
                    {Object.entries(site.social).map(([network, url]) => (
                        <a
                            key={network}
                            href={url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="hidden hover:text-gold md:inline"
                        >
                            {label('social', network)}
                        </a>
                    ))}
                    {site.contact.phone && (
                        <a
                            href={telHref(site.contact.phone)}
                            aria-label={site.contact.phone}
                            className="flex min-h-8 min-w-8 items-center justify-center gap-1 hover:text-gold"
                        >
                            <Phone className="size-3.5" />
                            <span dir="ltr" className="hidden sm:inline">
                                {site.contact.phone}
                            </span>
                        </a>
                    )}
                    {site.contact.email && (
                        <a
                            href={`mailto:${site.contact.email}`}
                            aria-label={site.contact.email}
                            className="flex size-8 items-center justify-center hover:text-gold"
                        >
                            <Mail className="size-3.5" />
                        </a>
                    )}
                    <LanguageSwitcher />
                </div>
            </div>
        </div>
    );
}

function DesktopItem({ item }: { item: NavItem }) {
    const isHere = useIsHere();
    const here =
        isHere(item.url) || !!item.children?.some(({ url }) => isHere(url));
    const link = `flex items-center gap-1 whitespace-nowrap border-b-2 py-3 text-sm font-semibold hover:text-forest ${here ? 'border-gold text-forest' : 'border-transparent text-charcoal'}`;
    if (!item.children?.length) {
        return (
            <SmartLink
                href={item.url}
                className={link}
                aria-current={here ? 'page' : undefined}
            >
                {item.label}
            </SmartLink>
        );
    }

    return (
        <div className="group relative">
            <SmartLink href={item.url} className={link}>
                {item.label}
                <ChevronDown className="size-3.5" aria-hidden="true" />
            </SmartLink>
            {/* Opens on hover and when any link inside has keyboard focus. */}
            <div className="invisible absolute start-0 top-full z-50 min-w-48 rounded-lg border-t-2 border-gold bg-white p-2 opacity-0 shadow-xl transition group-focus-within:visible group-focus-within:opacity-100 group-hover:visible group-hover:opacity-100">
                {item.children.map((child) => (
                    <SmartLink
                        key={child.label + child.url}
                        href={child.url}
                        aria-current={isHere(child.url) ? 'page' : undefined}
                        className={`block rounded-md px-3 py-2 text-sm hover:bg-ivory hover:text-forest ${isHere(child.url) ? 'font-semibold text-forest' : ''}`}
                    >
                        {child.label}
                    </SmartLink>
                ))}
            </div>
        </div>
    );
}

function Header({ site }: { site: Site }) {
    const { t, locale } = useI18n();
    const { auth } = usePage<{ auth: { user: unknown } }>().props;
    const siteHref = useSiteHref();
    const isHere = useIsHere();
    const admission = useAdmission(site);
    const [menu, setMenu] = useState(false);
    const [search, setSearch] = useState(false);
    const [term, setTerm] = useState('');
    const primary = (locale === 'en' ? site.names.ur : site.name) || site.name;
    const secondary = locale === 'en' ? site.name : site.names.en;

    useEffect(
        () =>
            router.on('start', () => {
                setMenu(false);
                setSearch(false);
            }),
        [],
    );

    function submit(event: FormEvent) {
        event.preventDefault();
        if (term.trim().length >= 2)
            router.get(siteHref('/madrasa/search'), { q: term.trim() });
    }

    const portal = (
        <Link
            href={auth?.user ? dashboard() : login()}
            className="text-sm font-semibold text-forest underline-offset-4 hover:underline"
        >
            {auth?.user ? t('madrasa.dashboard') : t('madrasa.portal')}
        </Link>
    );

    return (
        <header
            className="sticky top-0 z-40 border-b border-forest/10 bg-white/95 shadow-sm backdrop-blur"
            onKeyDown={(event) =>
                event.key === 'Escape' && (setMenu(false), setSearch(false))
            }
        >
            <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-2 sm:px-6 lg:px-8">
                <SmartLink
                    href="/madrasa"
                    className="flex min-w-0 items-center gap-3"
                >
                    <img
                        src={site.logo}
                        alt=""
                        className="size-12 shrink-0 object-contain sm:size-14"
                    />
                    <span className="flex min-w-0 flex-col leading-tight">
                        <span className="truncate text-base font-bold text-forest sm:text-xl">
                            {primary}
                        </span>
                        {secondary && secondary !== primary && (
                            <span className="truncate text-xs text-sage">
                                {secondary}
                            </span>
                        )}
                    </span>
                </SmartLink>
                <div className="flex shrink-0 items-center gap-2 sm:gap-3">
                    <span className="hidden md:inline">{portal}</span>
                    <button
                        type="button"
                        onClick={() => setSearch((open) => !open)}
                        aria-expanded={search}
                        aria-label={t('madrasa.search')}
                        className="flex size-11 items-center justify-center rounded-lg hover:bg-ivory"
                    >
                        <Search className="size-5" />
                    </button>
                    <span className="hidden sm:inline">
                        <SmartLink
                            href={admission.href}
                            className={`${BTN} bg-gold text-forest-deep hover:brightness-105`}
                        >
                            {admission.label}
                        </SmartLink>
                    </span>
                    <button
                        type="button"
                        onClick={() => setMenu((open) => !open)}
                        aria-expanded={menu}
                        aria-controls="madrasa-mobile-nav"
                        aria-label={t('madrasa.menu')}
                        className="flex size-11 items-center justify-center rounded-lg border border-forest/15 lg:hidden"
                    >
                        {menu ? (
                            <X className="size-5" />
                        ) : (
                            <Menu className="size-5" />
                        )}
                    </button>
                </div>
            </div>

            <nav
                aria-label={t('madrasa.menu')}
                className="hidden border-t border-forest/10 lg:block"
            >
                <div className="mx-auto flex max-w-7xl flex-wrap justify-center gap-x-5 px-4 xl:gap-x-8 xl:px-8">
                    {site.nav.map((item) => (
                        <DesktopItem key={item.label + item.url} item={item} />
                    ))}
                </div>
            </nav>

            {search && (
                <form
                    onSubmit={submit}
                    role="search"
                    className="border-t border-forest/10 bg-ivory px-4 py-3"
                >
                    <div className="mx-auto flex max-w-2xl gap-2">
                        <input
                            type="search"
                            autoFocus
                            value={term}
                            onChange={(e) => setTerm(e.target.value)}
                            minLength={2}
                            maxLength={80}
                            aria-label={t('madrasa.search')}
                            placeholder={t('madrasa.searchHint')}
                            className={FIELD}
                        />
                        <button
                            type="submit"
                            className={`${BTN} bg-forest text-white`}
                        >
                            {t('madrasa.search')}
                        </button>
                    </div>
                </form>
            )}

            {menu && (
                <nav
                    id="madrasa-mobile-nav"
                    aria-label={t('madrasa.menu')}
                    className="max-h-[70vh] overflow-y-auto border-t border-forest/10 bg-white px-4 py-3 lg:hidden"
                >
                    {site.nav.map((item) => (
                        <div
                            key={item.label + item.url}
                            className="border-b border-forest/5"
                        >
                            <SmartLink
                                href={item.url}
                                onClick={() => setMenu(false)}
                                aria-current={
                                    isHere(item.url) ? 'page' : undefined
                                }
                                className={`block py-3 font-semibold ${isHere(item.url) ? 'text-forest underline decoration-gold decoration-2 underline-offset-8' : ''}`}
                            >
                                {item.label}
                            </SmartLink>
                            {item.children?.map((child) => (
                                <SmartLink
                                    key={child.label + child.url}
                                    href={child.url}
                                    onClick={() => setMenu(false)}
                                    className="block py-2 ps-5 text-sm text-sage"
                                >
                                    {child.label}
                                </SmartLink>
                            ))}
                        </div>
                    ))}
                    <div className="flex items-center justify-between gap-3 py-3">
                        {portal}
                        <SmartLink
                            href={admission.href}
                            className={`${BTN} bg-gold text-forest-deep`}
                        >
                            {admission.label}
                        </SmartLink>
                    </div>
                </nav>
            )}
        </header>
    );
}

function Footer({ site }: { site: Site }) {
    const { t } = useI18n();
    const label = useLabel();
    const heading = 'mb-4 text-base font-bold text-gold';
    const link = 'block py-1 text-white/75 hover:text-white';
    const { address, phone, email, hours } = site.contact;

    return (
        <footer className="pattern bg-forest-deep text-sm text-white">
            <div className="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:grid-cols-2 sm:px-6 lg:flex lg:justify-between lg:px-8">
                <div className="sm:col-span-2 lg:max-w-xs">
                    <img
                        src={site.logo}
                        alt=""
                        className="mb-3 size-16 rounded-lg bg-white object-contain p-1"
                    />
                    <p className="text-lg font-bold">{site.name}</p>
                    {(site.footerText || site.intro) && (
                        <p className="mt-2 text-white/75">
                            {site.footerText || site.intro}
                        </p>
                    )}
                </div>
                <div>
                    <h2 className={heading}>{t('madrasa.links')}</h2>
                    {site.nav.map((item) => (
                        <SmartLink
                            key={item.label + item.url}
                            href={item.url}
                            className={link}
                        >
                            {item.label}
                        </SmartLink>
                    ))}
                </div>
                {site.footerDepartments.length > 0 && (
                    <div>
                        <h2 className={heading}>{t('madrasa.departments')}</h2>
                        {site.footerDepartments.map((d) => (
                            <SmartLink
                                key={d.id}
                                href={`/madrasa/departments/${d.slug}`}
                                className={link}
                            >
                                {d.title}
                            </SmartLink>
                        ))}
                    </div>
                )}
                {(address || phone || email || hours) && (
                    <div className="lg:max-w-72">
                        <h2 className={heading}>{t('madrasa.contact')}</h2>
                        <address className="space-y-2 text-white/75 not-italic">
                            {address && <p>{address}</p>}
                            {phone && (
                                <a
                                    href={telHref(phone)}
                                    className="block hover:text-white"
                                >
                                    <bdi dir="ltr">{phone}</bdi>
                                </a>
                            )}
                            {email && (
                                <a
                                    href={`mailto:${email}`}
                                    className="block break-all hover:text-white"
                                >
                                    <bdi dir="ltr">{email}</bdi>
                                </a>
                            )}
                            {hours && <p>{hours}</p>}
                        </address>
                    </div>
                )}
                {(Object.keys(site.social).length > 0 ||
                    site.contact.whatsapp) && (
                    <div>
                        <h2 className={heading}>{t('madrasa.follow')}</h2>
                        {Object.entries(site.social).map(([network, url]) => (
                            <a
                                key={network}
                                href={url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={link}
                            >
                                {label('social', network)}
                            </a>
                        ))}
                        {site.contact.whatsapp && (
                            <a
                                href={whatsappHref(site.contact.whatsapp)}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={`${link} flex items-center gap-2`}
                            >
                                <MessageCircle className="size-4" /> WhatsApp
                            </a>
                        )}
                    </div>
                )}
            </div>
            <Ornament className="justify-center pb-4" />
            <div className="border-t border-white/10">
                {/* Leaves room for the WhatsApp button, which stands in this corner. */}
                <div
                    className={`mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 pt-4 text-white/70 sm:px-6 lg:px-8 ${site.contact.whatsapp ? 'pb-20' : 'pb-4'}`}
                >
                    <p>
                        © {new Date().getFullYear()} {site.name}
                    </p>
                    <div className="flex flex-wrap gap-4">
                        {site.legal.map((page) => (
                            <SmartLink
                                key={page}
                                href={`/madrasa/page/${page}`}
                                className="hover:text-white"
                            >
                                {t(`madrasa.page.${page}`)}
                            </SmartLink>
                        ))}
                        <button
                            type="button"
                            onClick={() =>
                                window.scrollTo({ top: 0, behavior: 'smooth' })
                            }
                            className="flex items-center gap-1 hover:text-white"
                        >
                            <ArrowUp className="size-4" /> {t('madrasa.top')}
                        </button>
                    </div>
                </div>
            </div>
        </footer>
    );
}

export default function Chrome({
    site,
    title,
    children,
}: {
    site: Site;
    title?: string;
    children: ReactNode;
}) {
    const { dir, locale, t } = useI18n();

    return (
        <>
            <Head title={title ?? site.name} />
            <div
                dir={dir}
                lang={locale}
                className="madrasa-site public-site min-h-screen overflow-x-clip bg-white text-charcoal"
            >
                <a
                    href="#main"
                    className="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-white focus:p-3"
                >
                    {t('madrasa.skip')}
                </a>
                {site.preview && (
                    <p
                        role="status"
                        className="bg-gold px-4 py-2 text-center text-sm font-semibold text-charcoal"
                    >
                        {t('madrasa.previewOnly')}
                    </p>
                )}
                <TopBar site={site} />
                <Header site={site} />
                <main id="main">{children}</main>
                <Footer site={site} />
                {site.contact.whatsapp && (
                    <a
                        href={whatsappHref(site.contact.whatsapp)}
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label={t('madrasa.whatsapp')}
                        title={t('madrasa.whatsapp')}
                        className="fixed end-4 bottom-4 z-30 flex size-13 items-center justify-center rounded-full bg-forest text-white shadow-lg ring-2 ring-white hover:bg-forest-deep focus-visible:ring-4 focus-visible:ring-gold print:hidden"
                    >
                        <MessageCircle className="size-6" aria-hidden="true" />
                    </a>
                )}
            </div>
        </>
    );
}
