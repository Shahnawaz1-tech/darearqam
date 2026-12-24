import { useForm } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useState } from 'react';
import { AuthStatus } from '@/components/auth/auth-status';
import { AuthField } from '@/components/auth/auth-field';
import {
    primaryButton,
    secondaryButton,
} from '@/components/public/public-chrome';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { authInputClass } from '@/layouts/auth/auth-simple-layout';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { store } from '@/routes/demo-requests';

export type RequestType = 'demo' | 'pricing' | 'contact';

type Fields = {
    type: RequestType;
    madrasa_name: string;
    contact_name: string;
    email: string;
    phone: string;
    city: string;
    branches: string;
    message: string;
    website: string;
};

const TEXT_FIELDS: {
    name:
        | 'madrasa_name'
        | 'contact_name'
        | 'email'
        | 'phone'
        | 'city'
        | 'branches';
    label: TranslationKey;
    type: string;
    autoComplete: string;
    maxLength?: number;
    ltr?: boolean;
}[] = [
    {
        name: 'madrasa_name',
        label: 'site.form.madrasa',
        type: 'text',
        autoComplete: 'organization',
        maxLength: 150,
    },
    {
        name: 'contact_name',
        label: 'site.form.name',
        type: 'text',
        autoComplete: 'name',
        maxLength: 100,
    },
    {
        name: 'email',
        label: 'site.form.email',
        type: 'email',
        autoComplete: 'email',
        maxLength: 255,
        ltr: true,
    },
    {
        name: 'phone',
        label: 'site.form.phone',
        type: 'tel',
        autoComplete: 'tel',
        maxLength: 30,
        ltr: true,
    },
    {
        name: 'city',
        label: 'site.form.city',
        type: 'text',
        autoComplete: 'address-level2',
        maxLength: 100,
    },
    {
        name: 'branches',
        label: 'site.form.branches',
        type: 'number',
        autoComplete: 'off',
        ltr: true,
    },
];

export function DemoForm({
    type,
    onTypeChange,
}: {
    type: RequestType;
    onTypeChange: (type: RequestType) => void;
}) {
    const { t } = useI18n();
    const [submitted, setSubmitted] = useState(false);
    const form = useForm<Fields>({
        type,
        madrasa_name: '',
        contact_name: '',
        email: '',
        phone: '',
        city: '',
        branches: '1',
        message: '',
        website: '',
    });
    const errors = form.errors as Partial<
        Record<keyof Fields | 'form', string>
    >;

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;
        const element = event.currentTarget;
        form.transform((data) => ({ ...data, type }));
        form.post(store.url(), {
            preserveScroll: true,
            // Validation failures also return a successful visit, so check for errors first.
            onSuccess: (page) => {
                if (Object.keys(page.props.errors ?? {}).length > 0) return;
                setSubmitted(true);
                form.reset();
            },
            onError: () => {
                requestAnimationFrame(() =>
                    element
                        .querySelector<HTMLElement>('[aria-invalid="true"]')
                        ?.focus(),
                );
            },
        });
    }

    if (submitted) {
        return (
            <div role="status" className="py-10 text-center">
                <CheckCircle2
                    className="mx-auto size-12 text-success-ink"
                    aria-hidden
                />
                <h3 className="mt-4 text-lg font-bold text-foreground">
                    {t('site.form.success')}
                </h3>
                <p className="mt-2 text-sm text-muted-foreground">
                    {t('site.form.successBody')}
                </p>
                <button
                    type="button"
                    onClick={() => setSubmitted(false)}
                    className={`${secondaryButton} mt-6`}
                >
                    {t('site.form.another')}
                </button>
            </div>
        );
    }

    return (
        <form
            onSubmit={submit}
            noValidate
            className="grid gap-4 sm:grid-cols-2"
        >
            <div className="sm:col-span-2">
                <AuthStatus tone="error">
                    {errors.form ??
                        (form.hasErrors ? t('site.form.error') : null)}
                </AuthStatus>
                <AuthField
                    id="demo-type"
                    label={t('site.form.type')}
                    error={errors.type}
                >
                    {(field) => (
                        <select
                            {...field}
                            value={type}
                            onChange={(event) =>
                                onTypeChange(event.target.value as RequestType)
                            }
                            className={`${authInputClass} w-full border px-3 text-sm`}
                        >
                            <option value="demo">
                                {t('site.form.type.demo')}
                            </option>
                            <option value="pricing">
                                {t('site.form.type.pricing')}
                            </option>
                            <option value="contact">
                                {t('site.form.type.contact')}
                            </option>
                        </select>
                    )}
                </AuthField>
            </div>

            {TEXT_FIELDS.map((item) => (
                <AuthField
                    key={item.name}
                    id={`demo-${item.name}`}
                    label={t(item.label)}
                    error={errors[item.name]}
                >
                    {(field) => (
                        <Input
                            {...field}
                            type={item.type}
                            autoComplete={item.autoComplete}
                            maxLength={item.maxLength}
                            min={item.type === 'number' ? 1 : undefined}
                            max={item.type === 'number' ? 500 : undefined}
                            dir={item.ltr ? 'ltr' : undefined}
                            required
                            value={form.data[item.name]}
                            onChange={(event) =>
                                form.setData(item.name, event.target.value)
                            }
                            className={authInputClass}
                        />
                    )}
                </AuthField>
            ))}

            <div className="sm:col-span-2">
                <AuthField
                    id="demo-message"
                    label={t('site.form.message')}
                    error={errors.message}
                >
                    {(field) => (
                        <textarea
                            {...field}
                            rows={4}
                            maxLength={2000}
                            value={form.data.message}
                            onChange={(event) =>
                                form.setData('message', event.target.value)
                            }
                            className={`${authInputClass} h-auto w-full border p-3 text-sm focus-visible:ring-[3px] focus-visible:outline-none`}
                        />
                    )}
                </AuthField>
            </div>

            {/* Honeypot: hidden from people, filled in by simple bots. */}
            <div className="sr-only" aria-hidden="true">
                <label htmlFor="demo-website">{t('nav.homepage')}</label>
                <input
                    id="demo-website"
                    tabIndex={-1}
                    autoComplete="off"
                    value={form.data.website}
                    onChange={(event) =>
                        form.setData('website', event.target.value)
                    }
                />
            </div>

            <div className="sm:col-span-2">
                <button
                    type="submit"
                    disabled={form.processing}
                    aria-busy={form.processing}
                    className={`${primaryButton} w-full sm:w-auto`}
                >
                    {form.processing && <Spinner />}
                    {form.processing
                        ? t('site.form.submitting')
                        : t('site.form.submit')}
                </button>
            </div>
        </form>
    );
}
