import { renderToString } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { CardBack, CardFront } from '@/components/id-cards/card-faces';
import {
    cardText,
    type CardPerson,
    type CardType,
} from '@/components/id-cards/card-text';
import { translate } from '@/lib/i18n';

const person = (change: Partial<CardPerson> = {}): CardPerson => ({
    id: 7,
    name: 'Muhammad Dildar',
    role: 'student',
    email: 'dildar@example.test',
    father_name: 'Fazal Badshah',
    admission_number: 'DEA-1-1447-0001',
    roll_number: 'R-1447-144-1-0001',
    class_name: 'Qaida',
    section_name: 'A',
    session_name: '1447-1448',
    branch_name: 'Main',
    date_of_birth: '2000-01-01',
    blood_group: null,
    phone: '0300 1112223',
    address: 'Khyber Super Market',
    admission_date: '2026-12-27',
    photo: null,
    issued_at: '2026-12-27T00:00:00+00:00',
    expires_on: null,
    is_blocked: false,
    qrSvg: '<svg></svg>',
    barcodeSvg: null,
    ...change,
});

const school = {
    name: 'Dar-e-Arqam Madrasa',
    phone: '0300 0000000',
    address: 'Peshawar',
    logo: '/madrasa-logo.png',
};

const textOf = (who: CardPerson, type: CardType) =>
    cardText(
        who,
        type,
        (key, values) => translate('en', key, values),
        (day) => day,
    );

const html = (who: CardPerson, type: CardType) => {
    const text = textOf(who, type);

    return renderToString(
        <>
            <CardFront person={who} school={school} text={text} />
            <CardBack person={who} school={school} text={text} />
        </>,
    );
};

test('a student card names the father and class and keeps roll and session', () => {
    const { front, numbers } = textOf(person(), 'student');

    expect(front.map(({ value }) => value)).toEqual([
        'Fazal Badshah',
        'Qaida (A)',
        'R-1447-144-1-0001',
        '1447-1448',
    ]);
    expect(numbers).toEqual([]);
});

test('the card displays the supplied QR image', () => {
    expect(html(person(), 'student')).toContain('src="data:image/svg+xml;charset=utf-8,');
});

test('a teacher card leaves out what only a student has', () => {
    const card = html(
        person({
            role: 'staff',
            father_name: null,
            admission_number: null,
            roll_number: null,
            address: null,
        }),
        'staff',
    );

    expect(card).toContain('Teacher');
    expect(card).toContain('dildar@example.test');
    expect(card).not.toContain('Admission no.');
    expect(card).not.toContain('Roll No');
});

test('cards omit admission numbers and codes while showing the last day', () => {
    const card = html(
        person({
            expires_on: '2027-12-27',
            barcodeSvg: '<svg id="bars"></svg>',
            qrSvg: '<svg id="qr"></svg>',
        }),
        'student',
    );

    expect(card).not.toContain('<svg id="bars">');
    expect(card).not.toContain('<svg id="qr">');
    expect(card).not.toContain('DEA-1-1447-0001');
    expect(card).not.toContain('Admission no.');
    expect(card).toContain('Valid until');
    expect(card).toContain('2027-12-27');
    expect(html(person(), 'student')).not.toContain('Valid until');
});

test('the photo is on the card, and the initials while there is none', () => {
    expect(
        html(person({ photo: '/storage/avatars/me.jpg' }), 'student'),
    ).toMatch(/src="\/storage\/avatars\/me\.jpg"/);
    expect(html(person(), 'student')).toContain('>MD<');
});
