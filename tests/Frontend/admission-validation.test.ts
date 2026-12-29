import { expect, test } from 'vite-plus/test';
import {
    madrasaDay,
    validPhone,
} from '@/components/admissions/admission-validation';

test('telephone numbers accept local and international digits', () => {
    for (const value of ['0300 1234567', '+92 (300) 123-4567', '۰۳۰۰ ۱۲۳۴۵۶۷', '٠٣٠٠ ١٢٣٤٥٦٧']) {
        expect(validPhone(value)).toBe(true);
    }
    for (const value of ['call me', '123', '0300abc1234567', '1234567890123456']) {
        expect(validPhone(value)).toBe(false);
    }
});

test('the date follows the madrasa timezone across midnight', () => {
    const time = new Date('2026-12-28T20:30:00Z');
    expect(madrasaDay(time, 'Asia/Karachi')).toBe('2026-12-29');
    expect(madrasaDay(time, 'UTC')).toBe('2026-12-28');
});
