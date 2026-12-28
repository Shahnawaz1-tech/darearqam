import { useForm, usePage } from '@inertiajs/react';
import { Clock, Mail, MapPin, MessageCircle, Phone } from 'lucide-react';
import type { FormEvent } from 'react';
import { useI18n } from '@/lib/i18n';
import { send } from '@/routes/contact';
import { telHref, whatsappHref } from './chrome';
import type { Site } from './types';
import { BTN_PRIMARY, FIELD } from './ui';

export default function ContactBlock({ site }: { site: Site }) {
    const { t } = useI18n();
    const { flash } = usePage<{
        flash: { contact_success?: boolean; contact_error?: string };
    }>().props;
    const form = useForm({
        name: '',
        phone: '',
        email: '',
        topic: '',
        message: '',
        website: '',
    });
    const { data, setData, errors, processing } = form;
    const ownAddress = site.base !== '/madrasa';

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(ownAddress ? `${site.base}/contact` : send.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    const field = (
        key: 'name' | 'phone' | 'email' | 'topic',
        label: string,
        type = 'text',
        required = true,
    ) => (
        <div>
            <label
                htmlFor={`contact-${key}`}
                className="mb-1 block text-sm font-semibold"
            >
                {label}
            </label>
            <input
                id={`contact-${key}`}
                type={type}
                dir={type === 'tel' || type === 'email' ? 'ltr' : undefined}
                value={data[key]}
                onChange={(e) => setData(key, e.target.value)}
                required={required}
                aria-invalid={!!errors[key]}
                className={FIELD}
            />
            {errors[key] && (
                <p role="alert" className="mt-1 text-sm text-red-700">
                    {errors[key]}
                </p>
            )}
        </div>
    );

    const rows = [
        {
            icon: MapPin,
            label: t('madrasa.addressLabel'),
            value: site.contact.address,
        },
        {
            icon: Phone,
            label: t('madrasa.phoneLabel'),
            value: site.contact.phone,
            href: telHref(site.contact.phone),
        },
        {
            icon: MessageCircle,
            label: 'WhatsApp',
            value: site.contact.whatsapp,
            href: whatsappHref(site.contact.whatsapp),
        },
        {
            icon: Mail,
            label: t('madrasa.emailLabel'),
            value: site.contact.email,
            href: `mailto:${site.contact.email}`,
        },
        {
            icon: Clock,
            label: t('madrasa.hoursLabel'),
            value: site.contact.hours,
        },
    ].filter((row) => row.value);
    // Without a detail to show, the form does not stand beside an empty half.
    const alone = rows.length === 0 && !site.contact.map;

    return (
        <div
            className={`grid gap-8 ${alone ? 'mx-auto max-w-2xl' : 'lg:grid-cols-2'}`}
        >
            <div className={`min-w-0 space-y-5 ${alone ? 'hidden' : ''}`}>
                {rows.map(({ icon: Icon, label, value, href }) => (
                    <div key={label} className="flex items-center gap-4">
                        <span className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-forest/8 text-forest">
                            <Icon className="size-5" />
                        </span>
                        <div className="min-w-0">
                            <p className="text-sm font-semibold text-sage">
                                {label}
                            </p>
                            {href ? (
                                <a
                                    href={href}
                                    className="break-all hover:text-forest hover:underline"
                                >
                                    <bdi dir="ltr">{value}</bdi>
                                </a>
                            ) : (
                                <p>{value}</p>
                            )}
                        </div>
                    </div>
                ))}
                {site.contact.map && (
                    <iframe
                        src={site.contact.map}
                        title={t('madrasa.map')}
                        loading="lazy"
                        referrerPolicy="no-referrer-when-downgrade"
                        className="h-72 w-full rounded-xl border border-forest/15"
                    />
                )}
            </div>
            <form
                onSubmit={submit}
                className="grid gap-4 self-start rounded-2xl border border-forest/10 bg-ivory p-5 shadow-sm sm:grid-cols-2 sm:p-8"
            >
                <h3 className="text-lg font-bold text-forest sm:col-span-2">
                    {t('madrasa.writeUs')}
                </h3>
                {field('name', t('madrasa.fullName'))}
                {field('phone', t('madrasa.phone'), 'tel')}
                {field('email', t('madrasa.email'), 'email', false)}
                {field('topic', t('madrasa.subject'))}
                <div className="sm:col-span-2">
                    <label
                        htmlFor="contact-message"
                        className="mb-1 block text-sm font-semibold"
                    >
                        {t('madrasa.message')}
                    </label>
                    <textarea
                        id="contact-message"
                        rows={5}
                        maxLength={2000}
                        required
                        value={data.message}
                        onChange={(e) => setData('message', e.target.value)}
                        className={`${FIELD} h-auto py-3`}
                    />
                    {errors.message && (
                        <p role="alert" className="mt-1 text-sm text-red-700">
                            {errors.message}
                        </p>
                    )}
                </div>
                {/* Honeypot: hidden from people and screen readers. */}
                <input
                    type="text"
                    name="website"
                    tabIndex={-1}
                    autoComplete="off"
                    aria-hidden="true"
                    value={data.website}
                    onChange={(e) => setData('website', e.target.value)}
                    className="hidden"
                />
                <button
                    type="submit"
                    disabled={processing}
                    className={`${BTN_PRIMARY} sm:col-span-2`}
                >
                    {processing ? t('madrasa.sending') : t('madrasa.send')}
                </button>
                <div aria-live="polite" className="sm:col-span-2">
                    {flash?.contact_success && (
                        <p
                            role="status"
                            className="rounded-lg bg-forest/10 p-3 font-semibold text-forest"
                        >
                            {t('madrasa.sent')}
                        </p>
                    )}
                    {flash?.contact_error && (
                        <p
                            role="alert"
                            className="rounded-lg bg-red-50 p-3 text-red-700"
                        >
                            {flash.contact_error}
                        </p>
                    )}
                </div>
            </form>
        </div>
    );
}
