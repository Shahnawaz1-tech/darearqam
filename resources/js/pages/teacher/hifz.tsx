import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Log = { id: number; type: string; page_from: number | null; page_to: number | null; grade: string | null; status: string };
type Suggestion = { para: number | null; page_from: number | null; page_to: number | null };
type StudentRow = { id: number; name: string; roll: string | null; hifz: boolean; logs: Log[]; sabqiSuggestions: Suggestion[] };

function DailyEntry({ student, date, linesPerPage, gradeThresholds }: { student: StudentRow; date: string; linesPerPage: number; gradeThresholds: { excellent: number; good: number } }) {
    const form = useForm({
        student_id: String(student.id), date, type: 'sabaq', para: '', page_from: '', page_to: '',
        line_from: '', line_to: '', total_lines: '', mistakes: '0', prompts: '0', status: 'completed',
        not_done_reason: '', remarks: '', para_completed: false, grade: '',
    });
    const suggestion = Number(form.data.mistakes) * 5 + Number(form.data.prompts) * 2;
    const grade = 100 - suggestion >= gradeThresholds.excellent ? 'Excellent' : 100 - suggestion >= gradeThresholds.good ? 'Good' : 'Needs work';

    return <form dir="rtl" onSubmit={(event) => { event.preventDefault(); form.post('/teacher/hifz'); }} className="grid min-w-0 gap-2 rounded-lg border p-3 sm:grid-cols-2 lg:grid-cols-6">
        <div className="sm:col-span-2 lg:col-span-6"><strong>{student.name}</strong> <span className="text-muted-foreground">{student.roll ?? ''}</span></div>
        <select aria-label="نوع سبق" className="h-10 min-w-0 w-full rounded-md border px-3" value={form.data.type} onChange={(event) => form.setData('type', event.target.value)}>
            <option value="sabaq">سبق</option>{student.hifz && <><option value="sabqi">سبقی</option><option value="manzil">منزل</option></>}
        </select>
        <Input aria-label="پارہ" type="number" min="1" max="30" placeholder="پارہ" value={form.data.para} onChange={(event) => form.setData('para', event.target.value)} />
        <Input aria-label="صفحہ شروع" type="number" min="1" max="604" placeholder="صفحہ شروع" value={form.data.page_from} onChange={(event) => form.setData('page_from', event.target.value)} />
        <Input aria-label="صفحہ ختم" type="number" min="1" max="604" placeholder="صفحہ ختم" value={form.data.page_to} onChange={(event) => form.setData('page_to', event.target.value)} />
        <Input aria-label="لائن شروع" type="number" min="1" max={linesPerPage} placeholder="لائن شروع" value={form.data.line_from} onChange={(event) => form.setData('line_from', event.target.value)} />
        <Input aria-label="لائن ختم" type="number" min="1" max={linesPerPage} placeholder="لائن ختم" value={form.data.line_to} onChange={(event) => form.setData('line_to', event.target.value)} />
        <Input aria-label="کل لائنیں" type="number" min="1" placeholder="کل لائنیں" value={form.data.total_lines} onChange={(event) => form.setData('total_lines', event.target.value)} />
        <Input aria-label="غلطیاں" type="number" min="0" placeholder="غلطیاں" value={form.data.mistakes} onChange={(event) => form.setData('mistakes', event.target.value)} />
        <Input aria-label="اشارے" type="number" min="0" placeholder="اشارے" value={form.data.prompts} onChange={(event) => form.setData('prompts', event.target.value)} />
        <select aria-label="حیثیت" className="h-10 min-w-0 w-full rounded-md border px-3" value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>
            <option value="completed">مکمل</option><option value="not_done">نہیں ہوا</option>
        </select>
        {form.data.status === 'not_done' && <Input aria-label="وجہ" required placeholder="وجہ" value={form.data.not_done_reason} onChange={(event) => form.setData('not_done_reason', event.target.value)} />}
        <Input aria-label="تبصرہ" placeholder="تبصرہ" value={form.data.remarks} onChange={(event) => form.setData('remarks', event.target.value)} />
        <div className="flex items-center gap-2 text-sm" aria-live="polite">تجویز کردہ درجہ: {grade}</div>
        <select aria-label="درجہ میں ترمیم" className="h-10 min-w-0 w-full rounded-md border px-3" value={form.data.grade} onChange={(event) => form.setData('grade', event.target.value)}>
            <option value="">خودکار درجہ</option><option value="excellent">بہترین</option><option value="good">اچھا</option><option value="needs_work">مزید مشق</option>
        </select>
        {form.data.type === 'sabaq' && <label className="flex items-center gap-2"><input type="checkbox" checked={form.data.para_completed} onChange={(event) => form.setData('para_completed', event.target.checked)} />پارہ مکمل</label>}
        <Button className="w-full sm:w-auto" disabled={form.processing}>محفوظ کریں</Button>
        <div className="sm:col-span-2 lg:col-span-6 text-sm text-muted-foreground">
            آج کے اسباق: {student.logs.map((log) => `${log.type} ${log.page_from ?? ''}-${log.page_to ?? ''} (${log.status})`).join('، ') || 'ابھی کوئی اندراج نہیں'}
        </div>
        {student.sabqiSuggestions.length > 0 && <div className="sm:col-span-2 lg:col-span-6 text-sm">سبقی تجاویز: {student.sabqiSuggestions.map((item) => `پارہ ${item.para ?? '—'}، صفحہ ${item.page_from ?? '—'} تا ${item.page_to ?? '—'}`).join('؛ ')}</div>}
    </form>;
}

export default function HifzDaily({ date, linesPerPage, gradeThresholds, students }: { date: string; linesPerPage: number; gradeThresholds: { excellent: number; good: number }; students: StudentRow[] }) {
    return <main dir="rtl" className="mx-auto max-w-7xl space-y-4 p-4 sm:p-6">
        <header><h1 className="text-2xl font-semibold">روزانہ حفظ و ناظرہ</h1><p className="text-muted-foreground">{date}</p></header>
        {students.length ? students.map((student) => <DailyEntry key={student.id} student={student} date={date} linesPerPage={linesPerPage} gradeThresholds={gradeThresholds} />) : <p>آپ کے سپرد کوئی طالب علم نہیں۔</p>}
    </main>;
}
