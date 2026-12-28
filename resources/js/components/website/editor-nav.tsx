import { Link, router } from '@inertiajs/react';
import {
    BookOpen,
    CircleHelp,
    Clock,
    FileText,
    GalleryHorizontal,
    GraduationCap,
    Hash,
    Images,
    Info,
    LayoutDashboard,
    LayoutGrid,
    LayoutList,
    Menu,
    Newspaper,
    PenLine,
    Phone,
    School,
    SlidersHorizontal,
    Trophy,
    type LucideIcon,
} from 'lucide-react';
import { inputClass } from '@/components/exams/shared';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { index } from '@/routes/admin/homepage';
import type { ContentType, Counts } from './types';

const GROUPS: { title: TranslationKey | null; tabs: [string, LucideIcon][] }[] =
    [
        { title: null, tabs: [['overview', LayoutDashboard]] },
        {
            title: 'websiteEditor.groupHome',
            tabs: [
                ['sections', LayoutList],
                ['slide', GalleryHorizontal],
                ['service', LayoutGrid],
                ['stat', Hash],
            ],
        },
        {
            title: 'websiteEditor.groupContent',
            tabs: [
                ['department', GraduationCap],
                ['news', Newspaper],
                ['gallery', Images],
                ['holder', Trophy],
                ['article', PenLine],
                ['book', BookOpen],
                ['question', CircleHelp],
            ],
        },
        {
            title: 'websiteEditor.groupAbout',
            tabs: [
                ['identity', School],
                ['about', Info],
                ['contact', Phone],
                ['pages', FileText],
                ['menu', Menu],
                ['prayer', Clock],
                ['more', SlidersHorizontal],
            ],
        },
    ];

/** Every part of the website screen: a list beside it, or one box on a small screen. */
export function EditorNav({
    tab,
    types,
    counts,
}: {
    tab: string;
    types: Record<string, ContentType>;
    counts: Counts;
}) {
    const { t, n } = useI18n();
    const nameOf = (key: string) =>
        types[key]?.label ?? t(`websiteEditor.tab.${key}` as TranslationKey);

    return (
        <>
            <label className="block xl:hidden">
                <span className="mb-1 block text-sm font-medium">
                    {t('websiteEditor.part')}
                </span>
                <select
                    className={`${inputClass} h-11 bg-card font-medium`}
                    value={tab}
                    onChange={(event) =>
                        router.get(
                            index.url({ query: { tab: event.target.value } }),
                        )
                    }
                >
                    {GROUPS.map((group, i) =>
                        group.title === null ? (
                            group.tabs.map(([key]) => (
                                <option key={key} value={key}>
                                    {nameOf(key)}
                                </option>
                            ))
                        ) : (
                            <optgroup key={i} label={t(group.title)}>
                                {group.tabs.map(([key]) => (
                                    <option key={key} value={key}>
                                        {nameOf(key)}
                                    </option>
                                ))}
                            </optgroup>
                        ),
                    )}
                </select>
            </label>
            <nav
                aria-label={t('nav.websiteContent')}
                className="hidden space-y-4 self-start rounded-2xl border border-border bg-card p-3 xl:block"
            >
                {GROUPS.map((group, i) => (
                    <div key={i}>
                        {group.title && (
                            <p className="mb-1 px-3 text-xs font-semibold text-muted-foreground">
                                {t(group.title)}
                            </p>
                        )}
                        <ul className="space-y-0.5">
                            {group.tabs.map(([key, Icon]) => (
                                <li key={key}>
                                    <Link
                                        href={index.url({
                                            query: { tab: key },
                                        })}
                                        aria-current={
                                            tab === key ? 'page' : undefined
                                        }
                                        className={`flex min-h-9 items-center gap-2.5 rounded-lg px-3 py-1.5 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring ${tab === key ? 'bg-brand font-semibold text-white' : 'hover:bg-subtle'}`}
                                    >
                                        <Icon
                                            className="size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span className="min-w-0 flex-1">
                                            {nameOf(key)}
                                        </span>
                                        {counts[key]?.total > 0 && (
                                            <span
                                                className={`text-xs ${tab === key ? 'text-white/80' : 'text-muted-foreground'}`}
                                            >
                                                {n(counts[key].total)}
                                            </span>
                                        )}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </nav>
        </>
    );
}
