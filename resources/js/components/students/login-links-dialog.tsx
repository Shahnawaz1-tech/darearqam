import { useState } from 'react';
import { inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

type Account = { email: string; sent: boolean; link: string | null };

/** Whose login it is: a student's family, the people who run a madrasa, or someone of the platform. */
export type LoginLinks = {
    student?: string;
    madrasa?: string;
    person?: string;
    accounts: Account[];
};

/** After a login is made: was the email sent, and the link to pass on by hand. */
export function LoginLinksDialog({
    student,
    madrasa,
    person,
    accounts,
    onClose,
}: LoginLinks & { onClose: () => void }) {
    const { t } = useI18n();

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('logins.title')}</DialogTitle>
                    <DialogDescription>
                        {person !== undefined
                            ? t('logins.person', { name: person })
                            : madrasa !== undefined
                              ? t('logins.madrasa', { name: madrasa })
                              : t('logins.text', { name: student ?? '' })}
                    </DialogDescription>
                </DialogHeader>
                <ul className="grid gap-3">
                    {accounts.map((account) => (
                        <AccountLink key={account.email} account={account} />
                    ))}
                </ul>
                <DialogFooter>
                    <Button type="button" onClick={onClose}>
                        {t('logins.done')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function AccountLink({ account }: { account: Account }) {
    const { t } = useI18n();
    const [copied, setCopied] = useState(false);

    async function copy(link: string) {
        try {
            await navigator.clipboard.writeText(link);
            setCopied(true);
        } catch {
            // Clipboard is blocked: the field below can still be selected.
        }
    }

    return (
        <li className="grid gap-2 rounded-xl border border-border p-4 text-sm">
            <bdi className="font-semibold break-all">{account.email}</bdi>
            <p>{t(account.sent ? 'logins.sent' : 'logins.notSent')}</p>
            {account.link ? (
                <>
                    <p className="text-muted-foreground">{t('logins.share')}</p>
                    <div className="flex gap-2">
                        <input
                            readOnly
                            dir="ltr"
                            value={account.link}
                            aria-label={t('logins.linkFor', {
                                email: account.email,
                            })}
                            onFocus={(event) => event.target.select()}
                            className={inputClass}
                        />
                        <Button
                            type="button"
                            variant="outline"
                            className="h-10"
                            onClick={() => void copy(account.link ?? '')}
                        >
                            {t(copied ? 'logins.copied' : 'logins.copy')}
                        </Button>
                    </div>
                </>
            ) : (
                !account.sent && (
                    <p className="text-muted-foreground">
                        {t('logins.noMail')}
                    </p>
                )
            )}
        </li>
    );
}
