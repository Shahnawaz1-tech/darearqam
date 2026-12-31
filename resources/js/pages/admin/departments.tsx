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
import { inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill, Table } from '@/components/finance/shared';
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
    const { t, n } = useI18n();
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
                <Table
                    label={t('academics.departments')}
                    rows={departments}
                    tableOnly
                    faded={(row) => !row.is_active}
                    columns={[
                        { label: t('academics.name'), main: true, cell: (row) => (
                            <Link href={classes.url({ query: { department_id: row.id } })} className={linkClass}>
                                <bdi>{row.label}</bdi>
                            </Link>
                        ) },
                        { label: t('academics.code'), cell: (row) => <bdi dir="ltr">{row.code}</bdi> },
                        { label: t('academics.statusLabel'), cell: (row) => (
                            <Pill tone={row.is_active ? 'info' : 'wait'}>
                                {t(row.is_active ? 'academics.status.active' : 'academics.status.inactive')}
                            </Pill>
                        ) },
                        { label: t('nav.classes'), cell: (row) => n(row.classes) },
                        { label: t('nav.subjects'), cell: (row) => n(row.subjects) },
                        { label: t('nav.students'), cell: (row) => n(row.students) },
                        { label: t('academics.taughtIn'), cell: (row) => row.branches.join(', ') || '—' },
                    ]}
                    actions={(row) => (
                        <RowMenu name={row.label} items={[
                            { label: t('academics.showClasses'), icon: School, href: classes.url({ query: { department_id: row.id } }) },
                            canManage && { label: t('admission.form.edit'), icon: Pencil, onSelect: () => setEditing(row) },
                            canManage && row.classes === 0 && {
                                label: t('classwork.delete'), icon: Trash2, destructive: true,
                                onSelect: () => ask({
                                    title: t('classwork.delete'),
                                    text: t('academics.deleteText', { name: isolate(row.label) }),
                                    action: t('classwork.delete'), url: destroy.url(row.id),
                                    method: 'delete', destructive: true,
                                }),
                            },
                        ]} />
                    )}
                />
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
