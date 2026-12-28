import { Trophy } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { useI18n } from '@/lib/i18n';
import { BookCard, EntryCard, Gallery, ServiceCard } from './cards';
import { useToday } from './chrome';
import ContactBlock from './contact';
import Hero from './hero';
import Results from './results';
import type { About, Entry, Prayer, Site } from './types';
import {
    BTN_OUTLINE,
    BTN_PRIMARY,
    cardGrid,
    Ornament,
    Section,
    SectionTitle,
    SmartLink,
    Tabs,
    useLabel,
    useSiteHref,
} from './ui';

export interface Holder {
    id: number;
    name: string;
    father: string | null;
    course: string;
    marks: number;
    total: number;
    pct: string;
    grade: string;
    exam: 'internal' | 'wifaq';
    rank: number;
    quote: string | null;
    photo: string | null;
}

export interface HomeSection {
    key: string;
    /** The madrasa's own heading; empty for the usual one. */
    title: string;
    text: string;
    data: {
        slides?: Entry[];
        items?: unknown[];
        latest?: Entry[];
        featured?: Entry[];
    } & Partial<About> &
        Partial<Prayer> & {
            description?: string;
            play?: string;
            store?: string;
        };
}

function More({ href }: { href: string }) {
    const { t } = useI18n();

    return (
        <div className="mt-10 text-center">
            <SmartLink href={href} className={BTN_OUTLINE}>
                {t('madrasa.viewAll')}
            </SmartLink>
        </div>
    );
}

export function AboutBlock({ about, full }: { about: About; full?: boolean }) {
    const { t } = useI18n();
    const parts = [
        { key: 'mission', text: about.mission },
        { key: 'vision', text: about.vision },
        { key: 'history', text: full ? about.history : '' },
        { key: 'founder', text: about.founder },
    ] as const;

    return (
        <div
            className={`grid items-start gap-10 ${about.image ? 'lg:grid-cols-2' : 'mx-auto max-w-4xl'}`}
        >
            {about.image && (
                <div className="relative">
                    <span
                        aria-hidden="true"
                        className="pattern absolute -start-4 -top-4 h-32 w-32 rounded-xl bg-forest"
                    />
                    <img
                        src={about.image}
                        alt=""
                        loading="lazy"
                        className="relative aspect-4/3 w-full rounded-xl object-cover shadow-xl"
                    />
                </div>
            )}
            <div>
                {about.established && (
                    <p className="mb-3 inline-block rounded-full border border-gold px-4 py-1 text-sm font-semibold text-forest">
                        {t('madrasa.established')}: {about.established}
                    </p>
                )}
                <p className="text-lg whitespace-pre-line">{about.intro}</p>
                {parts
                    .filter((part) => part.text)
                    .map((part) => (
                        <div
                            key={part.key}
                            className="mt-6 border-s-4 border-gold ps-4"
                        >
                            <h3 className="font-bold text-forest">
                                {t(`madrasa.about.${part.key}`)}
                            </h3>
                            {part.key === 'founder' && about.founderImage && (
                                <img
                                    src={about.founderImage}
                                    alt=""
                                    className="my-2 size-28 rounded-full object-cover"
                                />
                            )}
                            <p
                                className={`mt-1 whitespace-pre-line text-sage ${full ? '' : 'line-clamp-4'}`}
                            >
                                {part.text}
                            </p>
                        </div>
                    ))}
                {!full && (
                    <SmartLink
                        href="/madrasa/page/about"
                        className={`${BTN_PRIMARY} mt-8`}
                    >
                        {t('madrasa.readMore')}
                    </SmartLink>
                )}
            </div>
        </div>
    );
}

function Counter({ value }: { value: number }) {
    const ref = useRef<HTMLSpanElement>(null);
    const [shown, setShown] = useState(value);

    useEffect(() => {
        const element = ref.current;
        if (
            !element ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        )
            return;
        setShown(0);
        let frame = 0;
        const observer = new IntersectionObserver(([entry]) => {
            if (!entry.isIntersecting) return;
            observer.disconnect();
            const start = performance.now();
            const tick = (time: number) => {
                const progress = Math.min(
                    Math.max((time - start) / 1500, 0),
                    1,
                );
                setShown(Math.round((1 - (1 - progress) ** 3) * value));
                if (progress < 1) frame = requestAnimationFrame(tick);
            };
            frame = requestAnimationFrame(tick);
        });
        observer.observe(element);

        return () => {
            observer.disconnect();
            cancelAnimationFrame(frame);
        };
    }, [value]);

    return (
        <span ref={ref} dir="ltr">
            {shown.toLocaleString('en-US')}
        </span>
    );
}

function Questions({
    latest,
    featured,
}: {
    latest: Entry[];
    featured: Entry[];
}) {
    const { t } = useI18n();
    const siteHref = useSiteHref();
    const [tab, setTab] = useState<'latest' | 'featured'>('latest');
    const [term, setTerm] = useState('');
    const items = tab === 'latest' ? latest : featured;

    return (
        <>
            <Tabs
                value={tab}
                onChange={setTab}
                options={[
                    { value: 'latest', label: t('madrasa.newQuestions') },
                    { value: 'featured', label: t('madrasa.pickedQuestions') },
                ]}
            />
            {items.length === 0 ? (
                <p className="text-center text-sage">{t('madrasa.empty')}</p>
            ) : (
                <div role="tabpanel" className="grid gap-4 md:grid-cols-2">
                    {items.map((item) => (
                        <EntryCard
                            key={item.id}
                            item={item}
                            section="questions"
                        />
                    ))}
                </div>
            )}
            <form
                action={siteHref('/madrasa/questions')}
                method="get"
                role="search"
                className="mx-auto mt-8 flex max-w-xl gap-2"
            >
                <input
                    type="search"
                    name="q"
                    value={term}
                    onChange={(e) => setTerm(e.target.value)}
                    maxLength={80}
                    aria-label={t('madrasa.searchQuestions')}
                    placeholder={t('madrasa.searchQuestions')}
                    className="h-11 min-w-0 flex-1 rounded-lg border border-forest/15 bg-white px-4"
                />
                <button type="submit" className={BTN_PRIMARY}>
                    {t('madrasa.search')}
                </button>
            </form>
            <More href="/madrasa/questions" />
        </>
    );
}

function Articles({ items }: { items: Entry[] }) {
    const { t } = useI18n();
    const label = useLabel();
    const [category, setCategory] = useState('');
    const categories = useMemo(
        () =>
            [
                ...new Set(items.map((item) => item.category).filter(Boolean)),
            ] as string[],
        [items],
    );
    const shown = items
        .filter((item) => !category || item.category === category)
        .slice(0, 3);

    return (
        <>
            {categories.length > 1 && (
                <Tabs
                    value={category}
                    onChange={setCategory}
                    options={[
                        { value: '', label: t('madrasa.all') },
                        ...categories.map((value) => ({
                            value,
                            label: label('category', value),
                        })),
                    ]}
                />
            )}
            <div className={cardGrid(shown.length)}>
                {shown.map((item) => (
                    <EntryCard key={item.id} item={item} section="articles" />
                ))}
            </div>
            <More href="/madrasa/articles" />
        </>
    );
}

const PRAYERS = ['fajr', 'sunrise', 'dhuhr', 'asr', 'maghrib', 'isha'] as const;

/** The prayer whose time most recently started. Sunrise is not a prayer. */
function useCurrentPrayer(
    times: Record<string, string | null>,
    timezone: string,
) {
    const [current, setCurrent] = useState('');

    useEffect(() => {
        const update = () => {
            const now = new Intl.DateTimeFormat('en-GB', {
                hour: '2-digit',
                minute: '2-digit',
                hourCycle: 'h23',
                timeZone: timezone,
            }).format(new Date());
            let active = 'isha';
            for (const name of PRAYERS) {
                const time = times[name];
                if (time && time <= now) active = name;
            }
            setCurrent(active === 'sunrise' ? '' : active);
        };
        update();
        const id = setInterval(update, 30_000);

        return () => clearInterval(id);
    }, [times, timezone]);

    return current;
}

function PrayerTimes({
    prayer,
    site,
    title,
    text,
}: {
    prayer: Prayer;
    site: Site;
    title: string;
    text: string;
}) {
    const { t } = useI18n();
    const current = useCurrentPrayer(prayer.times, prayer.timezone);
    const { hijri, gregorian } = useToday(prayer.timezone, site.hijriOffset);
    const format = (time: string | null) => {
        if (!time) return '—';
        const [hour, minute] = time.split(':').map(Number);

        return `${((hour + 11) % 12) + 1}:${String(minute).padStart(2, '0')} ${hour < 12 ? 'AM' : 'PM'}`;
    };

    return (
        <>
            <SectionTitle
                light
                title={title || t('madrasa.prayerTimes')}
                sub={[text, prayer.city, hijri, gregorian]
                    .filter(Boolean)
                    .join(' · ')}
            />
            <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                {PRAYERS.map((name) => (
                    <div
                        key={name}
                        aria-current={current === name ? 'time' : undefined}
                        className={`rounded-xl border p-5 text-center ${current === name ? 'border-gold bg-gold text-forest-deep' : 'border-white/15 bg-white/5'}`}
                    >
                        <dt className="font-semibold">
                            {t(`madrasa.prayer.${name}`)}
                        </dt>
                        <dd dir="ltr" className="mt-2 text-xl font-bold">
                            {format(prayer.times[name])}
                        </dd>
                    </div>
                ))}
            </dl>
            <p className="mt-4 text-center text-xs text-white/60">
                {t('madrasa.prayerNote')}
            </p>
        </>
    );
}

function Achievers({ holders }: { holders: Holder[] }) {
    const { t } = useI18n();

    return (
        <div className="flex flex-wrap justify-center gap-5">
            {holders.map((holder) => (
                <article
                    key={holder.id}
                    className="w-full max-w-72 flex-1 basis-60 overflow-hidden rounded-xl border border-forest/10 bg-white text-center shadow-sm"
                >
                    {holder.photo ? (
                        <img
                            src={holder.photo}
                            alt={holder.name}
                            loading="lazy"
                            className="h-44 w-full object-cover object-top"
                        />
                    ) : (
                        <span className="pattern flex h-44 items-center justify-center bg-forest text-gold">
                            <Trophy className="size-9" aria-hidden="true" />
                        </span>
                    )}
                    <div className="p-5">
                        <p className="text-xs font-semibold text-sage">
                            {t(
                                holder.exam === 'wifaq'
                                    ? 'madrasa.wifaqExam'
                                    : 'madrasa.internalExam',
                            )}{' '}
                            ·{' '}
                            {t('madrasa.positionValue', {
                                value: holder.rank,
                            })}
                        </p>
                        <h3 className="mt-1 font-bold text-forest">
                            {holder.name}
                        </h3>
                        <p className="text-sm text-sage">{holder.course}</p>
                        <p dir="ltr" className="mt-2 font-bold">
                            {holder.marks}/{holder.total} · {holder.pct}%
                        </p>
                        {holder.quote && (
                            <blockquote className="mt-2 text-sm text-sage">
                                {holder.quote}
                            </blockquote>
                        )}
                    </div>
                </article>
            ))}
        </div>
    );
}

export default function HomeSections({
    sections,
    site,
    holders,
}: {
    sections: HomeSection[];
    site: Site;
    holders: Holder[];
}) {
    const { t } = useI18n();
    let band = 0;

    return (
        <>
            {sections.map(({ key, title, text, data }) => {
                const items = (data.items ?? []) as Entry[];
                if (key === 'hero')
                    return (
                        <Hero
                            key={key}
                            slides={data.slides ?? []}
                            site={site}
                        />
                    );
                if (key === 'achievers' && holders.length === 0) return null;
                // Alternate white and ivory backgrounds, whatever order the admin chooses.
                // The dark ones stand between them and do not count.
                const dark = ['stats', 'prayer', 'app'].includes(key);
                const tone = dark
                    ? 'forest'
                    : band++ % 2 === 0
                      ? 'ivory'
                      : 'white';

                switch (key) {
                    case 'services':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <SectionTitle
                                    title={title || t('madrasa.services')}
                                    sub={text}
                                />
                                <div className="grid grid-cols-2 gap-3 sm:gap-6 lg:grid-cols-3">
                                    {items.map((item) => (
                                        <ServiceCard
                                            key={item.id}
                                            item={item}
                                        />
                                    ))}
                                </div>
                            </Section>
                        );
                    case 'about':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <SectionTitle
                                    title={title || t('madrasa.aboutTitle')}
                                    sub={text}
                                />
                                <AboutBlock about={data as About} />
                            </Section>
                        );
                    case 'stats':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                {title ? (
                                    <SectionTitle
                                        light
                                        title={title}
                                        sub={text}
                                    />
                                ) : (
                                    <h2 className="sr-only">
                                        {t('madrasa.stats')}
                                    </h2>
                                )}
                                <dl className="flex flex-wrap justify-center gap-4">
                                    {(
                                        data.items as {
                                            id: number;
                                            label: string;
                                            value: number;
                                        }[]
                                    ).map((stat) => (
                                        <div
                                            key={stat.id}
                                            className="flex max-w-64 min-w-36 flex-1 flex-col-reverse items-center rounded-xl border border-white/10 bg-white/5 p-6 text-center"
                                        >
                                            <dt className="mt-1 text-white/80">
                                                {stat.label}
                                            </dt>
                                            <dd className="text-4xl font-bold text-gold">
                                                <Counter value={stat.value} />
                                            </dd>
                                            <Ornament className="mb-2" />
                                        </div>
                                    ))}
                                </dl>
                            </Section>
                        );
                    case 'departments':
                    case 'news':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <SectionTitle
                                    title={
                                        title ||
                                        t(
                                            key === 'news'
                                                ? 'madrasa.news'
                                                : 'madrasa.departments',
                                        )
                                    }
                                    sub={text}
                                />
                                <div className={cardGrid(items.length)}>
                                    {items.map((item) => (
                                        <EntryCard
                                            key={item.id}
                                            item={item}
                                            section={key}
                                        />
                                    ))}
                                </div>
                                <More href={`/madrasa/${key}`} />
                            </Section>
                        );
                    case 'questions':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <SectionTitle
                                    title={title || t('madrasa.questionsTitle')}
                                    sub={text}
                                />
                                <Questions
                                    latest={data.latest ?? []}
                                    featured={data.featured ?? []}
                                />
                            </Section>
                        );
                    case 'articles':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <SectionTitle
                                    title={title || t('madrasa.articlesTitle')}
                                    sub={text}
                                />
                                <Articles items={items} />
                            </Section>
                        );
                    case 'library':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <SectionTitle
                                    title={title || t('madrasa.library')}
                                    sub={text}
                                />
                                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                                    {items.map((item) => (
                                        <BookCard key={item.id} item={item} />
                                    ))}
                                </div>
                                <More href="/madrasa/library" />
                            </Section>
                        );
                    case 'prayer':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <PrayerTimes
                                    prayer={data as Prayer}
                                    site={site}
                                    title={title}
                                    text={text}
                                />
                            </Section>
                        );
                    case 'gallery':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <SectionTitle
                                    title={title || t('madrasa.gallery')}
                                    sub={text}
                                />
                                <Gallery items={items} />
                                <More href="/madrasa/gallery" />
                            </Section>
                        );
                    case 'results':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <SectionTitle
                                    title={title || t('madrasa.results')}
                                    sub={text || t('madrasa.resultsHint')}
                                />
                                <Results site={site} />
                            </Section>
                        );
                    case 'achievers':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <SectionTitle
                                    title={title || t('madrasa.achievers')}
                                    sub={text}
                                />
                                <Achievers holders={holders} />
                            </Section>
                        );
                    case 'app':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <div className="flex flex-col items-center justify-center gap-10 text-center md:flex-row md:text-start">
                                    {data.image && (
                                        <img
                                            src={data.image}
                                            alt=""
                                            loading="lazy"
                                            className="max-h-96 rounded-2xl shadow-2xl"
                                        />
                                    )}
                                    <div className="max-w-xl">
                                        <h2 className="text-3xl font-bold">
                                            {title || t('madrasa.appTitle')}
                                        </h2>
                                        <p className="mt-3 text-white/80">
                                            {data.description || text}
                                        </p>
                                        <div className="mt-6 flex flex-wrap justify-center gap-3 md:justify-start">
                                            {data.play && (
                                                <a
                                                    href={data.play}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className={`${BTN_PRIMARY} border border-gold`}
                                                >
                                                    Google Play
                                                </a>
                                            )}
                                            {data.store && (
                                                <a
                                                    href={data.store}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className={`${BTN_PRIMARY} border border-gold`}
                                                >
                                                    App Store
                                                </a>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            </Section>
                        );
                    case 'contact':
                        return (
                            <Section key={key} id={key} tone={tone}>
                                <SectionTitle
                                    title={title || t('madrasa.contact')}
                                    sub={text}
                                />
                                <ContactBlock site={site} />
                            </Section>
                        );
                    default:
                        return null;
                }
            })}
        </>
    );
}
