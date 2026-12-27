import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ImagePlus, LocateFixed, Lock, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    removeLogo,
    update as updateSettings,
    updateLogo,
} from '@/actions/App/Http/Controllers/Admin/BrandingController';
import {
    FormBody,
    FormSection,
    MoreFields,
    PageForm,
    useQuestion,
} from '@/components/academics/form';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { Field, formatClock, useSave } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { useLeaveGuard } from '@/components/exams/use-leave-guard';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { CITIES, cityAt } from '@/lib/cities';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { index as allSettings } from '@/routes/admin/settings';
import type { Tenancy } from '@/types';

type Locale = 'en' | 'ur' | 'ar';
type Names = Record<Locale, string | null>;

type Details = {
    name: string;
    tagline: string;
    contact_email: string;
    contact_phone: string;
    whatsapp: string;
    city: string;
    address: string;
    timezone: string;
    default_locale: Locale;
};

type Prayer = {
    city: Names;
    latitude: number | string | null;
    longitude: number | string | null;
    method: string;
    asr: string;
    hijri_offset: number;
};

type Props = {
    tenancy: Tenancy;
    tenantName: string;
    hasCustomLogo: boolean;
    settings: Details;
    prayer: Prayer;
    today: {
        city: string | null;
        hijri: string | null;
        times: { name: string; time: string }[];
    };
    registrationNumber: string | null;
    loginLink: string | null;
};

const ZONES: [string, TranslationKey][] = [
    ['Asia/Karachi', 'branding.pakistanStandardTimeUtc05'],
    ['Asia/Dubai', 'branding.gulfStandardTimeUtc04'],
    ['Asia/Riyadh', 'branding.arabiaStandardTimeUtc03'],
    ['Asia/Kolkata', 'branding.indiaStandardTimeUtc05'],
    ['Asia/Dhaka', 'branding.bangladeshStandardTimeUtc06'],
    ['Europe/Istanbul', 'branding.turkeyTimeUtc0300'],
    ['Europe/London', 'branding.unitedKingdomTime'],
    ['Africa/Cairo', 'branding.egyptTime'],
    ['America/New_York', 'branding.easternTimeNorthAmerica'],
    ['UTC', 'branding.coordinatedUniversalTimeUtc'],
];

const METHODS: [string, TranslationKey | null, string?][] = [
    ['karachi', 'homepage.methodKarachi'],
    ['mwl', 'homepage.methodMwl'],
    ['isna', null, 'ISNA'],
    ['egypt', 'homepage.methodEgypt'],
    ['makkah', 'homepage.methodMakkah'],
];

const HIJRI: [number, TranslationKey][] = [
    [-2, 'homepage.minusTwo'],
    [-1, 'homepage.minusOne'],
    [0, 'homepage.noAdjustment'],
    [1, 'homepage.plusOne'],
    [2, 'homepage.plusTwo'],
];

/** Who the madrasa is: its name, logo, contact, language and prayer place. */
export default function MadrasaProfile(props: Props) {
    const { t } = useI18n();
    const { settings, prayer } = props;
    const form = useForm({ ...settings, prayer });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const fields = useRef<HTMLDivElement>(null);
    const { processing, options } = useSave();
    useLeaveGuard(form.isDirty && !processing);

    // Leads to the first box that was refused, wherever it is on the page.
    useEffect(() => {
        fields.current
            ?.querySelector<HTMLElement>('[aria-invalid="true"]')
            ?.focus();
    }, [form.errors]);

    const { onStart, onFinish, onSuccess } = options();

    function text(
        key: Exclude<keyof Details, 'timezone' | 'default_locale'>,
        label: TranslationKey,
        more: React.InputHTMLAttributes<HTMLInputElement> = {},
        hint?: TranslationKey,
    ) {
        return (
            <Field
                label={t(label)}
                error={errors[key]}
                hint={hint && t(hint)}
                needed={more.required}
            >
                <input
                    className={inputClass}
                    aria-invalid={Boolean(errors[key])}
                    value={data[key]}
                    onChange={(event) => setData(key, event.target.value)}
                    {...more}
                />
            </Field>
        );
    }

    return (
        <>
            <Head title={t('nav.settings')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('nav.settings')}
                    description={t('madrasaProfile.description')}
                />
                <PageForm
                    processing={processing}
                    label={t('platform.site.save')}
                    cancel={allSettings.url()}
                    changed={form.isDirty}
                    onSubmit={() =>
                        form.patch(updateSettings.url(), {
                            preserveScroll: true,
                            onStart,
                            onFinish,
                            onSuccess: (page) => {
                                form.setDefaults();
                                onSuccess(page);
                            },
                        })
                    }
                >
                    <FormBody fields={fields} summary={<Summary {...props} />}>
                        <Part id="name">
                            <FormSection
                                title={t('madrasaProfile.nameAndLogo')}
                                hint={t('madrasaProfile.nameAndLogoHint')}
                            >
                                <Logo
                                    url={
                                        props.tenancy.current?.logo_url ??
                                        '/images/madrasa.svg'
                                    }
                                    name={data.name || props.tenantName}
                                    own={props.hasCustomLogo}
                                />
                                {text('name', 'madrasaProfile.name', {
                                    required: true,
                                    maxLength: 120,
                                    autoComplete: 'organization',
                                })}
                                {text(
                                    'tagline',
                                    'madrasaProfile.tagline',
                                    { maxLength: 180 },
                                    'madrasaProfile.taglineHint',
                                )}
                            </FormSection>
                        </Part>

                        <Part id="contact">
                            <FormSection
                                title={t('branding.contactInformation')}
                                hint={t('madrasaProfile.contactHint')}
                            >
                                {text('contact_phone', 'mobile.phone', {
                                    type: 'tel',
                                    dir: 'ltr',
                                    maxLength: 40,
                                    placeholder: '0300 1234567',
                                })}
                                {text(
                                    'whatsapp',
                                    'madrasaProfile.whatsapp',
                                    {
                                        type: 'tel',
                                        dir: 'ltr',
                                        maxLength: 40,
                                        placeholder: '0300 1234567',
                                    },
                                    'madrasaProfile.whatsappHint',
                                )}
                                {text('contact_email', 'common.email', {
                                    type: 'email',
                                    dir: 'ltr',
                                    maxLength: 255,
                                })}
                                {text('city', 'madrasaProfile.city', {
                                    maxLength: 100,
                                })}
                                <Field
                                    label={t('mobile.address')}
                                    error={errors.address}
                                    className="sm:col-span-2"
                                >
                                    <textarea
                                        rows={2}
                                        maxLength={500}
                                        className={`${inputClass} h-auto py-2`}
                                        aria-invalid={Boolean(errors.address)}
                                        value={data.address}
                                        onChange={(event) =>
                                            setData(
                                                'address',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </FormSection>
                        </Part>

                        <Part id="language">
                            <FormSection
                                title={t('madrasaProfile.languageAndTime')}
                                hint={t('madrasaProfile.languageAndTimeHint')}
                            >
                                <Field
                                    label={t('branding.madrasaDefaultLanguage')}
                                    error={errors.default_locale}
                                    hint={t('madrasaProfile.languageHint')}
                                >
                                    <select
                                        className={inputClass}
                                        aria-invalid={Boolean(
                                            errors.default_locale,
                                        )}
                                        value={data.default_locale}
                                        onChange={(event) =>
                                            setData(
                                                'default_locale',
                                                event.target.value as Locale,
                                            )
                                        }
                                    >
                                        <option value="ur">اردو</option>
                                        <option value="en">English</option>
                                        <option value="ar">العربية</option>
                                    </select>
                                </Field>
                                <Field
                                    label={t('homepage.timeZone')}
                                    error={errors.timezone}
                                    hint={t('madrasaProfile.timeZoneHint')}
                                >
                                    <select
                                        className={inputClass}
                                        aria-invalid={Boolean(errors.timezone)}
                                        value={data.timezone}
                                        onChange={(event) =>
                                            setData(
                                                'timezone',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        {ZONES.map(([value, label]) => (
                                            <option key={value} value={value}>
                                                {t(label)}
                                            </option>
                                        ))}
                                        {!ZONES.some(
                                            ([value]) =>
                                                value === data.timezone,
                                        ) && (
                                            <option value={data.timezone}>
                                                {data.timezone}
                                            </option>
                                        )}
                                    </select>
                                </Field>
                            </FormSection>
                        </Part>

                        <Part id="prayer">
                            <PrayerPlace
                                value={data.prayer}
                                onChange={(next) => setData('prayer', next)}
                                errors={errors}
                            />
                        </Part>
                    </FormBody>
                </PageForm>
            </AdminPageContent>
        </>
    );
}

/** A section other pages can lead to. */
function Part({ id, children }: { id: string; children: React.ReactNode }) {
    return (
        <div id={id} className="min-w-0 scroll-mt-24">
            {children}
        </div>
    );
}

/** A new picture is shown first and saved only when that is asked for. */
function Logo({ url, name, own }: { url: string; name: string; own: boolean }) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const input = useRef<HTMLInputElement>(null);
    const [picked, setPicked] = useState<{ file: File; url: string } | null>(
        null,
    );
    const { processing, options } = useSave();
    const { ask, dialog } = useQuestion();
    const drop = () => {
        setPicked(null);
        if (input.current) input.current.value = '';
    };
    useEffect(() => {
        const shown = picked?.url;

        return () => {
            if (shown) URL.revokeObjectURL(shown);
        };
    }, [picked]);

    return (
        <div className="col-span-full flex flex-wrap items-center gap-4">
            <span className="flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-border bg-white p-2">
                <img
                    src={picked?.url ?? url}
                    alt={t('branding.logoValue', { value: name })}
                    className="size-full object-contain"
                />
            </span>
            <div className="min-w-0 flex-1 basis-56">
                <p className="text-sm font-medium">{t('madrasaProfile.logo')}</p>
                <p className="mt-0.5 text-xs text-muted-foreground">
                    {t('branding.pngJpgOrWebpMaximum')}
                </p>
                <input
                    ref={input}
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="sr-only"
                    tabIndex={-1}
                    aria-hidden="true"
                    onChange={(event) => {
                        const file = event.currentTarget.files?.[0];
                        setPicked(
                            file
                                ? { file, url: URL.createObjectURL(file) }
                                : null,
                        );
                    }}
                />
                <div className="mt-2 flex flex-wrap gap-2">
                    {picked ? (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                disabled={processing}
                                onClick={() =>
                                    router.post(
                                        updateLogo.url(),
                                        { logo: picked.file },
                                        options(drop),
                                    )
                                }
                            >
                                {processing
                                    ? t('branding.uploading')
                                    : t('branding.saveLogo')}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={processing}
                                onClick={drop}
                            >
                                {t('classwork.cancel')}
                            </Button>
                        </>
                    ) : (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => input.current?.click()}
                            >
                                <ImagePlus aria-hidden="true" />
                                {t('branding.chooseImage')}
                            </Button>
                            {own && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        ask({
                                            title: t('madrasaProfile.removeLogo'),
                                            text: t('madrasaProfile.removeLogoText'),
                                            action: t('madrasaProfile.removeLogo'),
                                            url: removeLogo.url(),
                                            method: 'delete',
                                            destructive: true,
                                        })
                                    }
                                >
                                    <Trash2 aria-hidden="true" />
                                    {t('madrasaProfile.removeLogo')}
                                </Button>
                            )}
                        </>
                    )}
                </div>
                <InputError message={errors.logo} className="mt-1" />
            </div>
            {dialog}
        </div>
    );
}

/** A city is enough. Coordinates are only for a place that is not on the list. */
function PrayerPlace({
    value,
    onChange,
    errors,
}: {
    value: Prayer;
    onChange: (value: Prayer) => void;
    errors: Record<string, string | undefined>;
}) {
    const { t, locale } = useI18n();
    const found = cityAt(value.latitude, value.longitude);
    const placed =
        value.latitude !== null &&
        value.latitude !== '' &&
        value.longitude !== null &&
        value.longitude !== '';
    const [other, setOther] = useState(
        (placed && !found) ||
            Boolean(
                errors['prayer.latitude'] ?? errors['prayer.longitude'],
            ),
    );
    const [locating, setLocating] = useState<'no' | 'yes' | 'failed'>('no');
    const cities = [...CITIES].sort((a, b) =>
        a[locale].localeCompare(b[locale], locale),
    );
    const refused = ['method', 'asr', 'hijri_offset'].some(
        (key) => errors[`prayer.${key}`],
    );

    function locate() {
        setLocating('yes');
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                setLocating('no');
                onChange({
                    ...value,
                    latitude: Number(coords.latitude.toFixed(4)),
                    longitude: Number(coords.longitude.toFixed(4)),
                });
            },
            () => setLocating('failed'),
            { timeout: 15000 },
        );
    }

    return (
        <FormSection
            title={t('madrasaProfile.prayerTimes')}
            hint={t('madrasaProfile.prayerTimesHint')}
        >
            <Field
                label={t('madrasaProfile.prayerCity')}
                className="sm:col-span-2"
                hint={other ? undefined : t('madrasaProfile.prayerCityHint')}
            >
                <select
                    className={inputClass}
                    value={other ? 'other' : (found?.en ?? '')}
                    onChange={(event) => {
                        const picked = CITIES.find(
                            (city) => city.en === event.target.value,
                        );
                        setOther(event.target.value === 'other');
                        if (event.target.value === 'other') return;
                        onChange({
                            ...value,
                            city: {
                                en: picked?.en ?? '',
                                ur: picked?.ur ?? '',
                                ar: picked?.ar ?? '',
                            },
                            latitude: picked?.latitude ?? null,
                            longitude: picked?.longitude ?? null,
                        });
                    }}
                >
                    <option value="">{t('madrasaProfile.noPrayerTimes')}</option>
                    {cities.map((city) => (
                        <option key={city.en} value={city.en}>
                            {city[locale]}
                        </option>
                    ))}
                    <option value="other">{t('madrasaProfile.otherPlace')}</option>
                </select>
            </Field>
            {other && (
                <>
                    <Field
                        label={t('homepage.cityName')}
                        error={errors[`prayer.city.${locale}`]}
                        className="sm:col-span-2"
                    >
                        <input
                            className={inputClass}
                            maxLength={80}
                            value={value.city[locale] ?? ''}
                            onChange={(event) =>
                                onChange({
                                    ...value,
                                    city: {
                                        ...value.city,
                                        [locale]: event.target.value,
                                    },
                                })
                            }
                        />
                    </Field>
                    {(['latitude', 'longitude'] as const).map((axis) => (
                        <Field
                            key={axis}
                            label={t(`homepage.${axis}`)}
                            error={errors[`prayer.${axis}`]}
                        >
                            <input
                                type="number"
                                step="any"
                                dir="ltr"
                                className={`${inputClass} text-start`}
                                aria-invalid={Boolean(errors[`prayer.${axis}`])}
                                value={value[axis] ?? ''}
                                onChange={(event) =>
                                    onChange({
                                        ...value,
                                        [axis]: event.target.value,
                                    })
                                }
                            />
                        </Field>
                    ))}
                    {'geolocation' in navigator && (
                        <div className="col-span-full">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={locating === 'yes'}
                                onClick={locate}
                            >
                                <LocateFixed aria-hidden="true" />
                                {t(
                                    locating === 'yes'
                                        ? 'madrasaProfile.locating'
                                        : 'madrasaProfile.locate',
                                )}
                            </Button>
                            {locating === 'failed' && (
                                <p
                                    role="alert"
                                    className="mt-1 text-sm text-destructive"
                                >
                                    {t('madrasaProfile.locateFailed')}
                                </p>
                            )}
                        </div>
                    )}
                </>
            )}
            <MoreFields
                inside
                title={t('madrasaProfile.howCalculated')}
                hint={t('madrasaProfile.howCalculatedHint')}
                refused={refused}
            >
                <Field
                    label={t('homepage.asrMethod')}
                    error={errors['prayer.asr']}
                >
                    <select
                        className={inputClass}
                        value={value.asr}
                        onChange={(event) =>
                            onChange({ ...value, asr: event.target.value })
                        }
                    >
                        <option value="hanafi">{t('homepage.hanafi')}</option>
                        <option value="standard">
                            {t('homepage.otherSchools')}
                        </option>
                    </select>
                </Field>
                <Field
                    label={t('homepage.calculationMethod')}
                    error={errors['prayer.method']}
                >
                    <select
                        className={inputClass}
                        value={value.method}
                        onChange={(event) =>
                            onChange({ ...value, method: event.target.value })
                        }
                    >
                        {METHODS.map(([key, label, name]) => (
                            <option key={key} value={key}>
                                {label ? t(label) : name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    label={t('homepage.hijriAdjustment')}
                    error={errors['prayer.hijri_offset']}
                >
                    <select
                        className={inputClass}
                        value={value.hijri_offset}
                        onChange={(event) =>
                            onChange({
                                ...value,
                                hijri_offset: Number(event.target.value),
                            })
                        }
                    >
                        {HIJRI.map(([days, label]) => (
                            <option key={days} value={days}>
                                {t(label)}
                            </option>
                        ))}
                    </select>
                </Field>
            </MoreFields>
        </FormSection>
    );
}

/** What is saved now, and what only the software office can change. */
function Summary({ today, registrationNumber, loginLink }: Props) {
    const { t, locale } = useI18n();

    return (
        <div className="grid gap-4">
            <section className={cardClass}>
                <h2 className="font-semibold">
                    {t('madrasaProfile.prayerToday')}
                    {today.city && (
                        <>
                            {' · '}
                            <bdi>{today.city}</bdi>
                        </>
                    )}
                </h2>
                {today.hijri && (
                    <p className="mt-0.5 text-sm text-muted-foreground">
                        <bdi>{today.hijri}</bdi>
                    </p>
                )}
                {today.times.length === 0 ? (
                    <p className="mt-2 text-sm text-muted-foreground">
                        {t('madrasaProfile.prayerNotSet')}
                    </p>
                ) : (
                    <dl className="mt-3 divide-y divide-border text-sm">
                        {today.times.map(({ name, time }) => (
                            <div
                                key={name}
                                className="flex justify-between gap-3 py-1.5"
                            >
                                <dt>{t(`madrasa.prayer.${name}` as TranslationKey)}</dt>
                                <dd className="font-medium">
                                    <bdi>{formatClock(time, locale)}</bdi>
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}
            </section>
            {(registrationNumber || loginLink) && (
                <section className={cardClass}>
                    <h2 className="flex items-center gap-2 font-semibold">
                        <Lock className="size-4" aria-hidden="true" />
                        {t('madrasaProfile.byOffice')}
                    </h2>
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        {t('madrasaProfile.byOfficeHint')}
                    </p>
                    <dl className="mt-3 grid gap-3 text-sm">
                        {registrationNumber && (
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    {t('madrasaProfile.registrationNumber')}
                                </dt>
                                <dd className="font-medium break-words">
                                    <bdi>{registrationNumber}</bdi>
                                </dd>
                            </div>
                        )}
                        {loginLink && (
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    {t('madrasaProfile.loginLink')}
                                </dt>
                                <dd className="font-medium break-all select-all">
                                    <bdi dir="ltr">{loginLink}</bdi>
                                </dd>
                            </div>
                        )}
                    </dl>
                </section>
            )}
        </div>
    );
}
