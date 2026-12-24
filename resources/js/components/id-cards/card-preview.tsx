import { Download, Loader2, Printer, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { CardBack, CardFront } from '@/components/id-cards/card-faces';
import { cardImage } from '@/components/id-cards/card-image';
import type {
    CardPerson,
    CardSchool,
    CardText,
    CardType,
} from '@/components/id-cards/card-text';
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
    type,
    school,
    text,
    onClose,
    onPrint,
    onReissue,
}: {
    person: CardPerson;
    type: CardType;
    school: CardSchool;
    text: CardText;
    onClose: () => void;
    onPrint: () => void;
    onReissue: () => void;
}) {
    const { t, isRtl } = useI18n();
    const [isDrawing, setIsDrawing] = useState(false);

    const download = async () => {
        setIsDrawing(true);
        try {
            const link = document.createElement('a');
            const name = (person.admission_number ?? person.name)
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-|-$/g, '');
            link.download = `id-card-${name || `${type}-${person.id}`}.png`;
            link.href = await cardImage(person, school, text, isRtl);
            document.body.appendChild(link);
            link.click();
            link.remove();
            toast.success(t('idCards.idCardDownloaded'));
        } catch {
            toast.error(t('idCards.couldNotGenerateTheId'));
        } finally {
            setIsDrawing(false);
        }
    };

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
                <div className="grid gap-4 md:grid-cols-2">
                    <CardFront person={person} school={school} text={text} />
                    <CardBack person={person} school={school} text={text} />
                </div>
                <div className="flex flex-col gap-2 border-t pt-4 sm:flex-row sm:justify-between">
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-10 text-destructive"
                        onClick={onReissue}
                    >
                        <RefreshCw aria-hidden />
                        {t('idCards.reissueQr')}
                    </Button>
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
