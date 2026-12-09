import { Head, Link, router } from '@inertiajs/react';
import { Printer, Search } from 'lucide-react';
import { QrScanner } from '@/components/attendance/qr-scanner';
import { Button } from '@/components/ui/button';

type Person = { id: number; name: string; detail: string; photo: string | null; qrSvg: string };
type Page = { data: Person[]; links: { url: string | null; label: string; active: boolean }[] };

export default function AttendanceIdCards({ people, filters, schoolName }: { people: Page; filters: { type: string; search: string }; schoolName: string }) {
    function filter(type: string, search = filters.search) { router.get('/admin/attendance/id-cards', { type, search }, { preserveState: true, replace: true }); }
    return <>
        <Head title="Attendance ID cards" />
        <main className="mx-auto grid max-w-7xl gap-6 p-4 sm:p-6 lg:p-8 print:p-0">
            <header className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between print:hidden">
                <div><h1 className="text-2xl font-bold">QR ID cards</h1><p className="text-sm text-muted-foreground">Issue printable attendance cards for students and staff.</p></div>
                <div className="flex flex-wrap gap-2"><Button asChild variant="outline"><Link href="/attendance/scan">Open attendance scanner</Link></Button><Button onClick={() => window.print()}><Printer className="mr-2 size-4" />Print cards</Button></div>
            </header>
            <div className="flex flex-col gap-3 sm:flex-row print:hidden">
                <div className="flex gap-2"><Button variant={filters.type === 'student' ? 'default' : 'outline'} onClick={() => filter('student')}>Students</Button><Button variant={filters.type === 'staff' ? 'default' : 'outline'} onClick={() => filter('staff')}>Teachers & staff</Button></div>
                <form className="relative flex min-w-0 flex-1 gap-2" onSubmit={(event) => { event.preventDefault(); filter(filters.type, String(new FormData(event.currentTarget).get('search') ?? '')); }}><Search className="absolute left-3 top-3 size-4 text-muted-foreground" /><input name="search" defaultValue={filters.search} placeholder="Search name or ID" className="h-10 min-w-0 flex-1 rounded-md border bg-background pl-9 pr-3 text-sm" /><Button type="submit" variant="outline">Search</Button></form>
            </div>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 print:grid-cols-2">
                {people.data.map((person) => <article key={person.id} className="break-inside-avoid overflow-hidden rounded-xl border bg-white p-4 shadow-sm print:rounded-none print:shadow-none">
                    <div className="flex min-h-24 items-center gap-4 border-b pb-3"><div className="grid size-20 shrink-0 place-items-center overflow-hidden rounded-lg bg-slate-100">{person.photo ? <img src={person.photo} alt="" className="size-full object-cover" /> : <span className="text-2xl font-bold text-emerald-900">{person.name.slice(0, 1)}</span>}</div><div className="min-w-0"><p className="text-xs font-bold uppercase tracking-wide text-emerald-800">{schoolName}</p><h2 className="mt-1 truncate font-bold">{person.name}</h2><p className="text-sm text-slate-600">{person.detail}</p></div></div>
                    <div className="flex items-center justify-between gap-3 pt-3"><div><p className="font-semibold">Attendance ID</p><p className="text-xs text-slate-500">Scan at school kiosk</p><Button variant="ghost" size="sm" className="mt-1 h-7 px-0 text-xs print:hidden" onClick={() => router.post(`/admin/attendance/id-cards/${filters.type}/${person.id}/reissue`)}>Reissue QR</Button></div><div className="size-24 [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: person.qrSvg }} /></div>
                </article>)}
            </div>
            <nav className="flex flex-wrap gap-2 print:hidden">{people.links.map((link, index) => link.url ? <Link key={index} href={link.url} className={`rounded border px-3 py-1 text-sm ${link.active ? 'bg-emerald-800 text-white' : ''}`} dangerouslySetInnerHTML={{ __html: link.label }} /> : null)}</nav>
            <div className="print:hidden"><QrScanner endpoint="/attendance/qr/scan" title="Test an ID card at the attendance kiosk" /></div>
        </main>
        <style>{'@media print { @page { size: A4; margin: 10mm; } body { background: white !important; } }'}</style>
    </>;
}
