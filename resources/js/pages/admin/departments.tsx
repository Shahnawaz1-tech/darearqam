import { isolate } from '@/components/admissions/isolate';
import { Head, Link, router } from '@inertiajs/react';
import { Network, Pencil, Plus, School, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Empty } from '@/components/academics/empty';
import { Filters } from '@/components/academics/filters';
import { Check, useQuestion } from '@/components/academics/form';
import { RowMenu } from '@/components/academics/row-menu';
import { AcademicPage, linkClass } from '@/components/academics/shared';
import {
    EmptyCard,
    Field,
    FormButtons,
    useSave,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { index as classes } from '@/routes/admin/classes';
import { destroy, index, store, update } from '@/routes/admin/departments';

type Department = {
    id: number;
    label: string;
    name: string;
    name_ur: string | null;
    name_ar: string | null;
    code: string;
    description: string | null;
    sort_order: number;
    is_active: boolean;
    classes: number;
    subjects: number;
    students: number;
    branches: string[];
};

export default function DepartmentsPage({
    departments,
    filters,
    canManage,
}: {
    departments: Department[];
    filters: { search: string; status: string };
    canManage: boolean;
}) {
    const { t } = useI18n();
    const { ask, dialog } = useQuestion();
    const [editing, setEditing] = useState<Department | 'new' | null>(null);

    return (
        <AcademicPage
            title={t('academics.departments')}
            hint={t('academics.departmentsHint')}
            actions={
                canManage && (
                    <Button onClick={() => setEditing('new')}>
                        <Plus className="size-4" aria-hidden="true" />
                        {t('academics.addDepartment')}
                    </Button>
                )
            }
        >
            <Head title={t('academics.departments')} />
            <Filters
                url={index.url()}
                values={filters}
                search={t('academics.searchNameCode')}
                fields={[
                    {
                        name: 'status',
                        label: t('academics.statusLabel'),
                        options: [
                            {
                                value: 'active',
                                label: t('academics.status.active'),
                            },
                            {
                                value: 'inactive',
                                label: t('academics.status.inactive'),
                            },
                        ],
                    },
                ]}
            />
            {departments.length === 0 ? (
                filters.search || filters.status ? (
                    <EmptyCard>{t('classwork.noMatches')}</EmptyCard>
                ) : (
                    <Empty
                        icon={Network}
                        title={t('academics.empty.departments')}
                        text={t('academics.empty.departmentsText')}
                    >
                        {canManage && (
                            <Button onClick={() => setEditing('new')}>
                                <Plus aria-hidden="true" />
                                {t('academics.addDepartment')}
                            </Button>
                        )}
                    </Empty>
                )
            ) : (
                <ul
                    aria-label={t('academics.departments')}
                    className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                >
                    {departments.map((row) => (
                        <DepartmentCard
                            key={row.id}
                            row={row}
                            onEdit={canManage ? () => setEditing(row) : null}
                            onDelete={() =>
                                ask({
                                    title: t('classwork.delete'),
                                    text: t('academics.deleteText', {
                                        name: isolate(row.label),
                                    }),
                                    action: t('classwork.delete'),
                                    url: destroy.url(row.id),
                                    method: 'delete',
                                    destructive: true,
                                })
                            }
                        />
                    ))}
                </ul>
            )}
            {editing && (
                <DepartmentDialog
                    department={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
            {dialog}
        </AcademicPage>
    );
}

function DepartmentCard({
    row,
    onEdit,
    onDelete,
}: {
    row: Department;
    /** Nothing for someone who may only read. */
    onEdit: (() => void) | null;
    onDelete: () => void;
}) {
    const { t, n } = useI18n();
    const list = classes.url({ query: { department_id: row.id } });
    const counts: [string, number][] = [
        [t('nav.classes'), row.classes],
        [t('nav.subjects'), row.subjects],
        [t('nav.students'), row.students],
    ];

    return (
        <li
            className={`${cardClass} flex min-w-0 flex-col gap-3 ${row.is_active ? '' : 'opacity-70'}`}
        >
            <div className="flex items-start gap-3">
                <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink">
                    <Network className="size-5" aria-hidden="true" />
                </span>
                <div className="min-w-0 flex-1">
                    <Link
                        href={list}
                        className={`${linkClass} !font-semibold break-words`}
                    >
                        <bdi>{row.label}</bdi>
                    </Link>
                    <p className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                        <bdi dir="ltr" className="font-mono">
                            {row.code}
                        </bdi>
                        {!row.is_active && (
                            <Pill tone="wait">
                                {t('academics.status.inactive')}
                            </Pill>
                        )}
                    </p>
                </div>
                <RowMenu
                    name={row.label}
                    items={[
                        {
                            label: t('academics.showClasses'),
                            icon: School,
                            href: list,
                        },
                        onEdit && {
                            label: t('admission.form.edit'),
                            icon: Pencil,
                            onSelect: onEdit,
                        },
                        onEdit &&
                            row.classes === 0 && {
                                label: t('classwork.delete'),
                                icon: Trash2,
                                destructive: true,
                                onSelect: onDelete,
                            },
                    ]}
                />
            </div>
            {row.description && (
                <p className="line-clamp-2 text-sm text-muted-foreground">
                    {row.description}
                </p>
            )}
            <dl className="mt-auto grid grid-cols-3 gap-2 border-t border-border pt-3 text-sm">
                {counts.map(([label, value]) => (
                    <div key={label} className="min-w-0">
                        <dt className="truncate text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="font-semibold tabular-nums">
                            {n(value)}
                        </dd>
                    </div>
                ))}
            </dl>
            {row.branches.length > 0 && (
                <p className="text-xs text-muted-foreground">
                    {t('academics.taughtIn')}:{' '}
                    <bdi>{row.branches.join(', ')}</bdi>
                </p>
            )}
        </li>
    );
}

function DepartmentDialog({
    department,
    onClose,
}: {
    department: Department | null;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        name: department?.name ?? '',
        name_ur: department?.name_ur ?? '',
        name_ar: department?.name_ar ?? '',
        code: department?.code ?? '',
        description: department?.description ?? '',
        sort_order: String(department?.sort_order ?? 0),
        is_active: department?.is_active ?? true,
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));
    const words = (
        key: 'name' | 'name_ur' | 'name_ar' | 'code',
        label: string,
        max: number,
        dir?: 'ltr' | 'rtl',
    ) => (
        <Field label={label} error={errors[key]}>
            <input
                required={key === 'name' || key === 'code'}
                maxLength={max}
                dir={dir}
                className={inputClass}
                aria-invalid={Boolean(errors[key])}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );

    return (
        <FormDialog
            title={t(
                department
                    ? 'academics.editDepartment'
                    : 'academics.addDepartment',
            )}
            text={t('academics.departmentFormHint')}
            onClose={onClose}
            onSubmit={() =>
                department
                    ? router.patch(
                          update.url(department.id),
                          form,
                          options(onClose),
                      )
                    : router.post(store.url(), form, options(onClose))
            }
        >
            <div className="grid gap-3 sm:grid-cols-2">
                {words('name', t('academics.name'), 100)}
                {words('code', t('academics.code'), 40, 'ltr')}
                {words('name_ur', t('academics.nameUrdu'), 150, 'rtl')}
                {words('name_ar', t('academics.nameArabic'), 150, 'rtl')}
                <Field
                    label={t('academics.order')}
                    hint={t('academics.orderHint')}
                    error={errors.sort_order}
                >
                    <input
                        type="number"
                        min={0}
                        max={65000}
                        className={inputClass}
                        value={form.sort_order}
                        onChange={(event) =>
                            set({ sort_order: event.target.value })
                        }
                    />
                </Field>
            </div>
            <Field
                label={t('academics.description')}
                error={errors.description}
            >
                <textarea
                    maxLength={2000}
                    className={`${inputClass} h-20 py-2`}
                    value={form.description}
                    onChange={(event) =>
                        set({ description: event.target.value })
                    }
                />
            </Field>
            <Check
                label={t('academics.departmentActive')}
                hint={t('academics.departmentActiveHint')}
                checked={form.is_active}
                error={errors.is_active}
                onChange={(is_active) => set({ is_active })}
            />
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
