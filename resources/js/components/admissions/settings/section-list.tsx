import {
    ChevronRight,
    ClipboardCheck,
    ClipboardPen,
    Globe,
    Hash,
    ListChecks,
    ListTree,
    MessageSquareText,
    Paperclip,
    Users,
    type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useI18n, type TranslationKey } from '@/lib/i18n';

/** In the order in which a madrasa needs them. */
export const GROUPS = [
    {
        title: 'admissionSetup.group.applying',
        parts: ['general', 'online', 'form', 'documents'],
    },
    {
        title: 'admissionSetup.group.deciding',
        parts: ['tests', 'steps', 'numbers'],
    },
    {
        title: 'admissionSetup.group.other',
        parts: ['messages', 'lists'],
    },
] as const satisfies { title: TranslationKey; parts: string[] }[];

export type Part = (typeof GROUPS)[number]['parts'][number];
export const PARTS: readonly Part[] = GROUPS.flatMap((group) => [
    ...group.parts,
]);

export const ICONS: Record<Part, LucideIcon> = {
    general: Users,
    online: Globe,
    form: ClipboardPen,
    documents: Paperclip,
    tests: ClipboardCheck,
    steps: ListChecks,
    numbers: Hash,
    messages: MessageSquareText,
    lists: ListTree,
};

/**
 * The parts of the settings, each with how it stands now. Beside the open part
 * where there is room; a page of its own where there is not.
 */
export function SectionList({
    open,
    now,
    unsaved,
    onOpen,
}: {
    /** The part that is shown beside the list. */
    open: Part;
    now: Record<Part, ReactNode>;
    unsaved: string[];
    onOpen: (part: Part) => void;
}) {
    const { t } = useI18n();

    return (
        <nav
            aria-label={t('academicTabs.admissionSettings')}
            className="grid gap-5 @4xl:sticky @4xl:top-20 @4xl:max-h-[calc(100dvh-6rem)] @4xl:gap-4 @4xl:overflow-y-auto"
        >
            {GROUPS.map((group) => (
                <div key={group.title}>
                    <h2 className="mb-1.5 px-1 text-xs font-semibold text-muted-foreground">
                        {t(group.title)}
                    </h2>
                    <ul className="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-card">
                        {group.parts.map((part) => {
                            const Icon = ICONS[part];
                            const here = part === open;

                            return (
                                <li key={part}>
                                    <button
                                        type="button"
                                        aria-current={here ? 'true' : undefined}
                                        onClick={() => onOpen(part)}
                                        // Only beside an open part does one of them stand out.
                                        className={`flex w-full items-center gap-3 px-3 py-2.5 text-start outline-none hover:bg-subtle focus-visible:ring-2 focus-visible:ring-ring/40 focus-visible:ring-inset ${here ? '@4xl:bg-brand/10' : ''}`}
                                    >
                                        <span
                                            className={`flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand/10 text-brand-ink ${here ? '@4xl:bg-brand @4xl:text-white' : ''}`}
                                        >
                                            <Icon
                                                className="size-4.5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block text-sm font-semibold">
                                                {t(
                                                    `admissionSetup.tab.${part}`,
                                                )}
                                            </span>
                                            <span className="block text-xs break-words text-muted-foreground">
                                                {unsaved.includes(part) ? (
                                                    <span className="font-medium text-warning-ink">
                                                        {t(
                                                            'admissionSetup.notSaved',
                                                        )}
                                                    </span>
                                                ) : (
                                                    now[part]
                                                )}
                                            </span>
                                        </span>
                                        <ChevronRight
                                            aria-hidden="true"
                                            className="size-4 shrink-0 text-muted-foreground @4xl:hidden rtl:rotate-180"
                                        />
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ))}
        </nav>
    );
}
