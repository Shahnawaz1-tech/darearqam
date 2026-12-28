import { Head } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import type { Website } from '@/components/admin/website-switch';
import { Button } from '@/components/ui/button';
import { EditorNav } from '@/components/website/editor-nav';
import { EntryList, type EntryPage } from '@/components/website/entry-list';
import { MenuPanel, SectionsPanel } from '@/components/website/list-panels';
import { Overview } from '@/components/website/overview';
import {
    AboutPanel,
    ContactPanel,
    IdentityPanel,
    MorePanel,
    PagesPanel,
    PrayerPanel,
} from '@/components/website/settings-panels';
import type {
    ContentType,
    Counts,
    NavItem,
    Office,
    SectionState,
    Settings,
    Step,
} from '@/components/website/types';
import { SECTION_OF } from '@/components/website/words';
import { useI18n } from '@/lib/i18n';

type Props = {
    /** A kind of content, a part of the settings, or "overview". */
    tab: string;
    q: string;
    types: Record<string, ContentType>;
    /** The kinds whose order the madrasa chooses. */
    sortable: string[];
    counts: Counts;
    entries: EntryPage | null;
    settings: Settings;
    website: Website & { preview: string | null };
    // Sent only to the part that shows them.
    sections: SectionState[] | null;
    steps: Step[] | null;
    newMessages: number | null;
    office: Office | null;
    standardMenu: NavItem[] | null;
};

/** Everything visitors see on the madrasa's website, one part at a time. */
export default function Homepage(props: Props) {
    const { t } = useI18n();
    const { tab, types, settings, website } = props;

    function part() {
        if (props.entries && types[tab]) {
            return (
                <EntryList
                    key={tab}
                    type={tab}
                    definition={types[tab]}
                    entries={props.entries}
                    q={props.q}
                    sortable={props.sortable.includes(tab)}
                    sectionOff={settings.sections.some(
                        ({ key, enabled }) =>
                            key === SECTION_OF[tab] && !enabled,
                    )}
                />
            );
        }

        switch (tab) {
            case 'sections':
                return (
                    <SectionsPanel
                        settings={settings}
                        sections={props.sections ?? []}
                    />
                );
            case 'identity':
                return <IdentityPanel settings={settings} />;
            case 'about':
                return <AboutPanel settings={settings} />;
            case 'contact':
                return (
                    <ContactPanel settings={settings} office={props.office} />
                );
            case 'pages':
                return <PagesPanel settings={settings} />;
            case 'menu':
                return (
                    <MenuPanel
                        settings={settings}
                        standard={props.standardMenu ?? []}
                    />
                );
            case 'prayer':
                return <PrayerPanel settings={settings} />;
            case 'more':
                return <MorePanel settings={settings} />;
            default:
                return (
                    <Overview
                        website={website}
                        steps={props.steps ?? []}
                        sections={props.sections ?? []}
                        newMessages={props.newMessages ?? 0}
                    />
                );
        }
    }

    return (
        <>
            <Head title={t('nav.homepage')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('nav.homepage')}
                    description={t('homepage.everythingVisitorsSeeOnYour')}
                    actions={
                        website.preview && (
                            <Button asChild variant="outline">
                                <a
                                    href={website.preview}
                                    target="_blank"
                                    rel="noopener"
                                >
                                    <ExternalLink aria-hidden="true" />
                                    {t('websiteEditor.openWebsite')}
                                </a>
                            </Button>
                        )
                    }
                />
                <div className="grid gap-5 xl:grid-cols-[15rem_minmax(0,1fr)]">
                    <EditorNav tab={tab} types={types} counts={props.counts} />
                    <div className="min-w-0">{part()}</div>
                </div>
            </AdminPageContent>
        </>
    );
}
