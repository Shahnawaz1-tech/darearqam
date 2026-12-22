import { Head, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp } from 'lucide-react';
import { useState } from 'react';
import { AuthStatus } from '@/components/auth/auth-status';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { LOCALES, useI18n } from '@/lib/i18n';
import type { Locale, TranslationKey } from '@/lib/i18n';
import { update } from '@/routes/platform/site';
import type { SiteContent } from '@/types/site';

const SHORT = ['hero_title', 'primary_cta', 'secondary_cta'] as const;
const FIELDS = [
    ['hero_title', 120],
    ['hero_subtitle', 300],
    ['primary_cta', 40],
    ['secondary_cta', 40],
    ['announcement', 200],
    ['contact_address', 300],
    ['footer_text', 300],
    ['privacy', 30000],
    ['terms', 30000],
] as const;

const control =
    'w-full rounded-lg border border-input bg-card px-3 py-2 text-sm text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

export default function SiteSettings({ site }: { site: SiteContent }) {
    const { t } = useI18n();
    const [language, setLanguage] = useState<Locale>('en');
    const [saved, setSaved] = useState(false);
    const form = useForm<SiteContent>(site);
    const errors = form.errors as Record<string, string>;

    function move(index: number, by: number) {
        const features = [...form.data.features];
        [features[index], features[index + by]] = [
            features[index + by],
            features[index],
        ];
        form.setData('features', features);
    }

    function submit(event: React.FormEvent) {
        event.preventDefault();
        setSaved(false);
        form.put(update.url(), {
            preserveScroll: true,
            onSuccess: () => setSaved(true),
        });
    }

    return (
        <>
            <Head title={t('nav.websiteContent')} />
            <main className="bg-page p-3 sm:p-5 lg:p-7">
                <form
                    onSubmit={submit}
                    noValidate
                    className="mx-auto grid max-w-3xl gap-5"
                >
                    <header>
                        <h1 className="text-2xl font-bold text-brand-ink">
                            {t('nav.websiteContent')}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('platform.site.description')}
                        </p>
                    </header>

                    <section className="grid gap-4 rounded-2xl border border-border bg-card p-5">
                        <div className="grid gap-1.5">
                            <Label htmlFor="language">
                                {t('platform.site.language')}
                            </Label>
                            <select
                                id="language"
                                value={language}
                                onChange={(event) =>
                                    setLanguage(event.target.value as Locale)
                                }
                                className={control}
                            >
                                {LOCALES.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.native}
                                    </option>
                                ))}
                            </select>
                        </div>
                        {FIELDS.map(([field, max]) => {
                            const id = `${field}-${language}`;
                            const props = {
                                id,
                                value: form.data[field][language],
                                maxLength: max,
                                dir: language === 'en' ? 'ltr' : 'rtl',
                                'aria-invalid':
                                    !!errors[`${field}.${language}`],
                                onChange: (
                                    event: React.ChangeEvent<
                                        HTMLInputElement | HTMLTextAreaElement
                                    >,
                                ) =>
                                    form.setData(field, {
                                        ...form.data[field],
                                        [language]: event.target.value,
                                    }),
                            };
                            const long =
                                field === 'privacy' || field === 'terms';

                            return (
                                <div key={field} className="grid gap-1.5">
                                    <Label htmlFor={id}>
                                        {t(
                                            `platform.site.${field}` as TranslationKey,
                                        )}
                                    </Label>
                                    {(SHORT as readonly string[]).includes(
                                        field,
                                    ) ? (
                                        <Input {...props} />
                                    ) : (
                                        <textarea
                                            {...props}
                                            rows={long ? 10 : 3}
                                            className={control}
                                        />
                                    )}
                                    <InputError
                                        message={errors[`${field}.${language}`]}
                                    />
                                </div>
                            );
                        })}
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.announcement_enabled}
                                onChange={(event) =>
                                    form.setData(
                                        'announcement_enabled',
                                        event.target.checked,
                                    )
                                }
                                className="size-4 accent-[var(--brand-solid)]"
                            />
                            {t('platform.site.announcementEnabled')}
                        </label>
                    </section>

                    <section className="grid gap-4 rounded-2xl border border-border bg-card p-5 sm:grid-cols-2">
                        {(['contact_email', 'contact_phone'] as const).map(
                            (field) => (
                                <div key={field} className="grid gap-1.5">
                                    <Label htmlFor={field}>
                                        {t(
                                            field === 'contact_email'
                                                ? 'platform.site.contactEmail'
                                                : 'platform.site.contactPhone',
                                        )}
                                    </Label>
                                    <Input
                                        id={field}
                                        type={
                                            field === 'contact_email'
                                                ? 'email'
                                                : 'tel'
                                        }
                                        dir="ltr"
                                        value={form.data[field]}
                                        aria-invalid={!!errors[field]}
                                        onChange={(event) =>
                                            form.setData(
                                                field,
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={errors[field]} />
                                </div>
                            ),
                        )}
                    </section>

                    <fieldset className="rounded-2xl border border-border bg-card p-5">
                        <legend className="px-1 text-sm font-semibold">
                            {t('platform.site.features')}
                        </legend>
                        <ol className="grid gap-2">
                            {form.data.features.map((feature, index) => {
                                const name = t(
                                    `site.feature.${feature.key}.title` as TranslationKey,
                                );

                                return (
                                    <li
                                        key={feature.key}
                                        className="flex items-center gap-3 rounded-lg border border-border px-3 py-2"
                                    >
                                        <span className="min-w-0 flex-1 truncate text-sm">
                                            {name}
                                        </span>
                                        <label className="flex items-center gap-1.5 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={feature.visible}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'features',
                                                        form.data.features.map(
                                                            (item, i) =>
                                                                i === index
                                                                    ? {
                                                                          ...item,
                                                                          visible:
                                                                              event
                                                                                  .target
                                                                                  .checked,
                                                                      }
                                                                    : item,
                                                        ),
                                                    )
                                                }
                                                className="size-4 accent-[var(--brand-solid)]"
                                            />
                                            {t('platform.site.visible')}
                                        </label>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            disabled={index === 0}
                                            onClick={() => move(index, -1)}
                                            aria-label={t(
                                                'platform.site.moveUp',
                                                { name },
                                            )}
                                        >
                                            <ArrowUp />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            disabled={
                                                index ===
                                                form.data.features.length - 1
                                            }
                                            onClick={() => move(index, 1)}
                                            aria-label={t(
                                                'platform.site.moveDown',
                                                { name },
                                            )}
                                        >
                                            <ArrowDown />
                                        </Button>
                                    </li>
                                );
                            })}
                        </ol>
                    </fieldset>

                    <div>
                        <AuthStatus tone="error">
                            {form.hasErrors ? t('platform.site.error') : null}
                        </AuthStatus>
                        <AuthStatus>
                            {saved ? t('platform.site.saved') : null}
                        </AuthStatus>
                        <Button
                            type="submit"
                            disabled={form.processing}
                            aria-busy={form.processing}
                        >
                            {form.processing
                                ? t('platform.site.saving')
                                : t('platform.site.save')}
                        </Button>
                    </div>
                </form>
            </main>
        </>
    );
}
