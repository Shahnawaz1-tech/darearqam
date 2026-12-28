import { Link, usePage } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import type { Site } from './types';

export const FIELD =
    'h-12 w-full rounded-lg border border-forest/15 bg-white px-4 text-base outline-none focus:border-forest focus:ring-4 focus:ring-forest/10';
export const BTN =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg px-6 py-2 text-sm font-semibold transition focus-visible:ring-4 focus-visible:ring-gold/50 disabled:opacity-60';
export const BTN_PRIMARY = `${BTN} bg-forest text-white hover:bg-forest-deep`;
export const BTN_OUTLINE = `${BTN} border border-forest/25 text-forest hover:bg-forest hover:text-white`;

/** Translated label for a dynamic key such as a category or department source. */
export function useLabel() {
    const { t } = useI18n();

    return (prefix: string, value: string | null | undefined) => {
        if (!value) return '';
        const key = `madrasa.${prefix}.${value}` as TranslationKey;
        const label = t(key);

        return label === key ? value : label;
    };
}

export function useDateFormat() {
    const { locale } = useI18n();

    return (iso: string | null) =>
        iso
            ? new Intl.DateTimeFormat(
                  locale === 'en'
                      ? 'en-GB'
                      : `${locale === 'ur' ? 'ur-PK' : 'ar'}-u-nu-latn`,
                  {
                      day: 'numeric',
                      month: 'long',
                      year: 'numeric',
                      timeZone: 'UTC',
                  },
              ).format(new Date(`${iso}T00:00:00Z`))
            : '';
}

/**
 * Addresses are written as "/madrasa/…" everywhere, also in saved content.
 * On a madrasa's own address they become "/m/name/…".
 */
export function useSiteHref() {
    const base = usePage<{ site?: Site }>().props.site?.base ?? '/madrasa';

    return (href: string) =>
        base === '/madrasa'
            ? href
            : href.replace(/^\/madrasa(?=[/?#]|$)/, base);
}

/** Internal links stay inside the app; external ones open safely. */
export function SmartLink({
    href: address,
    children,
    ...rest
}: Omit<
    ComponentProps<'a'>,
    'href' | 'onClick' | 'ref' | 'target' | 'rel'
> & {
    href: string;
    onClick?: () => void;
}) {
    const href = useSiteHref()(address);

    if (href.startsWith('/') && !href.includes('#')) {
        return (
            <Link
                href={href}
                className={rest.className}
                onClick={rest.onClick}
                tabIndex={rest.tabIndex}
                aria-hidden={rest['aria-hidden']}
                aria-label={rest['aria-label']}
                aria-current={rest['aria-current']}
            >
                {children}
            </Link>
        );
    }

    return (
        <a
            href={href}
            {...rest}
            {...(href.startsWith('http')
                ? { target: '_blank', rel: 'noopener noreferrer' }
                : {})}
        >
            {children}
        </a>
    );
}

export function Ornament({ className = '' }: { className?: string }) {
    return (
        <span
            aria-hidden="true"
            className={`flex items-center gap-2 text-gold ${className}`}
        >
            <span className="h-px w-8 bg-current" />
            <svg viewBox="0 0 24 24" className="size-4" fill="currentColor">
                <path d="M12 0l3.5 8.5L24 12l-8.5 3.5L12 24l-3.5-8.5L0 12l8.5-3.5z" />
                <path d="M3.5 3.500h17v17h-17z" opacity=".35" />
            </svg>
            <span className="h-px w-8 bg-current" />
        </span>
    );
}

export function Reveal({
    children,
    className = '',
}: {
    children: ReactNode;
    className?: string;
}) {
    const ref = useRef<HTMLDivElement>(null);
    const [low, setLow] = useState(false);

    useEffect(() => {
        const element = ref.current;
        // Only what starts below the fold moves into place. It is never invisible, so a
        // reader who scrolls fast does not meet an empty page.
        if (
            !element ||
            element.getBoundingClientRect().top < window.innerHeight
        )
            return;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches)
            return;
        setLow(true);
        const observer = new IntersectionObserver(([entry]) => {
            if (entry.isIntersecting) {
                setLow(false);
                observer.disconnect();
            }
        });
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return (
        <div
            ref={ref}
            className={`transition-transform duration-700 ${low ? 'translate-y-8' : 'translate-y-0'} ${className}`}
        >
            {children}
        </div>
    );
}

/** Columns that suit the number of cards, so that a short row leaves no hole. */
export function cardGrid(count: number) {
    if (count === 1) return 'mx-auto grid max-w-md gap-6';
    if (count === 2) return 'mx-auto grid max-w-4xl gap-6 sm:grid-cols-2';

    return `grid gap-6 sm:grid-cols-2 ${count === 4 ? 'lg:grid-cols-4' : 'lg:grid-cols-3'}`;
}

export function SectionTitle({
    title,
    sub,
    light,
}: {
    title: string;
    sub?: string;
    light?: boolean;
}) {
    return (
        <header className="mb-10 flex flex-col items-center text-center">
            <h2
                className={`text-2xl font-bold sm:text-4xl ${light ? 'text-white' : 'text-forest'}`}
            >
                {title}
            </h2>
            <Ornament className="mt-3" />
            {sub && (
                <p
                    className={`mt-4 max-w-2xl ${light ? 'text-white/80' : 'text-sage'}`}
                >
                    {sub}
                </p>
            )}
        </header>
    );
}

export function Section({
    id,
    tone = 'white',
    children,
}: {
    id?: string;
    tone?: 'white' | 'ivory' | 'forest';
    children: ReactNode;
}) {
    const tones = {
        white: 'bg-white',
        ivory: 'bg-ivory',
        forest: 'pattern bg-forest-deep text-white',
    };

    return (
        <section
            id={id}
            className={`scroll-mt-24 py-16 sm:py-20 ${tones[tone]}`}
        >
            <Reveal className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                {children}
            </Reveal>
        </section>
    );
}

export function Tabs<T extends string>({
    value,
    onChange,
    options,
}: {
    value: T;
    onChange: (value: T) => void;
    options: { value: T; label: string }[];
}) {
    return (
        <div
            role="tablist"
            className="mb-8 flex flex-wrap justify-center gap-2"
        >
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    role="tab"
                    aria-selected={value === option.value}
                    onClick={() => onChange(option.value)}
                    className={`${BTN} ${value === option.value ? 'bg-forest text-white' : 'border border-forest/15 bg-white text-charcoal hover:border-forest'}`}
                >
                    {option.label}
                </button>
            ))}
        </div>
    );
}
