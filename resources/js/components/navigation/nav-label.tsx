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
