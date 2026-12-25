import { describe, expect, test } from 'vite-plus/test';
import {
    maxZoom,
    moveCrop,
    startCrop,
    zoomCrop,
    zoomOf,
} from '@/components/profile/photo-crop';

const standing = { width: 3000, height: 4000 };
const lying = { width: 4000, height: 3000 };

describe('the square that is cut from a photo', () => {
    test('starts as the largest one, high in a standing photo', () => {
        expect(startCrop(standing)).toEqual({ side: 3000, x: 0, y: 250 });
        expect(startCrop(lying)).toEqual({ side: 3000, x: 500, y: 0 });
    });

    test('stays inside the photo', () => {
        const crop = startCrop(lying);

        expect(moveCrop(lying, crop, 9999, 9999)).toMatchObject({
            x: 1000,
            y: 0,
        });
        expect(moveCrop(lying, crop, -9999, -9999)).toMatchObject({
            x: 0,
            y: 0,
        });
    });

    test('zooms around its middle, and back out without leaving the photo', () => {
        const near = zoomCrop(standing, startCrop(standing), 2);

        expect(near).toEqual({ side: 1500, x: 750, y: 1000 });
        expect(zoomOf(standing, near)).toBe(2);

        const corner = moveCrop(standing, near, 9999, 9999);
        expect(zoomCrop(standing, corner, 1)).toEqual({
            side: 3000,
            x: 0,
            y: 1000,
        });
    });

    test('never becomes smaller than the server accepts', () => {
        const small = { width: 300, height: 500 };

        expect(maxZoom(small)).toBe(1.5);
        expect(zoomCrop(small, startCrop(small), 4).side).toBe(200);
        expect(maxZoom(standing)).toBe(4);
    });
});
