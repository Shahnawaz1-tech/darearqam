import { Link, router } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { useState } from 'react';
import { Field, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { CITIES, cityAt } from '@/lib/cities';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { image as saveImage } from '@/routes/admin/homepage';
import { edit as madrasaProfile } from '@/routes/admin/settings';
import {
    CheckField,
    LinkField,
    UploadField,
    words,
    WordsField,
} from './fields';
import { Group, PanelForm, usePanel } from './panel';
import type { Office, Settings } from './types';
import { useCodeName } from './words';

/** A picture of the settings. It has no save button: it is stored as soon as it is chosen. */
function PictureSlot({
    slot,
    label,
    path,
}: {
    slot: 'about' | 'founder' | 'app';
    label: string;
    path: string | null;
}) {
    const { t } = useI18n();
    const { processing, options } = useSave();
    const [error, setError] = useState<string>();
    const [attempt, setAttempt] = useState(0);

    function send(data: Record<string, File | boolean>) {
        setError(undefined);
        router.post(saveImage.url({ slot }), data, {
            ...options(undefined, () => setAttempt((count) => count + 1)),
            forceFormData: true,
            onError: (failed) => setError(Object.values(failed)[0]),
        });
    }

    return (
        <UploadField
            // Starts anew after each try, so it shows what is really stored.
            key={attempt}
            label={label}
            current={path && `/storage/${path}`}
            disabled={processing}
            error={error}
            hint={t('websiteEditor.savedAtOnce')}
            onPick={(file) => send({ image: file })}
            onRemove={() => send({ remove: true })}
        />
    );
}

export function IdentityPanel({ settings }: { settings: Settings }) {
    const { t } = useI18n();
    const { data, errors, change, lang, frame } = usePanel(
        settings,
        ['identity', 'announcement'],
        ({ identity, announcement }) => [
            identity.name,
            identity.tagline,
            identity.intro,
            announcement.text,
        ],
    );

    return (
        <PanelForm
            title={t('websiteEditor.tab.identity')}
            hint={t('websiteEditor.identityHint')}
            frame={frame}
        >
            <Group title={t('websiteEditor.nameGroup')}>
                <WordsField
                    label={t('homepage.institutionName')}
                    name="identity.name"
                    lang={lang}
                    value={data.identity.name}
                    onChange={(name) => change('identity', { name })}
                    errors={errors}
                    maxLength={120}
                />
                <WordsField
                    label={t('homepage.tagline')}
                    name="identity.tagline"
                    lang={lang}
                    value={data.identity.tagline}
                    onChange={(tagline) => change('identity', { tagline })}
                    errors={errors}
                    maxLength={200}
                />
                <WordsField
                    label={t('homepage.shortIntroduction')}
                    name="identity.intro"
                    lang={lang}
                    value={data.identity.intro}
                    onChange={(intro) => change('identity', { intro })}
                    errors={errors}
                    rows={3}
                    maxLength={600}
                    hint={t('websiteEditor.introHint')}
                    className="sm:col-span-2"
                />
                <p className="text-sm text-muted-foreground sm:col-span-2">
                    {t('homepage.theLogoComesFromSettings')}{' '}
                    <Link
                        href={madrasaProfile.url()}
                        className="font-medium text-brand-ink underline underline-offset-4"
                    >
                        {t('websiteEditor.openProfile')}
                    </Link>
                </p>
            </Group>
            <Group title={t('homepage.announcement')}>
                <div className="sm:col-span-2">
                    <CheckField
                        label={t('homepage.showAnnouncementInTheTop')}
                        checked={data.announcement.enabled}
                        onChange={(enabled) =>
                            change('announcement', { enabled })
                        }
                    />
                </div>
                <WordsField
                    label={t('homepage.announcement')}
                    name="announcement.text"
                    lang={lang}
                    value={data.announcement.text}
                    onChange={(text) => change('announcement', { text })}
                    errors={errors}
                    maxLength={250}
                />
                <LinkField
                    label={t('homepage.announcementLink')}
                    value={data.announcement.url}
                    onChange={(url) => change('announcement', { url })}
                    error={errors['announcement.url']}
                />
            </Group>
        </PanelForm>
    );
}

export function AboutPanel({ settings }: { settings: Settings }) {
    const { t } = useI18n();
    const { data, errors, change, lang, frame } = usePanel(
        settings,
        ['about'],
        ({ about }) => [
            about.intro,
            about.mission,
            about.vision,
            about.history,
            about.founder,
        ],
    );
    const box = (
        key: 'intro' | 'mission' | 'vision' | 'history' | 'founder',
        label: TranslationKey,
        rows: number,
        maxLength: number,
        wide = false,
    ) => (
        <WordsField
            label={t(label)}
            name={`about.${key}`}
            lang={lang}
            value={data.about[key]}
            onChange={(text) => change('about', { [key]: text })}
            errors={errors}
            rows={rows}
            maxLength={maxLength}
            className={wide ? 'sm:col-span-2' : ''}
        />
    );

    return (
        <PanelForm
            title={t('websiteEditor.tab.about')}
            hint={t('websiteEditor.aboutHint')}
            frame={frame}
        >
            <Group title={t('websiteEditor.madrasaGroup')}>
                {box('intro', 'homepage.introduction', 4, 3000, true)}
                {box('mission', 'homepage.mission', 3, 3000)}
                {box('vision', 'homepage.vision', 3, 3000)}
                {box('history', 'homepage.history', 6, 20000, true)}
                <Field
                    label={t('homepage.establishedOn')}
                    error={errors['about.established']}
                >
                    <input
                        type="date"
                        className={inputClass}
                        value={data.about.established ?? ''}
                        onChange={(event) =>
                            change('about', {
                                established: event.target.value,
                            })
                        }
                    />
                </Field>
                <div className="sm:col-span-2">
                    <PictureSlot
                        slot="about"
                        label={t('websiteEditor.campusPhoto')}
                        path={settings.about.image_path}
                    />
                </div>
            </Group>
            <Group title={t('websiteEditor.founderGroup')}>
                {box('founder', 'homepage.founderIntroduction', 4, 5000, true)}
                <div className="sm:col-span-2">
                    <PictureSlot
                        slot="founder"
                        label={t('websiteEditor.founderPhoto')}
                        path={settings.about.founder_image_path}
                    />
                </div>
            </Group>
        </PanelForm>
    );
}

const SOCIALS = ['facebook', 'youtube', 'instagram', 'tiktok', 'twitter'];

export function ContactPanel({
    settings,
    office,
}: {
    settings: Settings;
    office: Office | null;
}) {
    const { t } = useI18n();
    const codeName = useCodeName();
    const { data, errors, change, lang, frame } = usePanel(
        settings,
        ['contact', 'social'],
        ({ contact }) => [contact.address, contact.hours],
    );
    const { contact } = data;
    const box = (
        key: 'phone' | 'whatsapp' | 'email',
        label: TranslationKey,
        type: string,
    ) => (
        <Field label={t(label)} error={errors[`contact.${key}`]}>
            <input
                type={type}
                dir="ltr"
                maxLength={key === 'email' ? 255 : 30}
                className={inputClass}
                aria-invalid={errors[`contact.${key}`] ? true : undefined}
                value={contact[key] ?? ''}
                onChange={(event) =>
                    change('contact', { [key]: event.target.value })
                }
            />
        </Field>
    );

    return (
        <PanelForm
            title={t('websiteEditor.tab.contact')}
            hint={t('websiteEditor.contactHint')}
            frame={frame}
            actions={
                office &&
                Object.values(office).some(Boolean) && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            const address = words(contact.address);
                            change('contact', {
                                phone: contact.phone || office.phone,
                                whatsapp: contact.whatsapp || office.whatsapp,
                                email: contact.email || office.email,
                                address:
                                    address.ur || address.en || address.ar
                                        ? address
                                        : {
                                              ...address,
                                              [lang]: office.address,
                                          },
                            });
                        }}
                    >
                        <Copy aria-hidden="true" />
                        {t('websiteEditor.copyOffice')}
                    </Button>
                )
            }
        >
            <Group title={t('websiteEditor.reachGroup')}>
                <WordsField
                    label={t('homepage.address')}
                    name="contact.address"
                    lang={lang}
                    value={contact.address}
                    onChange={(address) => change('contact', { address })}
                    errors={errors}
                    maxLength={300}
                />
                <WordsField
                    label={t('homepage.officeHours')}
                    name="contact.hours"
                    lang={lang}
                    value={contact.hours}
                    onChange={(hours) => change('contact', { hours })}
                    errors={errors}
                    maxLength={200}
                />
                {box('phone', 'homepage.phone', 'tel')}
                {box('whatsapp', 'homepage.whatsappWithCode', 'tel')}
                {box('email', 'homepage.email', 'email')}
                <Field
                    label={t('websiteEditor.map')}
                    hint={t('websiteEditor.mapHint')}
                    error={errors['contact.map_embed_url']}
                    className="sm:col-span-2"
                >
                    <input
                        dir="ltr"
                        className={inputClass}
                        placeholder="https://www.google.com/maps/embed?…"
                        aria-invalid={
                            errors['contact.map_embed_url'] ? true : undefined
                        }
                        value={contact.map_embed_url ?? ''}
                        onChange={(event) => {
                            // Google gives a whole piece of code. Only the address in it is needed.
                            const typed = event.target.value.trim();
                            const inside = /src="([^"]+)"/.exec(typed);
                            change('contact', {
                                map_embed_url: inside?.[1] ?? typed,
                            });
                        }}
                    />
                </Field>
            </Group>
            <Group
                title={t('websiteEditor.socialGroup')}
                hint={t('websiteEditor.socialHint')}
            >
                {SOCIALS.map((network) => (
                    <Field
                        key={network}
                        label={codeName(network)}
                        error={errors[`social.${network}`]}
                    >
                        <input
                            type="url"
                            dir="ltr"
                            maxLength={500}
                            className={inputClass}
                            placeholder="https://"
                            aria-invalid={
                                errors[`social.${network}`] ? true : undefined
                            }
                            value={data.social[network] ?? ''}
                            onChange={(event) =>
                                change('social', {
                                    [network]: event.target.value,
                                })
                            }
                        />
                    </Field>
                ))}
            </Group>
        </PanelForm>
    );
}

export function PagesPanel({ settings }: { settings: Settings }) {
    const { t } = useI18n();
    const { data, errors, change, lang, frame } = usePanel(
        settings,
        ['pages'],
        ({ pages }) => Object.values(pages),
    );

    return (
        <PanelForm
            title={t('websiteEditor.tab.pages')}
            hint={t('websiteEditor.pagesHint')}
            frame={frame}
        >
            {(['admissions', 'academics', 'privacy', 'terms'] as const).map(
                (page) => (
                    <Group key={page}>
                        <WordsField
                            label={t(`madrasa.page.${page}`)}
                            name={`pages.${page}`}
                            lang={lang}
                            value={data.pages[page]}
                            onChange={(text) =>
                                change('pages', { [page]: text })
                            }
                            errors={errors}
                            rows={8}
                            maxLength={30000}
                            hint={
                                page === 'privacy' || page === 'terms'
                                    ? t('websiteEditor.pageOnceWritten')
                                    : undefined
                            }
                            className="sm:col-span-2"
                        />
                    </Group>
                ),
            )}
        </PanelForm>
    );
}

const METHODS: [string, TranslationKey | null][] = [
    ['karachi', 'homepage.methodKarachi'],
    ['mwl', 'homepage.methodMwl'],
    ['isna', null],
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

export function PrayerPanel({ settings }: { settings: Settings }) {
    const { t, locale } = useI18n();
    const { data, errors, change, lang, frame } = usePanel(
        settings,
        ['prayer'],
        ({ prayer }) => [prayer.city],
    );
    const { prayer } = data;
    const found = cityAt(prayer.latitude, prayer.longitude);
    const [other, setOther] = useState(
        !found && prayer.latitude !== null && prayer.latitude !== '',
    );
    const number = (key: 'latitude' | 'longitude', label: TranslationKey) => (
        <Field label={t(label)} error={errors[`prayer.${key}`]}>
            <input
                type="number"
                step="any"
                dir="ltr"
                className={inputClass}
                aria-invalid={errors[`prayer.${key}`] ? true : undefined}
                value={prayer[key] ?? ''}
                onChange={(event) =>
                    change('prayer', { [key]: event.target.value })
                }
            />
        </Field>
    );

    return (
        <PanelForm
            title={t('websiteEditor.tab.prayer')}
            hint={t('websiteEditor.prayerHint')}
            frame={frame}
        >
            <Group title={t('websiteEditor.placeGroup')}>
                <Field
                    label={t('websiteEditor.city')}
                    className="sm:col-span-2"
                >
                    <select
                        className={inputClass}
                        value={other ? 'other' : (found?.en ?? '')}
                        onChange={(event) => {
                            const chosen = event.target.value;
                            setOther(chosen === 'other');
                            if (chosen === 'other') return;
                            const city = CITIES.find(({ en }) => en === chosen);
                            change('prayer', {
                                city: words(city),
                                latitude: city?.latitude ?? null,
                                longitude: city?.longitude ?? null,
                            });
                        }}
                    >
                        <option value="">
                            {t('madrasaProfile.noPrayerTimes')}
                        </option>
                        {CITIES.map((city) => (
                            <option key={city.en} value={city.en}>
                                {city[locale]}
                            </option>
                        ))}
                        <option value="other">
                            {t('madrasaProfile.otherPlace')}
                        </option>
                    </select>
                </Field>
                {other && (
                    <>
                        <WordsField
                            label={t('homepage.cityName')}
                            name="prayer.city"
                            lang={lang}
                            value={prayer.city}
                            onChange={(city) => change('prayer', { city })}
                            errors={errors}
                            maxLength={80}
                            className="sm:col-span-2"
                        />
                        {number('latitude', 'homepage.latitude')}
                        {number('longitude', 'homepage.longitude')}
                    </>
                )}
            </Group>
            <Group title={t('websiteEditor.methodGroup')}>
                <Field label={t('homepage.calculationMethod')}>
                    <select
                        className={inputClass}
                        value={prayer.method}
                        onChange={(event) =>
                            change('prayer', { method: event.target.value })
                        }
                    >
                        {METHODS.map(([method, name]) => (
                            <option key={method} value={method}>
                                {name ? t(name) : 'ISNA'}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('homepage.asrMethod')}>
                    <select
                        className={inputClass}
                        value={prayer.asr}
                        onChange={(event) =>
                            change('prayer', { asr: event.target.value })
                        }
                    >
                        <option value="hanafi">{t('homepage.hanafi')}</option>
                        <option value="standard">
                            {t('homepage.otherSchools')}
                        </option>
                    </select>
                </Field>
                <Field label={t('homepage.hijriAdjustment')}>
                    <select
                        className={inputClass}
                        value={prayer.hijri_offset}
                        onChange={(event) =>
                            change('prayer', {
                                hijri_offset: Number(event.target.value),
                            })
                        }
                    >
                        {HIJRI.map(([days, name]) => (
                            <option key={days} value={days}>
                                {t(name)}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    label={t('homepage.timeZone')}
                    error={errors['prayer.timezone']}
                >
                    <input
                        dir="ltr"
                        required
                        className={inputClass}
                        aria-invalid={
                            errors['prayer.timezone'] ? true : undefined
                        }
                        value={prayer.timezone}
                        onChange={(event) =>
                            change('prayer', { timezone: event.target.value })
                        }
                    />
                </Field>
            </Group>
        </PanelForm>
    );
}

export function MorePanel({ settings }: { settings: Settings }) {
    const { t } = useI18n();
    const { data, errors, change, lang, frame } = usePanel(
        settings,
        ['app', 'footer', 'seo'],
        ({ app, footer, seo }) => [
            app.description,
            footer.text,
            seo.title,
            seo.description,
        ],
    );
    const store = (key: 'play_url' | 'store_url', label: TranslationKey) => (
        <Field label={t(label)} error={errors[`app.${key}`]}>
            <input
                type="url"
                dir="ltr"
                maxLength={500}
                className={inputClass}
                placeholder="https://"
                aria-invalid={errors[`app.${key}`] ? true : undefined}
                value={data.app[key] ?? ''}
                onChange={(event) =>
                    change('app', { [key]: event.target.value })
                }
            />
        </Field>
    );

    return (
        <PanelForm
            title={t('websiteEditor.tab.more')}
            hint={t('websiteEditor.moreHint')}
            frame={frame}
        >
            <Group title={t('websiteEditor.footerGroup')}>
                <WordsField
                    label={t('homepage.footerIntroduction')}
                    name="footer.text"
                    lang={lang}
                    value={data.footer.text}
                    onChange={(text) => change('footer', { text })}
                    errors={errors}
                    rows={3}
                    maxLength={500}
                    className="sm:col-span-2"
                />
            </Group>
            <Group
                title={t('websiteEditor.searchGroup')}
                hint={t('websiteEditor.searchHint')}
            >
                <WordsField
                    label={t('homepage.seoTitle')}
                    name="seo.title"
                    lang={lang}
                    value={data.seo.title}
                    onChange={(title) => change('seo', { title })}
                    errors={errors}
                    maxLength={120}
                    className="sm:col-span-2"
                />
                <WordsField
                    label={t('homepage.seoDescription')}
                    name="seo.description"
                    lang={lang}
                    value={data.seo.description}
                    onChange={(description) => change('seo', { description })}
                    errors={errors}
                    rows={3}
                    maxLength={300}
                    className="sm:col-span-2"
                />
            </Group>
            <Group
                title={t('words.sectionApp')}
                hint={t('websiteEditor.appHint')}
            >
                {store('play_url', 'homepage.playLink')}
                {store('store_url', 'homepage.storeLink')}
                <WordsField
                    label={t('homepage.appDescription')}
                    name="app.description"
                    lang={lang}
                    value={data.app.description}
                    onChange={(description) => change('app', { description })}
                    errors={errors}
                    rows={3}
                    maxLength={500}
                    className="sm:col-span-2"
                />
                <div className="sm:col-span-2">
                    <PictureSlot
                        slot="app"
                        label={t('websiteEditor.appPhoto')}
                        path={settings.app.image_path}
                    />
                </div>
            </Group>
        </PanelForm>
    );
}
