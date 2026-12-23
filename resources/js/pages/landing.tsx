import { Head, usePage, Link } from '@inertiajs/react';
import { create as applyMadrasa } from '@/routes/madrasa-application';
import {
    BellRing,
    BookOpenCheck,
    CalendarCheck,
    ClipboardPen,
    FileText,
    GraduationCap,
    Languages,
    Layers,
    LockKeyhole,
    Megaphone,
    MonitorSmartphone,
    ShieldCheck,
    Users,
    UsersRound,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { DemoForm } from '@/components/public/demo-form';
import type { RequestType } from '@/components/public/demo-form';
import {
    PublicFooter,
    PublicHeader,
    SkipLink,
    primaryButton,
    secondaryButton,
} from '@/components/public/public-chrome';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import type { SiteContent } from '@/types/site';

type Props = { site: SiteContent; hasSchoolWebsite: boolean };

/** Icons for the modules listed in config/site.php. */
const MODULE_ICONS: Record<string, LucideIcon> = {
    students: GraduationCap,
    admissions: ClipboardPen,
    attendance: CalendarCheck,
    hifz: BookOpenCheck,
    academics: Layers,
    fees: Wallet,
    teachers: Users,
    portals: UsersRound,
    documents: FileText,
    notices: BellRing,
};

const QUALITIES: { key: string; icon: LucideIcon }[] = [
    { key: 'roles', icon: LockKeyhole },
    { key: 'language', icon: Languages },
    { key: 'devices', icon: MonitorSmartphone },
    { key: 'separate', icon: ShieldCheck },
];

const SOLUTIONS = ['hifz', 'classes', 'office'];
const STEPS = ['request', 'review', 'setup', 'run'];

const key = (value: string) => value as TranslationKey;

function Section({
    id,
    title,
    subtitle,
    tinted,
    children,
}: {
    id: string;
    title: string;
    subtitle?: string;
    tinted?: boolean;
    children: React.ReactNode;
}) {
    return (
        <section
            id={id}
            aria-labelledby={`${id}-title`}
            className={`scroll-mt-20 py-14 sm:py-20 ${tinted ? 'bg-card' : ''}`}
        >
            <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div className="mb-10 max-w-2xl">
                    <h2
                        id={`${id}-title`}
                        className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                    >
                        {title}
                    </h2>
                    {subtitle && (
                        <p className="mt-3 text-muted-foreground">{subtitle}</p>
                    )}
                </div>
                {children}
            </div>
        </section>
    );
}

/** A real application screen, captured from a copy filled with made-up data. */
function Screenshot({
    name,
    alt,
    eager,
}: {
    name: string;
    alt: string;
    eager?: boolean;
}) {
    return (
        <img
            src={`/images/product/${name}.webp`}
            alt={alt}
            width={1280}
            height={800}
            loading={eager ? 'eager' : 'lazy'}
            decoding="async"
            className="h-auto w-full rounded-xl border border-border shadow-[0_24px_60px_-30px_rgba(57,33,57,0.45)]"
        />
    );
}

export default function Landing() {
    const { site, hasSchoolWebsite } = usePage<Props>().props;
    const { t, locale } = useI18n();
    const [requestType, setRequestType] = useState<RequestType>('demo');
    const text = (
        field: 'hero_title' | 'hero_subtitle' | 'primary_cta' | 'secondary_cta',
        fallback: TranslationKey,
    ) => site[field][locale] || t(fallback);
    const announcement = site.announcement[locale] || site.announcement.en;
    const modules = site.features.filter((feature) => feature.visible);

    return (
        <>
            <Head title={t('site.brandSub')} />
            <div className="public-site min-h-svh overflow-x-clip bg-page text-foreground">
                <SkipLink />
                {site.announcement_enabled && announcement && (
                    <p className="flex items-center justify-center gap-2 bg-brand px-4 py-2 text-center text-sm text-brand-foreground">
                        <Megaphone className="size-4 shrink-0" aria-hidden />
                        {announcement}
                    </p>
                )}
                <PublicHeader hasSchoolWebsite={hasSchoolWebsite} />

                <main id="content">
                    <section
                        id="home"
                        aria-labelledby="hero-title"
                        className="relative scroll-mt-20 overflow-hidden border-b border-border bg-card"
                    >
                        {/* Mihrab arches: a quiet nod to madrasa architecture. */}
                        <svg
                            aria-hidden="true"
                            viewBox="0 0 400 400"
                            className="pointer-events-none absolute -end-24 -top-16 size-[34rem] text-plum opacity-[0.07] dark:text-plum-300"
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
                        <div className="relative mx-auto grid max-w-7xl items-center gap-10 px-4 py-14 sm:px-6 sm:py-20 lg:grid-cols-[1fr_1.1fr] lg:px-8">
                            <div>
                                <p className="inline-block rounded-full border border-success-border bg-success-soft px-3 py-1 text-xs font-semibold text-success-ink">
                                    {t('site.hero.eyebrow')}
                                </p>
                                <h1
                                    id="hero-title"
                                    className="mt-5 text-4xl font-bold tracking-tight text-balance text-foreground sm:text-5xl"
                                >
                                    {text('hero_title', 'site.hero.title')}
                                </h1>
                                <p className="mt-5 max-w-xl text-lg leading-relaxed text-muted-foreground">
                                    {text(
                                        'hero_subtitle',
                                        'site.hero.subtitle',
                                    )}
                                </p>
                                <div className="mt-8 flex flex-wrap gap-3">
                                    <a
                                        href="#contact"
                                        onClick={() => setRequestType('demo')}
                                        className={primaryButton}
                                    >
                                        {text(
                                            'primary_cta',
                                            'site.hero.primary',
                                        )}
                                    </a>
                                    <a
                                        href="#features"
                                        className={secondaryButton}
                                    >
                                        {text(
                                            'secondary_cta',
                                            'site.hero.secondary',
                                        )}
                                    </a>
                                </div>
                            </div>
                            <Screenshot
                                name="dashboard"
                                alt={t('site.preview.dashboard')}
                                eager
                            />
                        </div>
                    </section>

                    <Section id="features" title={t('site.features.title')}>
                        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {QUALITIES.map(({ key: name, icon: Icon }) => (
                                <li
                                    key={name}
                                    className="rounded-2xl border border-border bg-card p-6"
                                >
                                    <span className="flex size-11 items-center justify-center rounded-xl bg-success-soft text-success-ink">
                                        <Icon className="size-5" aria-hidden />
                                    </span>
                                    <h3 className="mt-4 font-semibold text-foreground">
                                        {t(key(`site.quality.${name}.title`))}
                                    </h3>
                                    <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                                        {t(key(`site.quality.${name}.desc`))}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </Section>

                    {modules.length > 0 && (
                        <Section
                            id="modules"
                            title={t('site.modules.title')}
                            subtitle={t('site.modules.subtitle')}
                            tinted
                        >
                            <ul className="grid gap-px overflow-hidden rounded-2xl border border-border bg-border sm:grid-cols-2 lg:grid-cols-5">
                                {modules.map((module) => {
                                    const Icon =
                                        MODULE_ICONS[module.key] ?? Layers;

                                    return (
                                        <li
                                            key={module.key}
                                            className="bg-card p-5"
                                        >
                                            <Icon
                                                className="size-6 text-brand-ink"
                                                aria-hidden
                                            />
                                            <h3 className="mt-3 text-sm font-semibold text-foreground">
                                                {t(
                                                    key(
                                                        `site.feature.${module.key}.title`,
                                                    ),
                                                )}
                                            </h3>
                                            <p className="mt-1.5 text-sm leading-relaxed text-muted-foreground">
                                                {t(
                                                    key(
                                                        `site.feature.${module.key}.desc`,
                                                    ),
                                                )}
                                            </p>
                                        </li>
                                    );
                                })}
                                {/* Fills the grid's empty cells so the divider colour never shows as a block. */}
                                {modules.length % 2 === 1 && (
                                    <li
                                        aria-hidden="true"
                                        className="hidden bg-card sm:block lg:hidden"
                                    />
                                )}
                                {Array.from(
                                    { length: (5 - (modules.length % 5)) % 5 },
                                    (_, index) => (
                                        <li
                                            key={index}
                                            aria-hidden="true"
                                            className="hidden bg-card lg:block"
                                        />
                                    ),
                                )}
                            </ul>
                        </Section>
                    )}

                    <Section id="solutions" title={t('site.solutions.title')}>
                        <ul className="grid gap-4 md:grid-cols-3">
                            {SOLUTIONS.map((name) => (
                                <li
                                    key={name}
                                    className="rounded-2xl border border-border bg-card p-6"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="block h-1 w-10 rounded bg-[#c9a24b]"
                                    />
                                    <h3 className="mt-4 text-lg font-semibold text-foreground">
                                        {t(key(`site.solutions.${name}.title`))}
                                    </h3>
                                    <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                                        {t(key(`site.solutions.${name}.desc`))}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </Section>

                    <Section
                        id="about"
                        title={t('site.about.title')}
                        subtitle={t('site.about.body')}
                        tinted
                    >
                        <h3 className="mb-6 text-lg font-semibold text-foreground">
                            {t('site.how.title')}
                        </h3>
                        <ol className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {STEPS.map((name, index) => (
                                <li
                                    key={name}
                                    className="rounded-2xl border border-border bg-page p-5"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="flex size-9 items-center justify-center rounded-full bg-brand text-sm font-bold text-brand-foreground"
                                    >
                                        {index + 1}
                                    </span>
                                    <h4 className="mt-3 font-semibold text-foreground">
                                        {t(key(`site.how.${name}.title`))}
                                    </h4>
                                    <p className="mt-1.5 text-sm leading-relaxed text-muted-foreground">
                                        {t(key(`site.how.${name}.desc`))}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    </Section>

                    <Section
                        id="preview"
                        title={t('site.preview.title')}
                        subtitle={t('site.preview.note')}
                    >
                        <div className="grid gap-6 lg:grid-cols-2">
                            {(['students', 'fees'] as const).map((name) => (
                                <figure key={name}>
                                    <Screenshot
                                        name={name}
                                        alt={t(`site.preview.${name}`)}
                                    />
                                    <figcaption className="mt-3 text-center text-sm text-muted-foreground">
                                        {t(`site.preview.${name}`)}
                                    </figcaption>
                                </figure>
                            ))}
                        </div>
                    </Section>

                    {/* No plans are configured, so no prices are shown. */}
                    <section
                        aria-labelledby="pricing-title"
                        className="pb-14 sm:pb-20"
                    >
                        <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                            <div className="flex flex-col items-start justify-between gap-5 rounded-3xl bg-brand p-8 text-brand-foreground md:flex-row md:items-center">
                                <div className="max-w-2xl">
                                    <h2
                                        id="pricing-title"
                                        className="text-2xl font-bold"
                                    >
                                        {t('site.pricing.title')}
                                    </h2>
                                    <p className="mt-2 text-white/85">
                                        {t('site.pricing.body')}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-3">
                                    <Link
                                        href={applyMadrasa()}
                                        className="inline-flex min-h-11 items-center rounded-xl bg-white px-5 text-sm font-semibold text-plum-800 hover:bg-butter-cream focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                                    >
                                        {t('auth.madrasa.title')}
                                    </Link>
                                    <a
                                        href="#contact"
                                        onClick={() =>
                                            setRequestType('pricing')
                                        }
                                        className="inline-flex min-h-11 items-center rounded-xl border border-white/60 px-5 text-sm font-semibold hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                                    >
                                        {t('site.pricing.button')}
                                    </a>
                                </div>
                            </div>
                        </div>
                    </section>

                    <Section
                        id="contact"
                        title={t('site.form.title')}
                        subtitle={t('site.form.subtitle')}
                        tinted
                    >
                        <div className="max-w-3xl rounded-3xl border border-border bg-page p-5 sm:p-8">
                            <DemoForm
                                type={requestType}
                                onTypeChange={setRequestType}
                            />
                        </div>
                    </Section>
                </main>

                <PublicFooter site={site} hasSchoolWebsite={hasSchoolWebsite} />
            </div>
        </>
    );
}
