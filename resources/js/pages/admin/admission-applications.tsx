import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { AdmissionApplicationsPanel, AdmissionSummaryDialog, type AdmissionSummary } from '@/components/admin/admission-applications-panel';
import { useI18n } from '@/lib/i18n';

export default function AdmissionApplicationsPage({ applications }: { applications: AdmissionSummary[] }) {
    const { t } = useI18n();
    const [selected, setSelected] = useState<AdmissionSummary | null>(null);
    return <main className="min-w-0 p-4 sm:p-6">
        <Head title={t('applications.heading')} />
        <AdmissionApplicationsPanel applications={applications} onView={setSelected} />
        <AdmissionSummaryDialog application={selected} onClose={() => setSelected(null)} />
    </main>;
}
