import type { ReactNode } from 'react';
import { contactOf, initials } from '@/components/id-cards/card-text';
import type {
    CardPerson,
    CardSchool,
    CardText,
} from '@/components/id-cards/card-text';
import { cn } from '@/lib/utils';

/**
 * One line, cut at the side only. "truncate" also cuts above and below, which
 * takes the tops and tails off Nastaliq letters at a card's tight lines.
 */
const one = 'overflow-x-clip text-ellipsis whitespace-nowrap';

/**
 * Words from the records, in the direction of their own language: a long
 * English address on an Urdu card still loses its end, not its beginning.
 */
function Line({
    children,
    className = '',
    lines = 'one',
}: {
    children: string;
    className?: string;
    lines?: 'one' | 'two';
}) {
    return (
        <p
            dir="auto"
            className={cn(
                lines === 'one' ? one : 'line-clamp-2',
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
function Face({
    children,
    className,
}: {
    children: ReactNode;
    className: string;
}) {
    return (
        <div className="@container w-full">
            <div
                className={cn(
                    'relative flex aspect-[1.586] flex-col overflow-hidden rounded-[3.5cqw] p-[4cqw] leading-[1.3] [print-color-adjust:exact] rtl:leading-[1.55]',
                    className,
                )}
            >
                {children}
            </div>
        </div>
    );
}

function Fact({
    label,
    value,
    tone,
}: {
    label: string;
    value: string;
    tone: string;
}) {
    return (
        <div className="min-w-0">
            <p className={cn(one, 'text-[2.2cqw]', tone)}>{label}</p>
            <Line className="text-[2.9cqw] font-semibold">{value}</Line>
        </div>
    );
}

export function CardFront({
    person,
    school,
    text,
}: {
    person: CardPerson;
    school: CardSchool;
    text: CardText;
}) {
    return (
        <Face className="bg-linear-135 from-[#35103f] via-[#642075] via-55% to-[#8b3a9c] text-white">
            <header className="flex items-center gap-[2cqw] border-b border-white/25 pb-[2cqw]">
                {school.logo ? (
                    <img
                        src={school.logo}
                        alt=""
                        className="size-[8.5cqw] shrink-0 rounded-full bg-white object-contain"
                    />
                ) : (
                    <span className="flex size-[8.5cqw] shrink-0 items-center justify-center rounded-full bg-white/15 text-[3cqw] font-bold">
                        {initials(school.name)}
                    </span>
                )}
                <div className="min-w-0 flex-1">
                    <Line className="text-[3.5cqw] font-bold">
                        {school.name}
                    </Line>
                    <p className={cn(one, 'text-[2.5cqw] text-white/80')}>
                        {text.kind}
                    </p>
                </div>
            </header>

            <div className="mt-[2.5cqw] grid min-h-0 flex-1 grid-cols-[minmax(0,1fr)_27cqw] gap-[3cqw]">
                <div className="flex min-w-0 flex-col justify-between">
                    <div className="flex gap-[3cqw]">
                        <div className="flex h-[23cqw] w-[18.5cqw] shrink-0 items-center justify-center overflow-hidden rounded-[1.5cqw] border border-white/40 bg-white/15 text-[6cqw] font-bold">
                            {person.photo ? (
                                <img
                                    src={person.photo}
                                    alt=""
                                    className="size-full object-cover"
                                />
                            ) : (
                                initials(person.name)
                            )}
                        </div>
                        <div className="min-w-0 flex-1">
                            <Line
                                lines="two"
                                className="text-[4.1cqw] leading-[1.15] font-bold rtl:leading-[1.6]"
                            >
                                {person.name}
                            </Line>
                            <p
                                className={cn(
                                    one,
                                    'mt-[0.5cqw] text-[2.8cqw] text-white/85',
                                )}
                            >
                                {text.under}
                            </p>
                            {text.place && (
                                <Line
                                    lines="two"
                                    className="mt-[0.5cqw] text-[3cqw] font-semibold"
                                >
                                    {text.place}
                                </Line>
                            )}
                        </div>
                    </div>
                    {/* Each number takes the room it needs: a cut admission number is no use on a printed card. */}
                    <div className="flex gap-[2.5cqw] *:flex-auto">
                        {text.front.map((fact) => (
                            <Fact
                                key={fact.label}
                                {...fact}
                                tone="text-white/75"
                            />
                        ))}
                    </div>
                </div>
                <div className="self-center text-center">
                    <div
                        className="size-[27cqw] overflow-hidden rounded-[1.5cqw] bg-white p-[1cqw] [&>svg]:size-full"
                        dangerouslySetInnerHTML={{ __html: person.qrSvg }}
                    />
                    <p className="mt-[1cqw] text-[2.2cqw] text-white/85">
                        {text.scan}
                    </p>
                </div>
            </div>
        </Face>
    );
}

export function CardBack({
    person,
    school,
    text,
}: {
    person: CardPerson;
    school: CardSchool;
    text: CardText;
}) {
    const tone = 'text-[#6b4a75]';
    const contact = contactOf(school);

    return (
        <Face className="border border-[#e2d3e8] bg-[#fbf8fc] text-[#2b2130]">
            <div className="absolute inset-x-0 top-0 h-[1.5cqw] bg-linear-to-r from-[#4a1259] to-[#9b59a6]" />
            <header className="border-b border-[#e2d3e8] pt-[0.5cqw] pb-[1.5cqw]">
                <Line className="text-[3.2cqw] font-bold">{person.name}</Line>
                <p className={cn(one, 'text-[2.4cqw]', tone)}>{text.holder}</p>
            </header>
            <div className="mt-[2cqw] grid grid-cols-3 gap-x-[3cqw] gap-y-[1.5cqw]">
                {text.back.map((fact) => (
                    <Fact key={fact.label} {...fact} tone={tone} />
                ))}
            </div>
            {text.address && (
                <div className="mt-[1.5cqw] min-w-0">
                    <p className={cn('text-[2.2cqw]', tone)}>
                        {text.address.label}
                    </p>
                    <Line
                        lines="two"
                        className="text-[2.6cqw] rtl:line-clamp-1"
                    >
                        {text.address.value}
                    </Line>
                </div>
            )}
            <footer className="mt-auto flex items-end justify-between gap-[4cqw] border-t border-[#e2d3e8] pt-[1.5cqw]">
                <div className={cn('min-w-0 text-[2.3cqw]', tone)}>
                    <Line className="font-semibold">{school.name}</Line>
                    {contact && <Line>{contact}</Line>}
                </div>
                <p
                    className={cn(
                        'w-[28cqw] shrink-0 border-t border-[#8a7a90] pt-[0.5cqw] text-center text-[2.2cqw]',
                        tone,
                    )}
                >
                    {text.signature}
                </p>
            </footer>
        </Face>
    );
}
