import { useState, type FormEvent } from 'react';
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
import { inputClass } from './shared';

type Props = {
    open: boolean;
    title: string;
    description: string;
    confirmLabel: string;
    error?: string;
    processing: boolean;
    onClose: () => void;
    onConfirm: (reason: string) => void;
};

/** Asks why, before a change that is recorded in the exam history. */
export function ReasonDialog({
    open,
    title,
    description,
    confirmLabel,
    error,
    processing,
    onClose,
    onConfirm,
}: Props) {
    const { t } = useI18n();
    const [reason, setReason] = useState('');

    function submit(event: FormEvent) {
        event.preventDefault();
        onConfirm(reason);
    }

    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-3">
                    <label className="grid gap-1 text-sm font-medium">
                        {t('exams.reason')}
                        <textarea
                            className={`${inputClass} h-24 py-2`}
                            value={reason}
                            minLength={5}
                            required
                            onChange={(event) => setReason(event.target.value)}
                        />
                    </label>
                    <InputError message={error} />
                    <div className="flex flex-wrap justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            {t('exams.close')}
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {confirmLabel}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
