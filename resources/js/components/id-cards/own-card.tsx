import { Download, Loader2, Printer } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { formatDate } from '@/components/exams/shared';
import { CardBack, CardFront } from '@/components/id-cards/card-faces';
import {
    cardText,
    type CardPerson,
    type CardSchool,
    type CardType,
} from '@/components/id-cards/card-text';
import { IdCardPrintSheet } from '@/components/id-cards/print-sheet';
import { useCardDownload } from '@/components/id-cards/use-card-download';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

/** Both sides of the card of the person who is signed in, to save or to print. */
export function OwnCard({
    card,
    school,
    type,
    notes,
    action,
}: {
    card: CardPerson;
    school: CardSchool;
    type: CardType;
    notes: string[];
    action?: ReactNode;
}) {
    const { t, locale } = useI18n();
    const [isPrinting, setIsPrinting] = useState(false);
    const text = cardText(card, type, t, (day) => formatDate(day, locale));
    const { isDrawing, download } = useCardDownload(card, school, text);

    return (
        <>
            <div className="mx-auto grid max-w-md gap-5 *:drop-shadow-md lg:mx-0 lg:max-w-5xl lg:grid-cols-2">
                <CardFront person={card} school={school} text={text} />
                <CardBack person={card} school={school} text={text} />
            </div>
            <div className="mt-5 grid gap-1 text-sm text-muted-foreground">
                {notes.map((note) => (
                    <p key={note}>{note}</p>
                ))}
            </div>
            <div className="mt-5 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                <Button
                    type="button"
                    className="min-h-11 sm:min-h-10"
                    disabled={isDrawing}
                    onClick={() => void download()}
                >
                    {isDrawing ? (
                        <Loader2 className="animate-spin" aria-hidden />
                    ) : (
                        <Download aria-hidden />
                    )}
                    {isDrawing
                        ? t('common.generating')
                        : t('myProfile.downloadCard')}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 sm:min-h-10"
                    disabled={isPrinting}
                    onClick={() => setIsPrinting(true)}
                >
                    <Printer aria-hidden />
                    {t('myProfile.printCard')}
                </Button>
                {action}
            </div>
            {isPrinting && (
                <IdCardPrintSheet
                    cards={[{ person: card, text }]}
                    school={school}
                    onDone={() => setIsPrinting(false)}
                />
            )}
        </>
    );
}
