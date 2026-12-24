import { Check, Copy, Download } from 'lucide-react';
import { useState } from 'react';
import { cardClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export type PayAccount = {
    bankName: string | null;
    title: string;
    accountNumber: string | null;
    iban: string | null;
    raastId: string | null;
    qrUrl: string | null;
};

/** The account's details, with copy buttons, and its QR image. */
export function PayDetails({ account }: { account: PayAccount }) {
    const { t } = useI18n();
    const [copied, setCopied] = useState('');
    // Browsers allow copying only on a secure (https) address.
    const clipboard =
        typeof navigator === 'undefined' ? undefined : navigator.clipboard;

    const rows = [
        {
            key: 'bank',
            label: t('pay.bank'),
            value: account.bankName,
            shown: account.bankName,
        },
        {
            key: 'accountTitle',
            label: t('pay.accountTitle'),
            value: account.title,
            shown: account.title,
        },
        {
            key: 'accountNumber',
            label: t('pay.accountNumber'),
            value: account.accountNumber,
            shown: account.accountNumber,
            number: true,
        },
        {
            key: 'iban',
            label: t('pay.iban'),
            value: account.iban,
            // In fours, the way bank statements show it.
            shown: account.iban?.replace(/(.{4})(?=.)/g, '$1 '),
            number: true,
        },
        {
            key: 'raastId',
            label: t('pay.raastId'),
            value: account.raastId,
            shown: account.raastId,
            number: true,
        },
    ];

    return (
        <div className="flex flex-wrap items-start gap-4">
            <dl className="grid min-w-0 flex-1 basis-56 gap-2 text-sm">
                {rows.map(
                    (row) =>
                        row.value && (
                            <div
                                key={row.key}
                                className="flex items-center justify-between gap-2"
                            >
                                <div className="min-w-0">
                                    <dt className="text-xs text-muted-foreground">
                                        {row.label}
                                    </dt>
                                    <dd className="font-medium break-words">
                                        <bdi
                                            dir={row.number ? 'ltr' : 'auto'}
                                            className={
                                                row.number ? 'tabular-nums' : ''
                                            }
                                        >
                                            {row.shown}
                                        </bdi>
                                    </dd>
                                </div>
                                {row.number && clipboard && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        aria-label={`${t('pay.copy')}: ${row.label}`}
                                        onClick={() =>
                                            clipboard
                                                .writeText(row.value ?? '')
                                                .then(() => setCopied(row.key))
                                        }
                                    >
                                        {copied === row.key ? (
                                            <Check className="size-4" />
                                        ) : (
                                            <Copy className="size-4" />
                                        )}
                                        <span role="status">
                                            {copied === row.key
                                                ? t('pay.copied')
                                                : t('pay.copy')}
                                        </span>
                                    </Button>
                                )}
                            </div>
                        ),
                )}
            </dl>
            {account.qrUrl && (
                <figure className="flex flex-col items-center gap-1">
                    <img
                        src={account.qrUrl}
                        alt={t('pay.qr')}
                        className="size-36 rounded-lg border border-border bg-white object-contain p-1"
                    />
                    <Button asChild size="sm" variant="outline">
                        <a href={account.qrUrl} download>
                            <Download className="size-4" />
                            {t('pay.saveQr')}
                        </a>
                    </Button>
                </figure>
            )}
        </div>
    );
}

/** Shown to a parent or student while something is owed. */
export function HowToPay({ account }: { account: PayAccount }) {
    const { t } = useI18n();

    return (
        <section className={`${cardClass} flex min-w-0 flex-col gap-3`}>
            <h2 className="text-lg font-semibold">{t('pay.title')}</h2>
            <PayDetails account={account} />
            <p className="text-sm text-muted-foreground">{t('pay.note')}</p>
        </section>
    );
}
