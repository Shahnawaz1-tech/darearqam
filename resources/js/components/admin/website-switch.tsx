import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Field, useSave } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { website as publish } from '@/routes/admin/homepage';

export type Website = {
    enabled: boolean;
    always_open: boolean;
    slug: string | null;
    url: string | null;
    /** What stands before and after the name in the address. */
    base: string;
    ending: string;
};

/** Opens or closes the madrasa's website and sets its address. */
export function WebsiteSwitch({ website }: { website: Website }) {
    const { t } = useI18n();
    const { options } = useSave();
    const open = website.enabled || website.always_open;
    const form = useForm({
        enabled: website.enabled,
        slug: website.slug ?? '',
    });

    function send(enabled: boolean) {
        form.transform((data) => ({ ...data, enabled }));
        form.put(publish.url(), {
            ...options(),
            onSuccess: (page) => {
                options().onSuccess(page);
                form.setDefaults();
            },
        });
    }

    return (
        <section className={cardClass}>
            <h2 className="flex flex-wrap items-center gap-2 font-semibold">
                {t('website.title')}
                <span
                    className={`rounded-md px-2 py-0.5 text-xs ${open ? 'bg-success-soft text-success-ink' : 'bg-muted text-muted-foreground'}`}
                >
                    {t(open ? 'website.on' : 'website.off')}
                </span>
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">
                {t(open ? 'website.onHint' : 'website.offHint')}{' '}
                {open && website.url && (
                    <a
                        href={website.url}
                        target="_blank"
                        rel="noopener"
                        className="break-all text-brand-ink underline"
                    >
                        <bdi dir="ltr">{website.url}</bdi>
                    </a>
                )}
            </p>
            {website.always_open && (
                <p className="mt-1 text-sm text-muted-foreground">
                    {t('website.always')}
                </p>
            )}
            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    send(website.enabled);
                }}
                className="mt-3 grid gap-3"
            >
                <Field
                    label={t('website.address')}
                    hint={t('website.addressHint')}
                    error={form.errors.slug}
                >
                    <span
                        dir="ltr"
                        className="flex flex-wrap items-center gap-2"
                    >
                        {website.base && (
                            <span className="text-sm break-all text-muted-foreground">
                                {website.base}
                            </span>
                        )}
                        <input
                            required
                            minLength={3}
                            maxLength={60}
                            autoCapitalize="none"
                            spellCheck={false}
                            className={`${inputClass} max-w-72`}
                            value={form.data.slug}
                            onChange={(event) =>
                                form.setData('slug', event.target.value)
                            }
                        />
                        {website.ending && (
                            <span className="text-sm break-all text-muted-foreground">
                                {website.ending}
                            </span>
                        )}
                    </span>
                </Field>
                <div className="flex flex-wrap gap-2">
                    <Button
                        variant="outline"
                        disabled={form.processing || !form.isDirty}
                    >
                        {t('website.saveAddress')}
                    </Button>
                    {!website.always_open && (
                        <Button
                            type="button"
                            variant={website.enabled ? 'outline' : 'default'}
                            disabled={form.processing}
                            onClick={() => send(!website.enabled)}
                        >
                            {t(
                                website.enabled
                                    ? 'website.close'
                                    : 'website.open',
                            )}
                        </Button>
                    )}
                </div>
            </form>
        </section>
    );
}
