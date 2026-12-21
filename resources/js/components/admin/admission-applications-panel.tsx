import { useMemo, useState } from 'react';
import { ClipboardList, Eye } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { EmptyState } from '@/components/ui/empty-state';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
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
};

const statuses = ['draft', 'pending', 'under_review', 'approved', 'rejected', 'correction_requested'] as const;
const pageSize = 10;

/** Displays application summaries supplied by the application page. */
export function AdmissionApplicationsPanel({ applications, onView }: {
    applications: AdmissionSummary[];
    onView: (application: AdmissionSummary) => void;
}) {
    const { t, dir } = useI18n();
    const [search, setSearch] = useState('');
    const [status, setStatus] = useState('');
    const [session, setSession] = useState('');
    const [className, setClassName] = useState('');
    const [date, setDate] = useState('');
    const [page, setPage] = useState(0);
    const sessions = [...new Set(applications.map((item) => item.academic_session).filter((item): item is string => !!item))];
    const classes = [...new Set(applications.map((item) => item.class_name).filter((item): item is string => !!item))];
    const filtered = useMemo(() => applications.filter((item) => {
        const query = search.trim().toLocaleLowerCase();
        return (!query || [item.student_name, item.father_name, item.admission_number ?? ''].some((value) => value.toLocaleLowerCase().includes(query)))
            && (!status || item.status === status) && (!session || item.academic_session === session)
            && (!className || item.class_name === className) && (!date || item.admission_date?.slice(0, 10) === date);
    }), [applications, search, status, session, className, date]);
    const lastPage = Math.max(0, Math.ceil(filtered.length / pageSize) - 1);
    const currentPage = Math.min(page, lastPage);
    const rows = filtered.slice(currentPage * pageSize, (currentPage + 1) * pageSize);
    const change = (setter: (value: string) => void, value: string) => { setter(value); setPage(0); };
    const selectClass = 'h-10 min-w-0 w-full rounded-md border border-input bg-background px-3 text-sm';

    return <section dir={dir} className="min-w-0 space-y-5">
        <header><h1 className="text-2xl font-bold">{t('applications.heading')}</h1><p className="text-sm text-muted-foreground">{t('applications.description')}</p></header>
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6">
            <StatCard icon={ClipboardList} label={t('applications.total')} value={applications.length} />
            {(['pending', 'under_review', 'approved', 'rejected', 'draft'] as const).map((value) => <StatCard key={value} icon={ClipboardList} label={t(`applications.status.${value}`)} value={applications.filter((item) => item.status === value).length} tone={value === 'approved' ? 'success' : value === 'rejected' ? 'danger' : 'brand'} />)}
        </div>
        <div className="space-y-4 rounded-2xl border border-border bg-card p-4 sm:p-5">
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <label className="grid gap-1.5 text-sm"><span>{t('applications.search')}</span><Input value={search} onChange={(event) => change(setSearch, event.target.value)} /></label>
                <label className="grid gap-1.5 text-sm"><span>{t('applications.status')}</span><select className={selectClass} value={status} onChange={(event) => change(setStatus, event.target.value)}><option value="">{t('applications.all')}</option>{statuses.map((value) => <option key={value} value={value}>{t(`applications.status.${value}`)}</option>)}</select></label>
                <label className="grid gap-1.5 text-sm"><span>{t('applications.session')}</span><select className={selectClass} value={session} onChange={(event) => change(setSession, event.target.value)}><option value="">{t('applications.all')}</option>{sessions.map((value) => <option key={value}>{value}</option>)}</select></label>
                <label className="grid gap-1.5 text-sm"><span>{t('applications.class')}</span><select className={selectClass} value={className} onChange={(event) => change(setClassName, event.target.value)}><option value="">{t('applications.all')}</option>{classes.map((value) => <option key={value}>{value}</option>)}</select></label>
                <label className="grid gap-1.5 text-sm"><span>{t('applications.date')}</span><Input type="date" value={date} onChange={(event) => change(setDate, event.target.value)} /></label>
            </div>
            {rows.length === 0 ? <EmptyState icon={ClipboardList} title={t('applications.empty')} /> : <div className="grid gap-3">
                {rows.map((item) => <article key={item.id} className="flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-xl border border-border p-4">
                    <div className="min-w-0 space-y-1"><h2 className="break-words font-semibold">{item.student_name}</h2><p className="text-sm text-muted-foreground">{item.father_name} · {item.admission_number ?? '—'}</p><p className="text-sm text-muted-foreground">{[item.academic_session, item.class_name, item.admission_date].filter(Boolean).join(' · ')}</p><p className="text-sm font-medium">{t(`applications.status.${item.status}`)}</p></div>
                    <Button variant="outline" className="min-h-11" onClick={() => onView(item)}><Eye />{t('applications.view')}</Button>
                </article>)}
            </div>}
            <div className="flex flex-wrap items-center justify-between gap-2"><Button variant="outline" disabled={currentPage === 0} onClick={() => setPage(currentPage - 1)}>{t('applications.previous')}</Button><span className="text-sm text-muted-foreground">{currentPage + 1} / {lastPage + 1}</span><Button variant="outline" disabled={currentPage === lastPage} onClick={() => setPage(currentPage + 1)}>{t('applications.next')}</Button></div>
        </div>
    </section>;
}

export function AdmissionSummaryDialog({ application, onClose }: { application: AdmissionSummary | null; onClose: () => void }) {
    const { t, dir } = useI18n();
    if (!application) return null;
    return <Dialog open onOpenChange={(open) => { if (!open) onClose(); }}><DialogContent dir={dir} className="max-h-[90dvh] overflow-y-auto">
        <DialogHeader className="pe-8"><DialogTitle>{t('applications.details')}</DialogTitle><DialogDescription>{application.admission_number ?? '—'}</DialogDescription></DialogHeader>
        <dl className="grid gap-4 sm:grid-cols-2">
            {[
                [t('applications.student'), application.student_name], [t('applications.father'), application.father_name],
                [t('applications.session'), application.academic_session], [t('applications.class'), application.class_name],
                [t('applications.date'), application.admission_date], [t('applications.status'), t(`applications.status.${application.status}`)],
                [t('applications.documents'), t(`applications.document.${application.document_status}`)],
            ].map(([label, value]) => <div key={label} className="min-w-0"><dt className="text-sm text-muted-foreground">{label}</dt><dd className="break-words font-medium">{value || '—'}</dd></div>)}
        </dl>
        <Button variant="outline" onClick={onClose}>{t('applications.close')}</Button>
    </DialogContent></Dialog>;
}
