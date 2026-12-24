import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ExternalLink,
    Loader2,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import type { Website } from '@/components/admin/website-switch';
import { WebsiteSwitch } from '@/components/admin/website-switch';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type Localized = { ur: string; en: string; ar: string };
type Kind =
    | 'i18n'
    | 'i18n_long'
    | 'string'
    | 'long'
    | 'number'
    | 'url'
    | 'bool'
    | 'select'
    | 'datetime'
    | 'image'
    | 'file';
type Field = {
    key: string;
    label: string;
    kind: Kind;
    required?: boolean;
    options?: string[];
};
type ContentType = { label: string; fields: Field[] };
type Entry = Record<string, unknown> & {
    id: number;
    title: Localized;
    image_url?: string | null;
    is_published?: boolean;
    has_file?: boolean;
};
type NavChild = { label: Localized; url: string };
type NavItem = NavChild & { children: NavChild[] };
/* eslint-disable @typescript-eslint/no-explicit-any -- settings is a nested document edited by path */
type Settings = Record<string, any> & {
    nav: NavItem[];
    sections: { key: string; enabled: boolean }[];
};

type Props = {
    tab: string;
    q: string;
    types: Record<string, ContentType>;
    entries: {
        data: Entry[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    } | null;
    settings: Settings;
    website: Website;
};

const LANGS = [
    { key: 'ur', label: 'اردو', dir: 'rtl' },
    { key: 'en', label: 'English', dir: 'ltr' },
    { key: 'ar', label: 'العربية', dir: 'rtl' },
] as const;

const BLANK: Localized = { ur: '', en: '', ar: '' };
const AREA =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring';
const CARD = 'rounded-2xl border border-border bg-card p-4 sm:p-5';
/** Stored codes for sections, icons and figures, and how to say them. */
const CODE_KEYS: Record<string, TranslationKey> = {
    hero: 'words.sectionHero', services: 'words.sectionServices', about: 'words.sectionAbout', stats: 'words.sectionStats',
    departments: 'words.sectionDepartments', news: 'words.sectionNews', questions: 'words.sectionQuestions',
    articles: 'words.sectionArticles', library: 'words.sectionLibrary', prayer: 'words.sectionPrayer',
    gallery: 'words.sectionGallery', results: 'words.sectionResults', achievers: 'words.sectionAchievers',
    app: 'words.sectionApp', contact: 'words.sectionContact',
    mosque: 'words.iconMosque', book: 'words.iconBook', graduation: 'words.iconGraduation', form: 'words.iconForm',
    phone: 'words.iconPhone', users: 'words.iconUsers', star: 'words.iconStar',
    manual: 'words.sourceManual', students: 'words.sourceStudents', teachers: 'words.sourceTeachers',
    classes: 'words.sourceClasses', branches: 'words.sourceBranches', years: 'words.sourceYears',
    general: 'madrasa.category.general', admission: 'madrasa.category.admission', event: 'madrasa.category.event',
    urgent: 'madrasa.category.urgent', exam: 'madrasa.category.exam', holiday: 'madrasa.category.holiday',
    fee: 'madrasa.category.fee', quran: 'madrasa.category.quran', hadith: 'madrasa.category.hadith',
    fiqh: 'madrasa.category.fiqh', education: 'madrasa.category.education', character: 'madrasa.category.character',
    history: 'madrasa.category.history', research: 'madrasa.category.research', campus: 'madrasa.category.campus',
    events: 'madrasa.category.events', convocation: 'madrasa.category.convocation', programs: 'madrasa.category.programs',
};

function usePretty() {
    const { t } = useI18n();

    return (value: string) =>
        CODE_KEYS[value] ? t(CODE_KEYS[value]) : value.charAt(0).toUpperCase() + value.slice(1).replace(/_/g, ' ');
}

function LocalizedInput({
    label,
    value,
    onChange,
    long,
    errors = {},
    name,
}: {
    label: string;
    value: Localized | undefined;
    onChange: (value: Localized) => void;
    long?: boolean;
    errors?: Record<string, string>;
    name: string;
}) {
    const current = { ...BLANK, ...value };

    return (
        <fieldset className="space-y-2">
            <legend className="text-sm font-medium">{label}</legend>
            <div className={`grid gap-2 ${long ? '' : 'sm:grid-cols-3'}`}>
                {LANGS.map((lang) => {
                    const props = {
                        dir: lang.dir,
                        lang: lang.key,
                        'aria-label': `${label} (${lang.label})`,
                        placeholder: lang.label,
                        value: current[lang.key] ?? '',
                        onChange: (e: { target: { value: string } }) =>
                            onChange({
                                ...current,
                                [lang.key]: e.target.value,
                            }),
                    };

                    return (
                        <div key={lang.key}>
                            {long ? (
                                <textarea
                                    rows={4}
                                    className={AREA}
                                    {...props}
                                />
                            ) : (
                                <Input {...props} />
                            )}
                            <InputError
                                message={errors[`${name}.${lang.key}`]}
                            />
                        </div>
                    );
                })}
            </div>
            <InputError message={errors[name]} />
        </fieldset>
    );
}

function Check({
    label,
    checked,
    onChange,
}: {
    label: string;
    checked: boolean;
    onChange: (value: boolean) => void;
}) {
    return (
        <label className="flex items-center gap-2 text-sm">
            <Checkbox
                checked={checked}
                onCheckedChange={(value) => onChange(value === true)}
            />
            {label}
        </label>
    );
}

function EntryForm({
    type,
    definition,
    entry,
    close,
}: {
    type: string;
    definition: ContentType;
    entry: Entry | null;
    close: () => void;
}) {
    const pretty = usePretty();
    const { t } = useI18n();
    const initial: Record<string, any> = {};
    for (const field of definition.fields) {
        const value = entry?.[field.key];
        initial[field.key] =
            field.kind === 'image' || field.kind === 'file'
                ? null
                : field.kind === 'i18n' || field.kind === 'i18n_long'
                  ? { ...BLANK, ...(value as Localized | undefined) }
                  : field.kind === 'bool'
                    ? Boolean(value)
                    : field.kind === 'select'
                      ? (value ?? (field.required ? field.options?.[0] : ''))
                      : (value ?? '');
    }
    const form = useForm<Record<string, any>>(initial);
    const errors = form.errors as Record<string, string>;
    const set = (key: string, value: unknown) =>
        form.setData((current: Record<string, any>) => ({
            ...current,
            [key]: value,
        }));

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(
            entry
                ? `/admin/homepage/entries/${type}/${entry.id}`
                : `/admin/homepage/entries/${type}`,
            {
                preserveScroll: true,
                onSuccess: close,
            },
        );
    }

    return (
        <form onSubmit={submit} className="space-y-4">
            {definition.fields.map((field) => {
                const id = `entry-${field.key}`;
                const value = form.data[field.key];
                if (field.kind === 'i18n' || field.kind === 'i18n_long') {
                    return (
                        <LocalizedInput
                            key={field.key}
                            name={field.key}
                            label={field.label}
                            long={field.kind === 'i18n_long'}
                            value={value}
                            onChange={(v) => set(field.key, v)}
                            errors={errors}
                        />
                    );
                }
                if (field.kind === 'bool') {
                    return (
                        <Check
                            key={field.key}
                            label={field.label}
                            checked={value}
                            onChange={(v) => set(field.key, v)}
                        />
                    );
                }

                return (
                    <div key={field.key} className="space-y-1">
                        <Label htmlFor={id}>{field.label}</Label>
                        {field.kind === 'select' ? (
                            <select
                                id={id}
                                value={value}
                                onChange={(e) => set(field.key, e.target.value)}
                                className={AREA}
                            >
                                {!field.required && <option value="">—</option>}
                                {field.options?.map((option) => (
                                    <option key={option} value={option}>
                                        {pretty(option)}
                                    </option>
                                ))}
                            </select>
                        ) : field.kind === 'image' || field.kind === 'file' ? (
                            <>
                                {field.kind === 'image' && entry?.image_url && (
                                    <img
                                        src={entry.image_url}
                                        alt={t('admission.form.current')}
                                        className="h-24 rounded-md object-cover"
                                    />
                                )}
                                {field.kind === 'file' && entry?.has_file && (
                                    <p className="text-xs text-muted-foreground">
                                        {t('homepage.aPdfIsUploadedChoose')}
                                    </p>
                                )}
                                <Input
                                    id={id}
                                    type="file"
                                    accept={
                                        field.kind === 'image'
                                            ? 'image/jpeg,image/png,image/webp'
                                            : 'application/pdf'
                                    }
                                    onChange={(e) =>
                                        set(
                                            field.key,
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                            </>
                        ) : (
                            <Input
                                id={id}
                                type={
                                    field.kind === 'number'
                                        ? 'number'
                                        : field.kind === 'datetime'
                                          ? type === 'news'
                                              ? 'date'
                                              : 'datetime-local'
                                          : 'text'
                                }
                                dir={field.kind === 'url' ? 'ltr' : undefined}
                                placeholder={
                                    field.kind === 'url'
                                        ? '/madrasa/page/about or https://…'
                                        : undefined
                                }
                                min={field.kind === 'number' ? 0 : undefined}
                                value={value}
                                onChange={(e) => set(field.key, e.target.value)}
                            />
                        )}
                        <InputError message={errors[field.key]} />
                    </div>
                );
            })}
            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={close}>
                    {t('admission.form.copy.cancel')}
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing && (
                        <Loader2 className="size-4 animate-spin" />
                    )}{t('exams.save')}
                </Button>
            </div>
        </form>
    );
}

function EntryList({
    type,
    definition,
    entries,
    q,
}: {
    type: string;
    definition: ContentType;
    entries: NonNullable<Props['entries']>;
    q: string;
}) {
    const { t } = useI18n();
    const [editing, setEditing] = useState<Entry | 'new' | null>(null);
    const [term, setTerm] = useState(q);

    function remove(entry: Entry) {
        if (
            window.confirm(
                t('homepage.deleteThisCannotBeUndoneValue', { value: entry.title.ur || entry.title.en || entry.title.ar }),
            )
        ) {
            router.delete(`/admin/homepage/entries/${type}/${entry.id}`, {
                preserveScroll: true,
            });
        }
    }

    return (
        <section className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(
                            '/admin/homepage',
                            { tab: type, ...(term ? { q: term } : {}) },
                            { preserveState: true },
                        );
                    }}
                    className="flex gap-2"
                >
                    <Input
                        value={term}
                        onChange={(e) => setTerm(e.target.value)}
                        aria-label={t('scanner.search')}
                        placeholder={t('scanner.search')}
                    />
                    <Button type="submit" variant="outline">
                        {t('scanner.search')}
                    </Button>
                </form>
                <Button onClick={() => setEditing('new')}>
                    <Plus className="size-4" /> {' '}{t('homepage.add')}
                </Button>
            </div>

            {entries.data.length === 0 ? (
                <p
                    className={`${CARD} border-dashed py-12 text-center text-muted-foreground`}
                >
                    {t('homepage.nothingHereYetUseAdd')}
                </p>
            ) : (
                <ul className="space-y-2">
                    {entries.data.map((entry) => (
                        <li
                            key={entry.id}
                            className={`${CARD} flex items-center gap-3`}
                        >
                            {entry.image_url && (
                                <img
                                    src={entry.image_url}
                                    alt=""
                                    className="size-14 shrink-0 rounded-md object-cover"
                                />
                            )}
                            <div className="min-w-0 flex-1">
                                <p className="truncate font-medium">
                                    {entry.title.ur ||
                                        entry.title.en ||
                                        entry.title.ar}
                                </p>
                                <span
                                    className={`rounded-full px-2 py-0.5 text-xs ${entry.is_published ? 'bg-success-soft text-success-ink' : 'bg-warning-soft text-warning-ink'}`}
                                >
                                    {entry.is_published ? t('rules.status.published') : t('rules.status.draft')}
                                </span>
                            </div>
                            <Button
                                variant="outline"
                                size="icon"
                                aria-label={t('admission.form.edit')}
                                onClick={() => setEditing(entry)}
                            >
                                <Pencil className="size-4" />
                            </Button>
                            <Button
                                variant="outline"
                                size="icon"
                                aria-label={t('branches.delete')}
                                onClick={() => remove(entry)}
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            {entries.links.length > 3 && (
                <nav
                    aria-label={t('userApprovals.pagination')}
                    className="flex flex-wrap justify-center gap-2"
                >
                    {entries.links.map((link, i) => (
                        <Link
                            key={i}
                            href={link.url ?? '#'}
                            preserveScroll
                            className={`rounded-lg border px-3 py-1.5 text-sm ${link.active ? 'bg-brand text-white' : 'border-border bg-card'} ${link.url ? '' : 'pointer-events-none opacity-40'}`}
                        >
                            {link.label
                                .replace('&laquo;', '«')
                                .replace('&raquo;', '»')}
                        </Link>
                    ))}
                </nav>
            )}

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editing === 'new' ? t('homepage.add') : t('admission.form.edit')} —{' '}
                            {definition.label}
                        </DialogTitle>
                        <DialogDescription>
                            {t('homepage.writeAtLeastOneLanguage')}
                        </DialogDescription>
                    </DialogHeader>
                    {editing !== null && (
                        <EntryForm
                            type={type}
                            definition={definition}
                            entry={editing === 'new' ? null : editing}
                            close={() => setEditing(null)}
                        />
                    )}
                </DialogContent>
            </Dialog>
        </section>
    );
}

function ImageSlot({
    slot,
    label,
    path,
}: {
    slot: string;
    label: string;
    path: string | null;
}) {
    const { t } = useI18n();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const send = (data: Record<string, File | boolean>) =>
        router.post(`/admin/homepage/settings/images/${slot}`, data, {
            preserveScroll: true,
            preserveState: true,
            forceFormData: true,
            onStart: () => {
                setBusy(true);
                setError('');
            },
            onError: (errors) => setError(Object.values(errors)[0] ?? ''),
            onFinish: () => setBusy(false),
        });

    return (
        <div className="space-y-2">
            <Label htmlFor={`slot-${slot}`}>{label}</Label>
            {path && (
                <img
                    src={`/storage/${path}`}
                    alt={label}
                    className="h-32 rounded-md object-cover"
                />
            )}
            <div className="flex flex-wrap gap-2">
                <Input
                    id={`slot-${slot}`}
                    type="file"
                    disabled={busy}
                    accept="image/jpeg,image/png,image/webp"
                    className="max-w-xs"
                    onChange={(e) =>
                        e.target.files?.[0] &&
                        send({ image: e.target.files[0] })
                    }
                />
                {path && (
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        onClick={() => send({ remove: true })}
                    >
                        {t('admission.form.remove')}
                    </Button>
                )}
            </div>
            <InputError message={error} />
        </div>
    );
}

function Group({ title, children }: { title: string; children: ReactNode }) {
    return (
        <details className={CARD}>
            <summary className="cursor-pointer font-semibold">{title}</summary>
            <div className="mt-4 space-y-4">{children}</div>
        </details>
    );
}

function move<T>(list: T[], index: number, by: number): T[] {
    const next = [...list];
    const target = index + by;
    if (target >= 0 && target < next.length)
        [next[index], next[target]] = [next[target], next[index]];

    return next;
}

function Order({
    index,
    count,
    onMove,
}: {
    index: number;
    count: number;
    onMove: (by: number) => void;
}) {
    const { t } = useI18n();
    return (
        <>
            <Button
                type="button"
                size="icon"
                variant="ghost"
                aria-label={t('rules.moveUp')}
                disabled={index === 0}
                onClick={() => onMove(-1)}
            >
                <ArrowUp className="size-4" />
            </Button>
            <Button
                type="button"
                size="icon"
                variant="ghost"
                aria-label={t('rules.moveDown')}
                disabled={index === count - 1}
                onClick={() => onMove(1)}
            >
                <ArrowDown className="size-4" />
            </Button>
        </>
    );
}

function SettingsForm({ settings }: { settings: Settings }) {
    const pretty = usePretty();
    const { t } = useI18n();
    const form = useForm<Settings>(settings);
    const data = form.data;
    const errors = form.errors as Record<string, string>;

    const set = (group: string, key: string, value: unknown) =>
        form.setData((d) => ({ ...d, [group]: { ...d[group], [key]: value } }));
    const setNav = (nav: NavItem[]) => form.setData((d) => ({ ...d, nav }));
    const setSections = (sections: Settings['sections']) =>
        form.setData((d) => ({ ...d, sections }));

    const text = (
        group: string,
        key: string,
        label: string,
        type = 'text',
        placeholder = '',
    ) => (
        <div className="space-y-1">
            <Label htmlFor={`${group}-${key}`}>{label}</Label>
            <Input
                id={`${group}-${key}`}
                type={type}
                step="any"
                dir="ltr"
                placeholder={placeholder}
                value={data[group][key] ?? ''}
                onChange={(e) => set(group, key, e.target.value)}
            />
            <InputError message={errors[`${group}.${key}`]} />
        </div>
    );
    const i18n = (group: string, key: string, label: string, long = false) => (
        <LocalizedInput
            name={`${group}.${key}`}
            label={label}
            long={long}
            value={data[group][key]}
            onChange={(v) => set(group, key, v)}
            errors={errors}
        />
    );
    const choose = (
        group: string,
        key: string,
        label: string,
        options: [string | number, string][],
    ) => (
        <div className="space-y-1">
            <Label htmlFor={`${group}-${key}`}>{label}</Label>
            <select
                id={`${group}-${key}`}
                className={AREA}
                value={data[group][key]}
                onChange={(e) => set(group, key, e.target.value)}
            >
                {options.map(([value, name]) => (
                    <option key={value} value={value}>
                        {name}
                    </option>
                ))}
            </select>
            <InputError message={errors[`${group}.${key}`]} />
        </div>
    );

    function submit(event: FormEvent) {
        event.preventDefault();
        form.put('/admin/homepage/settings', { preserveScroll: true });
    }

    return (
        <form onSubmit={submit} className="space-y-3">
            {Object.keys(errors).length > 0 && (
                <p
                    role="alert"
                    className="rounded-lg bg-danger-soft p-3 text-sm text-danger-ink"
                >
                    {t('homepage.notSavedValue', { value: Object.values(errors)[0] })}
                </p>
            )}
            <Group title={t('homepage.identityAndAnnouncement')}>
                <p className="text-xs text-muted-foreground">
                    {t('homepage.theLogoComesFromSettings')}
                </p>
                {i18n('identity', 'name', t('homepage.institutionName'))}
                {i18n('identity', 'tagline', t('homepage.tagline'))}
                {i18n('identity', 'intro', t('homepage.shortIntroduction'), true)}
                <Check
                    label={t('homepage.showAnnouncementInTheTop')}
                    checked={data.announcement.enabled}
                    onChange={(v) => set('announcement', 'enabled', v)}
                />
                {i18n('announcement', 'text', t('homepage.announcement'))}
                {text('announcement', 'url', t('homepage.announcementLink'))}
            </Group>

            <Group title={t('homepage.sectionsShowHideAndReorder')}>
                <ul className="space-y-1">
                    {data.sections.map((section, i) => (
                        <li
                            key={section.key}
                            className="flex items-center gap-2"
                        >
                            <div className="flex-1">
                                <Check
                                    label={pretty(section.key)}
                                    checked={section.enabled}
                                    onChange={(v) =>
                                        setSections(
                                            data.sections.map((s, k) =>
                                                k === i
                                                    ? { ...s, enabled: v }
                                                    : s,
                                            ),
                                        )
                                    }
                                />
                            </div>
                            <Order
                                index={i}
                                count={data.sections.length}
                                onMove={(by) =>
                                    setSections(move(data.sections, i, by))
                                }
                            />
                        </li>
                    ))}
                </ul>
                <p className="text-xs text-muted-foreground">
                    {t('homepage.aSectionWithNoPublished')}
                </p>
            </Group>

            <Group title={t('homepage.aboutTheInstitutionAndFounder')}>
                {i18n('about', 'intro', t('homepage.introduction'), true)}
                {i18n('about', 'history', t('homepage.history'), true)}
                {i18n('about', 'mission', t('homepage.mission'), true)}
                {i18n('about', 'vision', t('homepage.vision'), true)}
                {i18n('about', 'founder', t('homepage.founderIntroduction'), true)}
                {text('about', 'established', t('homepage.establishedOn'), 'date')}
                <ImageSlot
                    slot="about"
                    label={t('homepage.campusPhotographSavesImmediately')}
                    path={settings.about.image_path}
                />
                <ImageSlot
                    slot="founder"
                    label={t('homepage.founderPhotographSavesImmediately')}
                    path={settings.about.founder_image_path}
                />
            </Group>

            <Group title={t('homepage.informationPages')}>
                {i18n('pages', 'admissions', t('homepage.admissions'), true)}
                {i18n('pages', 'academics', t('homepage.academicSystem'), true)}
                {i18n(
                    'pages',
                    'privacy',
                    t('homepage.privacyPolicy'),
                    true,
                )}
                {i18n(
                    'pages',
                    'terms',
                    t('homepage.terms'),
                    true,
                )}
            </Group>

            <Group title={t('homepage.contactAndSocialMedia')}>
                {i18n('contact', 'address', t('homepage.address'))}
                {i18n('contact', 'hours', t('homepage.officeHours'))}
                <div className="grid gap-4 sm:grid-cols-3">
                    {text('contact', 'phone', t('homepage.phone'))}
                    {text(
                        'contact',
                        'whatsapp',
                        t('homepage.whatsappWithCode'),
                    )}
                    {text('contact', 'email', t('homepage.email'), 'email')}
                </div>
                {text(
                    'contact',
                    'map_embed_url',
                    t('homepage.mapsLink'),
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    {[
                        'facebook',
                        'youtube',
                        'twitter',
                        'instagram',
                        'tiktok',
                    ].map((network) => (
                        <div key={network}>
                            {text(
                                'social',
                                network,
                                pretty(network),
                                'url',
                                'https://',
                            )}
                        </div>
                    ))}
                </div>
            </Group>

            <Group title={t('homepage.navigationMenu')}>
                {data.nav.map((item, i) => {
                    const update = (next: Partial<NavItem>) =>
                        setNav(
                            data.nav.map((n, k) =>
                                k === i ? { ...n, ...next } : n,
                            ),
                        );
                    const children = item.children ?? [];

                    return (
                        <div
                            key={i}
                            className="space-y-3 rounded-xl border border-border p-3"
                        >
                            <LocalizedInput
                                name={`nav.${i}.label`}
                                label={t('homepage.menuItemValue', { value: i + 1 })}
                                value={item.label}
                                onChange={(label) => update({ label })}
                                errors={errors}
                            />
                            <div className="flex gap-1">
                                <Input
                                    dir="ltr"
                                    aria-label={t('homepage.link')}
                                    value={item.url}
                                    onChange={(e) =>
                                        update({ url: e.target.value })
                                    }
                                />
                                <Order
                                    index={i}
                                    count={data.nav.length}
                                    onMove={(by) =>
                                        setNav(move(data.nav, i, by))
                                    }
                                />
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={t('homepage.removeMenuItem')}
                                    onClick={() =>
                                        setNav(
                                            data.nav.filter((_, k) => k !== i),
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                            <InputError message={errors[`nav.${i}.url`]} />
                            {children.map((child, c) => {
                                const updateChild = (next: Partial<NavChild>) =>
                                    update({
                                        children: children.map((x, k) =>
                                            k === c ? { ...x, ...next } : x,
                                        ),
                                    });

                                return (
                                    <div
                                        key={c}
                                        className="space-y-2 border-s-2 border-border ps-3"
                                    >
                                        <LocalizedInput
                                            name={`nav.${i}.children.${c}.label`}
                                            label={t('homepage.dropdownItem')}
                                            value={child.label}
                                            onChange={(label) =>
                                                updateChild({ label })
                                            }
                                            errors={errors}
                                        />
                                        <div className="flex gap-1">
                                            <Input
                                                dir="ltr"
                                                aria-label={t('homepage.dropdownLink')}
                                                value={child.url}
                                                onChange={(e) =>
                                                    updateChild({
                                                        url: e.target.value,
                                                    })
                                                }
                                            />
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                aria-label={t('homepage.removeDropdownItem')}
                                                onClick={() =>
                                                    update({
                                                        children:
                                                            children.filter(
                                                                (_, k) =>
                                                                    k !== c,
                                                            ),
                                                    })
                                                }
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                        <InputError
                                            message={
                                                errors[
                                                    `nav.${i}.children.${c}.url`
                                                ]
                                            }
                                        />
                                    </div>
                                );
                            })}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    update({
                                        children: [
                                            ...children,
                                            { label: BLANK, url: '/madrasa' },
                                        ],
                                    })
                                }
                            >
                                {t('homepage.addDropdownItem')}
                            </Button>
                        </div>
                    );
                })}
                <Button
                    type="button"
                    variant="outline"
                    onClick={() =>
                        setNav([
                            ...data.nav,
                            { label: BLANK, url: '/madrasa', children: [] },
                        ])
                    }
                >
                    {t('homepage.addMenuItem')}
                </Button>
            </Group>

            <Group title={t('homepage.prayerTimesAndHijriDate')}>
                <p className="text-xs text-muted-foreground">
                    {t('homepage.prayerTimesStayHiddenUntil')}
                </p>
                {i18n('prayer', 'city', t('homepage.cityName'))}
                <div className="grid gap-4 sm:grid-cols-3">
                    {text('prayer', 'latitude', t('homepage.latitude'), 'number')}
                    {text('prayer', 'longitude', t('homepage.longitude'), 'number')}
                    {text('prayer', 'timezone', t('homepage.timeZone'))}
                    {choose('prayer', 'method', t('homepage.calculationMethod'), [
                        ['karachi', t('homepage.methodKarachi')],
                        ['mwl', t('homepage.methodMwl')],
                        ['isna', 'ISNA'],
                        ['egypt', t('homepage.methodEgypt')],
                        ['makkah', t('homepage.methodMakkah')],
                    ])}
                    {choose('prayer', 'asr', t('homepage.asrMethod'), [
                        ['hanafi', t('homepage.hanafi')],
                        ['standard', t('homepage.otherSchools')],
                    ])}
                    {choose(
                        'prayer',
                        'hijri_offset',
                        t('homepage.hijriAdjustment'),
                        [
                            [-2, t('homepage.minusTwo')],
                            [-1, t('homepage.minusOne')],
                            [0, t('homepage.noAdjustment')],
                            [1, t('homepage.plusOne')],
                            [2, t('homepage.plusTwo')],
                        ],
                    )}
                </div>
            </Group>

            <Group title={t('homepage.mobileAppFooterAndSearch')}>
                {i18n('app', 'description', t('homepage.appDescription'), true)}
                {text('app', 'play_url', t('homepage.playLink'), 'url', 'https://')}
                {text('app', 'store_url', t('homepage.storeLink'), 'url', 'https://')}
                <ImageSlot
                    slot="app"
                    label={t('homepage.appScreenshotSavesImmediately')}
                    path={settings.app.image_path}
                />
                {i18n('footer', 'text', t('homepage.footerIntroduction'), true)}
                {i18n('seo', 'title', t('homepage.seoTitle'))}
                {i18n('seo', 'description', t('homepage.seoDescription'), true)}
            </Group>

            <div className="sticky bottom-0 flex justify-end border-t border-border bg-page py-3">
                <Button type="submit" disabled={form.processing}>
                    {form.processing && (
                        <Loader2 className="size-4 animate-spin" />
                    )}{t('homepage.saveSettings')}
                </Button>
            </div>
        </form>
    );
}

export default function Homepage({
    tab,
    q,
    types,
    entries,
    settings,
    website,
}: Props) {
    const { t } = useI18n();
    const [loading, setLoading] = useState(false);
    const tabs = [
        ['settings', t('homepage.settingsTab')],
        ...Object.entries(types).map(([key, type]) => [key, type.label]),
    ];

    return (
        <>
            <Head title={t('nav.homepage')} />
            <main className="min-h-[calc(100svh-72px)] space-y-5 bg-page p-3 sm:p-5 lg:p-7">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-brand-ink">
                            {t('nav.homepage')}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('homepage.everythingVisitorsSeeOnYour')}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            disabled={loading}
                            onClick={() =>
                                router.post(
                                    '/admin/homepage/starter',
                                    {},
                                    {
                                        onStart: () => setLoading(true),
                                        onFinish: () => setLoading(false),
                                        preserveState: false,
                                    },
                                )
                            }
                        >
                            {t('homepage.addStarterContent')}
                        </Button>
                        {website.url && (
                            <Button asChild variant="outline">
                                <a
                                    href={website.url}
                                    target="_blank"
                                    rel="noopener"
                                >
                                    <ExternalLink className="size-4" /> {' '}{t('rules.preview')}
                                </a>
                            </Button>
                        )}
                    </div>
                </header>

                <WebsiteSwitch website={website} />

                <nav
                    aria-label={t('nav.websiteContent')}
                    className="flex flex-wrap gap-2"
                >
                    {tabs.map(([key, label]) => (
                        <Link
                            key={key}
                            href={`/admin/homepage?tab=${key}`}
                            aria-current={tab === key ? 'page' : undefined}
                            className={`rounded-lg border px-3 py-2 text-sm whitespace-nowrap ${tab === key ? 'border-brand bg-brand text-white' : 'border-border bg-card'}`}
                        >
                            {label}
                        </Link>
                    ))}
                </nav>

                {tab === 'settings' || !entries ? (
                    <SettingsForm settings={settings} />
                ) : (
                    <EntryList
                        key={tab}
                        type={tab}
                        definition={types[tab]}
                        entries={entries}
                        q={q}
                    />
                )}
            </main>
        </>
    );
}
