import { useState } from 'react';
import { inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

/** Something to paste into another website, with a button that copies it. */
export function CopyLine({ label, value }: { label: string; value: string }) {
    const { t } = useI18n();
    const [copied, setCopied] = useState(false);

    return (
        <div className="grid gap-1">
            <span className="text-xs text-muted-foreground">{label}</span>
            <span className="flex gap-2">
                <input
                    readOnly
                    dir="ltr"
                    value={value}
                    aria-label={label}
                    onFocus={(event) => event.target.select()}
                    className={`${inputClass} font-mono text-xs`}
                />
                <Button
                    type="button"
                    variant="outline"
                    className="h-10"
                    onClick={() => {
                        // Where the clipboard is blocked, the field can still be selected.
                        navigator.clipboard
                            ?.writeText(value)
                            .then(() => setCopied(true))
                            .catch(() => undefined);
                    }}
                >
                    {t(copied ? 'logins.copied' : 'platform.domains.copy')}
                </Button>
            </span>
        </div>
    );
}
