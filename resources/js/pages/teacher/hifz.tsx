import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AlertError from '@/components/alert-error';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useI18n } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { reveal } from '@/lib/utils';

type Log = { id: number; type: string; page_from: number | null; page_to: number | null; grade: string | null; status: string };
type Suggestion = { para: number | null; page_from: number | null; page_to: number | null };
type StudentRow = { id: number; name: string; roll: string | null; hifz: boolean; logs: Log[]; sabqiSuggestions: Suggestion[] };

// A box with the reason it was refused underneath.
function Checked({ error, children }: { error?: string; children: ReactNode }) {
    return <div className="min-w-0">{children}<InputError message={error} className="mt-1" /></div>;
}

function DailyEntry({ student, date, linesPerPage, gradeThresholds }: { student: StudentRow; date: string; linesPerPage: number; gradeThresholds: { excellent: number; good: number } }) {
    const { t, locale } = useI18n();
    const word = useStatusWords();
    const comma = locale === 'en' ? ', ' : '، ';
    const semicolon = locale === 'en' ? '; ' : '؛ ';
    const form = useForm({
        student_id: String(student.id), date, type: 'sabaq', para: '', page_from: '', page_to: '',
        line_from: '', line_to: '', total_lines: '', mistakes: '0', prompts: '0', status: 'completed',
        not_done_reason: '', remarks: '', para_completed: false, grade: '',
    });
    const suggestion = Number(form.data.mistakes) * 5 + Number(form.data.prompts) * 2;
    const grade = 100 - suggestion >= gradeThresholds.excellent ? 'excellent' : 100 - suggestion >= gradeThresholds.good ? 'good' : 'needs_work';

    return <form onSubmit={(event) => { event.preventDefault(); form.post('/teacher/hifz', { preserveScroll: true }); }} className="grid min-w-0 gap-2 rounded-lg border p-3 sm:grid-cols-2 lg:grid-cols-6">
        <div className="sm:col-span-2 lg:col-span-6"><strong>{student.name}</strong> <span className="text-muted-foreground">{student.roll ?? ''}</span></div>
        <select aria-label={t('hifzDaily.lessonType')} className="h-10 min-w-0 w-full rounded-md border px-3" value={form.data.type} onChange={(event) => form.setData('type', event.target.value)}>
            <option value="sabaq">{t('parent.sabaq')}</option>{student.hifz && <><option value="sabqi">{t('parent.sabqi')}</option><option value="manzil">{t('parent.manzil')}</option></>}
        </select>
        <Checked error={form.errors.para}><Input aria-label={t('studentProfile.para')} type="number" min="1" max="30" placeholder={t('studentProfile.para')} value={form.data.para} onChange={(event) => form.setData('para', event.target.value)} /></Checked>
        <Checked error={form.errors.page_from}><Input aria-label={t('studentProfile.pageFrom')} type="number" min="1" max="604" placeholder={t('studentProfile.pageFrom')} value={form.data.page_from} onChange={(event) => form.setData('page_from', event.target.value)} /></Checked>
        <Checked error={form.errors.page_to}><Input aria-label={t('studentProfile.pageTo')} type="number" min="1" max="604" placeholder={t('studentProfile.pageTo')} value={form.data.page_to} onChange={(event) => form.setData('page_to', event.target.value)} /></Checked>
        <Checked error={form.errors.line_from}><Input aria-label={t('studentProfile.lineFrom')} type="number" min="1" max={linesPerPage} placeholder={t('studentProfile.lineFrom')} value={form.data.line_from} onChange={(event) => form.setData('line_from', event.target.value)} /></Checked>
        <Checked error={form.errors.line_to}><Input aria-label={t('studentProfile.lineTo')} type="number" min="1" max={linesPerPage} placeholder={t('studentProfile.lineTo')} value={form.data.line_to} onChange={(event) => form.setData('line_to', event.target.value)} /></Checked>
        <Checked error={form.errors.total_lines}><Input aria-label={t('studentProfile.totalLines')} type="number" min="1" placeholder={t('studentProfile.totalLines')} value={form.data.total_lines} onChange={(event) => form.setData('total_lines', event.target.value)} /></Checked>
        <Checked error={form.errors.mistakes}><label className="flex min-w-0 items-center gap-2 text-sm"><span className="shrink-0">{t('studentProfile.mistakes')}</span><Input type="number" min="0" value={form.data.mistakes} onChange={(event) => form.setData('mistakes', event.target.value)} /></label></Checked>
        <Checked error={form.errors.prompts}><label className="flex min-w-0 items-center gap-2 text-sm"><span className="shrink-0">{t('studentProfile.prompts')}</span><Input type="number" min="0" value={form.data.prompts} onChange={(event) => form.setData('prompts', event.target.value)} /></label></Checked>
        <select aria-label={t('dash.status')} className="h-10 min-w-0 w-full rounded-md border px-3" value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>
            <option value="completed">{t('words.completed')}</option><option value="not_done">{t('studentProfile.notDone')}</option>
        </select>
        {form.data.status === 'not_done' && <Checked error={form.errors.not_done_reason}><Input aria-label={t('hifzDaily.reason')} required placeholder={t('hifzDaily.reason')} value={form.data.not_done_reason} onChange={(event) => form.setData('not_done_reason', event.target.value)} /></Checked>}
        <Checked error={form.errors.remarks}><Input aria-label={t('hifzDaily.comment')} placeholder={t('hifzDaily.comment')} value={form.data.remarks} onChange={(event) => form.setData('remarks', event.target.value)} /></Checked>
        <div className="flex items-center gap-2 text-sm" aria-live="polite">{t('hifzDaily.suggestedGrade', { grade: word(grade) })}</div>
        <select aria-label={t('hifzDaily.changeGrade')} className="h-10 min-w-0 w-full rounded-md border px-3" value={form.data.grade} onChange={(event) => form.setData('grade', event.target.value)}>
            <option value="">{t('hifzDaily.automaticGrade')}</option><option value="excellent">{t('studentProfile.excellent')}</option><option value="good">{t('studentProfile.good')}</option><option value="needs_work">{t('studentProfile.needsWork')}</option>
        </select>
        {form.data.type === 'sabaq' && <label className="flex items-center gap-2"><input type="checkbox" checked={form.data.para_completed} onChange={(event) => form.setData('para_completed', event.target.checked)} />{t('hifzDaily.paraCompleted')}</label>}
        <Button className="w-full sm:w-auto" disabled={form.processing}>{t('common.save')}</Button>
        {form.hasErrors && <div ref={reveal} className="scroll-mb-24 sm:col-span-2 lg:col-span-6"><AlertError title={t('studentProfile.notSaved')} errors={Object.values(form.errors)} /></div>}
        <div className="sm:col-span-2 lg:col-span-6 text-sm text-muted-foreground">
            {t('hifzDaily.todaysLessons', { lessons: student.logs.map((log) => `${word(log.type)} ${log.page_from ?? ''}-${log.page_to ?? ''} (${word(log.status)})`).join(comma) || t('hifzDaily.noEntry') })}
        </div>
        {student.sabqiSuggestions.length > 0 && <div className="sm:col-span-2 lg:col-span-6 text-sm">{t('hifzDaily.sabqiSuggestions', { list: student.sabqiSuggestions.map((item) => t('hifzDaily.suggestion', { para: item.para ?? '—', from: item.page_from ?? '—', to: item.page_to ?? '—' })).join(semicolon) })}</div>}
    </form>;
}

export default function HifzDaily({ date, linesPerPage, gradeThresholds, students }: { date: string; linesPerPage: number; gradeThresholds: { excellent: number; good: number }; students: StudentRow[] }) {
    const { t } = useI18n();
    return <main className="mx-auto max-w-7xl space-y-4 p-4 sm:p-6">
        <header><h1 className="text-2xl font-semibold">{t('hifzDaily.title')}</h1><p className="text-muted-foreground">{date}</p></header>
        {students.length ? students.map((student) => <DailyEntry key={student.id} student={student} date={date} linesPerPage={linesPerPage} gradeThresholds={gradeThresholds} />) : <p>{t('hifzDaily.noStudents')}</p>}
    </main>;
}
