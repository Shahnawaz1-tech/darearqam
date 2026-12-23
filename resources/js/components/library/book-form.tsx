import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Field,
    FormButtons,
    useSave,
    type Option,
} from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { useI18n } from '@/lib/i18n';
import { store, update } from '@/routes/library/books';

export type Book = {
    id: number;
    title: string;
    author: string | null;
    category: string | null;
    language: string | null;
    publisher: string | null;
    shelf: string | null;
    branchId: number | null;
    branch: string | null;
};

const WORDS = [
    ['author', 150],
    ['category', 100],
    ['language', 50],
    ['publisher', 150],
    ['shelf', 50],
] as const;

export function BookForm({
    book,
    branches,
    onClose,
}: {
    book?: Book;
    branches: Option[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        title: book?.title ?? '',
        author: book?.author ?? '',
        category: book?.category ?? '',
        language: book?.language ?? '',
        publisher: book?.publisher ?? '',
        shelf: book?.shelf ?? '',
        branch_id: String(book?.branchId ?? ''),
        copies: '1',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <FormDialog
            title={t(book ? 'library.changeBook' : 'library.addBook')}
            onClose={onClose}
            onSubmit={() =>
                book
                    ? router.put(update.url(book.id), form, options(onClose))
                    : router.post(store.url(), form, options(onClose))
            }
        >
            <Field label={t('library.bookTitle')} error={errors.title}>
                <input
                    className={inputClass}
                    required
                    maxLength={200}
                    value={form.title}
                    onChange={(event) => set({ title: event.target.value })}
                />
            </Field>
            <div className="grid gap-3 sm:grid-cols-2">
                {WORDS.map(([name, max]) => (
                    <Field
                        key={name}
                        label={t(`library.${name}`)}
                        error={errors[name]}
                    >
                        <input
                            className={inputClass}
                            maxLength={max}
                            value={form[name]}
                            onChange={(event) =>
                                set({ [name]: event.target.value })
                            }
                        />
                    </Field>
                ))}
                {branches.length > 0 && (
                    <Field label={t('library.branch')} error={errors.branch_id}>
                        <select
                            className={inputClass}
                            value={form.branch_id}
                            onChange={(event) =>
                                set({ branch_id: event.target.value })
                            }
                        >
                            <option value="">{t('library.allBranches')}</option>
                            {branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>
                                    {branch.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
            </div>
            {!book && (
                <Field
                    label={t('library.howMany')}
                    hint={t('library.copiesHint')}
                    error={errors.copies}
                >
                    <input
                        type="number"
                        inputMode="numeric"
                        dir="ltr"
                        min={0}
                        max={100}
                        className={`${inputClass} text-start`}
                        value={form.copies}
                        onChange={(event) =>
                            set({ copies: event.target.value })
                        }
                    />
                </Field>
            )}
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
