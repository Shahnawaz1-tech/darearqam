import { Head, router } from '@inertiajs/react';
import { Download, Eye, Pencil, RefreshCw, Search, Trash2 } from 'lucide-react';
import { useCallback, useRef, useState } from 'react';
import { toast } from 'sonner';

type Person = {
    id: number;
    name: string;
    father_name: string | null;
    mother_name: string | null;
    detail: string;
    admission_number: string | null;
    roll_number: string | null;
    class_name: string | null;
    section_name: string | null;
    date_of_birth: string | null;
    blood_group: string | null;
    phone: string | null;
    address: string | null;
    admission_date: string | null;
    photo: string | null;
    qrSvg: string;
};

type MadrasaClass = { id: number; name: string };
type Page = { data: Person[]; links: { url: string | null; label: string; active: boolean }[] };

interface Props {
    people: Page;
    filters: { type: string; search: string; class_id: number | null };
    classes: MadrasaClass[];
    schoolName: string;
    schoolPhone: string | null;
    schoolAddress: string | null;
    schoolLogo: string | null;
}

/* ── Canvas download (kept for View ID Card modal) ─────────────── */
function loadImage(src: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
        const img = new Image(); img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img); img.onerror = reject; img.src = src;
    });
}
function svgToImage(svgString: string): Promise<HTMLImageElement> {
    const blob = new Blob([svgString], { type: 'image/svg+xml' });
    const url = URL.createObjectURL(blob);
    return loadImage(url).finally(() => URL.revokeObjectURL(url));
}
async function drawCard(person: Person, schoolName: string, schoolPhone: string | null, schoolAddress: string | null, schoolLogo: string | null): Promise<string> {
    const W = 680; const FRONT_H = 420; const BACK_H = 340; const H = FRONT_H + BACK_H; const R = 24;
    const canvas = document.createElement('canvas'); canvas.width = W; canvas.height = H;
    const ctx = canvas.getContext('2d')!;
    function roundRect(x: number, y: number, w: number, h: number, r: number) {
        ctx.beginPath(); ctx.moveTo(x + r, y); ctx.lineTo(x + w - r, y); ctx.quadraticCurveTo(x + w, y, x + w, y + r);
        ctx.lineTo(x + w, y + h - r); ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
        ctx.lineTo(x + r, y + h); ctx.quadraticCurveTo(x, y + h, x, y + h - r); ctx.lineTo(x, y + r);
        ctx.quadraticCurveTo(x, y, x + r, y); ctx.closePath();
    }
    function text(str: string, x: number, y: number, font: string, color: string, maxW?: number) {
        ctx.font = font; ctx.fillStyle = color; if (maxW) ctx.fillText(str, x, y, maxW); else ctx.fillText(str, x, y);
    }
    // FRONT
    const grad = ctx.createLinearGradient(0, 0, W, FRONT_H);
    grad.addColorStop(0, '#4a1259'); grad.addColorStop(0.5, '#6b1f7c'); grad.addColorStop(1, '#8b3a9c');
    ctx.save(); roundRect(0, 0, W, FRONT_H, R); ctx.clip(); ctx.fillStyle = grad; ctx.fillRect(0, 0, W, FRONT_H);
    ctx.fillStyle = 'rgba(255,255,255,0.08)';
    ctx.beginPath(); ctx.arc(W + 16, -16, 144, 0, Math.PI * 2); ctx.fill();
    ctx.beginPath(); ctx.arc(-24, FRONT_H + 20, 112, 0, Math.PI * 2); ctx.fill();
    if (schoolLogo) { try { const logo = await loadImage(schoolLogo); ctx.save(); ctx.beginPath(); ctx.arc(48, 52, 30, 0, Math.PI * 2); ctx.clip(); ctx.fillStyle = '#fff'; ctx.fillRect(18, 22, 60, 60); ctx.drawImage(logo, 18, 22, 60, 60); ctx.restore(); } catch { /**/ } }
    else { ctx.fillStyle = 'rgba(255,255,255,0.2)'; ctx.beginPath(); ctx.arc(48, 52, 30, 0, Math.PI * 2); ctx.fill(); text(schoolName.slice(0, 2).toUpperCase(), 34, 60, 'bold 18px sans-serif', '#fff'); }
    text(schoolName, 90, 46, 'bold 15px sans-serif', '#ffffff', 360);
    text('Student ID Card', 90, 64, '11px sans-serif', 'rgba(255,255,255,0.55)');
    ctx.strokeStyle = 'rgba(255,255,255,0.2)'; ctx.lineWidth = 1; ctx.beginPath(); ctx.moveTo(24, 90); ctx.lineTo(W - 24, 90); ctx.stroke();
    const photoX = 24, photoY = 106, photoW = 144, photoH = 176;
    ctx.strokeStyle = 'rgba(255,255,255,0.35)'; ctx.lineWidth = 3; roundRect(photoX, photoY, photoW, photoH, 14); ctx.stroke();
    if (person.photo) { try { const img = await loadImage(person.photo); ctx.save(); roundRect(photoX, photoY, photoW, photoH, 14); ctx.clip(); ctx.drawImage(img, photoX, photoY, photoW, photoH); ctx.restore(); } catch { ctx.fillStyle = 'rgba(255,255,255,0.15)'; roundRect(photoX, photoY, photoW, photoH, 14); ctx.fill(); text(person.name.slice(0, 2).toUpperCase(), photoX + 44, photoY + 100, 'bold 48px sans-serif', '#fff'); } }
    else { ctx.fillStyle = 'rgba(255,255,255,0.15)'; roundRect(photoX, photoY, photoW, photoH, 14); ctx.fill(); text(person.name.slice(0, 2).toUpperCase(), photoX + 44, photoY + 100, 'bold 48px sans-serif', '#fff'); }
    const infoX = 184;
    text(person.name, infoX, 130, 'bold 20px sans-serif', '#ffffff', 340);
    if (person.father_name) text(`S/O ${person.father_name}`, infoX, 152, '13px sans-serif', 'rgba(255,255,255,0.65)', 340);
    const fields: [string, string][] = [['Class', `${person.class_name ?? '—'}${person.section_name ? ` (${person.section_name})` : ''}`], ['Adm. No', person.admission_number ?? '—'], ['Roll No', person.roll_number ?? '—'], ['Blood', person.blood_group ?? '—']];
    fields.forEach(([lbl, val], i) => { const col = i % 2; const row = Math.floor(i / 2); const fx = infoX + col * 200; const fy = 178 + row * 52; text(lbl.toUpperCase(), fx, fy, '11px sans-serif', 'rgba(255,255,255,0.5)', 120); text(val, fx, fy + 18, 'bold 13px sans-serif', '#ffffff', 180); });
    try { const qrImg = await svgToImage(person.qrSvg); ctx.fillStyle = '#ffffff'; roundRect(W - 148, FRONT_H - 148, 124, 124, 10); ctx.fill(); ctx.drawImage(qrImg, W - 144, FRONT_H - 144, 116, 116); } catch { /**/ }
    ctx.fillStyle = 'rgba(255,255,255,0.1)'; ctx.fillRect(0, FRONT_H - 36, W, 36);
    text('Scan QR for attendance check-in', 24, FRONT_H - 14, '11px sans-serif', 'rgba(255,255,255,0.6)');
    text(`Session ${new Date().getFullYear()}`, W - 120, FRONT_H - 14, '11px sans-serif', 'rgba(255,255,255,0.6)');
    ctx.restore();
    // BACK
    ctx.save(); roundRect(0, FRONT_H, W, BACK_H, R); ctx.clip(); ctx.fillStyle = '#f9f5ff'; ctx.fillRect(0, FRONT_H, W, BACK_H);
    const barGrad = ctx.createLinearGradient(0, 0, W, 0); barGrad.addColorStop(0, '#4a1259'); barGrad.addColorStop(1, '#8b3a9c'); ctx.fillStyle = barGrad; ctx.fillRect(0, FRONT_H, W, 6);
    const backFields: [string, string][] = [];
    if (person.date_of_birth) backFields.push(['Date of Birth', person.date_of_birth]);
    if (person.admission_date) backFields.push(['Admission Date', person.admission_date]);
    if (person.phone) backFields.push(['Contact', person.phone]);
    backFields.forEach(([lbl, val], i) => { const col = i % 2; const row = Math.floor(i / 2); const fx = 24 + col * 320; const fy = FRONT_H + 30 + row * 52; ctx.font = '11px sans-serif'; ctx.fillStyle = 'rgba(74,18,89,0.45)'; ctx.fillText(lbl.toUpperCase(), fx, fy); ctx.font = 'bold 14px sans-serif'; ctx.fillStyle = '#1f2937'; ctx.fillText(val, fx, fy + 18, 280); });
    if (person.address) { const ay = FRONT_H + 30 + Math.ceil(backFields.length / 2) * 52; ctx.font = '11px sans-serif'; ctx.fillStyle = 'rgba(74,18,89,0.45)'; ctx.fillText('ADDRESS', 24, ay); ctx.font = '13px sans-serif'; ctx.fillStyle = '#374151'; ctx.fillText(person.address, 24, ay + 18, W - 48); }
    const divY = FRONT_H + BACK_H - 80; ctx.strokeStyle = '#e9d5ff'; ctx.lineWidth = 1; ctx.beginPath(); ctx.moveTo(24, divY); ctx.lineTo(W - 24, divY); ctx.stroke();
    ctx.font = 'bold 13px sans-serif'; ctx.fillStyle = 'rgba(74,18,89,0.7)'; ctx.fillText(schoolName, 24, divY + 22, 300);
    if (schoolPhone) { ctx.font = '11px sans-serif'; ctx.fillStyle = '#6b7280'; ctx.fillText(schoolPhone, 24, divY + 38); }
    if (schoolAddress) { ctx.font = '11px sans-serif'; ctx.fillStyle = '#9ca3af'; ctx.fillText(schoolAddress, 24, divY + 54, 300); }
    ctx.strokeStyle = '#9ca3af'; ctx.lineWidth = 1; ctx.beginPath(); ctx.moveTo(W - 180, divY + 50); ctx.lineTo(W - 24, divY + 50); ctx.stroke();
    ctx.font = '10px sans-serif'; ctx.fillStyle = '#9ca3af'; ctx.fillText('Principal Signature', W - 170, divY + 64);
    ctx.restore();
    return canvas.toDataURL('image/png');
}

/* ── ID Card Preview Modal ──────────────────────────────────────── */
function IdCardModal({ person, schoolName, schoolPhone, schoolAddress, schoolLogo, type, onClose }: {
    person: Person; schoolName: string; schoolPhone: string | null; schoolAddress: string | null; schoolLogo: string | null; type: string; onClose: () => void;
}) {
    const btnRef = useRef<HTMLButtonElement>(null);
    const initials = person.name.split(' ').map((w) => w[0]).slice(0, 2).join('').toUpperCase();

    const handleDownload = useCallback(async () => {
        const btn = btnRef.current;
        if (btn) { btn.textContent = 'Generating…'; btn.disabled = true; }
        try {
            const dataUrl = await drawCard(person, schoolName, schoolPhone, schoolAddress, schoolLogo);
            const a = document.createElement('a'); a.download = `id-card-${person.name.replace(/\s+/g, '-')}.png`; a.href = dataUrl;
            document.body.appendChild(a); a.click(); document.body.removeChild(a);
        } finally {
            if (btn) { btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Download'; btn.disabled = false; }
        }
    }, [person, schoolName, schoolPhone, schoolAddress, schoolLogo]);

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" onClick={onClose}>
            <div className="w-full max-w-sm rounded-2xl bg-white shadow-2xl" onClick={(e) => e.stopPropagation()}>
                {/* Card preview */}
                <div className="overflow-hidden rounded-t-2xl" style={{ background: 'linear-gradient(135deg,#4a1259 0%,#6b1f7c 55%,#8b3a9c 100%)', minHeight: 210 }}>
                    <div className="relative overflow-hidden">
                        <div className="absolute -right-6 -top-6 size-32 rounded-full bg-white/10" />
                        <div className="absolute -bottom-8 -left-4 size-24 rounded-full bg-white/10" />
                        <div className="flex items-center gap-2 px-4 pt-3 pb-2">
                            {schoolLogo ? <img src={schoolLogo} alt="" className="size-8 rounded-full object-cover border-2 border-white/30" crossOrigin="anonymous" /> : <div className="flex size-8 items-center justify-center rounded-full bg-white/20 text-white text-xs font-black">{schoolName.slice(0, 2).toUpperCase()}</div>}
                            <div><p className="text-[11px] font-black text-white leading-tight">{schoolName}</p><p className="text-[9px] text-white/50 uppercase tracking-widest">{type === 'student' ? 'Student ID Card' : 'Staff ID Card'}</p></div>
                        </div>
                        <div className="mx-4 h-px bg-white/20" />
                        <div className="flex items-start gap-3 px-4 pt-3 pb-10">
                            <div className="shrink-0 overflow-hidden rounded-xl border-2 border-white/30" style={{ width: 72, height: 88 }}>
                                {person.photo ? <img src={person.photo} alt="" className="size-full object-cover" crossOrigin="anonymous" /> : <div className="flex size-full items-center justify-center bg-white/20 text-white text-xl font-black">{initials}</div>}
                            </div>
                            <div className="flex-1 min-w-0">
                                <p className="text-sm font-black text-white leading-tight truncate">{person.name}</p>
                                {person.father_name && <p className="text-[10px] text-white/65 mt-0.5 truncate">S/O {person.father_name}</p>}
                                <div className="mt-2 grid grid-cols-2 gap-x-2 gap-y-1.5">
                                    {[['Class', `${person.class_name ?? '—'}${person.section_name ? ` (${person.section_name})` : ''}`], ['Adm. No', person.admission_number ?? '—'], ['Roll No', person.roll_number ?? '—'], ...(person.blood_group ? [['Blood', person.blood_group]] : [])].map(([l, v]) => (
                                        <div key={l}><p className="text-[8px] text-white/45 uppercase tracking-wider">{l}</p><p className="text-[10px] font-bold text-white truncate">{v}</p></div>
                                    ))}
                                </div>
                            </div>
                            <div className="shrink-0 rounded-lg bg-white p-1" style={{ width: 60, height: 60 }} dangerouslySetInnerHTML={{ __html: person.qrSvg }} />
                        </div>
                        <div className="absolute bottom-0 left-0 right-0 bg-white/10 px-4 py-1.5 flex justify-between">
                            <p className="text-[9px] text-white/55">Scan QR for attendance</p>
                            <p className="text-[9px] text-white/55">Session {new Date().getFullYear()}</p>
                        </div>
                    </div>
                </div>
                <div className="bg-[#f9f5ff] px-4 pt-0 pb-3 rounded-b-2xl">
                    <div className="h-1.5 -mx-4 mb-3" style={{ background: 'linear-gradient(90deg,#4a1259,#8b3a9c)' }} />
                    <div className="grid grid-cols-2 gap-x-4 gap-y-2">
                        {[person.date_of_birth && ['Date of Birth', person.date_of_birth], person.admission_date && ['Admission Date', person.admission_date], person.phone && ['Contact', person.phone]]
                            .filter((item): item is [string, string] => Array.isArray(item))
                            .map(([l, v]) => (
                            <div key={l as string}><p className="text-[8px] font-bold uppercase tracking-wider text-purple-400">{l as string}</p><p className="text-[10px] font-semibold text-gray-800 truncate">{v as string}</p></div>
                        ))}
                    </div>
                    {person.address && <div className="mt-2"><p className="text-[8px] font-bold uppercase tracking-wider text-purple-400">Address</p><p className="text-[10px] text-gray-700 line-clamp-2">{person.address}</p></div>}
                    <div className="mt-3 flex items-center justify-between border-t border-purple-100 pt-3 gap-2">
                        <button type="button" onClick={onClose} className="rounded-lg border px-3 py-1.5 text-xs">Close</button>
                        <div className="flex gap-2">
                            <button type="button" onClick={() => { router.post(`/admin/attendance/id-cards/${type}/${person.id}/reissue`); }} className="flex items-center gap-1 rounded-lg border px-2 py-1.5 text-xs text-muted-foreground hover:bg-muted">
                                <RefreshCw className="size-3" /> Reissue
                            </button>
                            <button ref={btnRef} type="button" onClick={handleDownload} className="flex items-center gap-1 rounded-lg bg-plum px-3 py-1.5 text-xs font-semibold text-white hover:bg-plum/90 disabled:opacity-60">
                                <Download className="size-3" /> Download
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}

/* ── Page ───────────────────────────────────────────────────────── */
export default function AttendanceIdCards({ people, filters, classes, schoolName, schoolPhone, schoolAddress, schoolLogo }: Props) {
    const [preview, setPreview] = useState<Person | null>(null);

    function filter(params: Partial<typeof filters>) {
        router.get('/admin/attendance/id-cards', { ...filters, ...params }, { preserveState: true, replace: true });
    }

    function handleDelete(person: Person) {
        if (!window.confirm(`Delete ID card for "${person.name}"?`)) return;
        router.post(`/admin/attendance/id-cards/${filters.type}/${person.id}/reissue`, {}, {
            onSuccess: () => toast.success('QR reissued — old card invalidated.'),
            onError: () => toast.error('Could not reissue card.'),
        });
    }

    return (
        <>
            <Head title="QR ID Cards" />
            {preview && <IdCardModal person={preview} schoolName={schoolName} schoolPhone={schoolPhone} schoolAddress={schoolAddress} schoolLogo={schoolLogo} type={filters.type} onClose={() => setPreview(null)} />}

            <main className="min-w-0 p-4 sm:p-6">
                <div className="mx-auto max-w-7xl">
                    <header className="mb-5 flex items-center justify-between rounded-2xl border bg-card p-5">
                        <div>
                            <p className="text-sm text-muted-foreground">Attendance</p>
                            <h1 className="text-2xl font-bold">QR ID Cards</h1>
                        </div>
                    </header>

                    {/* Type tabs */}
                    <nav className="mb-4 flex w-fit gap-1 rounded-xl border bg-card p-1 shadow-xs">
                        {[{ label: 'Students', value: 'student' }, { label: 'Teachers & Staff', value: 'staff' }].map((tab) => (
                            <button key={tab.value} type="button" onClick={() => filter({ type: tab.value, class_id: null })}
                                className={`rounded-lg px-4 py-2 text-sm font-semibold transition-colors ${filters.type === tab.value ? 'bg-brand text-white shadow-sm' : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground'}`}>
                                {tab.label}
                            </button>
                        ))}
                    </nav>

                    {/* Class pills — students only */}
                    {filters.type === 'student' && classes.length > 0 && (
                        <div className="mb-4 flex flex-wrap gap-2">
                            <button type="button" onClick={() => filter({ class_id: null })}
                                className={`rounded-full border px-3 py-1 text-xs font-semibold transition-colors ${filters.class_id === null ? 'bg-plum text-white border-plum' : 'hover:bg-muted'}`}>
                                All Classes
                            </button>
                            {classes.map((cls) => (
                                <button key={cls.id} type="button" onClick={() => filter({ class_id: cls.id })}
                                    className={`rounded-full border px-3 py-1 text-xs font-semibold transition-colors ${filters.class_id === cls.id ? 'bg-plum text-white border-plum' : 'hover:bg-muted'}`}>
                                    {cls.name}
                                </button>
                            ))}
                        </div>
                    )}

                    {/* Search */}
                    <form className="mb-4 flex gap-2" onSubmit={(e) => { e.preventDefault(); filter({ search: String(new FormData(e.currentTarget).get('search') ?? '') }); }}>
                        <div className="relative flex-1 max-w-sm">
                            <Search className="absolute left-3 top-2.5 size-4 text-muted-foreground" />
                            <input name="search" defaultValue={filters.search} placeholder="Search name or ID…" className="h-10 w-full rounded-md border bg-background pl-9 pr-3 text-sm" />
                        </div>
                        <button type="submit" className="rounded-lg border px-4 py-2 text-sm hover:bg-muted">Search</button>
                    </form>

                    {/* Table */}
                    <div className="overflow-x-auto rounded-2xl border bg-card">
                        <table className="w-full min-w-[600px] text-left text-sm">
                            <thead className="bg-muted text-xs uppercase text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3">Admission No</th>
                                    <th className="px-4 py-3">Name</th>
                                    <th className="px-4 py-3">Class</th>
                                    <th className="px-4 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {people.data.length === 0 && (
                                    <tr><td colSpan={4} className="px-4 py-10 text-center text-muted-foreground">No records found.</td></tr>
                                )}
                                {people.data.map((person) => (
                                    <tr key={person.id} className="border-t hover:bg-muted/30 transition-colors">
                                        <td className="px-4 py-3 text-muted-foreground">{person.admission_number ?? person.roll_number ?? '—'}</td>
                                        <td className="px-4 py-3 font-semibold">{person.name}</td>
                                        <td className="px-4 py-3">
                                            {person.class_name
                                                ? <span>{person.class_name}{person.section_name ? ` (${person.section_name})` : ''}</span>
                                                : <span className="text-muted-foreground">{person.detail}</span>
                                            }
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-2">
                                                <button type="button" title="View ID Card" onClick={() => setPreview(person)}
                                                    className="flex items-center gap-1 rounded-md border px-2 py-1.5 text-xs hover:bg-muted transition-colors">
                                                    <Eye className="size-3.5" /> View ID Card
                                                </button>
                                                <button type="button" title="Reissue QR" onClick={() => router.post(`/admin/attendance/id-cards/${filters.type}/${person.id}/reissue`, {}, { onSuccess: () => toast.success('QR reissued.') })}
                                                    className="flex items-center gap-1 rounded-md border px-2 py-1.5 text-xs hover:bg-muted transition-colors">
                                                    <Pencil className="size-3.5" /> Reissue
                                                </button>
                                                <button type="button" title="Invalidate card" onClick={() => handleDelete(person)}
                                                    className="flex items-center gap-1 rounded-md border px-2 py-1.5 text-xs text-danger-ink hover:bg-danger-soft transition-colors">
                                                    <Trash2 className="size-3.5" /> Delete
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination */}
                    <nav className="mt-4 flex flex-wrap gap-2">
                        {people.links.map((link, i) => link.url
                            ? <a key={i} href={link.url} className={`rounded border px-3 py-1 text-sm ${link.active ? 'bg-plum text-white' : 'hover:bg-muted'}`} dangerouslySetInnerHTML={{ __html: link.label }} />
                            : null
                        )}
                    </nav>
                </div>
            </main>
        </>
    );
}
