import { Pencil, Plus, Trash2 } from 'lucide-react';
import { use, useState, type FormEvent } from 'react';
import {
    destroy as destroyItem,
    store as storeItem,
    update as updateItem,
} from '@/actions/App/Http/Controllers/Admin/AdmissionSettingsController';
import { MoreFields, useQuestion } from '@/components/academics/form';
import { isolate } from '@/components/admissions/isolate';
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
import { Check, megabytes, SettingsPage, SizeSelect, useSend } from './shared';

export type CatalogKey =
    | 'departments'
    | 'tajweed-levels'
    | 'blood-groups'
    | 'provinces'
    | 'districts'
    | 'cities'
    | 'document-types';

export interface CatalogItem {
    id: number;
    name: string;
    /** The name in the reader's language. */
    label: string;
    name_ur: string | null;
    name_ar: string | null;
    code: string;
    description?: string | null;
    province_id?: number | null;
    district_id?: number | null;
    allowed_mimes?: string[];
    max_size_kb?: number;
    is_required?: boolean;
    is_active: boolean;
    sort_order: number;
}

type Lists = Record<CatalogKey, CatalogItem[]>;

const NAMES: Record<CatalogKey, TranslationKey> = {
    departments: 'admissionSettings.departments',
    'tajweed-levels': 'admissionSettings.tajweedLevels',
    'blood-groups': 'admissionSettings.bloodGroups',
    provinces: 'admissionSettings.provinces',
    districts: 'admissionSettings.districts',
    cities: 'admissionSettings.cities',
    'document-types': 'admissionSetup.tab.documents',
};

/** A list whose entries belong to an entry of another list. */
const PARENTS: Partial<
    Record<
        CatalogKey,
        {
            list: CatalogKey;
            key: 'province_id' | 'district_id';
            label: TranslationKey;
            missing: TranslationKey;
        }
    >
> = {
    districts: {
        list: 'provinces',
        key: 'province_id',
        label: 'studentProfile.province',
        missing: 'admissionSetup.provinceFirst',
    },
    cities: {
        list: 'districts',
        key: 'district_id',
        label: 'admission.form.copy.district',
        missing: 'admissionSetup.districtFirst',
    },
};

const KINDS = ['jpg', 'jpeg', 'png', 'pdf'];
/** Longer lists get a search. */
const MANY = 8;

/** Departments, places and papers: the lists that the form chooses from. */
export function Catalogs({
    catalogs,
    keys,
}: {
    catalogs: Lists;
    /** The lists shown here. One list needs no tabs. */
    keys: CatalogKey[];
}) {
    const { t, n } = useI18n();
    const { canEdit } = use(SettingsPage);
    const [list, setList] = useState<CatalogKey>(keys[0]);
    const [editing, setEditing] = useState<CatalogItem | 'new' | null>(null);
    const [words, setWords] = useState('');
    const { ask, dialog } = useQuestion();

    const items = catalogs[list];
    const name = t(NAMES[list]);
    const parent = PARENTS[list];
    const parents = parent ? catalogs[parent.list] : [];
    const blocked = parent !== undefined && parents.length === 0;
    const parentOf = (item: CatalogItem) =>
        parent && parents.find((one) => one.id === item[parent.key])?.label;
    const wanted = words.trim().toLowerCase();
    const shown = items.filter((item) =>
        [item.name, item.label, item.name_ur, item.name_ar, parentOf(item)]
            .join(' ')
            .toLowerCase()
            .includes(wanted),
    );

    return (
        <div className="grid gap-4">
            {keys.length > 1 && (
                <div
                    role="group"
                    aria-label={t(
                        'admissionSettings.admissionSettingCategories',
                    )}
                    className="flex flex-wrap gap-2"
                >
                    {keys.map((key) => (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={key === list}
                            onClick={() => {
                                setList(key);
                                setWords('');
                            }}
                            className={`inline-flex min-h-10 items-center gap-2 rounded-full border px-3.5 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring/40 ${key === list ? 'border-brand bg-brand text-white' : 'border-border bg-card hover:bg-subtle'}`}
                        >
                            {t(NAMES[key])}
                            <span
                                className={`rounded-full px-1.5 text-xs tabular-nums ${key === list ? 'bg-white/20' : 'bg-subtle'}`}
                            >
                                {n(catalogs[key].length)}
                            </span>
                        </button>
                    ))}
                </div>
            )}

            <section className={cardClass}>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h3 className="text-lg font-semibold">{name}</h3>
                    {canEdit && !blocked && (
                        <Button onClick={() => setEditing('new')}>
                            <Plus aria-hidden="true" />
                            {t('admissionSettings.addSetting')}
                            <span className="sr-only">: {name}</span>
                        </Button>
                    )}
                </div>
                {items.length > MANY && (
                    <input
                        type="search"
                        aria-label={t('academics.searchIn', { name })}
                        placeholder={t('academics.searchIn', { name })}
                        className={`${inputClass} mt-3`}
                        value={words}
                        onChange={(event) => setWords(event.target.value)}
                    />
                )}
                {shown.length === 0 ? (
                    <p className="py-8 text-center text-sm text-muted-foreground">
                        {items.length > 0
                            ? t('classwork.noMatches')
                            : blocked && parent
                              ? t(parent.missing)
                              : t('admissionSettings.noSettingsInThisCategory')}
                    </p>
                ) : (
                    <ul className="mt-3 divide-y divide-border border-t border-border">
                        {shown.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-center gap-3 py-2.5 last:pb-0"
                            >
                                <div
                                    className={`min-w-0 flex-1 ${item.is_active ? '' : 'opacity-70'}`}
                                >
                                    <p className="flex flex-wrap items-center gap-x-2 gap-y-1 font-medium">
                                        <bdi className="break-words">
                                            {item.label}
                                        </bdi>
                                        {list === 'document-types' &&
                                            item.is_required && (
                                                <Pill tone="info">
                                                    {t(
                                                        'admissionSetup.required',
                                                    )}
                                                </Pill>
                                            )}
                                        {!item.is_active && (
                                            <Pill tone="quiet">
                                                {t('admissionSetup.notOffered')}
                                            </Pill>
                                        )}
                                    </p>
                                    <Details
                                        item={item}
                                        papers={list === 'document-types'}
                                        parent={parentOf(item)}
                                    />
                                </div>
                                {canEdit && (
                                    <div className="flex shrink-0 gap-1">
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            className="size-10"
                                            aria-label={t('common.editName', {
                                                name: item.label,
                                            })}
                                            onClick={() => setEditing(item)}
                                        >
                                            <Pencil aria-hidden="true" />
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            className="size-10 text-danger-ink hover:bg-danger-soft hover:text-danger-ink"
                                            aria-label={t('common.deleteName', {
                                                name: item.label,
                                            })}
                                            onClick={() =>
                                                ask({
                                                    title: t(
                                                        'admissionSettings.deleteName',
                                                        { name: item.label },
                                                    ),
                                                    text: t(
                                                        'admissionSetup.deleteText',
                                                    ),
                                                    action: t(
                                                        'admissionSetup.remove',
                                                    ),
                                                    url: destroyItem.url({
                                                        catalog: list,
                                                        record: item.id,
                                                    }),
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
            </section>
            {editing && (
                <ItemDialog
                    list={list}
                    item={editing === 'new' ? null : editing}
                    parents={parents}
                    onClose={() => setEditing(null)}
                />
            )}
            {dialog}
        </div>
    );
}

/** The line under a name: where it belongs, or which files are taken. */
function Details({
    item,
    papers,
    parent,
}: {
    item: CatalogItem;
    papers: boolean;
    parent?: string;
}) {
    const { t, n, locale } = useI18n();
    // Someone who reads English also sees that the Urdu name is there.
    const parts = papers
        ? [
              (item.allowed_mimes ?? [])
                  .filter((kind) => kind !== 'jpeg')
                  .join(', ')
                  .toUpperCase(),
              t('admissionSetup.upTo', {
                  size: n(megabytes(item.max_size_kb ?? 5120)),
              }),
          ]
        : [parent, locale === 'en' ? item.name_ur : item.name];
    const text = parts
        .filter((part) => part && part !== item.label)
        .map(isolate)
        .join(' · ');

    return text === '' ? null : (
        <p className="text-sm text-muted-foreground">{text}</p>
    );
}

function ItemDialog({
    list,
    item,
    parents,
    onClose,
}: {
    list: CatalogKey;
    item: CatalogItem | null;
    parents: CatalogItem[];
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { processing, errors, send } = useSend();
    const parent = PARENTS[list];
    const papers = list === 'document-types';
    const [form, setForm] = useState({
        name: item?.name ?? '',
        name_ur: item?.name_ur ?? '',
        name_ar: item?.name_ar ?? '',
        code: item?.code ?? '',
        sort_order: item ? String(item.sort_order) : '',
        description: item?.description ?? '',
        parent: String((parent && item?.[parent.key]) ?? ''),
        allowed_mimes: item?.allowed_mimes ?? KINDS,
        max_size_kb: item?.max_size_kb ?? 5120,
        is_required: item?.is_required ?? false,
        is_active: item?.is_active ?? true,
    });
    const set = (change: Partial<typeof form>) =>
        setForm((now) => ({ ...now, ...change }));

    function submit(event: FormEvent) {
        event.preventDefault();
        const { parent: chosen, ...rest } = form;
        const data = { ...rest, ...(parent ? { [parent.key]: chosen } : {}) };
        if (item)
            send(
                'patch',
                updateItem.url({ catalog: list, record: item.id }),
                data,
                onClose,
            );
        else send('post', storeItem.url({ catalog: list }), data, onClose);
    }

    const text = (
        key: 'name' | 'name_ur' | 'name_ar' | 'code',
        label: TranslationKey,
        dir: 'ltr' | 'rtl',
        max: number,
        hint?: string,
    ) => (
        <Field
            label={t(label)}
            error={errors[key]}
            needed={key === 'name'}
            hint={hint}
        >
            <input
                required={key === 'name'}
                maxLength={max}
                dir={dir}
                className={`${inputClass} ${key === 'name_ur' ? 'h-13' : ''}`}
                style={
                    key === 'name_ur'
                        ? { fontFamily: "'Noto Nastaliq Urdu', serif" }
                        : undefined
                }
                aria-invalid={Boolean(errors[key])}
                value={form[key]}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </Field>
    );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {t(
                            item
                                ? 'admissionSettings.editSetting'
                                : 'admissionSettings.newSetting',
                        )}
                        {': '}
                        {t(NAMES[list])}
                    </DialogTitle>
                    <DialogDescription>
                        {t('admissionSetup.itemHint')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                    {text(
                        'name',
                        'admissionSettings.nameEnglish',
                        'ltr',
                        list === 'blood-groups' ? 10 : papers ? 120 : 100,
                    )}
                    {text('name_ur', 'admissionSettings.nameUrdu', 'rtl', 150)}
                    {parent && (
                        <Field
                            label={t(parent.label)}
                            error={errors[parent.key]}
                            needed
                            className="sm:col-span-2"
                        >
                            <select
                                required
                                className={inputClass}
                                aria-invalid={Boolean(errors[parent.key])}
                                value={form.parent}
                                onChange={(event) =>
                                    set({ parent: event.target.value })
                                }
                            >
                                <option value="">
                                    {t('admission.form.select')}
                                </option>
                                {parents.map((one) => (
                                    <option key={one.id} value={one.id}>
                                        {one.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    {list === 'departments' && (
                        <Field
                            label={t('platform.plans.about')}
                            error={errors.description}
                            className="sm:col-span-2"
                        >
                            <textarea
                                rows={3}
                                maxLength={2000}
                                dir="auto"
                                className={`${inputClass} h-auto py-2`}
                                aria-invalid={Boolean(errors.description)}
                                value={form.description}
                                onChange={(event) =>
                                    set({ description: event.target.value })
                                }
                            />
                        </Field>
                    )}
                    {papers && (
                        <>
                            <fieldset className="min-w-0">
                                <legend className="text-sm font-medium">
                                    {t('admissionSettings.allowedFileTypes')}
                                </legend>
                                <div className="flex flex-wrap gap-x-5">
                                    {/* JPG and JPEG are two names of one kind. */}
                                    {[['jpg', 'jpeg'], ['png'], ['pdf']].map(
                                        (kinds) => (
                                            <Check
                                                key={kinds[0]}
                                                label={kinds[0].toUpperCase()}
                                                checked={kinds.some((kind) =>
                                                    form.allowed_mimes.includes(
                                                        kind,
                                                    ),
                                                )}
                                                onChange={(on) =>
                                                    set({
                                                        allowed_mimes:
                                                            KINDS.filter(
                                                                (kind) =>
                                                                    kinds.includes(
                                                                        kind,
                                                                    )
                                                                        ? on
                                                                        : form.allowed_mimes.includes(
                                                                              kind,
                                                                          ),
                                                            ),
                                                    })
                                                }
                                            />
                                        ),
                                    )}
                                </div>
                                {errors.allowed_mimes && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {errors.allowed_mimes}
                                    </p>
                                )}
                            </fieldset>
                            <Field
                                label={t('admissionSetup.largestFile')}
                                error={errors.max_size_kb}
                            >
                                <SizeSelect
                                    value={form.max_size_kb}
                                    onChange={(max_size_kb) =>
                                        set({ max_size_kb })
                                    }
                                />
                            </Field>
                        </>
                    )}
                    <div className="sm:col-span-2">
                        {papers && (
                            <Check
                                label={t('admissionSettings.requiredDocument')}
                                hint={t('admissionSetup.requiredPaperHint')}
                                checked={form.is_required}
                                onChange={(is_required) => set({ is_required })}
                            />
                        )}
                        <Check
                            label={t('admissionSetup.offered')}
                            hint={t('admissionSetup.offeredHint')}
                            checked={form.is_active}
                            onChange={(is_active) => set({ is_active })}
                        />
                    </div>
                    <MoreFields
                        inside
                        title={t('admissionSetup.moreDetails')}
                        hint={t('admissionSetup.moreDetailsHint')}
                        refused={Boolean(
                            errors.name_ar || errors.code || errors.sort_order,
                        )}
                    >
                        {text(
                            'name_ar',
                            'admissionSettings.nameArabic',
                            'rtl',
                            150,
                        )}
                        {text(
                            'code',
                            'admissionSettings.code',
                            'ltr',
                            list === 'blood-groups'
                                ? 10
                                : list === 'provinces'
                                  ? 20
                                  : papers
                                    ? 50
                                    : 40,
                            t('admissionSetup.codeHint'),
                        )}
                        <Field
                            label={t('admissionSettings.displayOrder')}
                            error={errors.sort_order}
                            hint={t('admissionSetup.orderHint')}
                        >
                            <input
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={65535}
                                className={inputClass}
                                aria-invalid={Boolean(errors.sort_order)}
                                value={form.sort_order}
                                onChange={(event) =>
                                    set({ sort_order: event.target.value })
                                }
                            />
                        </Field>
                    </MoreFields>
                    <div className="sm:col-span-2">
                        <FormButtons
                            label={t('admissionSettings.saveSetting')}
                            processing={processing}
                            onCancel={onClose}
                        />
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
