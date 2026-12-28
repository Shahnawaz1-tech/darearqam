import { ChevronLeft, ChevronRight, Pause, Play } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useI18n } from '@/lib/i18n';
import type { Entry, Site } from './types';
import { BTN, Ornament, SmartLink } from './ui';

export default function Hero({
    slides,
    site,
}: {
    slides: Entry[];
    site: Site;
}) {
    const { t, isRtl } = useI18n();
    const [index, setIndex] = useState(0);
    const [hovered, setHovered] = useState(false);
    const [paused, setPaused] = useState(false);
    const touch = useRef<number | null>(null);
    const count = slides.length;
    const current = slides[index % Math.max(count, 1)];
    const go = (step: number) => setIndex((i) => (i + step + count) % count);

    useEffect(() => {
        if (
            count < 2 ||
            hovered ||
            paused ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        )
            return;
        const id = setInterval(() => setIndex((i) => (i + 1) % count), 6500);

        return () => clearInterval(id);
    }, [count, hovered, paused, index]);

    const title = current?.title || site.name;
    const summary = current ? current.summary : site.intro;
    const buttons = [
        {
            label: current?.button_label || t('madrasa.aboutCta'),
            url: current?.url || '/madrasa/page/about',
            style: 'bg-gold text-forest-deep hover:brightness-105',
        },
        {
            label:
                current?.button2_label ||
                t(site.apply ? 'apply.title' : 'madrasa.admissionCta'),
            url:
                current?.button2_url ||
                (site.apply ? '/madrasa/apply' : '/madrasa/page/admissions'),
            style: 'border border-white/60 text-white hover:bg-white hover:text-forest-deep',
        },
    ];
    const control =
        'flex size-11 items-center justify-center rounded-full border border-white/30 bg-black/25 text-white backdrop-blur hover:bg-black/50';

    return (
        <section
            aria-roledescription="carousel"
            aria-label={site.name}
            className="pattern relative isolate flex min-h-[540px] items-center overflow-hidden bg-forest-deep sm:min-h-[620px]"
            onMouseEnter={() => setHovered(true)}
            onMouseLeave={() => setHovered(false)}
            onTouchStart={(e) => (touch.current = e.touches[0].clientX)}
            onTouchEnd={(e) => {
                if (touch.current === null || count < 2) return;
                const moved = e.changedTouches[0].clientX - touch.current;
                if (Math.abs(moved) > 50) go(moved < 0 === !isRtl ? 1 : -1);
                touch.current = null;
            }}
        >
            {slides.map((slide, i) =>
                slide.image ? (
                    <img
                        key={slide.id}
                        src={slide.image}
                        alt=""
                        loading={i === 0 ? 'eager' : 'lazy'}
                        fetchPriority={i === 0 ? 'high' : 'auto'}
                        className={`absolute inset-0 -z-10 h-full w-full object-cover transition-opacity duration-1000 ${i === index ? 'opacity-100' : 'opacity-0'}`}
                    />
                ) : null,
            )}
            <div
                aria-hidden="true"
                className="absolute inset-0 -z-10 bg-linear-to-t from-forest-deep/95 via-forest-deep/60 to-forest-deep/35"
            />

            <div className="mx-auto flex w-full max-w-4xl flex-col items-center px-4 pt-14 pb-28 text-center text-white">
                <img
                    src={site.logo}
                    alt=""
                    className="mb-5 size-20 rounded-full bg-white/95 object-contain p-2 ring-2 ring-gold sm:size-24"
                />
                {title !== site.name && (
                    <p className="mb-3 text-lg font-bold text-gold sm:text-2xl">
                        {site.name}
                    </p>
                )}
                <h1 className="text-3xl font-bold sm:text-6xl">{title}</h1>
                <Ornament className="my-4" />
                {summary && (
                    <p className="max-w-2xl text-base text-white/90 sm:text-xl">
                        {summary}
                    </p>
                )}
                {site.tagline && site.tagline !== summary && (
                    <p className="mt-2 text-gold">{site.tagline}</p>
                )}
                <div className="mt-8 flex flex-wrap justify-center gap-3">
                    {buttons.map((button) => (
                        <SmartLink
                            key={button.label}
                            href={button.url}
                            className={`${BTN} ${button.style}`}
                        >
                            {button.label}
                        </SmartLink>
                    ))}
                </div>
            </div>

            {count > 1 && (
                <div className="absolute inset-x-0 bottom-6 flex items-center justify-center gap-3">
                    <button
                        type="button"
                        onClick={() => go(-1)}
                        aria-label={t('madrasa.previous')}
                        className={control}
                    >
                        {isRtl ? (
                            <ChevronRight className="size-5" />
                        ) : (
                            <ChevronLeft className="size-5" />
                        )}
                    </button>
                    {slides.map((slide, i) => (
                        <button
                            key={slide.id}
                            type="button"
                            onClick={() => setIndex(i)}
                            aria-label={`${i + 1} / ${count}`}
                            aria-current={i === index}
                            className="flex h-11 items-center"
                        >
                            <span
                                className={`h-2 rounded-full transition-all ${i === index ? 'w-7 bg-gold' : 'w-2 bg-white/60'}`}
                            />
                        </button>
                    ))}
                    <button
                        type="button"
                        onClick={() => go(1)}
                        aria-label={t('madrasa.next')}
                        className={control}
                    >
                        {isRtl ? (
                            <ChevronLeft className="size-5" />
                        ) : (
                            <ChevronRight className="size-5" />
                        )}
                    </button>
                    <button
                        type="button"
                        onClick={() => setPaused((p) => !p)}
                        aria-label={
                            paused ? t('madrasa.play') : t('madrasa.pause')
                        }
                        className={control}
                    >
                        {paused ? (
                            <Play className="size-4" />
                        ) : (
                            <Pause className="size-4" />
                        )}
                    </button>
                </div>
            )}
        </section>
    );
}
