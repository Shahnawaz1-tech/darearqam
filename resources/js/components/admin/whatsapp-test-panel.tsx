import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Field, formatDateTime } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { Panel } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export type TestMessage = {
    id: number;
    recipient: string;
    template: string;
    body: string;
    status: 'pending' | 'accepted' | 'failed' | 'unknown';
    provider_reference: string | null;
    detail: string | null;
    created_at: string;
};

export function WhatsAppTestPanel({
    requestId,
    messages,
    ready,
}: {
    requestId: string;
    messages: TestMessage[];
    ready: boolean;
}) {
    const { t, locale } = useI18n();
    const [recipient, setRecipient] = useState('');
    const [body, setBody] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function submit(event: FormEvent) {
        event.preventDefault();
        if (busy || !ready) return;
        setBusy(true);
        setErrors({});
        router.post('/admin/settings/whatsapp/test-message', {
            request_id: requestId, recipient: recipient.trim(), body: body.trim(),
        }, {
            preserveScroll: true,
            onError: (values) => setErrors(values),
            onSuccess: () => setBody(''),
            onFinish: () => setBusy(false),
        });
    }

    return (
        <Panel title={t('whatsappTest.title')}>
            <form onSubmit={submit} className="grid gap-4">
                <p className="text-sm text-muted-foreground">{t('whatsappTest.hint')}</p>
                {!ready && <p role="status" className="rounded-lg bg-warning-soft p-3 text-sm text-warning-ink">{t('whatsappTest.notReady')}</p>}
                <Field label={t('whatsappTest.recipient')} error={errors.recipient}>
                    <input className={inputClass} type="tel" dir="ltr" placeholder="+923001234567" value={recipient} onChange={(event) => setRecipient(event.target.value)} required />
                </Field>
                <Field label={t('whatsappTest.message')} error={errors.body}>
                    <textarea className={inputClass} rows={3} maxLength={900} value={body} onChange={(event) => setBody(event.target.value)} required />
                </Field>
                {errors.test_message && <p role="alert" className="text-sm text-destructive">{t('whatsappTest.notReady')}</p>}
                <Button type="submit" disabled={busy || !ready} className="w-fit">
                    {t(busy ? 'classwork.saving' : 'whatsappTest.send')}
                </Button>
            </form>
            <div className="mt-5 space-y-3 border-t pt-4">
                <h3 className="font-semibold">{t('whatsappTest.history')}</h3>
                {messages.length === 0 ? <p className="text-sm text-muted-foreground">{t('whatsappTest.empty')}</p> : (
                    <ul className="divide-y">
                        {messages.map((message) => (
                            <li key={message.id} className="space-y-1 py-3 text-sm">
                                <div className="flex flex-wrap justify-between gap-2 font-medium">
                                    <bdi>{message.recipient}</bdi>
                                    <span>{t(`whatsappTest.status.${message.status}`)}</span>
                                </div>
                                <p className="break-words">{message.body}</p>
                                <p className="text-muted-foreground">{formatDateTime(message.created_at, locale)}</p>
                                {message.provider_reference && <p className="break-all text-xs text-muted-foreground">ID <bdi>{message.provider_reference}</bdi></p>}
                                {message.detail && <p className="text-xs text-muted-foreground" dir="auto">{message.detail}</p>}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </Panel>
    );
}
