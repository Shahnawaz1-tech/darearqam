import { Head, Link, router } from '@inertiajs/react';
import {
    Download,
    Eye,
    GraduationCap,
    MapPin,
    Phone,
    QrCode,
    RefreshCw,
    Search,
    ShieldCheck,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    index as idCardsIndex,
    reissue,
} from '@/actions/App/Http/Controllers/AttendanceQrController';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

type CardType = 'student' | 'staff';
type CardField = [string, string];

type Person = {
    id: number;
    name: string;
    email: string | null;
    father_name: string | null;
    mother_name: string | null;
    detail: string;
    admission_number: string | null;
    roll_number: string | null;
    class_name: string | null;
    section_name: string | null;
    session_name: string | null;
    date_of_birth: string | null;
    blood_group: string | null;
    phone: string | null;
    address: string | null;
    admission_date: string | null;
    photo: string | null;
    qrSvg: string;
};

type MadrasaClass = { id: number; name: string };
type Page = {
    data: Person[];
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
};

interface Props {
    people: Page;
    filters: { type: CardType; search: string; class_id: number | null };
    classes: MadrasaClass[];
    schoolName: string;
    schoolPhone: string | null;
    schoolAddress: string | null;
    schoolLogo: string | null;
}

/* ── Canvas download (kept for View ID Card modal) ─────────────── */
function loadImage(src: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = reject;
        img.src = src;
    });
}
function svgToImage(svgString: string): Promise<HTMLImageElement> {
    const blob = new Blob([svgString], { type: 'image/svg+xml' });
    const url = URL.createObjectURL(blob);
    return loadImage(url).finally(() => URL.revokeObjectURL(url));
}
function cardFrontFields(person: Person, type: CardType): CardField[] {
    if (type === 'staff') {
        return [
            ['Role', person.detail],
            ['Email', person.email ?? 'Not provided'],
        ];
    }

    return [
        [
            'Class',
            `${person.class_name ?? '—'}${person.section_name ? ` (${person.section_name})` : ''}`,
        ],
        ['Adm. No', person.admission_number ?? '—'],
        ['Roll No', person.roll_number ?? '—'],
        ['Blood', person.blood_group ?? '—'],
    ];
}

function cardBackFields(person: Person, type: CardType): CardField[] {
    if (type === 'staff') {
        return [
            ['Work email', person.email ?? 'Not provided'],
            ['Contact', person.phone ?? 'Not provided'],
        ];
    }

    return [
        ...(person.date_of_birth
            ? [['Date of Birth', person.date_of_birth] as CardField]
            : []),
        ...(person.admission_date
            ? [['Admission Date', person.admission_date] as CardField]
            : []),
        ...(person.phone ? [['Contact', person.phone] as CardField] : []),
        ['Academic Session', person.session_name ?? 'Not assigned'],
    ];
}

async function drawCard(
    person: Person,
    schoolName: string,
    schoolPhone: string | null,
    schoolAddress: string | null,
    schoolLogo: string | null,
    type: CardType,
): Promise<string> {
    const W = 680;
    const FRONT_H = 420;
    const BACK_H = 420;
    const H = FRONT_H + BACK_H;
    const R = 24;
    const canvas = document.createElement('canvas');
    canvas.width = W;
    canvas.height = H;
    const ctx = canvas.getContext('2d')!;
    function roundRect(x: number, y: number, w: number, h: number, r: number) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.lineTo(x + w - r, y);
        ctx.quadraticCurveTo(x + w, y, x + w, y + r);
        ctx.lineTo(x + w, y + h - r);
        ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
        ctx.lineTo(x + r, y + h);
        ctx.quadraticCurveTo(x, y + h, x, y + h - r);
        ctx.lineTo(x, y + r);
        ctx.quadraticCurveTo(x, y, x + r, y);
        ctx.closePath();
    }
    function text(
        str: string,
        x: number,
        y: number,
        font: string,
        color: string,
        maxW?: number,
    ) {
        ctx.font = font;
        ctx.fillStyle = color;
        if (maxW) ctx.fillText(str, x, y, maxW);
        else ctx.fillText(str, x, y);
    }
    // FRONT
    const grad = ctx.createLinearGradient(0, 0, W, FRONT_H);
    grad.addColorStop(0, '#4a1259');
    grad.addColorStop(0.5, '#6b1f7c');
    grad.addColorStop(1, '#8b3a9c');
    ctx.save();
    roundRect(0, 0, W, FRONT_H, R);
    ctx.clip();
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, W, FRONT_H);
    ctx.fillStyle = 'rgba(255,255,255,0.08)';
    ctx.beginPath();
    ctx.arc(W + 16, -16, 144, 0, Math.PI * 2);
    ctx.fill();
    ctx.beginPath();
    ctx.arc(-24, FRONT_H + 20, 112, 0, Math.PI * 2);
    ctx.fill();
    if (schoolLogo) {
        try {
            const logo = await loadImage(schoolLogo);
            ctx.save();
            ctx.beginPath();
            ctx.arc(48, 52, 30, 0, Math.PI * 2);
            ctx.clip();
            ctx.fillStyle = '#fff';
            ctx.fillRect(18, 22, 60, 60);
            ctx.drawImage(logo, 18, 22, 60, 60);
            ctx.restore();
        } catch {
            /**/
        }
    } else {
        ctx.fillStyle = 'rgba(255,255,255,0.2)';
        ctx.beginPath();
        ctx.arc(48, 52, 30, 0, Math.PI * 2);
        ctx.fill();
        text(
            schoolName.slice(0, 2).toUpperCase(),
            34,
            60,
            'bold 18px sans-serif',
            '#fff',
        );
    }
    text(schoolName, 90, 46, 'bold 15px sans-serif', '#ffffff', 360);
    text(
        type === 'student' ? 'Student ID Card' : 'Teacher & Staff ID Card',
        90,
        64,
        '11px sans-serif',
        'rgba(255,255,255,0.55)',
    );
    ctx.strokeStyle = 'rgba(255,255,255,0.2)';
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(24, 90);
    ctx.lineTo(W - 24, 90);
    ctx.stroke();
    const photoX = 24,
        photoY = 106,
        photoW = 144,
        photoH = 176;
    ctx.strokeStyle = 'rgba(255,255,255,0.35)';
    ctx.lineWidth = 3;
    roundRect(photoX, photoY, photoW, photoH, 14);
    ctx.stroke();
    if (person.photo) {
        try {
            const img = await loadImage(person.photo);
            ctx.save();
            roundRect(photoX, photoY, photoW, photoH, 14);
            ctx.clip();
            ctx.drawImage(img, photoX, photoY, photoW, photoH);
            ctx.restore();
        } catch {
            ctx.fillStyle = 'rgba(255,255,255,0.15)';
            roundRect(photoX, photoY, photoW, photoH, 14);
            ctx.fill();
            text(
                person.name.slice(0, 2).toUpperCase(),
                photoX + 44,
                photoY + 100,
                'bold 48px sans-serif',
                '#fff',
            );
        }
    } else {
        ctx.fillStyle = 'rgba(255,255,255,0.15)';
        roundRect(photoX, photoY, photoW, photoH, 14);
        ctx.fill();
        text(
            person.name.slice(0, 2).toUpperCase(),
            photoX + 44,
            photoY + 100,
            'bold 48px sans-serif',
            '#fff',
        );
    }
    const infoX = 184;
    text(person.name, infoX, 130, 'bold 20px sans-serif', '#ffffff', 340);
    if (type === 'student' && person.father_name)
        text(
            `S/O ${person.father_name}`,
            infoX,
            152,
            '13px sans-serif',
            'rgba(255,255,255,0.65)',
            340,
        );
    if (type === 'staff')
        text(
            person.detail,
            infoX,
            152,
            '13px sans-serif',
            'rgba(255,255,255,0.65)',
            340,
        );
    const fields = cardFrontFields(person, type);
    fields.forEach(([lbl, val], i) => {
        const col = i % 2;
        const row = Math.floor(i / 2);
        const fx = infoX + col * 200;
        const fy = 178 + row * 52;
        text(
            lbl.toUpperCase(),
            fx,
            fy,
            '11px sans-serif',
            'rgba(255,255,255,0.5)',
            120,
        );
        text(val, fx, fy + 18, 'bold 13px sans-serif', '#ffffff', 180);
    });
    const qrImg = await svgToImage(person.qrSvg);
    ctx.fillStyle = '#ffffff';
    roundRect(W - 148, FRONT_H - 148, 124, 124, 10);
    ctx.fill();
    ctx.drawImage(qrImg, W - 144, FRONT_H - 144, 116, 116);
    ctx.fillStyle = 'rgba(255,255,255,0.1)';
    ctx.fillRect(0, FRONT_H - 36, W, 36);
    text(
        'Scan QR for attendance check-in',
        24,
        FRONT_H - 14,
        '11px sans-serif',
        'rgba(255,255,255,0.6)',
    );
    text(
        type === 'student'
            ? `Session ${person.session_name ?? 'Not assigned'}`
            : 'Staff identification',
        W - 220,
        FRONT_H - 14,
        '11px sans-serif',
        'rgba(255,255,255,0.6)',
        196,
    );
    ctx.restore();
    // BACK
    ctx.save();
    roundRect(0, FRONT_H, W, BACK_H, R);
    ctx.clip();
    ctx.fillStyle = '#f9f5ff';
    ctx.fillRect(0, FRONT_H, W, BACK_H);
    const barGrad = ctx.createLinearGradient(0, 0, W, 0);
    barGrad.addColorStop(0, '#4a1259');
    barGrad.addColorStop(1, '#8b3a9c');
    ctx.fillStyle = barGrad;
    ctx.fillRect(0, FRONT_H, W, 6);
    const backFields = cardBackFields(person, type);
    backFields.forEach(([lbl, val], i) => {
        const col = i % 2;
        const row = Math.floor(i / 2);
        const fx = 24 + col * 320;
        const fy = FRONT_H + 30 + row * 52;
        ctx.font = '11px sans-serif';
        ctx.fillStyle = 'rgba(74,18,89,0.45)';
        ctx.fillText(lbl.toUpperCase(), fx, fy);
        ctx.font = 'bold 14px sans-serif';
        ctx.fillStyle = '#1f2937';
        ctx.fillText(val, fx, fy + 18, 280);
    });
    if (person.address) {
        const ay = FRONT_H + 30 + Math.ceil(backFields.length / 2) * 52;
        ctx.font = '11px sans-serif';
        ctx.fillStyle = 'rgba(74,18,89,0.45)';
        ctx.fillText('ADDRESS', 24, ay);
        ctx.font = '13px sans-serif';
        ctx.fillStyle = '#374151';
        ctx.fillText(person.address, 24, ay + 18, W - 48);
    }
    const divY = FRONT_H + BACK_H - 80;
    ctx.strokeStyle = '#e9d5ff';
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(24, divY);
    ctx.lineTo(W - 24, divY);
    ctx.stroke();
    ctx.font = 'bold 13px sans-serif';
    ctx.fillStyle = 'rgba(74,18,89,0.7)';
    ctx.fillText(schoolName, 24, divY + 22, 300);
    if (schoolPhone) {
        ctx.font = '11px sans-serif';
        ctx.fillStyle = '#6b7280';
        ctx.fillText(schoolPhone, 24, divY + 38);
    }
    if (schoolAddress) {
        ctx.font = '11px sans-serif';
        ctx.fillStyle = '#9ca3af';
        ctx.fillText(schoolAddress, 24, divY + 54, 300);
    }
    ctx.strokeStyle = '#9ca3af';
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(W - 180, divY + 50);
    ctx.lineTo(W - 24, divY + 50);
    ctx.stroke();
    ctx.font = '10px sans-serif';
    ctx.fillStyle = '#9ca3af';
    ctx.fillText('Principal Signature', W - 170, divY + 64);
    ctx.restore();
    return canvas.toDataURL('image/png');
}

/* ── ID Card Preview Modal ──────────────────────────────────────── */
function IdCardModal({
    person,
    schoolName,
    schoolPhone,
    schoolAddress,
    schoolLogo,
    type,
    onClose,
    onReissue,
    isReissuing,
}: {
    person: Person;
    schoolName: string;
    schoolPhone: string | null;
    schoolAddress: string | null;
    schoolLogo: string | null;
    type: CardType;
    onClose: () => void;
    onReissue: () => void;
    isReissuing: boolean;
}) {
    const { t } = useI18n();
    const [downloading, setDownloading] = useState(false);
    const initials = person.name
        .split(' ')
        .map((word) => word[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();
    const frontFields = cardFrontFields(person, type);
    const backFields = cardBackFields(person, type);

    async function handleDownload() {
        setDownloading(true);
        try {
            const dataUrl = await drawCard(
                person,
                schoolName,
                schoolPhone,
                schoolAddress,
                schoolLogo,
                type,
            );
            const link = document.createElement('a');
            const fileName =
                person.name
                    .toLowerCase()
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/^-|-$/g, '') || `${type}-${person.id}`;
            link.download = `id-card-${fileName}.png`;
            link.href = dataUrl;
            document.body.appendChild(link);
            link.click();
            link.remove();
            toast.success(t('idCards.idCardDownloaded'));
        } catch (error) {
            console.error('Unable to generate ID card download.', error);
            toast.error(t('idCards.couldNotGenerateTheId'));
        } finally {
            setDownloading(false);
        }
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[calc(100svh-1rem)] w-[calc(100%-1rem)] overflow-y-auto rounded-2xl p-4 sm:max-w-5xl sm:p-6">
                <DialogHeader className="pr-8">
                    <DialogTitle>
                        {type === 'student'
                            ? t('nav.idCard')
                            : t('idCards.staffIdCard')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('idCards.reviewBothSidesBeforeDownloading')}
                    </DialogDescription>
                </DialogHeader>

                <div className="grid gap-4 md:grid-cols-2">
                    <div
                        className="relative flex aspect-[1.586] flex-col overflow-hidden rounded-2xl p-3 text-white shadow-lg sm:p-4"
                        style={{
                            background:
                                'linear-gradient(135deg,#35103f 0%,#642075 55%,#8b3a9c 100%)',
                        }}
                    >
                        <div className="pointer-events-none absolute -top-8 -right-8 size-32 rounded-full bg-white/10" />
                        <div className="pointer-events-none absolute -bottom-12 -left-8 size-36 rounded-full bg-white/10" />
                        <div className="relative flex min-h-0 flex-1 flex-col">
                            <header className="flex min-w-0 items-center gap-2">
                                {schoolLogo ? (
                                    <img
                                        src={schoolLogo}
                                        alt=""
                                        className="size-8 shrink-0 rounded-full border border-white/30 object-cover sm:size-9"
                                        crossOrigin="anonymous"
                                    />
                                ) : (
                                    <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-white/15 text-[10px] font-black sm:size-9">
                                        {schoolName.slice(0, 2).toUpperCase()}
                                    </div>
                                )}
                                <div className="min-w-0">
                                    <p className="truncate text-[11px] leading-tight font-bold sm:text-xs">
                                        {schoolName}
                                    </p>
                                    <p className="mt-0.5 text-[8px] tracking-[0.18em] text-white/65 uppercase">
                                        {type === 'student'
                                            ? 'Student ID Card'
                                            : 'Teacher & Staff ID'}
                                    </p>
                                </div>
                                <ShieldCheck className="ml-auto size-4 shrink-0 text-white/70" />
                            </header>
                            <div className="my-2 h-px shrink-0 bg-white/20" />
                            <div className="grid min-h-0 flex-1 grid-cols-[3.5rem_minmax(0,1fr)_3rem] gap-2 sm:grid-cols-[4.25rem_minmax(0,1fr)_3.5rem] sm:gap-3">
                                <div className="aspect-[4/5] self-start overflow-hidden rounded-lg border border-white/35 bg-white/15">
                                    {person.photo ? (
                                        <img
                                            src={person.photo}
                                            alt={t('idCards.profileName', { name: person.name })}
                                            className="size-full object-cover"
                                            crossOrigin="anonymous"
                                        />
                                    ) : (
                                        <div className="flex size-full items-center justify-center text-sm font-black sm:text-lg">
                                            {initials}
                                        </div>
                                    )}
                                </div>
                                <div className="min-w-0">
                                    <p className="truncate text-xs leading-tight font-black sm:text-sm">
                                        {person.name}
                                    </p>
                                    <p className="mt-0.5 truncate text-[9px] text-white/70 sm:text-[10px]">
                                        {type === 'student'
                                            ? person.father_name
                                                ? `S/O ${person.father_name}`
                                                : 'Student'
                                            : person.detail}
                                    </p>
                                    <div className="mt-2 grid grid-cols-2 gap-x-2 gap-y-1.5">
                                        {frontFields.map(([label, value]) => (
                                            <div
                                                key={label}
                                                className="min-w-0"
                                            >
                                                <p className="text-[7px] tracking-wider text-white/55 uppercase sm:text-[8px]">
                                                    {label}
                                                </p>
                                                <p className="truncate text-[9px] font-semibold sm:text-[10px]">
                                                    {value}
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                                <div className="flex size-12 shrink-0 items-center justify-center self-start overflow-hidden rounded-lg bg-white p-1 sm:size-14">
                                    <div
                                        className="size-full overflow-hidden [&>svg]:!block [&>svg]:!h-full [&>svg]:!w-full"
                                        dangerouslySetInnerHTML={{
                                            __html: person.qrSvg,
                                        }}
                                    />
                                </div>
                            </div>
                            <footer className="relative mt-2 flex items-center justify-between gap-2 border-t border-white/20 pt-2 text-[8px] text-white/70 sm:text-[9px]">
                                <span className="flex min-w-0 items-center gap-1">
                                    <QrCode className="size-3 shrink-0" />
                                    Scan for attendance
                                </span>
                                <span className="truncate text-right">
                                    {type === 'student'
                                        ? `Session ${person.session_name ?? 'Not assigned'}`
                                        : 'Official staff identification'}
                                </span>
                            </footer>
                        </div>
                    </div>

                    <div className="flex aspect-[1.586] flex-col overflow-hidden rounded-2xl border bg-[#fbf8fc] shadow-lg">
                        <div className="h-1.5 shrink-0 bg-gradient-to-r from-[#4a1259] to-[#9b59a6]" />
                        <div className="flex min-h-0 flex-1 flex-col p-3 sm:p-4">
                            <header className="flex items-center justify-between gap-2">
                                <div className="flex min-w-0 items-center gap-2">
                                    <div className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-purple-100 text-purple-800">
                                        <GraduationCap className="size-4" />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="truncate text-[10px] font-bold text-gray-900 sm:text-xs">
                                            {schoolName}
                                        </p>
                                        <p className="text-[8px] tracking-wider text-gray-500 uppercase">
                                            Cardholder information
                                        </p>
                                    </div>
                                </div>
                                <span className="max-w-24 truncate rounded-full border border-purple-200 bg-white px-2 py-1 text-[8px] font-semibold text-purple-800">
                                    {person.detail}
                                </span>
                            </header>
                            <div className="mt-3 grid grid-cols-2 gap-x-3 gap-y-2">
                                {backFields.map(([label, value]) => (
                                    <div key={label} className="min-w-0">
                                        <p className="text-[7px] font-semibold tracking-wider text-purple-500 uppercase sm:text-[8px]">
                                            {label}
                                        </p>
                                        <p className="truncate text-[9px] font-medium text-gray-800 sm:text-[10px]">
                                            {value}
                                        </p>
                                    </div>
                                ))}
                            </div>
                            {person.address && (
                                <div className="mt-2 min-w-0">
                                    <p className="flex items-center gap-1 text-[7px] font-semibold tracking-wider text-purple-500 uppercase sm:text-[8px]">
                                        <MapPin className="size-3" />
                                        Address
                                    </p>
                                    <p className="line-clamp-2 text-[9px] text-gray-700">
                                        {person.address}
                                    </p>
                                </div>
                            )}
                            <footer className="mt-auto flex items-end justify-between gap-3 border-t border-purple-100 pt-2">
                                <div className="min-w-0 space-y-0.5 text-[8px] text-gray-500">
                                    {schoolPhone && (
                                        <p className="flex items-center gap-1 truncate">
                                            <Phone className="size-3 shrink-0" />
                                            {schoolPhone}
                                        </p>
                                    )}
                                    {schoolAddress && (
                                        <p className="truncate">
                                            {schoolAddress}
                                        </p>
                                    )}
                                </div>
                                <div className="w-24 shrink-0 border-b border-gray-400 pb-1 text-center text-[7px] text-gray-500">
                                    Authorized signature
                                </div>
                            </footer>
                        </div>
                    </div>
                </div>

                <div className="flex flex-col-reverse gap-2 border-t pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <button
                        type="button"
                        onClick={onClose}
                        className="rounded-lg border px-4 py-2 text-sm font-medium hover:bg-muted"
                    >
                        {t('mobile.close')}
                    </button>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <button
                            type="button"
                            onClick={onReissue}
                            disabled={isReissuing}
                            className="inline-flex items-center justify-center gap-2 rounded-lg border px-4 py-2 text-sm font-medium text-muted-foreground hover:bg-muted disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <RefreshCw
                                className={`size-4 ${isReissuing ? 'animate-spin' : ''}`}
                            />
                            {isReissuing ? t('idCards.reissuing') : t('idCards.reissueQr')}
                        </button>
                        <button
                            type="button"
                            onClick={handleDownload}
                            disabled={downloading}
                            className="inline-flex items-center justify-center gap-2 rounded-lg bg-plum px-4 py-2 text-sm font-semibold text-white hover:bg-plum/90 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            <Download className="size-4" />
                            {downloading ? t('common.generating') : t('idCards.downloadPng')}
                        </button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}

/* ── Page ───────────────────────────────────────────────────────── */
export default function AttendanceIdCards({
    people,
    filters,
    classes,
    schoolName,
    schoolPhone,
    schoolAddress,
    schoolLogo,
}: Props) {
    const { t } = useI18n();
    const [preview, setPreview] = useState<Person | null>(null);
    const [search, setSearch] = useState(filters.search);
    const [reissuingId, setReissuingId] = useState<number | null>(null);

    useEffect(() => setSearch(filters.search), [filters.search]);

    function filter(params: Partial<typeof filters>) {
        router.get(
            idCardsIndex.url(),
            { ...filters, ...params },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function handleReissue(person: Person, closePreview = false) {
        router.post(
            reissue.url({ type: filters.type, subjectId: person.id }),
            {},
            {
                onStart: () => setReissuingId(person.id),
                onSuccess: () => {
                    toast.success(
                        t('idCards.qrReissuedThePreviousCard'),
                    );
                    if (closePreview) setPreview(null);
                },
                onError: () => toast.error(t('idCards.couldNotReissueCard')),
                onFinish: () => setReissuingId(null),
            },
        );
    }

    return (
        <>
            <Head title={t('idCards.qrIdCards')} />
            {preview && (
                <IdCardModal
                    person={preview}
                    schoolName={schoolName}
                    schoolPhone={schoolPhone}
                    schoolAddress={schoolAddress}
                    schoolLogo={schoolLogo}
                    type={filters.type}
                    onClose={() => setPreview(null)}
                    onReissue={() => handleReissue(preview, true)}
                    isReissuing={reissuingId === preview.id}
                />
            )}

            <main className="min-w-0 p-4 sm:p-6">
                <div className="mx-auto max-w-7xl">
                    <header className="mb-6 flex flex-col gap-4 rounded-2xl border bg-card p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                        <div className="flex items-center gap-3">
                            <div className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-plum/10 text-plum">
                                <QrCode className="size-5" />
                            </div>
                            <div>
                                <p className="text-sm text-muted-foreground">
                                    {t('idCards.attendanceManagement')}
                                </p>
                                <h1 className="text-2xl font-bold tracking-tight">
                                    {t('idCards.qrIdCards')}
                                </h1>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {t('idCards.createPreviewAndPrintSecure')}
                                </p>
                            </div>
                        </div>
                        <div className="rounded-xl border bg-background px-4 py-3 text-sm text-muted-foreground">
                            <span className="font-semibold text-foreground">
                                {people.total}
                            </span>{' '}
                            {filters.type === 'student'
                                ? t('admission.form.activeStudents')
                                : t('idCards.staffMembers')}
                        </div>
                    </header>

                    {/* Type tabs */}
                    <nav
                        aria-label={t('idCards.idCardCategory')}
                        className="mb-4 flex w-full max-w-md gap-1 rounded-xl border bg-card p-1 shadow-xs"
                    >
                        {[
                            { label: t('offline.students'), value: 'student' as const },
                            {
                                label: t('idCards.teachersStaff'),
                                value: 'staff' as const,
                            },
                        ].map((tab) => (
                            <button
                                key={tab.value}
                                type="button"
                                onClick={() =>
                                    filter({ type: tab.value, class_id: null })
                                }
                                aria-pressed={filters.type === tab.value}
                                className={`flex-1 rounded-lg px-4 py-2 text-sm font-semibold transition-colors ${filters.type === tab.value ? 'bg-brand text-white shadow-sm' : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground'}`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </nav>

                    {/* Class pills — students only */}
                    {filters.type === 'student' && classes.length > 0 && (
                        <div className="mb-4 flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={() => filter({ class_id: null })}
                                className={`rounded-full border px-3 py-1 text-xs font-semibold transition-colors ${filters.class_id === null ? 'border-plum bg-plum text-white' : 'hover:bg-muted'}`}
                            >
                                {t('common.allClasses')}
                            </button>
                            {classes.map((cls) => (
                                <button
                                    key={cls.id}
                                    type="button"
                                    onClick={() => filter({ class_id: cls.id })}
                                    className={`rounded-full border px-3 py-1 text-xs font-semibold transition-colors ${filters.class_id === cls.id ? 'border-plum bg-plum text-white' : 'hover:bg-muted'}`}
                                >
                                    {cls.name}
                                </button>
                            ))}
                        </div>
                    )}

                    {/* Search */}
                    <form
                        className="mb-5 flex gap-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            filter({ search: search.trim() });
                        }}
                    >
                        <div className="relative min-w-0 flex-1 sm:max-w-sm">
                            <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                            <input
                                name="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder={t('idCards.searchNameOrId')}
                                aria-label={t('idCards.searchByNameOrId')}
                                className="h-10 w-full rounded-md border bg-background pr-3 pl-9 text-sm"
                            />
                        </div>
                        <button
                            type="submit"
                            className="inline-flex shrink-0 items-center gap-2 rounded-lg border px-4 py-2 text-sm font-medium hover:bg-muted"
                        >
                            <Search className="size-4" />
                            <span className="hidden sm:inline">{t('scanner.search')}</span>
                        </button>
                    </form>

                    {people.data.length === 0 ? (
                        <div className="rounded-2xl border border-dashed bg-card px-6 py-14 text-center">
                            <div className="mx-auto flex size-12 items-center justify-center rounded-2xl bg-muted text-muted-foreground">
                                <GraduationCap className="size-6" />
                            </div>
                            <h2 className="mt-4 font-semibold">
                                {t('idCards.noFoundValue', { value: filters.type === 'student'
                                    ? 'students'
                                    : 'staff' })}
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {filters.search
                                    ? t('idCards.tryAnotherSearchTermOr')
                                    : t('idCards.thereAreNoActiveRecords')}
                            </p>
                        </div>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {people.data.map((person) => (
                                <article
                                    key={person.id}
                                    className="flex min-w-0 flex-col rounded-2xl border bg-card p-4 shadow-xs transition-shadow hover:shadow-md"
                                >
                                    <div className="flex min-w-0 items-start gap-3">
                                        <div className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-plum/10 text-sm font-bold text-plum">
                                            {person.photo ? (
                                                <img
                                                    src={person.photo}
                                                    alt=""
                                                    className="size-full object-cover"
                                                />
                                            ) : (
                                                person.name
                                                    .split(' ')
                                                    .map((word) => word[0])
                                                    .slice(0, 2)
                                                    .join('')
                                                    .toUpperCase()
                                            )}
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <h2 className="truncate font-semibold">
                                                {person.name}
                                            </h2>
                                            <p className="mt-0.5 truncate text-sm text-muted-foreground">
                                                {person.class_name
                                                    ? `${person.class_name}${person.section_name ? ` (${person.section_name})` : ''}`
                                                    : person.detail}
                                            </p>
                                            <p className="mt-1 truncate text-xs text-muted-foreground">
                                                {filters.type === 'student'
                                                    ? (person.admission_number ??
                                                      person.roll_number ??
                                                      t('idCards.admissionDetailsUnavailable'))
                                                    : (person.email ??
                                                      t('idCards.contactDetailsUnavailable'))}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="mt-4 flex gap-2 border-t pt-3">
                                        <button
                                            type="button"
                                            onClick={() => setPreview(person)}
                                            className="inline-flex min-w-0 flex-1 items-center justify-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium transition-colors hover:bg-muted"
                                        >
                                            <Eye className="size-4 shrink-0" />
                                            {t('idCards.previewCard')}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                handleReissue(person)
                                            }
                                            disabled={reissuingId === person.id}
                                            title={t('idCards.invalidateTheCurrentQrAnd')}
                                            className="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-60"
                                        >
                                            <RefreshCw
                                                className={`size-4 ${reissuingId === person.id ? 'animate-spin' : ''}`}
                                            />
                                            <span className="hidden sm:inline">
                                                {reissuingId === person.id
                                                    ? t('idCards.reissuing')
                                                    : t('idCards.reissue')}
                                            </span>
                                        </button>
                                    </div>
                                </article>
                            ))}
                        </div>
                    )}

                    {/* Pagination */}
                    <nav
                        aria-label={t('idCards.idCardPagination')}
                        className="mt-5 flex flex-wrap gap-2"
                    >
                        {people.links.map((link, i) =>
                            link.url ? (
                                <Link
                                    key={i}
                                    href={link.url}
                                    preserveScroll
                                    className={`rounded border px-3 py-1 text-sm ${link.active ? 'bg-plum text-white' : 'hover:bg-muted'}`}
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ) : null,
                        )}
                    </nav>
                </div>
            </main>
        </>
    );
}
