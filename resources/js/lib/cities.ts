/** Cities to pick for prayer times, so nobody has to look up coordinates. */
export type City = {
    en: string;
    ur: string;
    ar: string;
    latitude: number;
    longitude: number;
};

const city = (
    en: string,
    ur: string,
    ar: string,
    latitude: number,
    longitude: number,
): City => ({ en, ur, ar, latitude, longitude });

export const CITIES: City[] = [
    city('Abbottabad', 'ایبٹ آباد', 'أبوت آباد', 34.1688, 73.2215),
    city('Attock', 'اٹک', 'أتك', 33.766, 72.3609),
    city('Bahawalpur', 'بہاولپور', 'بهاولبور', 29.3956, 71.6836),
    city('Bannu', 'بنوں', 'بنو', 32.9861, 70.6042),
    city('Charsadda', 'چارسدہ', 'تشارسدة', 34.1482, 71.7406),
    city('Chitral', 'چترال', 'تشيترال', 35.8518, 71.7864),
    city('Dera Ghazi Khan', 'ڈیرہ غازی خان', 'ديرة غازي خان', 30.0489, 70.6402),
    city(
        'Dera Ismail Khan',
        'ڈیرہ اسماعیل خان',
        'ديرة إسماعيل خان',
        31.8313,
        70.9017,
    ),
    city('Faisalabad', 'فیصل آباد', 'فيصل آباد', 31.4504, 73.135),
    city('Gilgit', 'گلگت', 'جلجت', 35.9208, 74.3144),
    city('Gujranwala', 'گوجرانوالہ', 'غوجرانوالا', 32.1877, 74.1945),
    city('Gujrat', 'گجرات', 'غوجرات', 32.5731, 74.1005),
    city('Hyderabad', 'حیدرآباد', 'حيدر آباد', 25.396, 68.3578),
    city('Islamabad', 'اسلام آباد', 'إسلام آباد', 33.6844, 73.0479),
    city('Jhang', 'جھنگ', 'جهنك', 31.2681, 72.3181),
    city('Karachi', 'کراچی', 'كراتشي', 24.8607, 67.0011),
    city('Karak', 'کرک', 'كرك', 33.1167, 71.0936),
    city('Khuzdar', 'خضدار', 'خضدار', 27.8, 66.6167),
    city('Kohat', 'کوہاٹ', 'كوهات', 33.5869, 71.4414),
    city('Lahore', 'لاہور', 'لاهور', 31.5204, 74.3587),
    city('Larkana', 'لاڑکانہ', 'لاركانا', 27.557, 68.2028),
    city('Mansehra', 'مانسہرہ', 'مانسهرة', 34.3313, 73.198),
    city('Mardan', 'مردان', 'مردان', 34.1986, 72.0404),
    city(
        'Mingora (Swat)',
        'مینگورہ (سوات)',
        'مينكورة (سوات)',
        34.7795,
        72.3609,
    ),
    city('Multan', 'ملتان', 'ملتان', 30.1575, 71.5249),
    city('Muzaffarabad', 'مظفر آباد', 'مظفر آباد', 34.37, 73.4711),
    city('Nowshera', 'نوشہرہ', 'نوشهرة', 34.0153, 71.9747),
    city('Okara', 'اوکاڑہ', 'أوكارا', 30.8138, 73.4534),
    city('Peshawar', 'پشاور', 'بيشاور', 34.0151, 71.5249),
    city('Quetta', 'کوئٹہ', 'كويتا', 30.1798, 66.975),
    city('Rahim Yar Khan', 'رحیم یار خان', 'رحيم يار خان', 28.4202, 70.2952),
    city('Rawalpindi', 'راولپنڈی', 'راولبندي', 33.5651, 73.0169),
    city('Sahiwal', 'ساہیوال', 'ساهيوال', 30.6682, 73.1114),
    city('Sargodha', 'سرگودھا', 'سرغودها', 32.0836, 72.6711),
    city('Sialkot', 'سیالکوٹ', 'سيالكوت', 32.4945, 74.5229),
    city('Sukkur', 'سکھر', 'سكر', 27.7052, 68.8574),
    city('Turbat', 'تربت', 'تربت', 26.0023, 63.044),
];

/** The city with these coordinates, if it is one of the list. */
export function cityAt(
    latitude: number | string | null,
    longitude: number | string | null,
): City | undefined {
    if (latitude === null || longitude === null) return undefined;
    if (latitude === '' || longitude === '') return undefined;

    return CITIES.find(
        (city) =>
            Math.abs(city.latitude - Number(latitude)) < 0.0001 &&
            Math.abs(city.longitude - Number(longitude)) < 0.0001,
    );
}
