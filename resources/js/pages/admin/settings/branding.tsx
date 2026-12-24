import { useEffect, useRef, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    Building2,
    Check,
    CheckCircle2,
    Clock3,
    ImagePlus,
    Mail,
    MapPin,
    Phone,
    Save,
    Settings2,
    ShieldCheck,
    Sparkles,
    Trash2,
} from 'lucide-react';
import {
    removeLogo,
    update as updateSettings,
    updateLogo,
} from '@/actions/App/Http/Controllers/Admin/BrandingController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Tenancy } from '@/types';
import { useI18n } from '@/lib/i18n';

interface WorkspaceSettings {
    name: string;
    tagline: string;
    contact_email: string;
    contact_phone: string;
    address: string;
    timezone: string;
    default_locale: 'en' | 'ur' | 'ar';
}

interface PageProps extends Record<string, unknown> {
    tenancy: Tenancy;
    tenantName: string;
    hasCustomLogo: boolean;
    settings: WorkspaceSettings;
}

const timezoneOptions = [
    { value: 'Asia/Karachi', labelKey: 'branding.pakistanStandardTimeUtc05' as const },
    { value: 'Asia/Dubai', labelKey: 'branding.gulfStandardTimeUtc04' as const },
    { value: 'Asia/Riyadh', labelKey: 'branding.arabiaStandardTimeUtc03' as const },
    { value: 'Asia/Kolkata', labelKey: 'branding.indiaStandardTimeUtc05' as const },
    { value: 'Asia/Dhaka', labelKey: 'branding.bangladeshStandardTimeUtc06' as const },
    { value: 'Europe/Istanbul', labelKey: 'branding.turkeyTimeUtc0300' as const },
    { value: 'Europe/London', labelKey: 'branding.unitedKingdomTime' as const },
    { value: 'Africa/Cairo', labelKey: 'branding.egyptTime' as const },
    { value: 'America/New_York', labelKey: 'branding.easternTimeNorthAmerica' as const },
    { value: 'UTC', labelKey: 'branding.coordinatedUniversalTimeUtc' as const },
];

export default function BrandingSettings() {
    const { t } = useI18n();
    const { tenancy, tenantName, hasCustomLogo, settings } =
        usePage<PageProps>().props;
    const logoUrl = tenancy.current?.logo_url ?? '/madrasa-logo.png';
    const inputRef = useRef<HTMLInputElement>(null);
    const [previewUrl, setPreviewUrl] = useState(logoUrl);
    const [removing, setRemoving] = useState(false);
    const {
        data,
        setData,
        patch,
        processing,
        errors,
        recentlySuccessful,
        isDirty,
    } = useForm<WorkspaceSettings>(settings);
    const logoForm = useForm<{ logo: File | null }>({ logo: null });
    const completedFields = [
        data.name,
        data.tagline,
        data.contact_email,
        data.contact_phone,
        data.address,
    ].filter((value) => value.trim().length > 0).length;
    const completion = Math.round((completedFields / 5) * 100);

    useEffect(() => {
        if (!logoForm.data.logo) {
            setPreviewUrl(logoUrl);

            return;
        }

        const objectUrl = URL.createObjectURL(logoForm.data.logo);
        setPreviewUrl(objectUrl);

        return () => URL.revokeObjectURL(objectUrl);
    }, [logoForm.data.logo, logoUrl]);

    function submitSettings(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        patch(updateSettings.url(), { preserveScroll: true });
    }

    function submitLogo(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        logoForm.post(updateLogo.url(), {
            preserveScroll: true,
            onSuccess: () => {
                logoForm.reset();
                if (inputRef.current) {
                    inputRef.current.value = '';
                }
            },
        });
    }

    function handleRemoveLogo() {
        setRemoving(true);
        router.delete(removeLogo.url(), {
            preserveScroll: true,
            onFinish: () => setRemoving(false),
        });
    }

    return (
        <>
            <Head
                title={
                    data.name
                        ? t('branding.workspaceSettingsName', { name: data.name })
                        : t('branding.workspaceSettings')
                }
            />
            <main className="min-h-full bg-muted/30 px-4 py-7 sm:px-6 sm:py-9 lg:px-8">
                <div className="mx-auto max-w-7xl space-y-8">
                    <header className="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                        <div className="space-y-3">
                            <div className="inline-flex items-center gap-2 rounded-full border border-primary/15 bg-primary/5 px-3 py-1 text-xs font-semibold tracking-wide text-primary">
                                <Settings2
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                {t('branding.workspaceSettings2')}
                            </div>
                            <div className="space-y-1.5">
                                <h1 className="text-3xl font-bold tracking-tight text-foreground sm:text-4xl">
                                    {t('branding.makeItYours')}
                                </h1>
                                <p className="max-w-2xl text-sm leading-6 text-muted-foreground sm:text-base">
                                    {t('branding.manageTheIdentityContactDetailsTenantName', { tenantName })}
                                </p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2 text-sm text-muted-foreground">
                            <ShieldCheck
                                className="size-4 text-emerald-600"
                                aria-hidden="true"
                            />
                            {t('branding.onlyWorkspaceAdminsCanMake')}
                        </div>
                    </header>

                    <section
                        aria-label={t('branding.liveWorkspacePreview')}
                        className="relative isolate overflow-hidden rounded-3xl bg-gradient-to-br from-[#171b4b] via-[#252b68] to-[#176b58] p-6 text-white shadow-lg shadow-slate-950/10 sm:p-8"
                    >
                        <div
                            aria-hidden="true"
                            className="absolute -top-24 -right-14 -z-10 size-72 rounded-full border border-white/10"
                        />
                        <div
                            aria-hidden="true"
                            className="absolute right-28 -bottom-36 -z-10 size-72 rounded-full border border-white/10"
                        />
                        <div className="flex flex-col gap-7 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex min-w-0 items-center gap-4 sm:gap-5">
                                <div className="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-white/20 bg-white/10 p-2 shadow-inner sm:size-20">
                                    <img
                                        src={previewUrl}
                                        alt={t('branding.logoPreviewValue', { value: data.name || tenantName })}
                                        className="size-full object-contain"
                                    />
                                </div>
                                <div className="min-w-0 space-y-1">
                                    <p className="flex items-center gap-2 text-xs font-semibold tracking-[0.18em] text-white/65 uppercase">
                                        <Sparkles
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                        {t('branding.liveIdentityPreview')}
                                    </p>
                                    <h2 className="truncate text-xl font-bold sm:text-2xl">
                                        {data.name || t('branding.yourInstitutionName')}
                                    </h2>
                                    <p className="max-w-xl text-sm text-white/75">
                                        {data.tagline ||
                                            t('branding.yourMottoOrAShort')}
                                    </p>
                                </div>
                            </div>
                            <div className="flex items-center gap-2 self-start rounded-full border border-white/15 bg-white/10 px-3 py-2 text-xs font-medium text-white/85 sm:self-center">
                                <span className="size-2 rounded-full bg-emerald-300" />
                                {t('branding.changesPreviewInstantly')}
                            </div>
                        </div>
                    </section>

                    <div className="grid gap-7 xl:grid-cols-[230px_minmax(0,1fr)]">
                        <aside className="space-y-5 xl:sticky xl:top-6 xl:self-start">
                            <nav
                                aria-label={t('branding.workspaceSettingsSections')}
                                className="grid grid-cols-2 gap-2 rounded-2xl border border-border bg-card p-2 shadow-sm sm:grid-cols-4 xl:flex xl:flex-col"
                            >
                                <a
                                    href="#institution"
                                    className="flex items-center gap-2.5 rounded-xl bg-primary/8 px-3 py-3 text-sm font-semibold text-primary transition-colors hover:bg-primary/12"
                                >
                                    <Building2
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {t('branding.institution')}
                                </a>
                                <a
                                    href="#branding"
                                    className="flex items-center gap-2.5 rounded-xl px-3 py-3 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                >
                                    <ImagePlus
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {t('branding.logoBrand')}
                                </a>
                                <a
                                    href="#contact"
                                    className="flex items-center gap-2.5 rounded-xl px-3 py-3 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                >
                                    <MapPin
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {t('site.nav.contact')}
                                </a>
                                <a
                                    href="#regional"
                                    className="flex items-center gap-2.5 rounded-xl px-3 py-3 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                >
                                    <Clock3
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    {t('branding.regional')}
                                </a>
                            </nav>

                            <section className="hidden rounded-2xl border border-border bg-card p-5 shadow-sm xl:block">
                                <div className="flex items-center justify-between gap-3">
                                    <div>
                                        <p className="text-sm font-semibold text-foreground">
                                            {t('branding.profileCompleteness')}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {t('branding.of5DetailsAddedCompletedFields', { completedFields })}
                                        </p>
                                    </div>
                                    <span className="text-lg font-bold text-primary">
                                        {completion}%
                                    </span>
                                </div>
                                <div
                                    className="mt-4 h-2 overflow-hidden rounded-full bg-muted"
                                    role="progressbar"
                                    aria-label={t('branding.workspaceProfileCompleteness')}
                                    aria-valuenow={completion}
                                    aria-valuemin={0}
                                    aria-valuemax={100}
                                >
                                    <div
                                        className="h-full rounded-full bg-primary transition-[width]"
                                        style={{ width: `${completion}%` }}
                                    />
                                </div>
                                <p className="mt-3 text-xs leading-5 text-muted-foreground">
                                    {completion === 100
                                        ? t('branding.yourWorkspaceProfileIsReady')
                                        : t('branding.addYourContactDetailsTo')}
                                </p>
                            </section>
                        </aside>

                        <div className="min-w-0 space-y-6">
                            <form
                                onSubmit={submitSettings}
                                className="space-y-6"
                            >
                                <section
                                    id="institution"
                                    className="scroll-mt-6 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-7"
                                >
                                    <div className="mb-6 flex items-start gap-3">
                                        <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/8 text-primary">
                                            <Building2
                                                className="size-5"
                                                aria-hidden="true"
                                            />
                                        </div>
                                        <div>
                                            <h2 className="font-semibold text-foreground">
                                                {t('branding.institutionDetails')}
                                            </h2>
                                            <p className="mt-1 text-sm leading-5 text-muted-foreground">
                                                {t('branding.theseDetailsPersonalizeYourWorkspace')}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="grid gap-5 sm:grid-cols-2">
                                        <div className="space-y-2 sm:col-span-2">
                                            <Label htmlFor="name">
                                                {t('branding.institutionName')}
                                            </Label>
                                            <Input
                                                id="name"
                                                value={data.name}
                                                maxLength={120}
                                                aria-invalid={Boolean(
                                                    errors.name,
                                                )}
                                                onChange={(event) =>
                                                    setData(
                                                        'name',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder={t('branding.eGDarEArqam')}
                                            />
                                            <InputError message={errors.name} />
                                        </div>
                                        <div className="space-y-2 sm:col-span-2">
                                            <Label htmlFor="tagline">
                                                {t('branding.mottoOrShortDescription')}
                                                <span className="ml-1 font-normal text-muted-foreground">
                                                    {t('subjects.optional2')}
                                                </span>
                                            </Label>
                                            <Input
                                                id="tagline"
                                                value={data.tagline}
                                                maxLength={180}
                                                aria-invalid={Boolean(
                                                    errors.tagline,
                                                )}
                                                onChange={(event) =>
                                                    setData(
                                                        'tagline',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder={t('branding.aShortLineThatReflects')}
                                            />
                                            <InputError
                                                message={errors.tagline}
                                            />
                                        </div>
                                    </div>
                                </section>

                                <section
                                    id="contact"
                                    className="scroll-mt-6 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-7"
                                >
                                    <div className="mb-6 flex items-start gap-3">
                                        <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-sky-500/10 text-sky-700 dark:text-sky-300">
                                            <MapPin
                                                className="size-5"
                                                aria-hidden="true"
                                            />
                                        </div>
                                        <div>
                                            <h2 className="font-semibold text-foreground">
                                                {t('branding.contactInformation')}
                                            </h2>
                                            <p className="mt-1 text-sm leading-5 text-muted-foreground">
                                                {t('branding.keepYourAdministrationContactDetails')}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="grid gap-5 sm:grid-cols-2">
                                        <div className="space-y-2">
                                            <Label htmlFor="contact_email">
                                                {t('site.form.email')}
                                            </Label>
                                            <div className="relative">
                                                <Mail
                                                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                                    aria-hidden="true"
                                                />
                                                <Input
                                                    id="contact_email"
                                                    type="email"
                                                    value={data.contact_email}
                                                    aria-invalid={Boolean(
                                                        errors.contact_email,
                                                    )}
                                                    className="pl-9"
                                                    onChange={(event) =>
                                                        setData(
                                                            'contact_email',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="office@example.com"
                                                />
                                            </div>
                                            <InputError
                                                message={errors.contact_email}
                                            />
                                        </div>
                                        <div className="space-y-2">
                                            <Label htmlFor="contact_phone">
                                                {t('site.form.phone')}
                                            </Label>
                                            <div className="relative">
                                                <Phone
                                                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                                    aria-hidden="true"
                                                />
                                                <Input
                                                    id="contact_phone"
                                                    type="tel"
                                                    value={data.contact_phone}
                                                    aria-invalid={Boolean(
                                                        errors.contact_phone,
                                                    )}
                                                    className="pl-9"
                                                    onChange={(event) =>
                                                        setData(
                                                            'contact_phone',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder="+92 300 1234567"
                                                />
                                            </div>
                                            <InputError
                                                message={errors.contact_phone}
                                            />
                                        </div>
                                        <div className="space-y-2 sm:col-span-2">
                                            <Label htmlFor="address">
                                                {t('branding.campusAddress')}
                                            </Label>
                                            <textarea
                                                id="address"
                                                rows={3}
                                                maxLength={500}
                                                value={data.address}
                                                aria-invalid={Boolean(
                                                    errors.address,
                                                )}
                                                onChange={(event) =>
                                                    setData(
                                                        'address',
                                                        event.target.value,
                                                    )
                                                }
                                                placeholder={t('branding.streetAreaCityAndCountry')}
                                                className="flex w-full min-w-0 resize-y rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 md:text-sm dark:bg-input/30"
                                            />
                                            <InputError
                                                message={errors.address}
                                            />
                                        </div>
                                    </div>
                                </section>

                                <section
                                    id="regional"
                                    className="scroll-mt-6 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-7"
                                >
                                    <div className="mb-6 flex items-start gap-3">
                                        <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-amber-500/10 text-amber-700 dark:text-amber-300">
                                            <Clock3
                                                className="size-5"
                                                aria-hidden="true"
                                            />
                                        </div>
                                        <div>
                                            <h2 className="font-semibold text-foreground">
                                                {t('branding.regionalSettings')}
                                            </h2>
                                            <p className="mt-1 text-sm leading-5 text-muted-foreground">
                                                {t('branding.usedForLocalDatesSchedules')}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="max-w-xl space-y-2">
                                        <Label htmlFor="default_locale">
                                            {t('branding.madrasaDefaultLanguage')}
                                        </Label>
                                        <select
                                            id="default_locale"
                                            value={data.default_locale}
                                            aria-invalid={Boolean(
                                                errors.default_locale,
                                            )}
                                            onChange={(event) => {
                                                const locale =
                                                    event.target.value;
                                                if (
                                                    locale === 'en' ||
                                                    locale === 'ur' ||
                                                    locale === 'ar'
                                                ) {
                                                    setData(
                                                        'default_locale',
                                                        locale,
                                                    );
                                                }
                                            }}
                                            className="flex h-10 w-full appearance-none rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20"
                                        >
                                            <option value="en">{t('rules.language.en')}</option>
                                            <option value="ur">اردو</option>
                                            <option value="ar">العربية</option>
                                        </select>
                                        <InputError message={errors.default_locale} />
                                    </div>
                                    <div className="max-w-xl space-y-2">
                                        <Label htmlFor="timezone">
                                            {t('branding.workspaceTimeZone')}
                                        </Label>
                                        <select
                                            id="timezone"
                                            value={data.timezone}
                                            aria-invalid={Boolean(
                                                errors.timezone,
                                            )}
                                            onChange={(event) =>
                                                setData(
                                                    'timezone',
                                                    event.target.value,
                                                )
                                            }
                                            className="flex h-10 w-full appearance-none rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20"
                                        >
                                            {timezoneOptions.map((option) => (
                                                <option
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {t(option.labelKey)}
                                                </option>
                                            ))}
                                            {!timezoneOptions.some(
                                                (option) =>
                                                    option.value ===
                                                    data.timezone,
                                            ) && (
                                                <option value={data.timezone}>
                                                    {data.timezone}
                                                </option>
                                            )}
                                        </select>
                                        <p className="text-xs leading-5 text-muted-foreground">
                                            {t('branding.chooseTheTimeZoneUsed')}
                                        </p>
                                        <InputError message={errors.timezone} />
                                    </div>
                                </section>

                                <div className="sticky bottom-3 z-10 flex flex-col gap-3 rounded-2xl border border-border/80 bg-card/95 p-3 shadow-lg backdrop-blur-md sm:flex-row sm:items-center sm:justify-between sm:px-5">
                                    <div className="min-h-5 text-sm">
                                        {recentlySuccessful ? (
                                            <p
                                                role="status"
                                                className="flex items-center gap-2 font-medium text-emerald-700 dark:text-emerald-400"
                                            >
                                                <CheckCircle2
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                {t('branding.workspaceSettingsSaved')}
                                            </p>
                                        ) : isDirty ? (
                                            <p className="text-amber-700 dark:text-amber-300">
                                                {t('branding.youHaveUnsavedChanges')}
                                            </p>
                                        ) : (
                                            <p className="text-muted-foreground">
                                                {t('branding.yourWorkspaceIsUpTo')}
                                            </p>
                                        )}
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={!isDirty || processing}
                                        className="w-full sm:w-auto"
                                    >
                                        {processing ? (
                                            t('branding.savingChanges')
                                        ) : (
                                            <>
                                                <Save aria-hidden="true" />
                                                {t('platform.site.save')}
                                            </>
                                        )}
                                    </Button>
                                </div>
                            </form>

                            <section
                                id="branding"
                                className="scroll-mt-6 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-7"
                            >
                                <div className="mb-6 flex items-start gap-3">
                                    <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-violet-500/10 text-violet-700 dark:text-violet-300">
                                        <ImagePlus
                                            className="size-5"
                                            aria-hidden="true"
                                        />
                                    </div>
                                    <div>
                                        <h2 className="font-semibold text-foreground">
                                            {t('branding.logoBrand')}
                                        </h2>
                                        <p className="mt-1 text-sm leading-5 text-muted-foreground">
                                            {t('branding.yourLogoAppearsInThe')}
                                        </p>
                                    </div>
                                </div>

                                <form
                                    onSubmit={submitLogo}
                                    className="flex flex-col gap-6 sm:flex-row sm:items-center"
                                >
                                    <div className="flex size-28 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-border bg-muted/50 p-3 sm:size-32">
                                        <img
                                            src={previewUrl}
                                            alt={t('branding.logoValue', { value: data.name || tenantName })}
                                            className="size-full object-contain"
                                        />
                                    </div>
                                    <div className="min-w-0 flex-1 space-y-4">
                                        <div className="space-y-1">
                                            <p className="text-sm font-semibold text-foreground">
                                                {t('branding.uploadANewLogo')}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {t('branding.pngJpgOrWebpMaximum')}
                                            </p>
                                        </div>
                                        <input
                                            ref={inputRef}
                                            id="logo"
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            className="sr-only"
                                            aria-describedby="logo-error"
                                            onChange={(event) =>
                                                logoForm.setData(
                                                    'logo',
                                                    event.currentTarget
                                                        .files?.[0] ?? null,
                                                )
                                            }
                                        />
                                        <div className="flex flex-wrap items-center gap-3">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    inputRef.current?.click()
                                                }
                                            >
                                                <ImagePlus aria-hidden="true" />
                                                {t('branding.chooseImage')}
                                            </Button>
                                            <span className="max-w-full truncate text-xs text-muted-foreground">
                                                {logoForm.data.logo?.name ??
                                                    t('branding.noNewImageSelected')}
                                            </span>
                                        </div>
                                        <InputError
                                            id="logo-error"
                                            message={logoForm.errors.logo}
                                        />
                                        <div className="flex flex-wrap items-center gap-3 border-t border-border pt-4">
                                            {hasCustomLogo && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    disabled={removing}
                                                    onClick={handleRemoveLogo}
                                                >
                                                    <Trash2 aria-hidden="true" />
                                                    {removing
                                                        ? t('branding.removing')
                                                        : t('branding.useDefaultLogo')}
                                                </Button>
                                            )}
                                            <Button
                                                type="submit"
                                                disabled={
                                                    !logoForm.data.logo ||
                                                    logoForm.processing
                                                }
                                            >
                                                {logoForm.processing ? (
                                                    t('branding.uploading')
                                                ) : (
                                                    <>
                                                        <Check aria-hidden="true" />
                                                        {t('branding.saveLogo')}
                                                    </>
                                                )}
                                            </Button>
                                        </div>
                                    </div>
                                </form>
                            </section>

                            <div className="flex items-start gap-3 rounded-2xl border border-primary/15 bg-primary/5 p-4 text-sm text-muted-foreground">
                                <ArrowUpRight
                                    className="mt-0.5 size-4 shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                                <p className="leading-6">
                                    {t('branding.workspaceNameAndLogoUpdate')}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </>
    );
}
