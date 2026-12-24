import { MessageCircle } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

/**
 * Opens WhatsApp with the message written. A person reads it and presses send:
 * the app sends nothing and does not know whether it went.
 */
export function WhatsAppButton({
    number,
    message,
    name,
}: {
    number: string;
    message: string;
    name: string;
}) {
    const { t } = useI18n();

    return (
        <Button asChild size="sm" variant="outline">
            <a
                href={`https://wa.me/${number}?text=${encodeURIComponent(message)}`}
                target="_blank"
                rel="noopener noreferrer"
                aria-label={t('whatsapp.to', { name })}
                title={t('whatsapp.hint')}
            >
                <MessageCircle className="size-4" aria-hidden />
                {t('whatsapp.button')}
            </a>
        </Button>
    );
}
