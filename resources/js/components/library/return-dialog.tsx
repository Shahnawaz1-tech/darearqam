import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { useI18n } from '@/lib/i18n';
import { lost, returnMethod } from '@/routes/library/loans';

export type Closing = { id: number; title: string; outcome: 'return' | 'lost' };

/** A book comes back, or is gone. */
export function ReturnDialog({
    loan,
    today,
    onClose,
}: {
    loan: Closing;
    today: string;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [day, setDay] = useState(today);
    const gone = loan.outcome === 'lost';

    return (
        <FormDialog
            title={t(gone ? 'library.lostTitle' : 'library.returnTitle', {
                title: loan.title,
            })}
            text={gone ? t('library.lostHint') : undefined}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    (gone ? lost : returnMethod).url(loan.id),
                    { returned_on: day },
                    options(onClose),
                )
            }
        >
            <Field
                label={t('library.returnedOn')}
                error={errors.returned_on ?? errors.message}
            >
                <input
                    type="date"
                    required
                    max={today}
                    className={inputClass}
                    value={day}
                    onChange={(event) => setDay(event.target.value)}
                />
            </Field>
            <FormButtons
                label={t(gone ? 'library.markLost' : 'library.return')}
                processing={processing}
                onCancel={onClose}
                destructive={gone}
            />
        </FormDialog>
    );
}
