import { useI18n } from '@/lib/i18n';
import { highlight } from '@/lib/navigation-search';

/** A menu name, with the letters that fit the search marked. */
export function NavLabel({ text, query }: { text: string; query: string }) {
    if (!query.trim()) return text;

    return highlight(text, query).map((piece, index) =>
        piece.hit ? (
            <mark
                key={index}
                // The open page already has the first of these colours.
                className="rounded-[3px] bg-sidebar-primary text-sidebar-primary-foreground in-aria-[current=page]:bg-sidebar in-aria-[current=page]:text-sidebar-foreground"
            >
                {piece.text}
            </mark>
        ) : (
            <span key={index}>{piece.text}</span>
        ),
    );
}

/** How many wait for an answer, beside the name of the page or its closed group. */
export function NavWaiting({ count }: { count: number | undefined }) {
    const { t, n } = useI18n();
    if (!count) return null;

    return (
        <span className="shrink-0 rounded-full bg-amber-300 px-1.5 text-[11px] leading-5 font-bold text-amber-950 tabular-nums">
            <span aria-hidden="true">{count > 99 ? '99+' : n(count)}</span>
            <span className="sr-only">
                {t('settingsHome.waiting', { count: n(count) })}
            </span>
        </span>
    );
}
