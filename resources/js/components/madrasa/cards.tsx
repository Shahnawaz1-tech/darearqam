import {
    BookOpen,
    ChevronLeft,
    ChevronRight,
    FileText,
    GraduationCap,
    Library,
    Phone,
    Star,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useI18n } from '@/lib/i18n';
import type { Entry } from './types';
import {
    BTN_OUTLINE,
    BTN_PRIMARY,
    SmartLink,
    useSiteHref,
    useDateFormat,
    useLabel,
} from './ui';

const CARD =
    'group flex h-full flex-col overflow-hidden rounded-xl border border-forest/10 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-xl';

function Mosque({ className }: { className?: string }) {
    return (
        <svg
            viewBox="0 0 24 24"
            className={className}
            fill="none"
            stroke="currentColor"
            strokeWidth="1.6"
            strokeLinejoin="round"
            aria-hidden="true"
        >
            <path d="M3 21V9l1.5-3L6 9v12M18 21V9l1.5-3L21 9v12M6 21v-7c0-3.500 3-4.500 6-7 3 2.500 6 3.500 6 7v7M10 21v-3a2 2 0 014 0v3M2 21h20" />
        </svg>
    );
}

/** What a quick service can show; the names are in EntryTypes::ICONS. */
export const SERVICE_ICONS = {
    mosque: Mosque,
    book: BookOpen,
    graduation: GraduationCap,
    form: FileText,
    library: Library,
    phone: Phone,
    users: Users,
    star: Star,
};

export function ServiceCard({ item }: { item: Entry }) {
    const { t } = useI18n();
    const Icon = SERVICE_ICONS[(item.icon ?? 'star') as keyof typeof SERVICE_ICONS] ?? Star;

    return (
        <SmartLink
            href={item.url ?? '/madrasa'}
            className={`${CARD} items-center p-4 text-center sm:p-6`}
        >
            <span className="mb-4 flex size-14 rotate-45 items-center justify-center rounded-xl bg-forest/8 text-forest transition group-hover:bg-forest group-hover:text-gold">
                <Icon className="size-7 -rotate-45" />
            </span>
            <h3 dir="auto" className="text-base font-bold text-forest sm:text-xl">
                {item.title}
            </h3>
            <p className="mt-2 flex-1 text-sm text-sage">{item.summary}</p>
            <span className="mt-3 text-sm font-semibold text-forest underline-offset-4 group-hover:underline">
                {t('madrasa.details')}
            </span>
        </SmartLink>
    );
}

function Cover({ item, className }: { item: Entry; className: string }) {
    return item.image ? (
        <img
            src={item.image}
            alt={item.title}
            loading="lazy"
            decoding="async"
            className={`${className} bg-ivory object-contain`}
        />
    ) : (
        <div
            aria-hidden="true"
            className={`${className} pattern flex items-center justify-center bg-forest text-gold`}
        >
            <Mosque className="size-12" />
        </div>
    );
}

export function EntryCard({ item, section }: { item: Entry; section: string }) {
    const { t, locale } = useI18n();
    const label = useLabel();
    const date = useDateFormat();
    const href = `/madrasa/${section}/${item.slug}`;
    const other = locale === 'en' ? item.titles.ur : item.titles.en;

    return (
        <article className={CARD}>
            {section !== 'questions' && (
                <SmartLink href={href} tabIndex={-1} aria-hidden="true">
                    <Cover item={item} className="aspect-video w-full" />
                </SmartLink>
            )}
            <div className="flex flex-1 flex-col p-5">
                <div className="flex flex-wrap items-center gap-x-3 text-xs text-sage">
                    {item.category && (
                        <span className="rounded-full bg-forest/8 px-3 py-0.5 font-semibold text-forest">
                            {label('category', item.category)}
                        </span>
                    )}
                    {section !== 'departments' && (
                        <time dateTime={item.date ?? undefined}>
                            {date(item.date)}
                        </time>
                    )}
                    {item.featured && (
                        <Star
                            className="size-3.5 fill-gold text-gold"
                            aria-label={t('madrasa.featured')}
                        />
                    )}
                </div>
                <h3 dir="auto" className="mt-2 text-lg font-bold text-forest">
                    <SmartLink href={href} className="hover:underline">
                        {item.title}
                    </SmartLink>
                </h3>
                {section === 'departments' && other && other !== item.title && (
                    <p className="text-sm text-sage">{other}</p>
                )}
                {item.author && (
                    <p className="text-sm font-semibold text-charcoal">
                        {item.author}
                    </p>
                )}
                {item.duration && (
                    <p className="text-sm text-charcoal">
                        {t('madrasa.duration')}: {item.duration}
                    </p>
                )}
                <p dir="auto" className="mt-2 line-clamp-3 flex-1 text-sm text-sage">
                    {item.summary}
                </p>
                <SmartLink
                    href={href}
                    className="mt-4 self-start text-sm font-semibold text-forest underline-offset-4 hover:underline"
                >
                    {section === 'departments'
                        ? t('madrasa.learnMore')
                        : t('madrasa.readMore')}
                </SmartLink>
            </div>
        </article>
    );
}

export function BookCard({ item }: { item: Entry }) {
    const href = `/madrasa/library/${item.slug}`;

    return (
        <article className={CARD}>
            <SmartLink
                href={href}
                tabIndex={-1}
                aria-hidden="true"
                className="bg-ivory p-4"
            >
                <Cover
                    item={item}
                    className="mx-auto aspect-[2/3] w-full max-w-44 rounded-md shadow-lg transition group-hover:scale-[1.03]"
                />
            </SmartLink>
            <div className="flex flex-1 flex-col p-4 text-center">
                <h3 className="font-bold text-forest">
                    <SmartLink href={href} className="hover:underline">
                        {item.title}
                    </SmartLink>
                </h3>
                {item.author && (
                    <p className="text-sm text-charcoal">{item.author}</p>
                )}
                {item.publication && (
                    <p className="text-xs text-sage">{item.publication}</p>
                )}
                <p className="mt-2 line-clamp-2 flex-1 text-sm text-sage">
                    {item.summary}
                </p>
                <BookActions item={item} />
            </div>
        </article>
    );
}

export function BookActions({ item }: { item: Entry }) {
    const { t } = useI18n();
    const siteHref = useSiteHref();
    if (!item.can_read && !item.can_download) return null;

    return (
        <div className="mt-4 flex flex-wrap justify-center gap-2">
            {item.can_read && (
                <a
                    href={siteHref(
                        `/madrasa/library/${item.id}/file/read`,
                    )}
                    target="_blank"
                    rel="noopener"
                    className={BTN_PRIMARY}
                >
                    {t('madrasa.readOnline')}
                </a>
            )}
            {item.can_download && (
                <a
                    href={siteHref(
                        `/madrasa/library/${item.id}/file/download`,
                    )}
                    className={BTN_OUTLINE}
                >
                    {t('madrasa.download')}
                </a>
            )}
        </div>
    );
}

export function Gallery({ items }: { items: Entry[] }) {
    const { t, isRtl } = useI18n();
    const [open, setOpen] = useState<number | null>(null);
    const dialog = useRef<HTMLDialogElement>(null);
    const current = open === null ? null : items[open];
    const step = (by: number) =>
        setOpen((i) =>
            i === null ? i : (i + by + items.length) % items.length,
        );

    // The native dialog traps focus and closes on Escape.
    useEffect(() => {
        if (open !== null && !dialog.current?.open) dialog.current?.showModal();
    }, [open]);

    const control =
        'flex size-11 items-center justify-center rounded-full bg-white/15 text-white hover:bg-white/30';

    return (
        <>
            <ul className="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-4">
                {items.map((item, i) => (
                    <li key={item.id}>
                        <button
                            type="button"
                            onClick={() => setOpen(i)}
                            className="group relative block aspect-4/3 w-full overflow-hidden rounded-xl"
                        >
                            <img
                                src={item.image ?? ''}
                                alt={item.title}
                                loading="lazy"
                                decoding="async"
                                className="h-full w-full bg-ivory object-contain"
                            />
                            <span className="absolute inset-x-0 bottom-0 bg-linear-to-t from-black/75 p-3 text-start text-sm font-semibold text-white">
                                {item.title}
                            </span>
                        </button>
                    </li>
                ))}
            </ul>
            <dialog
                ref={dialog}
                onClose={() => setOpen(null)}
                onKeyDown={(e) => {
                    if (e.key === 'ArrowRight') step(isRtl ? -1 : 1);
                    if (e.key === 'ArrowLeft') step(isRtl ? 1 : -1);
                }}
                className="m-auto max-h-[92vh] w-[min(64rem,94vw)] rounded-xl bg-forest-deep p-3 text-white backdrop:bg-black/80"
            >
                {current && (
                    <figure>
                        <img
                            src={current.image ?? ''}
                            alt={current.title}
                            className="max-h-[70vh] w-full object-contain"
                        />
                        <figcaption className="py-3 text-center">
                            {current.title}
                        </figcaption>
                        <div className="flex justify-center gap-3">
                            <button
                                type="button"
                                onClick={() => step(-1)}
                                aria-label={t('madrasa.previous')}
                                className={control}
                            >
                                {isRtl ? <ChevronRight /> : <ChevronLeft />}
                            </button>
                            <button
                                type="button"
                                onClick={() => dialog.current?.close()}
                                aria-label={t('madrasa.close')}
                                className={control}
                            >
                                <X />
                            </button>
                            <button
                                type="button"
                                onClick={() => step(1)}
                                aria-label={t('madrasa.next')}
                                className={control}
                            >
                                {isRtl ? <ChevronLeft /> : <ChevronRight />}
                            </button>
                        </div>
                    </figure>
                )}
            </dialog>
        </>
    );
}
