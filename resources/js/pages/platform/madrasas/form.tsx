import { Head } from '@inertiajs/react';
import { ImageUp, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    Choices,
    FormBody,
    FormSection,
    PageForm,
    Suggestions,
} from '@/components/academics/form';
import { Fact, Outlook } from '@/components/academics/outlook';
import { isolate } from '@/components/admissions/isolate';
import { Field } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import {
    AdministratorFields,
    NO_ADMINISTRATOR,
} from '@/components/platform/administrator-fields';
import {
    lastDay,
    MadrasaLogo,
    PlatformPage,
    useAllowed,
    useCountryName,
    useJoined,
    usePeriods,
    usePrice,
    type Billing,
    type PlanTerms,
} from '@/components/platform/shared';
import { BillingSelect } from '@/components/platform/subscription';
import { Button } from '@/components/ui/button';
import { useDraft } from '@/hooks/use-draft';
import { useI18n } from '@/lib/i18n';
import { index, show, store, update } from '@/routes/platform/madrasas';

type Details = {
    name: string;
    registration_number: string | null;
    contact_email: string | null;
    contact_phone: string | null;
    whatsapp: string | null;
    country: string | null;
    city: string | null;
    address: string | null;
    slug: string | null;
};

type Props = {
    /** Null: a new one. */
    madrasa: (Details & { id: number; logo: string | null }) | null;
    /** The two letters of each country. */
    countries: string[];
    /** The start of every madrasa's web address. */
    base: string;
    /** From here on only for a new madrasa. */
    plans?: ({ id: number; name: string } & PlanTerms)[];
    today?: string;
    trialDays?: number;
    trialEndsOn?: string;
};

/** What the server will make of a typed address. It has the last word. */
const asAddress = (typed: string) => typed.toLowerCase().replace(/\s+/g, '-');

export default function MadrasaForm({
    madrasa,
    countries,
    base,
    plans = [],
    today = '',
    trialDays = 0,
    trialEndsOn = '',
}: Props) {
    const { t, n, locale } = useI18n();
    const countryName = useCountryName();
    const joined = useJoined();
    const isNew = madrasa === null;
    const draft = useDraft({
        name: madrasa?.name ?? '',
        registration_number: madrasa?.registration_number ?? '',
        contact_email: madrasa?.contact_email ?? '',
        contact_phone: madrasa?.contact_phone ?? '',
        whatsapp: madrasa?.whatsapp ?? '',
        country: madrasa ? (madrasa.country ?? '') : 'PK',
        city: madrasa?.city ?? '',
        address: madrasa?.address ?? '',
        slug: madrasa?.slug ?? '',
        logo: null as File | null,
        // A file looks the same as no file when it is compared, its name does not.
        logo_name: '',
        remove_logo: false,
        ...NO_ADMINISTRATOR,
        plan: 'trial',
        billing: 'monthly' as Billing,
        access_ends_on: trialEndsOn,
        open: true,
    });
    const { form, set, refused } = draft;
    const wrong = (field: keyof typeof form) => Boolean(refused(field));
    const sorted = countries
        .map((code) => ({ code, name: countryName(code) ?? code }))
        .sort((a, b) =>
            a.code === 'PK'
                ? -1
                : b.code === 'PK'
                  ? 1
                  : a.name.localeCompare(b.name, locale),
        );
    const price = usePrice();
    const allowed = useAllowed();
    const plan = plans.find((item) => String(item.id) === form.plan);
    const periods = usePeriods();

    function save() {
        const { logo, remove_logo } = form;
        const details = {
            name: form.name,
            registration_number: form.registration_number,
            contact_email: form.contact_email,
            contact_phone: form.contact_phone,
            whatsapp: form.whatsapp,
            country: form.country,
            city: form.city,
            address: form.address,
            slug: form.slug,
            ...(logo ? { logo } : {}),
        };

        if (madrasa) {
            const data = { ...details, remove_logo };
            const url = update.url(madrasa.id);
            // A file can only travel with a post.
            if (logo) draft.save('post', url, { ...data, _method: 'patch' });
            else draft.save('patch', url, data);

            return;
        }

        draft.save('post', store.url(), {
            ...details,
            admin_name: form.admin_name,
            admin_email: form.admin_email,
            admin_phone: form.admin_phone,
            admin_login: form.admin_login,
            admin_password:
                form.admin_login === 'password' ? form.admin_password : '',
            plan: form.plan,
            billing: plan ? form.billing : '',
            access_ends_on: form.access_ends_on,
            open: form.open,
        });
    }

    const title = t(isNew ? 'platform.register.title' : 'platform.edit.title');

    return (
        <>
            <Head title={title} />
            <PlatformPage
                title={title}
                description={
                    isNew
                        ? t('platform.register.description')
                        : isolate(madrasa.name)
                }
            >
                <PageForm
                    label={t(
                        isNew ? 'platform.register.save' : 'platform.edit.save',
                    )}
                    cancel={isNew ? index.url() : show.url(madrasa.id)}
                    processing={draft.processing}
                    changed={draft.changed}
                    onSubmit={save}
                >
                    <FormBody
                        fields={draft.fields}
                        summary={
                            <Outlook
                                label={t('platform.summary')}
                                name={form.name}
                                pills={
                                    isNew &&
                                    t(
                                        form.open
                                            ? 'platform.register.openNow'
                                            : 'platform.register.closed',
                                    )
                                }
                            >
                                <Fact label={t('platform.field.slug')}>
                                    {form.slug && (
                                        <bdi dir="ltr" className="break-all">
                                            {base}
                                            {form.slug}
                                        </bdi>
                                    )}
                                </Fact>
                                <Fact label={t('platform.place')}>
                                    {joined(
                                        form.city,
                                        countryName(form.country),
                                    )}
                                </Fact>
                                {isNew && (
                                    <>
                                        <Fact
                                            label={t('platform.administrator')}
                                        >
                                            {form.admin_email && (
                                                <bdi className="break-all">
                                                    {form.admin_email}
                                                </bdi>
                                            )}
                                        </Fact>
                                        <Fact label={t('platform.plan')}>
                                            {plan
                                                ? plan.name
                                                : t(
                                                      form.plan === 'trial'
                                                          ? 'platform.trial'
                                                          : 'platform.noPlan',
                                                  )}
                                        </Fact>
                                        <Fact label={t('platform.endsOn')}>
                                            {form.access_ends_on
                                                ? formatDate(
                                                      form.access_ends_on,
                                                      locale,
                                                  )
                                                : t('platform.noEnd')}
                                        </Fact>
                                    </>
                                )}
                            </Outlook>
                        }
                    >
                        <FormSection
                            title={t('platform.details')}
                            step={isNew ? 1 : undefined}
                        >
                            <Field
                                label={t('platform.field.name')}
                                needed
                                error={refused('name')}
                                className="sm:col-span-2"
                            >
                                <input
                                    required
                                    maxLength={120}
                                    dir="auto"
                                    className={inputClass}
                                    aria-invalid={wrong('name')}
                                    value={form.name}
                                    onChange={(event) =>
                                        set({ name: event.target.value })
                                    }
                                />
                            </Field>
                            <LogoField
                                saved={
                                    form.remove_logo
                                        ? null
                                        : (madrasa?.logo ?? null)
                                }
                                file={form.logo}
                                error={refused('logo')}
                                onChange={(logo) =>
                                    set({
                                        logo,
                                        logo_name: logo
                                            ? `${logo.name} ${logo.lastModified}`
                                            : '',
                                        remove_logo: false,
                                    })
                                }
                                onRemove={() =>
                                    set({
                                        logo: null,
                                        logo_name: '',
                                        remove_logo:
                                            form.logo === null &&
                                            madrasa?.logo != null,
                                    })
                                }
                            />
                            <Field
                                label={t('platform.field.registration_number')}
                                hint={t('platform.numberHint')}
                                error={refused('registration_number')}
                            >
                                <input
                                    maxLength={60}
                                    dir="auto"
                                    className={inputClass}
                                    aria-invalid={wrong('registration_number')}
                                    value={form.registration_number}
                                    onChange={(event) =>
                                        set({
                                            registration_number:
                                                event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <Field
                                label={t('platform.field.slug')}
                                hint={t(
                                    isNew
                                        ? 'platform.slugHint'
                                        : 'platform.slugChangeHint',
                                )}
                                needed={!isNew}
                                error={refused('slug')}
                            >
                                <span
                                    dir="ltr"
                                    className={`flex h-10 items-center overflow-hidden rounded-lg border bg-background text-sm focus-within:border-ring focus-within:ring-2 focus-within:ring-ring/40 ${wrong('slug') ? 'border-destructive' : 'border-input'}`}
                                >
                                    <span
                                        aria-hidden="true"
                                        className="flex h-full shrink-0 items-center border-e border-border bg-subtle px-2.5 text-muted-foreground"
                                    >
                                        /m/
                                    </span>
                                    <input
                                        required={!isNew}
                                        maxLength={60}
                                        autoComplete="off"
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        className="h-full w-full min-w-0 bg-transparent px-3 outline-none"
                                        aria-invalid={wrong('slug')}
                                        value={form.slug}
                                        onChange={(event) =>
                                            set({
                                                slug: asAddress(
                                                    event.target.value,
                                                ),
                                            })
                                        }
                                    />
                                </span>
                            </Field>
                        </FormSection>

                        <FormSection
                            title={t('platform.contactAndPlace')}
                            step={isNew ? 2 : undefined}
                            optional
                        >
                            <Field
                                label={t('platform.field.contact_email')}
                                error={refused('contact_email')}
                                className="sm:col-span-2"
                            >
                                <input
                                    type="email"
                                    maxLength={255}
                                    dir="ltr"
                                    className={`${inputClass} rtl:text-right`}
                                    aria-invalid={wrong('contact_email')}
                                    value={form.contact_email}
                                    onChange={(event) =>
                                        set({
                                            contact_email: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <Field
                                label={t('platform.field.contact_phone')}
                                error={refused('contact_phone')}
                            >
                                <input
                                    type="tel"
                                    maxLength={40}
                                    dir="ltr"
                                    className={`${inputClass} rtl:text-right`}
                                    aria-invalid={wrong('contact_phone')}
                                    value={form.contact_phone}
                                    onChange={(event) =>
                                        set({
                                            contact_phone: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <Field
                                label={t('platform.field.whatsapp')}
                                hint={t('platform.whatsappHint')}
                                error={refused('whatsapp')}
                            >
                                <input
                                    type="tel"
                                    maxLength={40}
                                    dir="ltr"
                                    className={`${inputClass} rtl:text-right`}
                                    aria-invalid={wrong('whatsapp')}
                                    value={form.whatsapp}
                                    onChange={(event) =>
                                        set({ whatsapp: event.target.value })
                                    }
                                />
                            </Field>
                            <Field
                                label={t('platform.field.country')}
                                error={refused('country')}
                            >
                                <select
                                    className={inputClass}
                                    aria-invalid={wrong('country')}
                                    value={form.country}
                                    onChange={(event) =>
                                        set({ country: event.target.value })
                                    }
                                >
                                    <option value="">
                                        {t('platform.none')}
                                    </option>
                                    {sorted.map((item) => (
                                        <option
                                            key={item.code}
                                            value={item.code}
                                        >
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field
                                label={t('platform.field.city')}
                                error={refused('city')}
                            >
                                <input
                                    maxLength={100}
                                    dir="auto"
                                    className={inputClass}
                                    aria-invalid={wrong('city')}
                                    value={form.city}
                                    onChange={(event) =>
                                        set({ city: event.target.value })
                                    }
                                />
                            </Field>
                            <Field
                                label={t('platform.field.address')}
                                error={refused('address')}
                                className="sm:col-span-2"
                            >
                                <textarea
                                    maxLength={500}
                                    dir="auto"
                                    className={`${inputClass} h-20 py-2`}
                                    aria-invalid={wrong('address')}
                                    value={form.address}
                                    onChange={(event) =>
                                        set({ address: event.target.value })
                                    }
                                />
                            </Field>
                        </FormSection>

                        {isNew && (
                            <>
                                <FormSection
                                    title={t('platform.administrator')}
                                    hint={t('platform.admin.hint')}
                                    step={3}
                                >
                                    <AdministratorFields
                                        form={form}
                                        set={set}
                                        refused={refused}
                                    />
                                </FormSection>

                                <FormSection
                                    title={t('platform.planAndOpening')}
                                    step={4}
                                >
                                    <Field
                                        label={t('platform.plan')}
                                        hint={
                                            plan
                                                ? allowed(plan).join(' · ')
                                                : form.plan === 'trial'
                                                  ? t(
                                                        'platform.register.trialHint',
                                                        { count: n(trialDays) },
                                                    )
                                                  : t(
                                                        'platform.register.noPlanHint',
                                                    )
                                        }
                                        error={refused('plan')}
                                    >
                                        <select
                                            required
                                            className={inputClass}
                                            aria-invalid={wrong('plan')}
                                            value={form.plan}
                                            onChange={(event) =>
                                                set({
                                                    plan: event.target.value,
                                                    access_ends_on:
                                                        event.target.value ===
                                                        'trial'
                                                            ? trialEndsOn
                                                            : form.plan ===
                                                                'trial'
                                                              ? ''
                                                              : form.access_ends_on,
                                                })
                                            }
                                        >
                                            <option value="trial">
                                                {t('platform.trial')}
                                            </option>
                                            {plans.map((item) => (
                                                <option
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.name}
                                                </option>
                                            ))}
                                            <option value="none">
                                                {t('platform.noPlan')}
                                            </option>
                                        </select>
                                    </Field>
                                    {plan && (
                                        <Field
                                            label={t('platform.sub.billing')}
                                            hint={
                                                price(
                                                    form.billing === 'yearly'
                                                        ? plan.yearly_price
                                                        : plan.monthly_price,
                                                    form.billing,
                                                ) ?? t('platform.sub.noPrice')
                                            }
                                            error={refused('billing')}
                                        >
                                            <BillingSelect
                                                value={form.billing}
                                                onChange={(billing) =>
                                                    set({ billing })
                                                }
                                            />
                                        </Field>
                                    )}
                                    <Field
                                        label={t('platform.endsOn')}
                                        hint={
                                            form.plan === 'trial'
                                                ? undefined
                                                : t('platform.endsOnHint')
                                        }
                                        needed={form.plan === 'trial'}
                                        error={refused('access_ends_on', [
                                            'access_ends_on',
                                            'plan',
                                        ])}
                                    >
                                        <input
                                            type="date"
                                            required={form.plan === 'trial'}
                                            min={today}
                                            className={inputClass}
                                            aria-invalid={Boolean(
                                                refused('access_ends_on', [
                                                    'access_ends_on',
                                                    'plan',
                                                ]),
                                            )}
                                            value={form.access_ends_on}
                                            onChange={(event) =>
                                                set({
                                                    access_ends_on:
                                                        event.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                    {form.plan !== 'trial' && (
                                        <Suggestions
                                            label={t(
                                                'platform.register.duration',
                                            )}
                                            words={periods.map(
                                                (period) => period.label,
                                            )}
                                            onPick={(label) =>
                                                set({
                                                    access_ends_on: lastDay(
                                                        today,
                                                        periods.find(
                                                            (period) =>
                                                                period.label ===
                                                                label,
                                                        )?.months ?? 0,
                                                    ),
                                                })
                                            }
                                        />
                                    )}
                                    <Choices
                                        name="open"
                                        value={form.open ? 'yes' : 'no'}
                                        onChange={(value) =>
                                            set({ open: value === 'yes' })
                                        }
                                        error={refused('open')}
                                        options={[
                                            {
                                                value: 'yes',
                                                label: t(
                                                    'platform.register.openNow',
                                                ),
                                                hint: t(
                                                    'platform.register.openNowHint',
                                                ),
                                            },
                                            {
                                                value: 'no',
                                                label: t(
                                                    'platform.register.closed',
                                                ),
                                                hint: t(
                                                    'platform.register.closedHint',
                                                ),
                                            },
                                        ]}
                                    />
                                </FormSection>
                            </>
                        )}
                        <InputError message={refused('action', ['name'])} />
                    </FormBody>
                </PageForm>
            </PlatformPage>
        </>
    );
}

/** The logo now, or the picture just chosen, with buttons to change or remove it. */
function LogoField({
    saved,
    file,
    error,
    onChange,
    onRemove,
}: {
    saved: string | null;
    file: File | null;
    error?: string;
    onChange: (file: File | null) => void;
    onRemove: () => void;
}) {
    const { t } = useI18n();
    const [preview, setPreview] = useState<string | null>(null);

    useEffect(() => {
        if (!file) {
            setPreview(null);

            return;
        }
        const url = URL.createObjectURL(file);
        setPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [file]);

    const shown = preview ?? saved;

    return (
        <div className="sm:col-span-2">
            <p className="mb-1 text-sm font-medium">
                {t('platform.field.logo')}
            </p>
            <div className="flex flex-wrap items-center gap-3">
                <MadrasaLogo src={shown} className="size-16" />
                <Button asChild variant="outline">
                    <label className="cursor-pointer has-focus-visible:ring-2 has-focus-visible:ring-ring/40">
                        <ImageUp aria-hidden="true" />
                        {t('branding.chooseImage')}
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            className="sr-only"
                            aria-invalid={Boolean(error)}
                            onChange={(event) => {
                                const chosen = event.target.files?.[0];
                                if (chosen) onChange(chosen);
                                // So the same picture can be chosen again after it is removed.
                                event.target.value = '';
                            }}
                        />
                    </label>
                </Button>
                {shown && (
                    <Button type="button" variant="ghost" onClick={onRemove}>
                        <X aria-hidden="true" />
                        {t('platform.removeLogo')}
                    </Button>
                )}
            </div>
            <p className="mt-1.5 text-xs text-muted-foreground">
                {file ? <bdi>{file.name}</bdi> : t('platform.logoHint')}
            </p>
            <InputError message={error} className="mt-1" />
        </div>
    );
}
