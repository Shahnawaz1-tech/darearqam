import { inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { useI18n } from '@/lib/i18n';

/** Something to paste into another website, with a button that copies it. */
export function CopyLine({ label, value }: { label: string; value: string }) {
    const { t } = useI18n();
    const [copied, copy] = useClipboard();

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
                    // Where the clipboard is blocked, the field can still be selected.
                    onClick={() => void copy(value)}
                >
                    {t(
                        copied === value
                            ? 'logins.copied'
                            : 'platform.domains.copy',
                    )}
                </Button>
            </span>
        </div>
    );
}
