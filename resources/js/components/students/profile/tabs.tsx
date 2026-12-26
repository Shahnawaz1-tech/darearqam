import { Link } from '@inertiajs/react';
import {
    Activity,
    BookOpen,
    CalendarCheck,
    ClipboardList,
    FileText,
    GraduationCap,
    KeyRound,
    LayoutDashboard,
    NotebookPen,
    UserRound,
    Wallet,
    type LucideIcon,
} from 'lucide-react';
import { useLayoutEffect, useRef } from 'react';
import { tabUrl } from '@/components/students/profile/shared';
import type { Tab } from '@/components/students/profile/types';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export const TABS: Record<Tab, { label: TranslationKey; icon: LucideIcon }> = {
    overview: { label: 'studentProfile.overview', icon: LayoutDashboard },
    details: { label: 'mobile.details', icon: UserRound },
    academic: { label: 'studentProfile.academic', icon: GraduationCap },
    attendance: { label: 'studentProfile.attendance', icon: CalendarCheck },
    fees: { label: 'studentProfile.fees', icon: Wallet },
    results: { label: 'studentProfile.results', icon: ClipboardList },
    hifz: { label: 'studentProfile.hifz', icon: BookOpen },
    homework: { label: 'homework.title', icon: NotebookPen },
    documents: { label: 'studentProfile.documents', icon: FileText },
    logins: { label: 'studentProfile.logins', icon: KeyRound },
    activity: { label: 'studentProfile.activity', icon: Activity },
};

/** The parts of the profile. On a phone they slide, and the open one is in view. */
export function ProfileTabs({
    studentId,
    tabs,
    open,
}: {
    studentId: number;
    tabs: Tab[];
    open: Tab;
}) {
    const { t } = useI18n();
    const strip = useRef<HTMLElement>(null);

    useLayoutEffect(() => {
        const box = strip.current;
        const link = box?.querySelector('[aria-current]');
        if (!box || !link) return;
        const [outer, inner] = [box, link].map((element) =>
            element.getBoundingClientRect(),
        );
        // Works in both directions of writing: it is only a distance.
        box.scrollLeft +=
            inner.left + inner.width / 2 - (outer.left + outer.width / 2);
    }, [open]);

    return (
        <nav
            ref={strip}
            aria-label={t('studentProfile.parts')}
            className="flex max-w-full [scrollbar-width:none] gap-1 overflow-x-auto rounded-2xl border border-border bg-card p-1.5 shadow-sm md:flex-wrap [&::-webkit-scrollbar]:hidden"
        >
            {tabs.map((tab) => {
                const { label, icon: Icon } = TABS[tab];

                return (
                    <Link
                        key={tab}
                        href={tabUrl(studentId, tab)}
                        preserveScroll
                        aria-current={tab === open ? 'page' : undefined}
                        className={cn(
                            'inline-flex min-h-10 shrink-0 items-center gap-2 rounded-xl px-3 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-ring data-loading:animate-pulse',
                            tab === open
                                ? 'bg-brand text-brand-foreground shadow-sm'
                                : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground',
                        )}
                    >
                        <Icon aria-hidden="true" className="size-4 shrink-0" />
                        {t(label)}
                    </Link>
                );
            })}
        </nav>
    );
}
