import { Head, Link, router } from '@inertiajs/react';
import { Inbox, Mail, Phone } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { update } from '@/routes/platform/demo-requests';

type Status = 'new' | 'in_progress' | 'resolved';

type DemoRequest = {
    id: number;
    type: 'demo' | 'pricing' | 'contact';
    madrasa_name: string;
    contact_name: string;
    email: string;
    phone: string;
    city: string;
    branches: number;
    message: string | null;
    status: Status;
    created_at: string | null;
};

type Props = {
    requests: {
        data: DemoRequest[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
};

const NEXT: Record<Status, { status: Status; label: TranslationKey }[]> = {
    new: [
        { status: 'in_progress', label: 'platform.demo.start' },
        { status: 'resolved', label: 'platform.demo.resolve' },
    ],
    in_progress: [{ status: 'resolved', label: 'platform.demo.resolve' }],
    resolved: [{ status: 'new', label: 'platform.demo.reopen' }],
};

export default function DemoRequests({ requests }: Props) {
    const { t, locale } = useI18n();

    return (
        <>
            <Head title={t('nav.demoRequests')} />
            <main className="bg-page p-3 sm:p-5 lg:p-7">
                <header className="mb-6 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-brand-ink">
                            {t('nav.demoRequests')}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('platform.demo.description')}
                        </p>
                    </div>
                    <span className="rounded-full bg-card px-3 py-1 text-sm text-muted-foreground">
                        {t('platform.demo.total', { count: requests.total })}
                    </span>
                </header>

                {requests.data.length === 0 ? (
                    <section className="rounded-2xl border border-dashed border-border-strong bg-card px-6 py-16 text-center">
                        <Inbox
                            className="mx-auto size-10 text-foreground-faint"
                            aria-hidden="true"
                        />
                        <p className="mt-3 font-medium text-foreground-secondary">
                            {t('platform.demo.empty')}
                        </p>
                        <p className="mt-1 text-sm text-foreground-faint">
                            {t('platform.demo.emptyBody')}
                        </p>
                    </section>
                ) : (
                    <ul className="grid gap-4 lg:grid-cols-2">
                        {requests.data.map((item) => (
                            <li
                                key={item.id}
                                className="rounded-2xl border border-border bg-card p-5"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <h2 className="font-semibold break-words text-foreground">
                                            {item.madrasa_name}
                                        </h2>
                                        <p className="text-sm break-words text-muted-foreground">
                                            {item.contact_name} · {item.city} ·{' '}
                                            {t('platform.demo.branches', {
                                                count: item.branches,
                                            })}
                                        </p>
                                    </div>
                                    <span className="rounded-full bg-muted px-3 py-1 text-xs font-semibold text-foreground">
                                        {t(
                                            `platform.demo.status.${item.status}` as TranslationKey,
                                        )}
                                    </span>
                                </div>
                                <p className="mt-2 text-xs text-muted-foreground">
                                    {t(
                                        `site.form.type.${item.type}` as TranslationKey,
                                    )}
                                    {item.created_at &&
                                        ` · ${new Date(item.created_at).toLocaleString(locale === 'en' ? 'en-GB' : `${locale}-PK`)}`}
                                </p>
                                {item.message && (
                                    <p
                                        dir="auto"
                                        className="mt-3 text-sm break-words whitespace-pre-line"
                                    >
                                        {item.message}
                                    </p>
                                )}
                                <div className="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-sm">
                                    <a
                                        href={`mailto:${item.email}`}
                                        dir="ltr"
                                        className="inline-flex items-center gap-1.5 break-all text-brand-ink hover:underline"
                                    >
                                        <Mail className="size-4" aria-hidden />
                                        {item.email}
                                    </a>
                                    <a
                                        href={`tel:${item.phone.replace(/[^+\d]/g, '')}`}
                                        dir="ltr"
                                        className="inline-flex items-center gap-1.5 text-brand-ink hover:underline"
                                    >
                                        <Phone className="size-4" aria-hidden />
                                        {item.phone}
                                    </a>
                                </div>
                                <div className="mt-4 flex flex-wrap gap-2">
                                    {NEXT[item.status].map((action) => (
                                        <Button
                                            key={action.status}
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.patch(
                                                    update.url(item.id),
                                                    { status: action.status },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {t(action.label)}
                                        </Button>
                                    ))}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                {requests.links.length > 3 && (
                    <nav
                        aria-label={t('platform.demo.pages')}
                        className="mt-6 flex flex-wrap gap-2"
                    >
                        {requests.links.map((link, index) => {
                            const label = link.label
                                .replace(/<[^>]*>/g, '')
                                .replace('&laquo;', '«')
                                .replace('&raquo;', '»');

                            return link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    aria-current={
                                        link.active ? 'page' : undefined
                                    }
                                    className={`rounded-lg border border-border px-3 py-1.5 text-sm ${link.active ? 'bg-brand text-brand-foreground' : 'bg-card'}`}
                                >
                                    {label}
                                </Link>
                            ) : (
                                <span
                                    key={index}
                                    className="rounded-lg px-3 py-1.5 text-sm text-foreground-faint"
                                >
                                    {label}
                                </span>
                            );
                        })}
                    </nav>
                )}
            </main>
        </>
    );
}
