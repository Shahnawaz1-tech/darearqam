import { Pencil, Plus, Trash2 } from 'lucide-react';
import { use, useState, type FormEvent } from 'react';
import { useQuestion } from '@/components/academics/form';
import { Field, FormButtons } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { destroy, store, update } from '@/routes/admin/admission-tests';
import type { CatalogItem } from './catalogs';
import { Check, SettingsPage, useSend } from './shared';
import { isolate } from '@/components/admissions/isolate';

export type Template = {
    id: number;
    name: string;
    name_ur: string | null;
    name_ar: string | null;
    category: string;
    department_id: number | null;
    total_marks: number;
    passing_marks: number;
    criteria: { name: string; marks: number }[] | null;
    instructions: string | null;
    is_active: boolean;
    sort_order: number;
};

/** The admission tests this madrasa holds, with their marks. */
export function Tests({
    templates,
    categories,
    departments,
}: {
    templates: Template[];
    categories: string[];
    departments: CatalogItem[];
}) {
    const { t, n, locale } = useI18n();
    const { canEdit } = use(SettingsPage);
    const [editing, setEditing] = useState<Template | 'new' | null>(null);
    const { ask, dialog } = useQuestion();
    const nameOf = (template: Template) =>
        (locale === 'ur'
            ? template.name_ur
            : locale === 'ar'
              ? template.name_ar
              : null) || template.name;

    return (
        <section className={cardClass}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 flex-1 basis-56">
                    <h3 className="text-lg font-semibold">
                        {t('admissionSetup.tests')}
                    </h3>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {t('admissionSetup.testsHint')}
                    </p>
                </div>
                {canEdit && (
                    <Button onClick={() => setEditing('new')}>
                        <Plus aria-hidden="true" />
                        {t('admissionSetup.addTest')}
                    </Button>
                )}
            </div>
            {templates.length === 0 ? (
                <p className="py-8 text-center text-sm text-muted-foreground">
                    {t('admissionSetup.noTests')}
                </p>
            ) : (
                <ul className="mt-3 divide-y divide-border border-t border-border">
                    {templates.map((template) => (
                        <li
                            key={template.id}
                            className="flex items-center gap-3 py-2.5 last:pb-0"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="flex flex-wrap items-center gap-x-2 gap-y-1 font-medium">
                                    <bdi className="break-words">
                                        {nameOf(template)}
                                    </bdi>
                                    {!template.is_active && (
                                        <Pill tone="quiet">
                                            {t('mobile.inactive')}
                                        </Pill>
                                    )}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {[
                                        t(
                                            `admissionSetup.category.${template.category}` as TranslationKey,
                                        ),
                                        departments.find(
                                            (item) =>
                                                item.id ===
                                                template.department_id,
                                        )?.label,
                                        t('applications.passFrom', {
                                            passing: n(template.passing_marks),
                                            total: n(template.total_marks),
                                        }),
                                    ]
                                        .filter(Boolean)
                                        .map(isolate)
                                        .join(' · ')}
                                </p>
                            </div>
                            {canEdit && (
                                <div className="flex shrink-0 gap-1">
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        className="size-10"
                                        aria-label={t('common.editName', {
                                            name: nameOf(template),
                                        })}
                                        onClick={() => setEditing(template)}
                                    >
                                        <Pencil aria-hidden="true" />
                                    </Button>
                                    <Button
                                        size="icon"
                                        variant="ghost"
                                        className="size-10 text-danger-ink hover:bg-danger-soft hover:text-danger-ink"
                                        aria-label={t('common.deleteName', {
                                            name: nameOf(template),
                                        })}
                                        onClick={() =>
                                            ask({
                                                title: t(
                                                    'admissionSetup.removeTest',
                                                    { name: nameOf(template) },
                                                ),
                                                text: t(
                                                    'admissionSetup.removeTestText',
                                                ),
                                                action: t(
                                                    'admissionSetup.remove',
                                                ),
                                                url: destroy.url(template.id),
                                                method: 'delete',
                                                destructive: true,
                                            })
                                        }
                                    >
                                        <Trash2 aria-hidden="true" />
                                    </Button>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {editing && (
                <TestDialog
                    template={editing === 'new' ? null : editing}
                    categories={categories}
                    departments={departments}
                    onClose={() => setEditing(null)}
                />
            )}
            {dialog}
        </section>
    );
}

function TestDialog({
    template,
    categories,
    departments,
    onClose,
}: {
    template: Template | null;
    categories: string[];
    departments: CatalogItem[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { processing, errors, send } = useSend();
    const [form, setForm] = useState({
        name: template?.name ?? '',
        name_ur: template?.name_ur ?? '',
        name_ar: template?.name_ar ?? '',
        category: template?.category ?? categories[0],
        department_id: String(template?.department_id ?? ''),
        total_marks: String(template?.total_marks ?? 100),
        passing_marks: String(template?.passing_marks ?? 40),
        criteria: (template?.criteria ?? []).map((part) => ({
            name: part.name,
            marks: String(part.marks),
        })),
        instructions: template?.instructions ?? '',
        is_active: template?.is_active ?? true,
        sort_order: String(template?.sort_order ?? 0),
    });
    const set = (change: Partial<typeof form>) =>
        setForm({ ...form, ...change });
    const sum = form.criteria.reduce(
        (total, part) => total + Number(part.marks || 0),
        0,
    );

    function submit(event: FormEvent) {
        event.preventDefault();
        const data = { ...form, department_id: form.department_id || null };
        if (template) send('put', update.url(template.id), data, onClose);
        else send('post', store.url(), data, onClose);
    }

    const text = (key: 'name' | 'name_ur' | 'name_ar', dir: string) => (
        <Field label={t(`admissionSetup.test_${key}`)} error={errors[key]}>
            <input
                required={key === 'name'}
                maxLength={120}
                dir={dir}
                className={inputClass}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );
    const number = (key: 'total_marks' | 'passing_marks', min: number) => (
        <Field label={t(`admissionSetup.${key}`)} error={errors[key]}>
            <input
                type="number"
                required
                min={min}
                max={1000}
                className={inputClass}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );

    return (
        <Dialog open onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {t(
                            template
                                ? 'admissionSetup.editTest'
                                : 'admissionSetup.addTest',
                        )}
                    </DialogTitle>
                    <DialogDescription>
                        {t('admissionSetup.testDialogHint')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
                    {text('name', 'auto')}
                    {text('name_ur', 'rtl')}
                    {text('name_ar', 'rtl')}
                    <Field
                        label={t('admissionSetup.testKind')}
                        error={errors.category}
                    >
                        <select
                            className={inputClass}
                            value={form.category}
                            onChange={(event) =>
                                set({ category: event.target.value })
                            }
                        >
                            {categories.map((category) => (
                                <option key={category} value={category}>
                                    {t(
                                        `admissionSetup.category.${category}` as TranslationKey,
                                    )}
                                </option>
                            ))}
                        </select>
                    </Field>
                    {departments.length > 0 && (
                        <Field
                            label={t('apply.department_id')}
                            error={errors.department_id}
                            hint={t('admissionSetup.testDepartmentHint')}
                            className="sm:col-span-2"
                        >
                            <select
                                className={inputClass}
                                value={form.department_id}
                                onChange={(event) =>
                                    set({ department_id: event.target.value })
                                }
                            >
                                <option value="">
                                    {t('applications.all')}
                                </option>
                                {departments.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    {number('total_marks', 1)}
                    {number('passing_marks', 0)}
                    <fieldset className="grid gap-2 sm:col-span-2">
                        <legend className="text-sm font-medium">
                            {t('admissionSetup.parts')}
                        </legend>
                        <p className="text-xs text-muted-foreground">
                            {t('admissionSetup.partsHint')}
                        </p>
                        {form.criteria.map((part, index) => {
                            const change = (next: Partial<typeof part>) =>
                                set({
                                    criteria: form.criteria.map((one, at) =>
                                        at === index
                                            ? { ...one, ...next }
                                            : one,
                                    ),
                                });

                            return (
                                <div key={index} className="flex gap-2">
                                    <input
                                        required
                                        maxLength={80}
                                        dir="auto"
                                        aria-label={t(
                                            'admissionSetup.partName',
                                        )}
                                        className={`${inputClass} min-w-0 flex-1`}
                                        value={part.name}
                                        onChange={(event) =>
                                            change({ name: event.target.value })
                                        }
                                    />
                                    <input
                                        type="number"
                                        required
                                        min={1}
                                        max={1000}
                                        aria-label={t(
                                            'admissionSetup.partMarks',
                                        )}
                                        className={`${inputClass} w-24`}
                                        value={part.marks}
                                        onChange={(event) =>
                                            change({
                                                marks: event.target.value,
                                            })
                                        }
                                    />
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="outline"
                                        aria-label={t('admissionSetup.remove')}
                                        onClick={() =>
                                            set({
                                                criteria: form.criteria.filter(
                                                    (_, at) => at !== index,
                                                ),
                                            })
                                        }
                                    >
                                        <Trash2
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                </div>
                            );
                        })}
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            {form.criteria.length < 20 && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        set({
                                            criteria: [
                                                ...form.criteria,
                                                { name: '', marks: '' },
                                            ],
                                        })
                                    }
                                >
                                    <Plus
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {t('admissionSetup.addPart')}
                                </Button>
                            )}
                            {form.criteria.length > 0 && (
                                <span
                                    className={
                                        sum === Number(form.total_marks)
                                            ? 'text-success-ink'
                                            : 'text-danger-ink'
                                    }
                                >
                                    {t('applications.marksOf', {
                                        marks: sum,
                                        total: form.total_marks || 0,
                                    })}
                                </span>
                            )}
                        </div>
                        {errors.criteria && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {errors.criteria}
                            </p>
                        )}
                    </fieldset>
                    <Field
                        label={t('admissionSetup.testInstructions')}
                        error={errors.instructions}
                        hint={t('admissionSetup.testInstructionsHint')}
                        className="sm:col-span-2"
                    >
                        <textarea
                            rows={2}
                            maxLength={1000}
                            dir="auto"
                            className={`${inputClass} h-auto py-2`}
                            value={form.instructions}
                            onChange={(event) =>
                                set({ instructions: event.target.value })
                            }
                        />
                    </Field>
                    <Check
                        label={t('mobile.active')}
                        checked={form.is_active}
                        onChange={(is_active) => set({ is_active })}
                    />
                    <div className="sm:col-span-2">
                        <FormButtons
                            label={t('applications.save')}
                            processing={processing}
                            onCancel={onClose}
                        />
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
