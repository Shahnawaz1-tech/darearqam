import type { TranslationKey, useI18n } from '@/lib/i18n';

export type CardType = 'student' | 'staff';

export type CardPerson = {
    id: number;
    name: string;
    role: string;
    email: string | null;
    father_name: string | null;
    admission_number: string | null;
    roll_number: string | null;
    class_name: string | null;
    section_name: string | null;
    session_name: string | null;
    branch_name: string | null;
    date_of_birth: string | null;
    blood_group: string | null;
    phone: string | null;
    address: string | null;
    admission_date: string | null;
    photo: string | null;
    issued_at: string;
    /** The last day the scanner takes the card; null for one without an end. */
    expires_on: string | null;
    is_blocked: boolean;
    qrSvg: string;
    /** For hand scanners that cannot read a QR code. */
    barcodeSvg: string | null;
};

export type CardSchool = {
    name: string;
    phone: string | null;
    address: string | null;
    logo: string | null;
};

export type CardField = { label: string; value: string };

/** The words of one card, the same on the screen, on paper and in the picture. */
export type CardText = {
    type: CardType;
    kind: string;
    role: string;
    /** Beside the photo. */
    front: CardField[];
    /** In a bar over the whole width, because these are long and must not be cut. */
    numbers: CardField[];
    back: CardField[];
    issued: CardField | null;
    address: CardField | null;
    scan: string;
    holder: string;
    found: string;
    signature: string;
};

export const placeOf = (person: CardPerson) =>
    person.class_name
        ? person.class_name +
          (person.section_name ? ` (${person.section_name})` : '')
        : null;

/** How to reach the madrasa, in one line. */
export const contactOf = (school: CardSchool) =>
    [school.phone, school.address].filter(Boolean).join(' · ');

export const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        // Whole letters: half of a pair would print as a box.
        .map((word) => Array.from(word)[0])
        .join('')
        .toUpperCase();

export function cardText(
    person: CardPerson,
    type: CardType,
    t: ReturnType<typeof useI18n>['t'],
    date: (day: string) => string,
): CardText {
    const field = (label: TranslationKey, value: string | null) =>
        value ? [{ label: t(label), value }] : [];
    const always = (label: TranslationKey, value: string | null) => ({
        label: t(label),
        value: value ?? '—',
    });
    const day = (value: string | null) => (value ? date(value) : null);
    const words = {
        type,
        role: t(`role.${person.role}` as TranslationKey),
        scan: t('idCards.scanForAttendance'),
        holder: t('idCards.cardholder'),
        found: t('idCards.returnIfFound'),
        signature: t('idCards.signature'),
        address: person.address
            ? { label: t('mobile.address'), value: person.address }
            : null,
    };

    if (type === 'staff') {
        return {
            ...words,
            kind: t('idCards.staffIdCard'),
            issued: null,
            front: [
                ...field('finance.branch', person.branch_name),
                ...field('idCards.issuedOn', day(person.issued_at)),
            ],
            numbers: [always('common.email', person.email)],
            back: [
                ...field('mobile.phone', person.phone),
                ...field('finance.branch', person.branch_name),
                ...field('idCards.issuedOn', day(person.issued_at)),
                ...field('idCards.validUntil', day(person.expires_on)),
            ],
        };
    }

    return {
        ...words,
        kind: t('idCards.studentIdCard'),
        front: [
            ...field('studentProfile.fatherName', person.father_name),
            always('dash.class', placeOf(person)),
            ...field('finance.branch', person.branch_name),
        ],
        numbers: [
            always('mobile.admissionNo', person.admission_number),
            always('mobile.rollNo', person.roll_number),
            always('academics.session', person.session_name),
        ],
        issued: person.issued_at ? { label: t('idCards.issuedOn'), value: date(person.issued_at) } : null,
        back: [
            ...field('mobile.dob', day(person.date_of_birth)),
            ...field('studentProfile.bloodGroup', person.blood_group),
            ...field('mobile.admissionDate', day(person.admission_date)),
            ...field('mobile.phone', person.phone),
            ...field('idCards.validUntil', day(person.expires_on)),
        ],
    };
}
