import { useState, type CSSProperties, type ReactNode } from 'react';
import {
    CARD_COLORS,
    GOLD,
    INK,
    nameSize,
    starPattern,
    valueSize,
} from '@/components/id-cards/card-style';
import { contactOf, initials } from '@/components/id-cards/card-text';
import type {
    CardPerson,
    CardSchool,
    CardText,
    CardType,
} from '@/components/id-cards/card-text';
import { cn } from '@/lib/utils';

type FaceProps = { person: CardPerson; school: CardSchool; text: CardText };

/**
 * One line, cut at the side only. "truncate" also cuts above and below, which
 * takes the tops and tails off Nastaliq letters at a card's tight lines.
 */
const one = 'overflow-x-clip text-ellipsis whitespace-nowrap';

/** The coloured bands at the top and bottom, darker where reading begins. */
const band =
    'bg-linear-to-r from-(--card-deep) to-(--card-light) text-white rtl:bg-linear-to-l';

/**
 * Words from the records, in the direction of their own language: a long
 * English address on an Urdu card still loses its end, not its beginning.
 */
function Line({
    children,
    className = '',
    lines = 'one',
    size,
}: {
    children: string;
    className?: string;
    lines?: 'one' | 'two';
    size?: number;
}) {
    return (
        <p
            dir="auto"
            style={size ? { fontSize: `${size}cqw` } : undefined}
            className={cn(
                lines === 'one' ? one : 'line-clamp-2 wrap-anywhere',
                'rtl:text-right',
                className,
            )}
        >
            {children}
        </p>
    );
}

/**
 * Both sides of a card. Every size is a share of the card's own width (cqw),
 * so a card looks the same in the preview and at 85.6 × 54 mm on paper.
 */
function Face({ type, children }: { type: CardType; children: ReactNode }) {
    const colors = CARD_COLORS[type];

    return (
        <div className="@container w-full">
            <div
                style={
                    {
                        '--card-deep': colors.deep,
                        '--card-light': colors.light,
                        '--card-soft': colors.soft,
                        '--card-line': colors.line,
                        '--card-tint': colors.tint,
                        '--card-gold': GOLD,
                        color: INK,
                    } as CSSProperties
                }
                className="id-card relative flex aspect-[1.586] flex-col overflow-hidden rounded-[3.5cqw] border border-(--card-line) bg-white leading-[1.3] [print-color-adjust:exact] rtl:leading-[1.7]"
            >
                {children}
            </div>
        </div>
    );
}

function Pattern() {
    return (
        <span
            aria-hidden
            className="absolute inset-0"
            style={{ backgroundImage: starPattern, backgroundSize: '8cqw' }}
        />
    );
}

/** The photo, or the initials while there is none or its file is missing. */
function Photo({ person }: { person: CardPerson }) {
    const [broken, setBroken] = useState<string | null>(null);

    return (
        <div className="flex h-[27cqw] w-[21.5cqw] shrink-0 items-center justify-center overflow-hidden rounded-[1.6cqw] border-[0.5cqw] border-(--card-deep) bg-(--card-tint) text-[7cqw] font-bold text-(--card-deep)">
            {person.photo && person.photo !== broken ? (
                <img
                    src={person.photo}
                    alt=""
                    className="size-full object-cover"
                    onError={() => setBroken(person.photo)}
                />
            ) : (
                initials(person.name)
            )}
        </div>
    );
}

export function CardFront({ person, school, text }: FaceProps) {
    return (
        <Face type={text.type}>
            <header
                className={cn(
                    band,
                    'relative flex h-[15.5cqw] shrink-0 items-center gap-[2.5cqw] border-b-[0.8cqw] border-(--card-gold) px-[4cqw]',
                )}
            >
                <Pattern />
                {school.logo ? (
                    <img
                        src={school.logo}
                        alt=""
                        className="relative size-[11cqw] shrink-0 rounded-full bg-white object-contain p-[0.7cqw]"
                    />
                ) : (
                    <span className="relative flex size-[11cqw] shrink-0 items-center justify-center rounded-full bg-white text-[4cqw] font-bold text-(--card-deep)">
                        {initials(school.name)}
                    </span>
                )}
                <div className="relative min-w-0 flex-1">
                    <Line className="text-[4.3cqw] leading-[1.25] font-bold rtl:leading-[1.6]">
                        {school.name}
                    </Line>
                    <p className={cn(one, 'text-[2.6cqw] text-white/90')}>
                        {text.kind}
                    </p>
                </div>
                <p className="relative shrink-0 rounded-full bg-(--card-gold) px-[2.6cqw] py-[0.6cqw] text-[2.6cqw] font-bold text-(--card-deep) rtl:py-0">
                    {text.role}
                </p>
            </header>

            <div className={cn('flex gap-[3cqw] px-[4cqw]', text.type === 'student' ? 'min-h-0 flex-1 items-center' : 'shrink-0 pt-[2.6cqw]')}>
                <Photo person={person} />

                <div className="min-w-0 flex-1">
                    <Line
                        lines="two"
                        size={nameSize(person.name)}
                        className="leading-[1.15] font-bold text-(--card-deep) rtl:pt-[0.4em] rtl:leading-[1.6]!"
                    >
                        {person.name}
                    </Line>
                    <dl className="mt-[1.6cqw] grid grid-cols-[auto_minmax(0,1fr)] gap-x-[2cqw] gap-y-[1.1cqw] text-[2.7cqw] rtl:mt-[0.4cqw] rtl:gap-y-0 rtl:leading-[1.6]">
                        {text.front.map((fact) => (
                            <div key={fact.label} className="contents">
                                <dt className="whitespace-nowrap text-(--card-soft)">
                                    {fact.label}
                                </dt>
                                <dd className="min-w-0 font-semibold">
                                    <Line
                                        lines="two"
                                        size={valueSize(fact.value)}
                                        className="rtl:pt-[0.15em] rtl:leading-[1.6]!"
                                    >
                                        {fact.value}
                                    </Line>
                                </dd>
                            </div>
                        ))}
                    </dl>
                </div>

                <div className="w-[24cqw] shrink-0 text-center">
                    <div
                        className="size-[24cqw] overflow-hidden rounded-[1.4cqw] border border-(--card-line) bg-white [&>svg]:size-full"
                        dangerouslySetInnerHTML={{ __html: person.qrSvg }}
                    />
                    <p className="mt-[0.6cqw] text-[2.1cqw] leading-[1.2] text-(--card-soft) rtl:mt-0 rtl:leading-[1.6]">
                        {text.scan}
                    </p>
                </div>
            </div>

            {/* Each number takes the room it needs: a cut admission number is no use on a printed card. */}
            {text.numbers.length > 0 && <dl className="mx-[4cqw] mt-[2cqw] flex gap-[3cqw] rounded-[1.4cqw] bg-(--card-tint) px-[2.5cqw] py-[1.3cqw] *:min-w-0 *:flex-auto rtl:py-[0.3cqw]">
                {text.numbers.map((fact) => (
                    <div key={fact.label}>
                        <dt
                            className={cn(
                                one,
                                'text-[2.1cqw] text-(--card-soft)',
                            )}
                        >
                            {fact.label}
                        </dt>
                        <dd className="text-[2.8cqw] font-bold text-(--card-deep)">
                            <Line>{fact.value}</Line>
                        </dd>
                    </div>
                ))}
            </dl>}

            <div className="mt-auto h-[2.6cqw] shrink-0 border-t-[0.5cqw] border-(--card-gold) bg-(--card-deep)" />
        </Face>
    );
}

export function CardBack({ person, school, text }: FaceProps) {
    const contact = contactOf(school);

    return (
        <Face type={text.type}>
            <header
                className={cn(
                    band,
                    'relative flex h-[8.5cqw] shrink-0 items-center justify-between gap-[3cqw] border-b-[0.5cqw] border-(--card-gold) px-[4cqw]',
                )}
            >
                <Pattern />
                <p
                    className={cn(
                        one,
                        'relative min-w-0 text-[2.9cqw] font-bold',
                    )}
                >
                    {text.holder}
                </p>
                {text.type !== 'student' && <p className="relative shrink-0 text-[2.3cqw] text-white/90">
                    {text.role}
                </p>}
            </header>

            <div className="relative flex min-h-0 flex-1 flex-col px-[4cqw] pt-[2.2cqw] pb-[2cqw] rtl:pt-[1cqw] rtl:pb-[1cqw]">
                {school.logo && (
                    <img
                        src={school.logo}
                        alt=""
                        className="absolute inset-0 m-auto h-[36cqw] w-[36cqw] object-contain opacity-[0.07]"
                    />
                )}
                {text.type !== 'student' && <Line className="relative text-[3.4cqw] font-bold text-(--card-deep)">
                    {person.name}
                </Line>}
                <dl className="relative mt-[1.2cqw] grid grid-cols-[repeat(3,auto)] gap-x-[3cqw] gap-y-[1.2cqw] rtl:mt-0 rtl:gap-y-0">
                    {text.back.map((fact) => (
                        <div key={fact.label} className="min-w-0">
                            <dt
                                className={cn(
                                    one,
                                    'text-[2.2cqw] text-(--card-soft)',
                                )}
                            >
                                {fact.label}
                            </dt>
                            <dd className="text-[2.7cqw] font-semibold">
                                <Line>{fact.value}</Line>
                            </dd>
                        </div>
                    ))}
                </dl>
                {text.address && (
                    <div className="relative mt-[1.2cqw] flex min-w-0 gap-[1.5cqw] text-[2.5cqw] rtl:mt-0">
                        <p className="shrink-0 text-(--card-soft)">
                            {text.address.label}
                        </p>
                        <Line
                            lines="two"
                            className="font-semibold rtl:leading-[1.7]!"
                        >
                            {text.address.value}
                        </Line>
                    </div>
                )}
                <div className="relative mt-auto flex items-end justify-between gap-[5cqw] text-(--card-soft)">
                    {text.issued ? (
                        <div>
                            <p className="text-[2.2cqw]">{text.issued.label}</p>
                            <p className="text-[2.7cqw] font-semibold text-(--card-deep)"><bdi>{text.issued.value}</bdi></p>
                        </div>
                    ) : text.type !== 'student' && person.barcodeSvg ? (
                        <div
                            className="h-[7cqw] w-[56cqw] shrink-0 bg-white [&>svg]:size-full"
                            dangerouslySetInnerHTML={{
                                __html: person.barcodeSvg,
                            }}
                        />
                    ) : (
                        <span />
                    )}
                    <p className="w-[28cqw] shrink-0 border-t border-(--card-soft) pt-[0.6cqw] text-center text-[2.2cqw] rtl:pt-0">
                        {text.signature}
                    </p>
                </div>
                <p
                    className={cn(
                        one,
                        'relative mt-[0.8cqw] text-[2.2cqw] text-(--card-soft) rtl:mt-0',
                    )}
                >
                    {text.found}
                </p>
            </div>

            <footer
                className={cn(
                    band,
                    'flex h-[8cqw] shrink-0 flex-col items-center justify-center border-t-[0.5cqw] border-(--card-gold) px-[4cqw] text-center leading-[1.3] rtl:leading-[1.5]',
                )}
            >
                <p className={cn(one, 'max-w-full text-[2.4cqw] font-bold')}>
                    <bdi>{school.name}</bdi>
                </p>
                {contact && (
                    <p className={cn(one, 'max-w-full text-[2.2cqw]')}>
                        <bdi>{contact}</bdi>
                    </p>
                )}
            </footer>
        </Face>
    );
}
