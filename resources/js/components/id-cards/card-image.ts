import {
    CARD_COLORS,
    GOLD,
    INK,
    nameSize,
    STAR_TILE,
    valueSize,
} from '@/components/id-cards/card-style';
import { contactOf, initials } from '@/components/id-cards/card-text';
import type {
    CardField,
    CardPerson,
    CardSchool,
    CardText,
} from '@/components/id-cards/card-text';

/** 85.6 mm at 300 dots per inch. One unit is a hundredth of the width, as in the preview. */
const WIDTH = 1011;
const UNIT = WIDTH / 100;
const HEIGHT = Math.round(WIDTH / 1.586);
const TALL = HEIGHT / UNIT;
const GAP = 40;
const PAD = 4;
/** Between the photo and the QR code. */
const NAME_ROOM = 40.5;
const SOFT_WHITE = 'rgba(255,255,255,0.9)';

/** From the reading edge, from the top, width, height and round corners. */
type Box = [x: number, y: number, w: number, h: number, r: number];

function loadImage(src: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.crossOrigin = 'anonymous';
        image.onload = () => resolve(image);
        image.onerror = () => reject(new Error('The picture did not load.'));
        image.src = src;
    });
}

/** A missing picture must not stop the card: its place shows initials. */
const loadOrNull = (src: string | null) =>
    src ? loadImage(src).catch(() => null) : Promise.resolve(null);

async function loadSvg(svg: string): Promise<HTMLImageElement> {
    const url = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }));

    try {
        return await loadImage(url);
    } finally {
        URL.revokeObjectURL(url);
    }
}

/** Widths for texts side by side: each gets the room it needs, and the rest is shared. */
export function columnWidths(needed: number[], room: number): number[] {
    const total = needed.reduce((sum, width) => sum + width, 0);

    return total > room
        ? needed.map((width) => (width / total) * room)
        : needed.map((width) => width + (room - total) / needed.length);
}

/** Draws with the units of the preview and turns the card around for right to left. */
function pen(ctx: CanvasRenderingContext2D, rtl: boolean, top: number) {
    // Numbers and English names in narrow letters, as on the screen.
    const family = `'Instrument Sans', ${getComputedStyle(document.body).fontFamily}`;
    const left = (x: number, w = 0) => (rtl ? 100 - x - w : x) * UNIT;
    const down = (y: number) => top + y * UNIT;
    ctx.direction = rtl ? 'rtl' : 'ltr';

    const box = ([x, y, w, h, r]: Box) => {
        ctx.beginPath();
        ctx.roundRect(left(x, w), down(y), w * UNIT, h * UNIT, r * UNIT);
    };

    const tools = {
        /** The white card. What is drawn on it stays inside its round corners. */
        card(border: string, draw: () => void) {
            const edge: Box = [0.1, 0.1, 99.8, TALL - 0.2, 3.5];
            ctx.save();
            box(edge);
            ctx.fillStyle = '#ffffff';
            ctx.fill();
            ctx.clip();
            draw();
            ctx.restore();
            box(edge);
            ctx.strokeStyle = border;
            ctx.lineWidth = 2;
            ctx.stroke();
        },
        fill(place: Box, color: string, border?: string, weight = 0) {
            box(place);
            ctx.fillStyle = color;
            ctx.fill();
            if (!border) return;
            ctx.strokeStyle = border;
            ctx.lineWidth = weight * UNIT;
            ctx.stroke();
        },
        /** A coloured band from side to side, darker where reading begins. */
        band(y: number, h: number, from: string, to: string, stars: boolean) {
            const shade = ctx.createLinearGradient(left(0), 0, left(100), 0);
            shade.addColorStop(0, from);
            shade.addColorStop(1, to);
            ctx.save();
            box([0, y, 100, h, 0]);
            ctx.fillStyle = shade;
            ctx.fill();
            ctx.clip();
            if (stars) {
                const tile = new Path2D(STAR_TILE);
                const size = 8;
                ctx.strokeStyle = 'rgba(255,255,255,0.14)';
                ctx.lineWidth = 1;
                for (let row = 0; row * size < h; row++)
                    for (let column = 0; column * size < 100; column++) {
                        ctx.save();
                        ctx.translate(
                            column * size * UNIT,
                            down(y + row * size),
                        );
                        ctx.scale((size * UNIT) / 64, (size * UNIT) / 64);
                        ctx.stroke(tile);
                        ctx.restore();
                    }
            }
            ctx.restore();
        },
        /** The whole picture, or cut to fill the box when it is a photo. */
        picture(
            image: HTMLImageElement,
            place: Box,
            {
                cover = false,
                faint = 1,
                stretch = false,
            }: { cover?: boolean; faint?: number; stretch?: boolean } = {},
        ) {
            const [x, y, w, h] = place;
            const scale = (cover ? Math.max : Math.min)(
                (w * UNIT) / image.width,
                (h * UNIT) / image.height,
            );
            const width = stretch ? w * UNIT : image.width * scale;
            const height = stretch ? h * UNIT : image.height * scale;
            ctx.save();
            box(place);
            ctx.clip();
            ctx.globalAlpha = faint;
            ctx.drawImage(
                image,
                left(x, w) + (w * UNIT - width) / 2,
                down(y) + (h * UNIT - height) / 2,
                width,
                height,
            );
            ctx.restore();
        },
        measure(words: string, size: number, bold = false): number {
            ctx.font = `${bold ? '700' : '400'} ${size * UNIT}px ${family}`;

            return ctx.measureText(words).width / UNIT;
        },
        /** The words in one or two lines; what is left over stays on the second. */
        wrap(words: string, size: number, max: number, bold = true): string[] {
            ctx.font = `${bold ? '700' : '400'} ${size * UNIT}px ${family}`;
            const parts = words.split(/\s+/);
            let first = parts.shift() ?? '';
            while (
                parts.length > 0 &&
                ctx.measureText(`${first} ${parts[0]}`).width <= max * UNIT
            )
                first += ` ${parts.shift()}`;

            return parts.length > 0 ? [first, parts.join(' ')] : [first];
        },
        /** One line. Too long a text gets smaller first, and is then cut with "…". */
        write(
            words: string,
            x: number,
            y: number,
            size: number,
            color: string,
            max: number,
            {
                bold = false,
                center = false,
                end = false,
            }: { bold?: boolean; center?: boolean; end?: boolean } = {},
        ) {
            const font = (value: number) =>
                `${bold ? '700' : '400'} ${value * UNIT}px ${family}`;
            const fits = (value: string) =>
                ctx.measureText(value).width <= max * UNIT;
            let now = size;
            ctx.font = font(now);
            while (now > size * 0.7 && !fits(words)) {
                now -= size * 0.05;
                ctx.font = font(now);
            }
            let shown = words;
            if (!fits(shown)) {
                const letters = Array.from(words);
                while (letters.length > 1 && !fits(`${letters.join('')}…`))
                    letters.pop();
                shown = `${letters.join('').trimEnd()}…`;
            }
            ctx.fillStyle = color;
            ctx.textAlign = center ? 'center' : end ? 'end' : 'start';
            // With text from the right, "start" is the right edge of its box.
            // Isolated, or "B+" would read "+B" on a card from right to left.
            ctx.fillText(
                `\u2068${shown}\u2069`,
                center
                    ? left(x, max) + (max * UNIT) / 2
                    : left(end ? x + max : x),
                down(y),
            );
        },
        /** Labels with their values below, in columns as wide as what stands in them. */
        facts(
            list: CardField[],
            [x, y, width]: [x: number, y: number, width: number],
            count: number,
            [small, large]: [small: number, large: number],
            [soft, strong]: [soft: string, strong: string],
        ) {
            const gap = 3;
            const columns = columnWidths(
                Array.from({ length: count }, (_, column) =>
                    Math.max(
                        0,
                        ...list
                            .filter((_, index) => index % count === column)
                            .flatMap((fact) => [
                                tools.measure(fact.label, small),
                                tools.measure(fact.value, large, true),
                            ]),
                    ),
                ),
                width - gap * (count - 1),
            );
            list.forEach((fact, index) => {
                const column = index % count;
                const at = columns
                    .slice(0, column)
                    .reduce((sum, wide) => sum + wide + gap, x);
                const row = y + Math.floor(index / count) * 8;
                const room = columns[column];
                tools.write(fact.label, at, row, small, soft, room);
                tools.write(fact.value, at, row + 3.8, large, strong, room, {
                    bold: true,
                });
            });
        },
    };

    return tools;
}

/** Both sides of a card as one PNG picture, front above back. */
export async function cardImage(
    person: CardPerson,
    school: CardSchool,
    text: CardText,
    rtl: boolean,
): Promise<string> {
    const [logo, photo, qr, barcode] = await Promise.all([
        loadOrNull(school.logo),
        loadOrNull(person.photo),
        loadSvg(person.qrSvg),
        text.type !== 'student' && person.barcodeSvg
            ? // With a size of its own, or it would be drawn small and enlarged.
              loadSvg(
                  person.barcodeSvg.replace(
                      '<svg ',
                      '<svg width="1650" height="200" ',
                  ),
              )
            : Promise.resolve(null),
        document.fonts.ready,
    ]);
    const canvas = document.createElement('canvas');
    canvas.width = WIDTH;
    canvas.height = HEIGHT * 2 + GAP;
    const ctx = canvas.getContext('2d');
    if (!ctx) throw new Error('This browser cannot draw the card.');

    const { deep, light, soft, line, tint } = CARD_COLORS[text.type];
    const white = '#ffffff';
    const strong = { bold: true };
    const middle = { bold: true, center: true };

    const front = pen(ctx, rtl, 0);
    front.card(line, () => {
        front.band(0, 14.7, deep, light, true);
        front.fill([0, 14.7, 100, 0.8, 0], GOLD);
        front.fill([PAD, 1.9, 11, 11, 5.5], white);
        if (logo) front.picture(logo, [PAD + 0.7, 2.6, 9.6, 9.6, 4.8]);
        else front.write(initials(school.name), PAD, 8.8, 4, deep, 11, middle);
        const pill = Math.min(front.measure(text.role, 2.6, true), 24) + 5.2;
        const title = 76 - pill;
        front.write(school.name, 17.5, 7, 4.3, white, title, strong);
        front.write(text.kind, 17.5, 11.4, 2.6, SOFT_WHITE, title);
        front.fill([96 - pill, 5, pill, 4.8, 2.4], GOLD);
        front.write(text.role, 98.6 - pill, 8.3, 2.6, deep, pill - 5.2, middle);

        const offset = text.type === 'student' ? 5.5 : 0;
        const frame: Box = [PAD, 18.1 + offset, 21.5, 27, 1.6];
        front.fill(frame, tint);
        if (photo) front.picture(photo, frame, { cover: true });
        else front.write(initials(person.name), PAD, 34 + offset, 7, deep, 21.5, middle);
        front.fill(frame, 'transparent', deep, 0.5);

        const size = nameSize(person.name);
        // Nastaliq letters stand higher and hang lower than Latin ones.
        const [first, next, after] = rtl
            ? [1.3, 1.6, 0.5 * size + 3.6]
            : [0.9, 1.25, 0.2 * size + 4.4];
        const name = front.wrap(person.name, size, NAME_ROOM);
        const line1 = 18 + offset + first * size;
        name.forEach((words, index) =>
            front.write(
                words,
                28.5,
                line1 + index * next * size,
                size,
                deep,
                NAME_ROOM,
                strong,
            ),
        );
        const label = Math.min(
            Math.max(
                0,
                ...text.front.map((fact) => front.measure(fact.label, 2.7)),
            ),
            NAME_ROOM / 2,
        );
        const room = NAME_ROOM - 2 - label;
        let y = line1 + (name.length - 1) * next * size + after;
        text.front.forEach((fact) => {
            const letters = valueSize(fact.value);
            const lines = front.wrap(fact.value, letters, room);
            front.write(fact.label, 28.5, y, 2.7, soft, label);
            lines.forEach((words, index) =>
                front.write(
                    words,
                    30.5 + label,
                    y + index * 3.1,
                    letters,
                    INK,
                    room,
                    strong,
                ),
            );
            y += 4.6 + (lines.length - 1) * 3.1;
        });

        front.fill([72, 18.1 + offset, 24, 24, 1.4], white, line, 0.2);
        front.picture(qr, [72, 18.1 + offset, 24, 24, 1.4]);
        front.write(text.scan, 72, 44.8 + offset, 2.1, soft, 24, { center: true });

        if (text.numbers.length > 0) {
        front.fill([PAD, 47.1, 92, 9.2, 1.4], tint);
        front.facts(
            text.numbers,
            [6.5, 50.4, 87],
            text.numbers.length,
            [2.1, 2.8],
            [soft, deep],
        );
        }

        front.fill([0, TALL - 2.6, 100, 0.5, 0], GOLD);
        front.fill([0, TALL - 2.1, 100, 2.1, 0], deep);
    });

    const back = pen(ctx, rtl, HEIGHT + GAP);
    back.card(line, () => {
        back.band(0, 8, deep, light, true);
        back.fill([0, 8, 100, 0.5, 0], GOLD);
        back.write(text.holder, PAD, 5, 2.9, white, 62, strong);
        if (text.type !== 'student') back.write(text.role, 70, 5, 2.3, SOFT_WHITE, 26, {
            end: true,
        });
        if (logo) back.picture(logo, [32, 13.5, 36, 36, 0], { faint: 0.07 });

        if (text.type !== 'student') back.write(person.name, PAD, 14, 3.4, deep, 92, strong);
        const backTop = text.type === 'student' ? 14 : 19;
        back.facts(text.back, [PAD, backTop, 92], 3, [2.2, 2.7], [soft, INK]);
        if (text.address) {
            const y = backTop + Math.ceil(text.back.length / 3) * 8;
            const label = back.measure(text.address.label, 2.5);
            const room = 90.5 - label;
            back.write(text.address.label, PAD, y, 2.5, soft, label);
            back.wrap(text.address.value, 2.5, room)
                .slice(0, 2)
                .forEach((words, index) =>
                    back.write(
                        words,
                        PAD + 1.5 + label,
                        y + index * 3.6,
                        2.5,
                        INK,
                        room,
                        strong,
                    ),
                );
        }

        if (barcode)
            back.picture(barcode, [PAD, TALL - 20.8, 56, 7, 0], {
                stretch: true,
            });
        if (text.issued) {
            back.write(text.issued.label, PAD, TALL - 16.8, 2.2, soft, 56);
            back.write(text.issued.value, PAD, TALL - 13.8, 2.7, deep, 56, strong);
        }
        back.write(text.found, PAD, TALL - 10, 2.2, soft, 92);
        back.fill([68, TALL - 16.8, 28, 0.2, 0], soft);
        back.write(text.signature, 68, TALL - 13.8, 2.2, soft, 28, {
            center: true,
        });

        const contact = contactOf(school);
        back.fill([0, TALL - 8, 100, 0.5, 0], GOLD);
        back.band(TALL - 7.5, 7.5, deep, light, false);
        back.write(
            school.name,
            PAD,
            TALL - (contact ? 4.4 : 3),
            2.4,
            white,
            92,
            middle,
        );
        if (contact)
            back.write(contact, PAD, TALL - 1.5, 2.2, white, 92, {
                center: true,
            });
    });

    return canvas.toDataURL('image/png');
}
