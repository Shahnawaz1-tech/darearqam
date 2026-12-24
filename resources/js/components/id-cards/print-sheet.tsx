import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { CardBack, CardFront } from '@/components/id-cards/card-faces';
import type {
    CardPerson,
    CardSchool,
    CardText,
} from '@/components/id-cards/card-text';

/**
 * Cards for paper: front and back side by side at the size of a bank card, to
 * be cut out and folded. Opens the browser's print window once the pictures
 * have loaded, and nothing else of the page is printed.
 */
export function IdCardPrintSheet({
    cards,
    school,
    onDone,
}: {
    cards: { person: CardPerson; text: CardText }[];
    school: CardSchool;
    onDone: () => void;
}) {
    const sheet = useRef<HTMLDivElement>(null);
    const done = useRef(onDone);

    useEffect(() => {
        done.current = onDone;
    }, [onDone]);

    useEffect(() => {
        let isGone = false;
        const finish = () => done.current();
        const images = Array.from(sheet.current?.querySelectorAll('img') ?? []);
        window.addEventListener('afterprint', finish);

        // A picture that cannot load must not hold back the other cards.
        void Promise.allSettled(images.map((image) => image.decode())).then(
            () => {
                if (!isGone) window.print();
            },
        );

        return () => {
            isGone = true;
            window.removeEventListener('afterprint', finish);
        };
    }, []);

    return createPortal(
        <div data-id-card-sheet ref={sheet}>
            {cards.map(({ person, text }) => (
                <div key={person.id} data-id-card-pair>
                    <CardFront person={person} school={school} text={text} />
                    <CardBack person={person} school={school} text={text} />
                </div>
            ))}
            <style>{`
                [data-id-card-sheet] { position: fixed; inset-block-start: 0; inset-inline-start: -300mm; width: 178mm; }
                [data-id-card-pair] { display: grid; grid-template-columns: 85.6mm 85.6mm; gap: 4mm; margin-bottom: 6mm; break-inside: avoid; }
                @media print {
                    @page { size: A4 portrait; margin: 12mm 14mm; }
                    body { background: #fff !important; }
                    body > :not([data-id-card-sheet]) { display: none !important; }
                    [data-id-card-sheet] { position: static; }
                }
            `}</style>
        </div>,
        document.body,
    );
}
