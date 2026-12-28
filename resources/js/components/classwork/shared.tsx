import { Link } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { cardClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

export type Option = { id: number; name: string };

export type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
};

/** The week as madrasas run it: Saturday first, Friday last. 0 is Sunday. */
export const WEEK = [6, 0, 1, 2, 3, 4, 5];

const tag = (locale: string) => (locale === 'en' ? 'en-PK' : `${locale}-PK`);

export function weekdayName(weekday: number, locale: string): string {
    return new Intl.DateTimeFormat(tag(locale), {
        weekday: 'long',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(2024, 0, 7 + weekday)));
}

export function formatClock(value: string, locale: string): string {
    return new Intl.DateTimeFormat(tag(locale), {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        numberingSystem: 'latn',
    }).format(new Date(`2024-01-01T${value}:00`));
}

export function formatDateTime(value: string, locale: string): string {
    return new Intl.DateTimeFormat(tag(locale), {
        dateStyle: 'medium',
        timeStyle: 'short',
        numberingSystem: 'latn',
    }).format(new Date(value));
}

/**
 * One save at a time: blocks double clicks, shows the server's success
 * message, and runs `done` once it worked.
 */
export function useSave() {
    const [processing, setProcessing] = useState(false);

    /** `finished` runs whether it was saved or refused. Do not replace onFinish itself: the button would stay busy. */
    const options = (done?: () => void, finished?: () => void) => ({
        preserveScroll: true,
        preserveState: true,
        onStart: () => setProcessing(true),
        onSuccess: (page: { props: Record<string, unknown> }) => {
            const flash = page.props.flash as { success?: string };
            if (flash?.success) toast.success(flash.success);
            done?.();
        },
        onError: (failed: Record<string, string>) => {
            if (failed.message) toast.error(failed.message);
        },
        onFinish: () => {
            setProcessing(false);
            finished?.();
        },
    });

    return { processing, options };
}

export function Field({
    label,
    error,
    hint,
    needed = false,
    children,
    className = '',
}: {
    label: string;
    error?: string;
    hint?: string;
    /** Marks it with a star. The control itself carries `required`. */
    needed?: boolean;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={className}>
            <label className="block text-sm font-medium">
                <span data-slot="label" className="mb-1 block">
                    {label}
                    {needed && (
                        <span aria-hidden="true" className="text-destructive">
                            {' *'}
                        </span>
                    )}
                </span>
                {children}
            </label>
            {hint && (
                <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
            )}
            <InputError message={error} className="mt-1" />
        </div>
    );
}

export function EmptyCard({ children }: { children: ReactNode }) {
    return (
        <p
            className={`${cardClass} py-10 text-center text-sm text-muted-foreground`}
        >
            {children}
        </p>
    );
}

export function ConfirmDialog({
    title,
    text,
    action,
    processing,
    onConfirm,
    onClose,
    destructive = true,
}: {
    title: string;
    text: string;
    action: string;
    processing: boolean;
    onConfirm: () => void;
    onClose: () => void;
    destructive?: boolean;
}) {
    const { t } = useI18n();

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{text}</DialogDescription>
                </DialogHeader>
                <FormButtons
                    label={action}
                    processing={processing}
                    onCancel={onClose}
                    onSubmit={onConfirm}
                    cancel={t('classwork.back')}
                    destructive={destructive}
                />
            </DialogContent>
        </Dialog>
    );
}

export function FormButtons({
    label,
    cancel,
    processing,
    onCancel,
    onSubmit,
    destructive = false,
    disabled = false,
}: {
    label: string;
    cancel?: string;
    processing: boolean;
    onCancel: () => void;
    onSubmit?: () => void;
    destructive?: boolean;
    /** Nothing to submit yet. Unlike processing, the label stays. */
    disabled?: boolean;
}) {
    const { t } = useI18n();

    return (
        <div className="flex flex-wrap justify-end gap-2 pt-2">
            <Button type="button" variant="outline" onClick={onCancel}>
                {cancel ?? t('classwork.cancel')}
            </Button>
            <Button
                type={onSubmit ? 'button' : 'submit'}
                variant={destructive ? 'destructive' : 'default'}
                disabled={processing || disabled}
                onClick={onSubmit}
            >
                {processing ? t('classwork.saving') : label}
            </Button>
        </div>
    );
}

export function Pager({ links }: { links: Paginated<unknown>['links'] }) {
    const { t } = useI18n();
    if (links.length <= 3) return null;

    return (
        <nav
            aria-label={t('classwork.pages')}
            className="flex flex-wrap justify-center gap-1"
        >
            {links.map((link, index) => {
                const label =
                    index === 0
                        ? t('classwork.previous')
                        : index === links.length - 1
                          ? t('classwork.next')
                          : link.label;

                return link.url ? (
                    <Button
                        key={index}
                        asChild
                        size="sm"
                        variant={link.active ? 'default' : 'outline'}
                    >
                        <Link
                            href={link.url}
                            preserveScroll
                            aria-current={link.active ? 'page' : undefined}
                        >
                            {label}
                        </Link>
                    </Button>
                ) : (
                    <Button key={index} size="sm" variant="outline" disabled>
                        {label.replace('&hellip;', '…')}
                    </Button>
                );
            })}
        </nav>
    );
}
