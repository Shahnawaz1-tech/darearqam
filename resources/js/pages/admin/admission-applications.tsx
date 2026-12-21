import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { AdmissionApplicationsPanel, AdmissionApplicationDetails, type AdmissionSummary, type AdmissionFilters, type AdmissionPage, type AdmissionOption } from '@/components/admin/admission-applications-panel';
import { useI18n } from '@/lib/i18n';

export default function AdmissionApplicationsPage({ applications, filters, sessions, classes, counts, listingUrl }: {
    applications: AdmissionPage;
    filters: AdmissionFilters;
    sessions: AdmissionOption[];
    classes: AdmissionOption[];
    counts: Partial<Record<AdmissionSummary['status'], number>>;
    listingUrl: string;
}) {
    const { t } = useI18n();
    const [selected, setSelected] = useState<AdmissionSummary | null>(null);
    const [loading, setLoading] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const filter = (next: AdmissionFilters, page: number) => {
        router.get(listingUrl, { ...next, page }, {
            preserveState: true,
            preserveScroll: true,
            onStart: () => { setLoading(true); setErrors({}); },
            onError: (errors) => setErrors(errors),
            onFinish: () => setLoading(false),
        });
    };
    return <main className="min-w-0 p-4 sm:p-6">
        <Head title={t('applications.heading')} />
        {Object.keys(errors).length > 0 && <div role="alert" className="mb-4 rounded-lg border border-destructive p-3 text-sm text-destructive">{Object.entries(errors).map(([key, message]) => <p key={key}>{message}</p>)}</div>}
        {selected ? <AdmissionApplicationDetails key={selected.id} application={selected} onBack={() => setSelected(null)} />
            : <AdmissionApplicationsPanel applications={applications} filters={filters} sessions={sessions} classes={classes} counts={counts} loading={loading} onFilter={filter} onView={setSelected} />}
    </main>;
}
