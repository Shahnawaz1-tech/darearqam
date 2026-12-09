import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type StudentReport = { student_id: number; name: string; roll: string | null; sabaq: number; sabqi: number; manzil: number; paras: number; needs_work: number; at_risk: boolean };
type Settings = { lines_per_page?: number; sabqi_window_days?: number; grade_thresholds?: { excellent?: number; good?: number } } | null;

export default function HifzReport({ month, students, settings, canEditSettings }: { month: string; students: StudentReport[]; settings: Settings; canEditSettings: boolean }) {
    const form = useForm({
        month,
        lines_per_page: String(settings?.lines_per_page ?? 15),
        sabqi_window_days: String(settings?.sabqi_window_days ?? 7),
        grade_thresholds: { excellent: String(settings?.grade_thresholds?.excellent ?? 90), good: String(settings?.grade_thresholds?.good ?? 70) },
    });
    return <main dir="rtl" className="mx-auto max-w-7xl space-y-5 p-4 sm:p-6 print:p-0">
        <header className="flex flex-wrap items-center justify-between gap-3">
            <div><h1 className="text-2xl font-semibold">ماہانہ حفظ رپورٹ</h1><p className="text-muted-foreground">{month}</p></div>
            <div className="flex gap-2 print:hidden"><a className="rounded-md border px-4 py-2" href={`/admin/hifz/export?month=${month}`}>CSV ڈاؤن لوڈ</a><Button onClick={() => window.print()}>پرنٹ</Button></div>
        </header>
        {canEditSettings && <form className="grid gap-3 rounded-lg border p-4 sm:grid-cols-5 print:hidden" onSubmit={(event) => { event.preventDefault(); form.patch('/admin/hifz/settings'); }}>
            <label>صفحہ کی لائنیں<Input type="number" min="15" max="16" value={form.data.lines_per_page} onChange={(event) => form.setData('lines_per_page', event.target.value)} /></label>
            <label>سبقی مدت<select className="h-10 w-full rounded-md border px-3" value={form.data.sabqi_window_days} onChange={(event) => form.setData('sabqi_window_days', event.target.value)}><option value="7">گزشتہ سات دن</option><option value="0">صرف موجودہ پارہ</option></select></label>
            <label>بہترین درجہ حد<Input type="number" min="1" max="100" value={form.data.grade_thresholds.excellent} onChange={(event) => form.setData('grade_thresholds', { ...form.data.grade_thresholds, excellent: event.target.value })} /></label>
            <label>اچھا درجہ حد<Input type="number" min="0" max="99" value={form.data.grade_thresholds.good} onChange={(event) => form.setData('grade_thresholds', { ...form.data.grade_thresholds, good: event.target.value })} /></label>
            <Button disabled={form.processing}>ترتیبات محفوظ کریں</Button>
        </form>}
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-right text-sm"><thead><tr className="border-b bg-muted/40"><th className="p-3">طالب علم</th><th className="p-3">سبق</th><th className="p-3">سبقی</th><th className="p-3">منزل</th><th className="p-3">مکمل پارے</th><th className="p-3">مزید مشق</th><th className="p-3">حالت</th></tr></thead>
                <tbody>{students.map((student) => <tr key={student.student_id} className="border-b last:border-0"><td className="p-3">{student.name} <span className="text-muted-foreground">{student.roll}</span></td><td className="p-3">{student.sabaq}</td><td className="p-3">{student.sabqi}</td><td className="p-3">{student.manzil}</td><td className="p-3">{student.paras}</td><td className="p-3">{student.needs_work}</td><td className="p-3">{student.at_risk ? 'توجہ درکار' : 'مستحکم'}</td></tr>)}</tbody>
            </table>
        </div>
    </main>;
}
