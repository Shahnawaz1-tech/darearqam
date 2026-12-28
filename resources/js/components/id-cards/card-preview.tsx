import { Ban, Download, Loader2, Printer, RefreshCw } from 'lucide-react';
import { CardBack, CardFront } from '@/components/id-cards/card-faces';
import type {
    CardPerson,
    CardSchool,
    CardText,
} from '@/components/id-cards/card-text';
import { useCardDownload } from '@/components/id-cards/use-card-download';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

/** Both sides of one card, with everything that can be done with it. */
export function IdCardPreview({
    person,
    school,
    text,
    onClose,
    onPrint,
    onReissue,
    onBlock,
}: {
    person: CardPerson;
    school: CardSchool;
    text: CardText;
    onClose: () => void;
    onPrint: () => void;
    onReissue: () => void;
    /** Stops a lost card, or lets one that was found work again. */
    onBlock: () => void;
}) {
    const { t } = useI18n();
    const { isDrawing, download } = useCardDownload(person, school, text);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[calc(100svh-1rem)] overflow-y-auto sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>
                        <bdi>{person.name}</bdi> — {text.kind}
                    </DialogTitle>
                    <DialogDescription>
                        {t('idCards.previewHint')}
                    </DialogDescription>
                </DialogHeader>
                {person.is_blocked && (
                    <p
                        role="status"
                        className="rounded-lg bg-danger-soft px-3 py-2 text-sm text-danger-ink"
                    >
                        {t('idCards.blockedHint')}
                    </p>
                )}
                <div className="grid gap-4 md:grid-cols-2">
                    <CardFront person={person} school={school} text={text} />
                    <CardBack person={person} school={school} text={text} />
                </div>
                <div className="flex flex-col gap-2 border-t pt-4 sm:flex-row sm:justify-between">
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-10 text-destructive"
                            onClick={onReissue}
                        >
                            <RefreshCw aria-hidden />
                            {t('idCards.reissueQr')}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-10"
                            onClick={onBlock}
                        >
                            <Ban aria-hidden />
                            {t(
                                person.is_blocked
                                    ? 'idCards.unblock'
                                    : 'idCards.block',
                            )}
                        </Button>
                    </div>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-10"
                            disabled={isDrawing}
                            onClick={() => void download()}
                        >
                            {isDrawing ? (
                                <Loader2 aria-hidden className="animate-spin" />
                            ) : (
                                <Download aria-hidden />
                            )}
                            {isDrawing
                                ? t('common.generating')
                                : t('idCards.downloadPng')}
                        </Button>
                        <Button
                            type="button"
                            className="min-h-10"
                            onClick={onPrint}
                        >
                            <Printer aria-hidden />
                            {t('exams.print')}
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
