import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Chrome from '@/components/madrasa/chrome';
import PageHeader from '@/components/madrasa/page-header';
import type { Site } from '@/components/madrasa/types';
import {
    BTN_OUTLINE,
    BTN_PRIMARY,
    FIELD,
    SmartLink,
    useDateFormat,
} from '@/components/madrasa/ui';
import { useI18n } from '@/lib/i18n';

type Application = {
    number: string;
    student: string;
    status:
        | 'pending'
        | 'under_review'
        | 'correction_requested'
        | 'approved'
        | 'rejected';
    message: string | null;
    sent_at: string | null;
};

export default function ApplyStatus({
    site,
    application,
    sent,
}: {
    site: Site;
    application: Application | null;
    sent: boolean;
}) {
    const { t } = useI18n();
    const formatDate = useDateFormat();
    const address = `${site.base}/apply/status`;

    return (
        <Chrome site={site} title={t('apply.check')}>
            <PageHeader title={t('apply.check')} />
            <div className="mx-auto max-w-2xl space-y-6 px-4 py-10 sm:px-6">
                {application ? (
                    <section className="rounded-2xl border border-forest/10 bg-ivory p-5 sm:p-8">
                        {sent && (
                            <p
                                role="status"
                                className="mb-5 rounded-lg bg-forest/10 p-4 font-semibold text-forest"
                            >
                                {t('apply.received')}
                            </p>
                        )}
                        <p className="text-sm text-sage">{t('apply.number')}</p>
                        <p
                            dir="ltr"
                            className="text-3xl font-bold tracking-wider text-forest select-all rtl:text-end"
                        >
                            {application.number}
                        </p>
                        {sent && (
                            <p className="mt-2 text-sm font-semibold">
                                {t('apply.keepNumber')}
                            </p>
                        )}
                        <dl className="mt-5 grid gap-4 sm:grid-cols-2">
                            <div>
                                <dt className="text-sm text-sage">
                                    {t('apply.student_name')}
                                </dt>
                                <dd className="font-semibold">
                                    <bdi>{application.student}</bdi>
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm text-sage">
                                    {t('apply.sentOn')}
                                </dt>
                                <dd className="font-semibold">
                                    {formatDate(application.sent_at)}
                                </dd>
                            </div>
                        </dl>
                        <div className="mt-5 rounded-xl border border-gold bg-white p-4">
                            <p className="font-bold">
                                {t(`apply.status.${application.status}`)}
                            </p>
                            <p className="mt-1">
                                {t(`apply.statusText.${application.status}`)}
                            </p>
                            {application.message && (
                                <p
                                    dir="auto"
                                    className="mt-3 border-s-4 border-gold ps-3 whitespace-pre-line"
                                >
                                    {application.message}
                                </p>
                            )}
                        </div>
                        <div className="mt-6 flex flex-wrap gap-3">
                            <SmartLink
                                href="/madrasa/page/contact"
                                className={BTN_PRIMARY}
                            >
                                {t('apply.contact')}
                            </SmartLink>
                            <button
                                type="button"
                                className={BTN_OUTLINE}
                                onClick={() => router.delete(address)}
                            >
                                {t('apply.another')}
                            </button>
                        </div>
                    </section>
                ) : (
                    <Lookup address={address} />
                )}
                {!application && site.apply && (
                    <p className="text-center">
                        <SmartLink
                            href="/madrasa/apply"
                            className="font-semibold text-forest underline underline-offset-4"
                        >
                            {t('apply.new')}
                        </SmartLink>
                    </p>
                )}
            </div>
        </Chrome>
    );
}

function Lookup({ address }: { address: string }) {
    const { t } = useI18n();
    const form = useForm({ number: '', phone: '' });

    return (
        <form
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                form.post(address, { preserveScroll: true });
            }}
            className="space-y-4 rounded-2xl border border-forest/10 bg-ivory p-5 sm:p-8"
        >
            <p>{t('apply.lookupHint')}</p>
            {(['number', 'phone'] as const).map((key) => (
                <div key={key}>
                    <label
                        htmlFor={`lookup-${key}`}
                        className="mb-1 block text-sm font-semibold"
                    >
                        {t(
                            key === 'number'
                                ? 'apply.number'
                                : 'apply.father_mobile',
                        )}
                    </label>
                    <input
                        id={`lookup-${key}`}
                        type={key === 'phone' ? 'tel' : 'text'}
                        dir="ltr"
                        required
                        autoCapitalize={
                            key === 'number' ? 'characters' : undefined
                        }
                        placeholder={
                            key === 'number' ? 'A26-7K3M9Q' : '0300 1234567'
                        }
                        value={form.data[key]}
                        onChange={(event) =>
                            form.setData(key, event.target.value)
                        }
                        aria-invalid={!!form.errors[key]}
                        className={FIELD}
                    />
                    {form.errors[key] && (
                        <p role="alert" className="mt-1 text-sm text-red-700">
                            {form.errors[key]}
                        </p>
                    )}
                </div>
            ))}
            <button
                type="submit"
                disabled={form.processing}
                className={BTN_PRIMARY}
            >
                {t('apply.check')}
            </button>
        </form>
    );
}
