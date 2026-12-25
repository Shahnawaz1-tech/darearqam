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
const GAP = 40;
const PAD = 4;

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
    const family = getComputedStyle(document.body).fontFamily;
    const left = (x: number, w = 0) => (rtl ? 100 - x - w : x) * UNIT;
    const down = (y: number) => top + y * UNIT;
    ctx.direction = rtl ? 'rtl' : 'ltr';

    const box = (x: number, y: number, w: number, h: number, r: number) => {
        ctx.beginPath();
        ctx.roundRect(left(x, w), down(y), w * UNIT, h * UNIT, r * UNIT);
    };

    return {
        fill(
            [x, y, w, h, r]: [number, number, number, number, number],
            color: string | CanvasGradient,
        ) {
            box(x, y, w, h, r);
            ctx.fillStyle = color;
            ctx.fill();
        },
        line(x: number, y: number, w: number, color: string) {
            ctx.fillStyle = color;
            ctx.fillRect(left(x, w), down(y), w * UNIT, 2);
        },
        /** The whole picture, or cut to fill the box when it is a photo. */
        picture(
            image: HTMLImageElement,
            [x, y, w, h, r]: [number, number, number, number, number],
            cover: boolean,
        ) {
            const scale = (cover ? Math.max : Math.min)(
                (w * UNIT) / image.width,
                (h * UNIT) / image.height,
            );
            const width = image.width * scale;
            const height = image.height * scale;
            ctx.save();
            box(x, y, w, h, r);
            ctx.clip();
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
        wrap(words: string, size: number, max: number): string[] {
            ctx.font = `700 ${size * UNIT}px ${family}`;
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
            }: { bold?: boolean; center?: boolean } = {},
        ) {
            const font = (value: number) =>
                `${bold ? '700' : '400'} ${value * UNIT}px ${family}`;
            const fits = (value: string) =>
                ctx.measureText(value).width <= max * UNIT;
            let now = size;
            ctx.font = font(now);
            while (now > size * 0.8 && !fits(words)) {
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
            ctx.textAlign = center ? 'center' : 'start';
            // With text from the right, "start" is the right edge of its box.
            // Isolated, or "B+" would read "+B" on a card from right to left.
            ctx.fillText(
                `\u2068${shown}\u2069`,
                center ? left(x, max) + (max * UNIT) / 2 : left(x),
                down(y),
            );
        },
    };
}

/** Both sides of a card as one PNG picture, front above back. */
export async function cardImage(
    person: CardPerson,
    school: CardSchool,
    text: CardText,
    rtl: boolean,
): Promise<string> {
    const [logo, photo, qr] = await Promise.all([
        loadOrNull(school.logo),
        loadOrNull(person.photo),
        loadSvg(person.qrSvg),
        document.fonts.ready,
    ]);
    const canvas = document.createElement('canvas');
    canvas.width = WIDTH;
    canvas.height = HEIGHT * 2 + GAP;
    const ctx = canvas.getContext('2d');
    if (!ctx) throw new Error('This browser cannot draw the card.');

    const tall = HEIGHT / UNIT;
    const facts = (
        draw: ReturnType<typeof pen>,
        list: CardField[],
        [x, y, gap]: [number, number, number],
        widths: number[],
        [soft, strong]: [string, string],
    ) =>
        list.forEach((fact, index) => {
            const column = index % widths.length;
            const at = widths
                .slice(0, column)
                .reduce((sum, width) => sum + width + gap, x);
            const row = y + Math.floor(index / widths.length) * 8.5;
            const max = widths[column];
            draw.write(fact.label, at, row, 2.2, soft, max);
            draw.write(fact.value, at, row + 4, 2.9, strong, max, {
                bold: true,
            });
        });

    // Front
    const front = pen(ctx, rtl, 0);
    const shade = ctx.createLinearGradient(0, 0, WIDTH, HEIGHT);
    shade.addColorStop(0, '#35103f');
    shade.addColorStop(0.55, '#642075');
    shade.addColorStop(1, '#8b3a9c');
    front.fill([0, 0, 100, tall, 3.5], shade);
    if (logo) {
        front.fill([PAD, PAD, 8.5, 8.5, 4.25], '#ffffff');
        front.picture(logo, [PAD, PAD, 8.5, 8.5, 4.25], false);
    } else {
        front.fill([PAD, PAD, 8.5, 8.5, 4.25], 'rgba(255,255,255,0.15)');
        front.write(initials(school.name), PAD, 9.4, 3, '#ffffff', 8.5, {
            bold: true,
            center: true,
        });
    }
    front.write(school.name, 14.5, 7.6, 3.5, '#ffffff', 81, { bold: true });
    front.write(text.kind, 14.5, 11.6, 2.5, 'rgba(255,255,255,0.8)', 81);
    front.line(PAD, 14.5, 92, 'rgba(255,255,255,0.25)');

    front.fill([PAD, 17.5, 18.5, 23, 1.5], 'rgba(255,255,255,0.15)');
    if (photo) front.picture(photo, [PAD, 17.5, 18.5, 23, 1.5], true);
    else
        front.write(initials(person.name), PAD, 31, 6, '#ffffff', 18.5, {
            bold: true,
            center: true,
        });
    const name = front.wrap(person.name, 4.1, 40);
    name.forEach((line, index) =>
        front.write(line, 25.5, 22 + index * 6, 4.1, '#ffffff', 40, {
            bold: true,
        }),
    );
    const below = 27 + (name.length - 1) * 6;
    front.write(text.under, 25.5, below, 2.8, 'rgba(255,255,255,0.85)', 40);
    if (text.place)
        front.write(text.place, 25.5, below + 5, 3, '#ffffff', 40, {
            bold: true,
        });
    const numbers = columnWidths(
        text.front.map((fact) =>
            Math.max(
                front.measure(fact.label, 2.2),
                front.measure(fact.value, 2.9, true),
            ),
        ),
        62 - 2.5 * (text.front.length - 1),
    );
    facts(front, text.front, [PAD, 48, 2.5], numbers, [
        'rgba(255,255,255,0.75)',
        '#ffffff',
    ]);
    front.fill([69, 20, 27, 27, 1.5], '#ffffff');
    front.picture(qr, [70, 21, 25, 25, 0], false);
    front.write(text.scan, 69, 51, 2.2, 'rgba(255,255,255,0.85)', 27, {
        center: true,
    });

    // Back
    const back = pen(ctx, rtl, HEIGHT + GAP);
    const soft = '#6b4a75';
    const strong = '#2b2130';
    back.fill([0, 0, 100, tall, 3.5], '#fbf8fc');
    back.fill([0, 0, 100, 1.5, 0.75], '#642075');
    back.write(person.name, PAD, 8, 3.2, strong, 92, { bold: true });
    back.write(text.holder, PAD, 11.6, 2.4, soft, 92);
    back.line(PAD, 13.5, 92, '#e2d3e8');
    const third = 92 / 3 - 2;
    facts(back, text.back, [PAD, 18, 2], [third, third, third], [soft, strong]);
    if (text.address) {
        const row = 18 + Math.ceil(text.back.length / 3) * 8.5;
        back.write(text.address.label, PAD, row, 2.2, soft, 92);
        back.write(text.address.value, PAD, row + 4, 2.6, strong, 92);
    }
    back.line(PAD, tall - 15, 92, '#e2d3e8');
    back.write(school.name, PAD, tall - 10, 2.3, soft, 58, { bold: true });
    back.write(contactOf(school), PAD, tall - 6, 2.3, soft, 58);
    back.line(68, tall - 7.5, 28, '#8a7a90');
    back.write(text.signature, 68, tall - 4, 2.2, soft, 28, { center: true });

    return canvas.toDataURL('image/png');
}
