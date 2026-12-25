/** Which square of a picture is kept. All numbers are pixels of the picture. */
export type Size = { width: number; height: number };
export type Crop = { x: number; y: number; side: number };

/** The server refuses anything smaller. */
export const MIN_SIDE = 200;
/** Enough for the largest place a photo is shown, on a sharp screen. */
const OUTPUT = 640;

const shortest = ({ width, height }: Size) => Math.min(width, height);

/** How far one can zoom in before too few pixels are left. */
export const maxZoom = (size: Size) => Math.min(4, shortest(size) / MIN_SIDE);

/** The largest square. In a standing photo it sits high, where the face is. */
export function startCrop(size: Size): Crop {
    const side = shortest(size);

    return { side, x: (size.width - side) / 2, y: (size.height - side) / 4 };
}

/** Moves the square, but never past the edge of the picture. */
export function moveCrop(size: Size, crop: Crop, x: number, y: number): Crop {
    const within = (value: number, most: number) =>
        Math.min(Math.max(value, 0), most);

    return {
        side: crop.side,
        x: within(crop.x + x, size.width - crop.side),
        y: within(crop.y + y, size.height - crop.side),
    };
}

export const zoomOf = (size: Size, crop: Crop) => shortest(size) / crop.side;

/** Zooms around the middle of the square. */
export function zoomCrop(size: Size, crop: Crop, zoom: number): Crop {
    const side = shortest(size) / Math.min(Math.max(zoom, 1), maxZoom(size));
    const half = (crop.side - side) / 2;

    return moveCrop(size, { ...crop, side }, half, half);
}

/** The square as a small JPG, whatever the size of the photo it came from. */
export async function cropToFile(
    image: HTMLImageElement,
    crop: Crop,
): Promise<File> {
    const side = Math.min(OUTPUT, Math.max(MIN_SIDE, Math.round(crop.side)));
    const canvas = document.createElement('canvas');
    canvas.width = side;
    canvas.height = side;
    const ctx = canvas.getContext('2d');
    if (!ctx) throw new Error('This browser cannot draw the photo.');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, side, side);
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(
        image,
        crop.x,
        crop.y,
        crop.side,
        crop.side,
        0,
        0,
        side,
        side,
    );
    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.9),
    );
    if (!blob) throw new Error('The photo could not be made.');

    return new File([blob], 'photo.jpg', { type: 'image/jpeg' });
}
