import { Head, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    destroy as destroyAdmissionSetting,
    store as storeAdmissionSetting,
    update as updateAdmissionSetting,
} from '@/actions/App/Http/Controllers/Admin/AdmissionSettingsController';
import InputError from '@/components/input-error';
import { AcademicTabs } from '@/components/admin/academic-tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type CatalogKey =
    | 'departments'
    | 'tajweed-levels'
    | 'blood-groups'
    | 'provinces'
    | 'districts'
    | 'cities'
    | 'document-types';

interface CatalogItem {
    id: number;
    name: string;
    name_ur: string | null;
    code: string;
    description?: string | null;
    province_id?: number | null;
    district_id?: number | null;
    province?: { id: number; name: string };
    district?: { id: number; name: string; province_id: number };
    allowed_mimes?: string[];
    max_size_kb?: number;
    is_required?: boolean;
    is_active: boolean;
    sort_order: number;
}

interface Props {
    catalogs: Record<CatalogKey, CatalogItem[]>;
}

interface CatalogForm {
    name: string;
    name_ur: string;
    code: string;
    description: string;
    province_id: string;
    district_id: string;
    allowed_mimes: string[];
    max_size_kb: string;
    is_required: boolean;
    is_active: boolean;
    sort_order: string;
}

const catalogTabs: { key: CatalogKey; label: string }[] = [
    { key: 'departments', label: 'Departments' },
    { key: 'tajweed-levels', label: 'Tajweed levels' },
    { key: 'blood-groups', label: 'Blood groups' },
    { key: 'provinces', label: 'Provinces' },
    { key: 'districts', label: 'Districts' },
    { key: 'cities', label: 'Cities' },
    { key: 'document-types', label: 'Document types' },
];

const emptyForm = (): CatalogForm => ({
    name: '',
    name_ur: '',
    code: '',
    description: '',
    province_id: '',
    district_id: '',
    allowed_mimes: ['jpg', 'jpeg', 'png', 'pdf'],
    max_size_kb: '5120',
    is_required: false,
    is_active: true,
    sort_order: '0',
});

const inputClass =
    'h-10 w-full rounded-lg border border-input bg-transparent px-3 text-sm shadow-xs outline-none transition focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';
const textareaClass =
    'min-h-24 w-full rounded-lg border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none transition focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30';

function displayParent(item: CatalogItem, catalog: CatalogKey) {
    if (catalog === 'districts') return item.province?.name ?? '';
    if (catalog === 'cities') return item.district?.name ?? '';
    return '';
}

export default function AdmissionSettingsPage({ catalogs }: Props) {
    const [active, setActive] = useState<CatalogKey>('departments');
    const [editing, setEditing] = useState<CatalogItem | null>(null);
    const [formOpen, setFormOpen] = useState(false);
    const [form, setForm] = useState<CatalogForm>(emptyForm);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const items = catalogs[active] ?? [];
    const parentOptions =
        active === 'districts'
            ? catalogs.provinces
            : active === 'cities'
              ? catalogs.districts
              : [];

    function openForm(item: CatalogItem | null = null) {
        setEditing(item);
        setErrors({});
        setForm(
            item
                ? {
                      ...emptyForm(),
                      name: item.name,
                      name_ur: item.name_ur ?? '',
                      code: item.code,
                      description: item.description ?? '',
                      province_id: String(item.province_id ?? ''),
                      district_id: String(item.district_id ?? ''),
                      allowed_mimes: item.allowed_mimes ?? [],
                      max_size_kb: String(item.max_size_kb ?? 5120),
                      is_required: item.is_required ?? false,
                      is_active: item.is_active,
                      sort_order: String(item.sort_order),
                  }
                : emptyForm(),
        );
        setFormOpen(true);
    }

    function updateForm<K extends keyof CatalogForm>(
        key: K,
        value: CatalogForm[K],
    ) {
        setForm((current) => ({ ...current, [key]: value }));
        setErrors((current) => ({ ...current, [key]: '' }));
    }

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setSaving(true);
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    editing ? 'Setting updated.' : 'Setting created.',
                );
                setFormOpen(false);
            },
            onError: (validationErrors: Record<string, string>) =>
                setErrors(validationErrors),
            onFinish: () => setSaving(false),
        };
        const payload = {
            ...form,
            sort_order: Number(form.sort_order),
            max_size_kb: Number(form.max_size_kb),
            province_id: form.province_id ? Number(form.province_id) : null,
            district_id: form.district_id ? Number(form.district_id) : null,
        };

        if (editing) {
            router.patch(
                updateAdmissionSetting.url({
                    catalog: active,
                    record: editing.id,
                }),
                payload,
                options,
            );
        } else {
            router.post(
                storeAdmissionSetting.url({ catalog: active }),
                payload,
                options,
            );
        }
    }

    function remove(item: CatalogItem) {
        if (!window.confirm(`Delete “${item.name}”?`)) return;

        router.delete(
            destroyAdmissionSetting.url({
                catalog: active,
                record: item.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Setting deleted.'),
                onError: () =>
                    toast.error(
                        'This setting is in use, or could not be deleted. Deactivate it instead.',
                    ),
            },
        );
    }

    return (
        <>
            <Head title="Admission settings" />
            <main className="min-h-[calc(100svh-72px)] bg-page px-3 py-5 sm:px-5 lg:px-7">
                <div className="mx-auto max-w-6xl space-y-5">
                    <AcademicTabs />
                    <header className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h1 className="text-xl font-bold text-foreground sm:text-2xl">
                                Admission settings
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                Manage admissions departments, education
                                options, locations, and required documents.
                            </p>
                        </div>
                        <Button
                            onClick={() => openForm()}
                            className="bg-brand text-white hover:bg-brand-hover"
                        >
                            <Plus className="size-4" aria-hidden="true" />
                            Add setting
                        </Button>
                    </header>

                    <nav
                        aria-label="Admission setting categories"
                        className="flex gap-1 overflow-x-auto rounded-xl border border-border bg-card p-1 shadow-xs"
                    >
                        {catalogTabs.map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => {
                                    setActive(tab.key);
                                    setFormOpen(false);
                                    setEditing(null);
                                }}
                                aria-current={
                                    active === tab.key ? 'page' : undefined
                                }
                                className={`shrink-0 rounded-lg px-3 py-2 text-sm font-semibold transition-colors ${
                                    active === tab.key
                                        ? 'bg-brand text-white shadow-sm'
                                        : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground'
                                }`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </nav>

                    {formOpen && (
                        <form
                            onSubmit={submit}
                            className="grid gap-4 rounded-2xl border border-border bg-card p-4 shadow-xs sm:grid-cols-2 sm:p-5"
                        >
                            <div className="flex items-center justify-between sm:col-span-2">
                                <h2 className="font-semibold text-foreground">
                                    {editing ? 'Edit setting' : 'New setting'}
                                </h2>
                                <button
                                    type="button"
                                    onClick={() => setFormOpen(false)}
                                    className="text-sm text-muted-foreground hover:text-foreground"
                                >
                                    Cancel
                                </button>
                            </div>
                            <label className="grid gap-1 text-sm font-medium text-foreground-secondary">
                                Name (English)
                                <Input
                                    value={form.name}
                                    onChange={(event) =>
                                        updateForm('name', event.target.value)
                                    }
                                    maxLength={120}
                                    required
                                />
                                <InputError message={errors.name} />
                            </label>
                            <label className="grid gap-1 text-sm font-medium text-foreground-secondary">
                                Name (Urdu)
                                <Input
                                    value={form.name_ur}
                                    onChange={(event) =>
                                        updateForm(
                                            'name_ur',
                                            event.target.value,
                                        )
                                    }
                                    dir="rtl"
                                    className="h-14 text-right leading-[2.1]"
                                    style={{
                                        fontFamily:
                                            "'Noto Nastaliq Urdu', serif",
                                    }}
                                    maxLength={180}
                                />
                                <InputError message={errors.name_ur} />
                            </label>
                            <label className="grid gap-1 text-sm font-medium text-foreground-secondary">
                                Code
                                <Input
                                    value={form.code}
                                    onChange={(event) =>
                                        updateForm('code', event.target.value)
                                    }
                                    maxLength={50}
                                    required
                                />
                                <InputError message={errors.code} />
                            </label>
                            <label className="grid gap-1 text-sm font-medium text-foreground-secondary">
                                Display order
                                <Input
                                    type="number"
                                    min="0"
                                    value={form.sort_order}
                                    onChange={(event) =>
                                        updateForm(
                                            'sort_order',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError message={errors.sort_order} />
                            </label>

                            {active === 'departments' && (
                                <label className="grid gap-1 text-sm font-medium text-foreground-secondary sm:col-span-2">
                                    Description
                                    <textarea
                                        value={form.description}
                                        onChange={(event) =>
                                            updateForm(
                                                'description',
                                                event.target.value,
                                            )
                                        }
                                        rows={3}
                                        maxLength={2000}
                                        className={textareaClass}
                                    />
                                    <InputError message={errors.description} />
                                </label>
                            )}

                            {(active === 'districts' ||
                                active === 'cities') && (
                                <label className="grid gap-1 text-sm font-medium text-foreground-secondary">
                                    {active === 'districts'
                                        ? 'Province'
                                        : 'District'}
                                    <select
                                        value={
                                            active === 'districts'
                                                ? form.province_id
                                                : form.district_id
                                        }
                                        onChange={(event) =>
                                            updateForm(
                                                active === 'districts'
                                                    ? 'province_id'
                                                    : 'district_id',
                                                event.target.value,
                                            )
                                        }
                                        className={inputClass}
                                        required
                                    >
                                        <option value="">Select</option>
                                        {parentOptions.map((option) => (
                                            <option
                                                key={option.id}
                                                value={option.id}
                                            >
                                                {option.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={
                                            errors[
                                                active === 'districts'
                                                    ? 'province_id'
                                                    : 'district_id'
                                            ]
                                        }
                                    />
                                </label>
                            )}

                            {active === 'document-types' && (
                                <>
                                    <div className="grid gap-2 text-sm text-foreground-secondary">
                                        Allowed file types
                                        <div className="flex flex-wrap gap-3">
                                            {['jpg', 'jpeg', 'png', 'pdf'].map(
                                                (mime) => (
                                                    <label
                                                        key={mime}
                                                        className="inline-flex items-center gap-2"
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            checked={form.allowed_mimes.includes(
                                                                mime,
                                                            )}
                                                            onChange={(event) =>
                                                                updateForm(
                                                                    'allowed_mimes',
                                                                    event.target
                                                                        .checked
                                                                        ? [
                                                                              ...form.allowed_mimes,
                                                                              mime,
                                                                          ]
                                                                        : form.allowed_mimes.filter(
                                                                              (
                                                                                  value,
                                                                              ) =>
                                                                                  value !==
                                                                                  mime,
                                                                          ),
                                                                )
                                                            }
                                                        />
                                                        {mime.toUpperCase()}
                                                    </label>
                                                ),
                                            )}
                                        </div>
                                        <InputError
                                            message={errors.allowed_mimes}
                                        />
                                    </div>
                                    <label className="grid gap-1 text-sm font-medium text-foreground-secondary">
                                        Maximum size (KB)
                                        <Input
                                            type="number"
                                            min="1"
                                            max="20480"
                                            value={form.max_size_kb}
                                            onChange={(event) =>
                                                updateForm(
                                                    'max_size_kb',
                                                    event.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={errors.max_size_kb}
                                        />
                                    </label>
                                    <label className="flex items-center gap-2 text-sm text-foreground-secondary">
                                        <input
                                            type="checkbox"
                                            checked={form.is_required}
                                            onChange={(event) =>
                                                updateForm(
                                                    'is_required',
                                                    event.target.checked,
                                                )
                                            }
                                        />
                                        Required document
                                    </label>
                                </>
                            )}

                            <label className="flex items-center gap-2 text-sm text-foreground-secondary">
                                <input
                                    type="checkbox"
                                    checked={form.is_active}
                                    onChange={(event) =>
                                        updateForm(
                                            'is_active',
                                            event.target.checked,
                                        )
                                    }
                                />
                                Active
                            </label>
                            <div className="flex justify-end gap-2 sm:col-span-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setFormOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={saving}
                                    className="bg-brand text-white hover:bg-brand-hover"
                                >
                                    {saving ? 'Saving…' : 'Save setting'}
                                </Button>
                            </div>
                        </form>
                    )}

                    <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-xs">
                        {items.length === 0 ? (
                            <p className="p-8 text-center text-sm text-muted-foreground">
                                No settings in this category yet.
                            </p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {items.map((item) => (
                                    <li
                                        key={item.id}
                                        className="flex flex-wrap items-center gap-3 px-4 py-3 sm:px-5"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium text-foreground">
                                                {item.name}
                                                {item.name_ur && (
                                                    <span
                                                        className="ms-2 text-sm text-muted-foreground"
                                                        dir="rtl"
                                                        style={{
                                                            fontFamily:
                                                                "'Noto Nastaliq Urdu', serif",
                                                        }}
                                                    >
                                                        {item.name_ur}
                                                    </span>
                                                )}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {item.code}
                                                {displayParent(item, active) &&
                                                    ` · ${displayParent(item, active)}`}
                                                {active === 'document-types' &&
                                                    ` · ${item.max_size_kb} KB`}
                                            </p>
                                        </div>
                                        <span
                                            className={`rounded-full px-2.5 py-1 text-xs font-semibold ${
                                                item.is_active
                                                    ? 'bg-success-soft text-success-ink'
                                                    : 'bg-muted text-muted-foreground'
                                            }`}
                                        >
                                            {item.is_active
                                                ? 'Active'
                                                : 'Inactive'}
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() => openForm(item)}
                                            aria-label={`Edit ${item.name}`}
                                            className="flex size-9 items-center justify-center rounded-lg text-foreground-tertiary hover:bg-subtle hover:text-foreground"
                                        >
                                            <Pencil
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => remove(item)}
                                            aria-label={`Delete ${item.name}`}
                                            className="flex size-9 items-center justify-center rounded-lg text-danger-ink hover:bg-danger-soft"
                                        >
                                            <Trash2
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </main>
        </>
    );
}
