import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import {
    useCallback,
    useEffect,
    useMemo,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { isolate } from '@/components/admissions/isolate';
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
    exampleNumber,
    GeneralForm,
    MeetingForm,
    MessagesForm,
    NumbersForm,
    OnlineForm,
    StepsForm,
    type Numbering,
    type Options,
} from '@/components/admissions/settings/option-cards';
import {
    PARTS,
    SectionList,
    type Part,
} from '@/components/admissions/settings/section-list';
import {
    SettingsPage,
    type Texts,
} from '@/components/admissions/settings/shared';
import { Tests, type Template } from '@/components/admissions/settings/tests';
import type { Option } from '@/components/classwork/shared';
import { useLeaveGuard } from '@/components/exams/use-leave-guard';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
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
    numbering: Numbering;
    channels: { key: string; ready: boolean }[];
    sessions: { id: number; name: string; current: boolean; open: boolean }[];
    branches: Option[];
    catalogs: Record<CatalogKey, CatalogItem[]>;
};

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
    const [path, query = ''] = url.split('?');
    const asked = new URLSearchParams(query).get('tab');
    /** Null: only the list was asked for. Where there is room the first part stands beside it. */
    const chosen = PARTS.find((part) => part === asked) ?? null;
    const open = chosen ?? 'general';
    const top = useRef<HTMLDivElement>(null);
    const [unsaved, setUnsaved] = useState<string[]>([]);
    const mark = useCallback(
        (part: string, on: boolean) =>
            setUnsaved((now) =>
                now.includes(part) === on
                    ? now
                    : on
                      ? [...now, part]
                      : now.filter((one) => one !== part),
            ),
        [],
    );
    const page = useMemo(() => ({ canEdit, mark }), [canEdit, mark]);
    useLeaveGuard(unsaved.length > 0);
    const now = useNow(props);

    /** The address remembers the open part, for reloading and after a save. */
    const show = (part: Part | null) =>
        router.replace({
            url: part ? `${path}?tab=${part}` : path,
            preserveState: true,
            preserveScroll: true,
        });
    const shown = useRef(chosen);
    useEffect(() => {
        const box = top.current;
        if (shown.current === chosen || !box) return;
        shown.current = chosen;
        if (box.getBoundingClientRect().top < 0)
            box.scrollIntoView({ block: 'start' });
        // For a keyboard or a screen reader the new part begins at its title.
        box.querySelector<HTMLElement>('[data-part]:not([hidden]) h2')?.focus({
            preventScroll: true,
        });
    }, [chosen]);

    const parts: Record<Part, ReactNode> = {
        general: (
            <GeneralForm
                options={options.general}
                sessions={props.sessions}
                branches={props.branches}
                departments={catalogs.departments}
            />
        ),
        online: (
            <>
                {canEdit && <OnlineSwitch online={props.online} />}
                <OnlineForm
                    options={options.online}
                    received={props.received}
                />
            </>
        ),
        form: (
            <FormBuilder
                saved={props.form}
                types={props.fieldTypes}
                seenAt={props.online.reason === null ? props.online.url : null}
            />
        ),
        documents: <Catalogs catalogs={catalogs} keys={['document-types']} />,
        tests: (
            <>
                <Tests
                    templates={props.templates}
                    categories={props.categories}
                    departments={catalogs.departments}
                />
                <MeetingForm kind="assessment" options={options.assessment} />
                <MeetingForm kind="interview" options={options.interview} />
            </>
        ),
        steps: (
            <StepsForm
                options={options.steps}
                papers={catalogs['document-types']}
                templates={props.templates}
                onOpen={show}
            />
        ),
        numbers: (
            <NumbersForm
                options={options.numbers}
                numbering={props.numbering}
            />
        ),
        messages: (
            <MessagesForm
                options={options.messages}
                channels={props.channels}
                words={props.words}
                standardTexts={props.standardTexts}
            />
        ),
        lists: <Catalogs catalogs={catalogs} keys={LISTS} />,
    };

    return (
        <SettingsPage value={page}>
            <AdminPageContent className="finance-page max-w-7xl">
                <Head title={t('academicTabs.admissionSettings')} />
                <div className="@container space-y-6">
                    {/* On a small screen an open part has its own title and way back. */}
                    <div className={chosen ? 'hidden @4xl:block' : ''}>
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
                    </div>
                    {!canEdit && (
                        <p className="rounded-xl bg-info-soft p-3 text-sm text-info-ink">
                            {t('admissionSetup.readOnly')}
                        </p>
                    )}
                    <div ref={top} className="scroll-mt-20">
                        <div className="grid items-start gap-6 @4xl:grid-cols-[17rem_minmax(0,1fr)]">
                            <div className={chosen ? 'hidden @4xl:block' : ''}>
                                <SectionList
                                    open={open}
                                    now={now}
                                    unsaved={unsaved}
                                    onOpen={show}
                                />
                            </div>
                            <div
                                className={`min-w-0 ${chosen ? '' : 'hidden @4xl:block'}`}
                            >
                                <Button
                                    variant="outline"
                                    className="mb-4 @4xl:hidden"
                                    onClick={() => show(null)}
                                >
                                    <ChevronLeft
                                        aria-hidden="true"
                                        className="rtl:rotate-180"
                                    />
                                    {t('admissionSetup.allParts')}
                                </Button>
                                {/* Hidden, not removed: words typed in one part stay while another is opened. */}
                                {PARTS.map((part) => (
                                    <section
                                        key={part}
                                        data-part={part}
                                        hidden={part !== open}
                                        aria-labelledby={`part-${part}`}
                                        className="space-y-4"
                                    >
                                        <header>
                                            <h2
                                                id={`part-${part}`}
                                                tabIndex={-1}
                                                className="text-xl font-bold outline-none"
                                            >
                                                {t(
                                                    `admissionSetup.tab.${part}`,
                                                )}
                                            </h2>
                                            <p className="mt-0.5 text-sm text-muted-foreground">
                                                {t(
                                                    `admissionSetup.about.${part}`,
                                                )}
                                            </p>
                                        </header>
                                        {parts[part]}
                                    </section>
                                ))}
                            </div>
                        </div>
                    </div>
                </div>
            </AdminPageContent>
        </SettingsPage>
    );
}

/** One line for each part: how it is set up now, from what is saved. */
function useNow(props: Props): Record<Part, ReactNode> {
    const { t, n } = useI18n();
    const { options, catalogs, online } = props;
    const { min_age: min, max_age: max } = options.general;
    const papers = catalogs['document-types'].filter((item) => item.is_active);
    const asked = props.form.sections
        .flatMap((section) => section.fields)
        .filter((field) => field.visibility !== 'hidden');
    const tests = props.templates.filter((item) => item.is_active);
    const required = Object.values(options.steps).filter(Boolean);

    return {
        general:
            min !== null && max !== null
                ? t('admissionSetup.now.ages', { min: n(min), max: n(max) })
                : min !== null
                  ? t('admissionSetup.now.ageFrom', { min: n(min) })
                  : max !== null
                    ? t('admissionSetup.now.ageTo', { max: n(max) })
                    : t('admissionSetup.now.everyAge'),
        online: t(
            online.reason === null
                ? 'admissionSetup.now.open'
                : 'admissionSetup.now.closed',
        ),
        form: t('admissionSetup.now.questions', { count: n(asked.length) }),
        documents: t('admissionSetup.now.papers', {
            count: n(papers.length),
            required: n(papers.filter((item) => item.is_required).length),
        }),
        tests:
            tests.length === 0
                ? t('admissionSetup.noTests')
                : t('admissionSetup.now.tests', { count: n(tests.length) }),
        steps:
            required.length === 0
                ? t('admissionSetup.now.noStep')
                : t('admissionSetup.now.steps', { count: n(required.length) }),
        numbers: (
            <bdi dir="ltr">
                {exampleNumber(options.numbers, props.numbering)}
            </bdi>
        ),
        messages:
            options.messages.channels.length === 0
                ? t('admissionSetup.now.noMessages')
                : options.messages.channels
                      .map((channel) =>
                          isolate(
                              t(
                                  `applications.channel.${channel}` as TranslationKey,
                              ),
                          ),
                      )
                      .join(' · '),
        lists: t('admissionSetup.now.lists', {
            count: n(
                catalogs.departments.filter((item) => item.is_active).length,
            ),
        }),
    };
}
