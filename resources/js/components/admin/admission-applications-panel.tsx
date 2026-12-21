import { useEffect, useState } from 'react';
import { ClipboardList, Eye } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { EmptyState } from '@/components/ui/empty-state';
import { StatCard } from '@/components/admin/stat-card';
import { useI18n } from '@/lib/i18n';

export type AdmissionSummary = {
    id: string;
    admission_number: string | null;
    student_name: string;
    father_name: string;
    admission_date: string | null;
    academic_session: string | null;
    class_name: string | null;
    status: 'draft' | 'pending' | 'under_review' | 'approved' | 'rejected' | 'correction_requested';
    document_status: 'pending' | 'verified' | 'rejected' | 'incomplete';
    details?: {
        date_of_birth?: string | null;
        gender?: string | null;
        phone?: string | null;
        father_mobile?: string | null;
        father_occupation?: string | null;
        guardian_name?: string | null;
        guardian_relationship?: string | null;
        guardian_whatsapp?: string | null;
        emergency_contact?: string | null;
        permanent_address?: string | null;
        current_address?: string | null;
        previous_school?: string | null;
        previous_class?: string | null;
        previous_education?: string | null;
    };
    history?: { id: string; action: string; created_at: string; remarks?: string | null }[];
};

const statuses = ['draft', 'pending', 'under_review', 'approved', 'rejected', 'correction_requested'] as const;

export type AdmissionFilters = {
    search: string;
    status: string;
    academic_session_id: string;
    class_id: string;
    date_from: string;
    date_to: string;
};
export type AdmissionPage = { data: AdmissionSummary[]; current_page: number; last_page: number; total: number };
export type AdmissionOption = { id: number; name: string };
export const emptyAdmissionFilters: AdmissionFilters = {
    search: '', status: '', academic_session_id: '', class_id: '', date_from: '', date_to: '',
};

/** Displays application summaries supplied by the application page. */
export function AdmissionApplicationsPanel({ applications, filters, sessions, classes, counts, loading, onFilter, onView }: {
    applications: AdmissionPage;
    filters: AdmissionFilters;
    sessions: AdmissionOption[];
    classes: AdmissionOption[];
    counts: Partial<Record<AdmissionSummary['status'], number>>;
    loading: boolean;
    onFilter: (filters: AdmissionFilters, page: number) => void;
    onView: (application: AdmissionSummary) => void;
}) {
    const { t, dir } = useI18n();
    const [draft, setDraft] = useState(filters);
    useEffect(() => setDraft(filters), [filters]);
    const change = (key: keyof AdmissionFilters, value: string) => setDraft((current) => ({ ...current, [key]: value }));
    const rows = applications.data;
    const currentPage = applications.current_page;
    const lastPage = applications.last_page;
    const selectClass = 'h-10 min-w-0 w-full rounded-md border border-input bg-background px-3 text-sm';

    return <section dir={dir} className="min-w-0 space-y-5">
        <header><h1 className="text-2xl font-bold">{t('applications.heading')}</h1><p className="text-sm text-muted-foreground">{t('applications.description')}</p></header>
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6">
            <StatCard icon={ClipboardList} label={t('applications.total')} value={Object.values(counts).reduce((sum, value) => sum + (value ?? 0), 0)} />
            {(['pending', 'under_review', 'approved', 'rejected', 'draft'] as const).map((value) => <StatCard key={value} icon={ClipboardList} label={t(`applications.status.${value}`)} value={counts[value] ?? 0} tone={value === 'approved' ? 'success' : value === 'rejected' ? 'danger' : 'brand'} />)}
        </div>
        <div className="space-y-4 rounded-2xl border border-border bg-card p-4 sm:p-5">
            <form onSubmit={(event) => { event.preventDefault(); onFilter(draft, 1); }} className="space-y-3">
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <label className="grid gap-1.5 text-sm"><span>{t('applications.search')}</span><Input value={draft.search} onChange={(event) => change('search', event.target.value)} /></label>
                    <label className="grid gap-1.5 text-sm"><span>{t('applications.status')}</span><select className={selectClass} value={draft.status} onChange={(event) => change('status', event.target.value)}><option value="">{t('applications.all')}</option>{statuses.map((value) => <option key={value} value={value}>{t(`applications.status.${value}`)}</option>)}</select></label>
                    <label className="grid gap-1.5 text-sm"><span>{t('applications.session')}</span><select className={selectClass} value={draft.academic_session_id} onChange={(event) => change('academic_session_id', event.target.value)}><option value="">{t('applications.all')}</option>{sessions.map((value) => <option key={value.id} value={value.id}>{value.name}</option>)}</select></label>
                    <label className="grid gap-1.5 text-sm"><span>{t('applications.class')}</span><select className={selectClass} value={draft.class_id} onChange={(event) => change('class_id', event.target.value)}><option value="">{t('applications.all')}</option>{classes.map((value) => <option key={value.id} value={value.id}>{value.name}</option>)}</select></label>
                    <label className="grid gap-1.5 text-sm"><span>{t('applications.dateFrom')}</span><Input type="date" value={draft.date_from} onChange={(event) => change('date_from', event.target.value)} /></label>
                    <label className="grid gap-1.5 text-sm"><span>{t('applications.dateTo')}</span><Input type="date" min={draft.date_from || undefined} value={draft.date_to} onChange={(event) => change('date_to', event.target.value)} /></label>
                </div>
                <div className="flex flex-wrap gap-2"><Button type="submit" disabled={loading}>{t('applications.apply')}</Button><Button type="button" variant="outline" disabled={loading} onClick={() => { setDraft(emptyAdmissionFilters); onFilter(emptyAdmissionFilters, 1); }}>{t('applications.reset')}</Button></div>
            </form>
            {rows.length === 0 ? <EmptyState icon={ClipboardList} title={t('applications.empty')} /> : <div className="grid gap-3">
                {rows.map((item) => <article key={item.id} className="flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-xl border border-border p-4">
                    <div className="min-w-0 space-y-1"><h2 className="break-words font-semibold">{item.student_name}</h2><p className="text-sm text-muted-foreground">{item.father_name} · {item.admission_number ?? '—'}</p><p className="text-sm text-muted-foreground">{[item.academic_session, item.class_name, item.admission_date].filter(Boolean).join(' · ')}</p><p className="text-sm font-medium">{t(`applications.status.${item.status}`)}</p></div>
                    <Button variant="outline" className="min-h-11" onClick={() => onView(item)}><Eye />{t('applications.view')}</Button>
                </article>)}
            </div>}
            <div className="flex flex-wrap items-center justify-between gap-2"><Button variant="outline" disabled={loading || currentPage <= 1} onClick={() => onFilter(filters, currentPage - 1)}>{t('applications.previous')}</Button><span className="text-sm text-muted-foreground">{currentPage} / {lastPage}</span><Button variant="outline" disabled={loading || currentPage >= lastPage} onClick={() => onFilter(filters, currentPage + 1)}>{t('applications.next')}</Button></div>
            {loading && <p role="status" className="text-sm text-muted-foreground">{t('common.loading')}</p>}
        </div>
    </section>;
}

export function AdmissionApplicationDetails({ application, onBack }: { application: AdmissionSummary; onBack: () => void }) {
    const { t, dir } = useI18n();
    const [section, setSection] = useState(0);
    const details = application.details;
    const sections = [
        { title: t('applications.student'), fields: [[t('applications.student'), application.student_name], [t('applications.birthDate'), details?.date_of_birth], [t('applications.gender'), details?.gender], [t('applications.status'), t(`applications.status.${application.status}`)]] },
        { title: t('applications.father'), fields: [[t('applications.father'), application.father_name], [t('applications.phone'), details?.father_mobile ?? details?.phone], [t('applications.occupation'), details?.father_occupation]] },
        { title: t('applications.guardian'), fields: [[t('applications.guardian'), details?.guardian_name], [t('applications.relationship'), details?.guardian_relationship], [t('applications.phone'), details?.guardian_whatsapp], [t('applications.emergency'), details?.emergency_contact]] },
        { title: t('applications.address'), fields: [[t('applications.permanentAddress'), details?.permanent_address], [t('applications.currentAddress'), details?.current_address]] },
        { title: t('applications.academic'), fields: [[t('applications.session'), application.academic_session], [t('applications.class'), application.class_name], [t('applications.previousSchool'), details?.previous_school], [t('applications.previousClass'), details?.previous_class], [t('applications.previousEducation'), details?.previous_education], [t('applications.date'), application.admission_date]] },
    ];
    return <section dir={dir} className="min-w-0 space-y-5">
        <header className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-card p-4 sm:p-6">
            <div className="min-w-0"><h1 className="text-2xl font-bold">{t('applications.details')}</h1><p className="break-words text-sm text-muted-foreground">{application.student_name} · {application.admission_number ?? '—'}</p></div>
            <Button variant="outline" className="min-h-11" onClick={onBack}>{t('applications.back')}</Button>
        </header>
        <nav aria-label={t('applications.details')} className="flex flex-wrap gap-2">
            {[...sections.map((item) => item.title), t('applications.documents'), t('applications.history')].map((title, index) => <Button key={index} variant={section === index ? 'default' : 'outline'} aria-pressed={section === index} className="min-h-11 whitespace-normal" onClick={() => setSection(index)}>{title}</Button>)}
        </nav>
        <div className="min-w-0 rounded-2xl border border-border bg-card p-4 sm:p-6">
            {section < sections.length ? <><h2 className="mb-4 text-lg font-semibold">{sections[section].title}</h2><dl className="grid gap-4 sm:grid-cols-2">
                {sections[section].fields.map(([label, value]) => <div key={label} className="min-w-0 rounded-lg bg-muted/40 p-3"><dt className="text-sm text-muted-foreground">{label}</dt><dd dir="auto" className="whitespace-pre-wrap font-medium [overflow-wrap:anywhere]">{value || '—'}</dd></div>)}
            </dl></> : section === sections.length ? <p>{t(`applications.document.${application.document_status}`)}</p> : application.history?.length ? <ol className="space-y-3">
                {application.history.map((entry) => <li key={entry.id} className="rounded-lg border border-border p-3"><p className="font-medium">{entry.action}</p><p className="text-sm text-muted-foreground">{entry.created_at}</p>{entry.remarks && <p className="whitespace-pre-wrap text-sm">{entry.remarks}</p>}</li>)}
            </ol> : <p className="text-sm text-muted-foreground">{t('applications.noHistory')}</p>}
        </div>
    </section>;
}
