import { useState } from 'react';
import { toast } from 'sonner';
import { cardImage } from '@/components/id-cards/card-image';
import type {
    CardPerson,
    CardSchool,
    CardText,
} from '@/components/id-cards/card-text';
import { useI18n } from '@/lib/i18n';

/** Saves both sides of a card as one picture. */
export function useCardDownload(
    person: CardPerson,
    school: CardSchool,
    text: CardText,
) {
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
            link.download = `id-card-${name || person.id}.png`;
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

    return { isDrawing, download };
}
