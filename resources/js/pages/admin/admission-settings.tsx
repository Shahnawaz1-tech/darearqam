import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AcademicTabs } from '@/components/admin/academic-tabs';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    OnlineSwitch,
    type Online,
} from '@/components/admissions/online-switch';
import {
    Catalogs,
    type CatalogItem,
    type CatalogKey,
} from '@/components/admissions/settings/catalogs';
import {
    FormBuilder,
    type SavedForm,
} from '@/components/admissions/settings/form-builder';
import {
    GeneralCard,
    MeetingCard,
    MessagesCard,
    NumbersCard,
    OnlineCard,
    StepsCard,
    type Options,
} from '@/components/admissions/settings/option-cards';
import type { Texts } from '@/components/admissions/settings/shared';
import { Tests, type Template } from '@/components/admissions/settings/tests';
import type { Option } from '@/components/classwork/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { dashboard } from '@/routes/admin/admissions';

type Props = {
    canEdit: boolean;
    options: Options;
    words: string[];
    standardTexts: Record<string, Texts>;
    form: SavedForm;
    fieldTypes: string[];
    categories: string[];
    templates: Template[];
    received: number;
    online: Online;
    numbering: { prefix: string; madrasa: number };
    channels: { key: string; ready: boolean }[];
    sessions: { id: number; name: string; current: boolean; open: boolean }[];
    branches: Option[];
    catalogs: Record<CatalogKey, CatalogItem[]>;
};

const TABS = [
    'general',
    'online',
    'form',
    'lists',
    'documents',
    'tests',
    'interview',
    'steps',
    'numbers',
    'messages',
] as const;
type Tab = (typeof TABS)[number];
const LISTS: CatalogKey[] = [
    'departments',
    'tajweed-levels',
    'blood-groups',
    'provinces',
    'districts',
    'cities',
];

export default function AdmissionSettingsPage(props: Props) {
    const { t } = useI18n();
    const { url } = usePage();
    const { canEdit, options, catalogs } = props;
    const asked = new URLSearchParams(url.split('?')[1] ?? '').get('tab');
    const [tab, setTab] = useState<Tab>(
        TABS.find((item) => item === asked) ?? 'general',
    );

    return (
        <AdminPageContent>
            <Head title={t('academicTabs.admissionSettings')} />
            <AcademicTabs />
            <AdminPageHeader
                title={t('academicTabs.admissionSettings')}
                description={t(
                    'admissionSettings.manageAdmissionsDepartmentsEducationOptions',
                )}
                actions={
                    <Button asChild variant="outline">
                        <Link href={dashboard.url()}>
                            {t('nav.admissionDashboard')}
                        </Link>
                    </Button>
                }
            />
            {!canEdit && (
                <p className="rounded-lg bg-info-soft p-3 text-sm text-info-ink">
                    {t('admissionSetup.readOnly')}
                </p>
            )}
            <nav
                aria-label={t('academicTabs.admissionSettings')}
                className="flex flex-wrap gap-2"
            >
                {TABS.map((item) => (
                    <Button
                        key={item}
                        size="sm"
                        variant={item === tab ? 'default' : 'outline'}
                        aria-current={item === tab ? 'page' : undefined}
                        onClick={() => setTab(item)}
                    >
                        {t(`admissionSetup.tab.${item}`)}
                    </Button>
                ))}
            </nav>
            {/* Hidden, not removed: words typed in one part stay while another is opened. */}
            <div hidden={tab !== 'general'}>
                <GeneralCard
                    options={options.general}
                    sessions={props.sessions}
                    branches={props.branches}
                    departments={catalogs.departments}
                    canEdit={canEdit}
                />
            </div>
            <div hidden={tab !== 'online'} className="space-y-4">
                {canEdit && <OnlineSwitch online={props.online} />}
                <OnlineCard
                    options={options.online}
                    received={props.received}
                    canEdit={canEdit}
                />
            </div>
            <div hidden={tab !== 'form'}>
                <FormBuilder
                    key={props.form.version ?? 0}
                    saved={props.form}
                    types={props.fieldTypes}
                    canEdit={canEdit}
                />
            </div>
            <div hidden={tab !== 'lists'}>
                <Catalogs catalogs={catalogs} keys={LISTS} canEdit={canEdit} />
            </div>
            <div hidden={tab !== 'documents'}>
                <Catalogs
                    catalogs={catalogs}
                    keys={['document-types']}
                    canEdit={canEdit}
                />
            </div>
            <div hidden={tab !== 'tests'} className="space-y-4">
                <Tests
                    templates={props.templates}
                    categories={props.categories}
                    departments={catalogs.departments}
                    canEdit={canEdit}
                />
                <MeetingCard
                    kind="assessment"
                    options={options.assessment}
                    canEdit={canEdit}
                />
            </div>
            <div hidden={tab !== 'interview'}>
                <MeetingCard
                    kind="interview"
                    options={options.interview}
                    canEdit={canEdit}
                />
            </div>
            <div hidden={tab !== 'steps'}>
                <StepsCard options={options.steps} canEdit={canEdit} />
            </div>
            <div hidden={tab !== 'numbers'}>
                <NumbersCard
                    options={options.numbers}
                    numbering={props.numbering}
                    canEdit={canEdit}
                />
            </div>
            <div hidden={tab !== 'messages'}>
                <MessagesCard
                    options={options.messages}
                    channels={props.channels}
                    words={props.words}
                    standardTexts={props.standardTexts}
                    canEdit={canEdit}
                />
            </div>
        </AdminPageContent>
    );
}
