import { Head, Link, router } from '@inertiajs/react';
import {
    Check,
    ClipboardList,
    Clock3,
    Inbox,
    Phone,
    RotateCcw,
} from 'lucide-react';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { formatDateTime } from '@/components/exams/shared';
import {
    create as createApplication,
    show as showApplication,
} from '@/routes/admin/admission-applications';

type Inquiry = {
    id: number;
    name: string;
    phone: string;
    email: string | null;
    topic: string;
    message: string;
    status: 'new' | 'in_progress' | 'resolved';
    created_at: string | null;
    /** The admission application made from it. */
    application_id: number | null;
};

type Props = {
    inquiries: {
        data: Inquiry[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
};

const statusLabel: Record<Inquiry['status'], TranslationKey> = {
    new: 'contactInquiries.new',
    in_progress: 'platform.demo.status.in_progress',
    resolved: 'contactInquiries.resolved',
};

function paginationLabel(label: string): string {
    return label
        .replace(/<[^>]*>/g, '')
        .replaceAll('&laquo;', '«')
        .replaceAll('&raquo;', '»');
}

export default function ContactInquiries({ inquiries }: Props) {
    const { t, locale } = useI18n();
    function update(inquiry: Inquiry, status: Inquiry['status']) {
        router.patch(
            `/admin/contact-inquiries/${inquiry.id}`,
            { status },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title={t('nav.contactInquiries')} />
            <main className="min-h-[calc(100svh-72px)] bg-page p-3 sm:p-5 lg:p-7">
                <header className="mb-6 flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-brand-ink">
                            {t('nav.contactInquiries')}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('contactInquiries.reviewRequestsSentThroughThe')}
                        </p>
                    </div>
                    <span className="rounded-full bg-card px-3 py-1 text-sm text-muted-foreground">
                        {t('contactInquiries.totalTotal', {
                            total: inquiries.total,
                        })}
                    </span>
                </header>

                {inquiries.data.length === 0 ? (
                    <section className="rounded-2xl border border-dashed border-border-strong bg-card px-6 py-20 text-center">
                        <Inbox
                            className="mx-auto size-10 text-foreground-faint"
                            aria-hidden="true"
                        />
                        <p className="mt-3 font-medium text-foreground-secondary">
                            {t('contactInquiries.noInquiriesYet')}
                        </p>
                        <p className="mt-1 text-sm text-foreground-faint">
                            {t('platform.demo.emptyBody')}
                        </p>
                    </section>
                ) : (
                    <div className="grid gap-4 lg:grid-cols-2">
                        {inquiries.data.map((inquiry) => (
                            <article
                                key={inquiry.id}
                                className="min-w-0 rounded-2xl border border-border bg-card p-5 shadow-sm"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <h2 className="font-semibold text-foreground">
                                            {inquiry.name}
                                        </h2>
                                        <p className="mt-1 text-sm text-foreground-secondary">
                                            {inquiry.topic}
                                        </p>
                                    </div>
                                    <span
                                        className={`rounded-full px-2.5 py-1 text-xs font-medium ${inquiry.status === 'resolved' ? 'bg-success-soft text-success-ink' : inquiry.status === 'in_progress' ? 'bg-info-soft text-info-ink' : 'bg-warning-soft text-warning-ink'}`}
                                    >
                                        {t(statusLabel[inquiry.status])}
                                    </span>
                                </div>
                                <p className="mt-4 text-sm leading-6 break-words whitespace-pre-wrap text-foreground-secondary">
                                    {inquiry.message}
                                </p>
                                <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                                    <div className="flex flex-wrap gap-x-4 gap-y-2 text-xs text-muted-foreground">
                                        <a
                                            href={`tel:${inquiry.phone}`}
                                            className="inline-flex items-center gap-1.5 hover:text-foreground"
                                        >
                                            <Phone className="size-3.5" />
                                            {inquiry.phone}
                                        </a>
                                        {inquiry.email && (
                                            <a
                                                href={`mailto:${inquiry.email}`}
                                                className="break-all hover:text-foreground"
                                            >
                                                {inquiry.email}
                                            </a>
                                        )}
                                        {inquiry.created_at && (
                                            <span className="inline-flex items-center gap-1.5">
                                                <Clock3 className="size-3.5" />
                                                {formatDateTime(
                                                    inquiry.created_at,
                                                    locale,
                                                )}
                                            </span>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Link
                                            href={
                                                inquiry.application_id
                                                    ? showApplication.url(
                                                          inquiry.application_id,
                                                      )
                                                    : createApplication.url({
                                                          query: {
                                                              inquiry:
                                                                  inquiry.id,
                                                          },
                                                      })
                                            }
                                            className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-border px-3 text-xs font-medium hover:bg-muted"
                                        >
                                            <ClipboardList
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                            {t(
                                                inquiry.application_id
                                                    ? 'contactInquiries.openApplication'
                                                    : 'contactInquiries.makeApplication',
                                            )}
                                        </Link>
                                        {inquiry.status === 'new' && (
                                            <button
                                                onClick={() =>
                                                    update(
                                                        inquiry,
                                                        'in_progress',
                                                    )
                                                }
                                                className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-border px-3 text-xs font-medium hover:bg-muted"
                                            >
                                                <Clock3 className="size-3.5" />
                                                {t(
                                                    'platform.demo.status.in_progress',
                                                )}
                                            </button>
                                        )}
                                        {inquiry.status !== 'resolved' ? (
                                            <button
                                                onClick={() =>
                                                    update(inquiry, 'resolved')
                                                }
                                                className="inline-flex h-9 items-center gap-1.5 rounded-lg bg-brand px-3 text-xs font-medium text-white hover:bg-brand-hover"
                                            >
                                                <Check className="size-3.5" />
                                                {t('platform.demo.resolve')}
                                            </button>
                                        ) : (
                                            <button
                                                onClick={() =>
                                                    update(inquiry, 'new')
                                                }
                                                className="inline-flex h-9 items-center gap-1.5 rounded-lg border border-border px-3 text-xs font-medium hover:bg-muted"
                                            >
                                                <RotateCcw className="size-3.5" />
                                                {t('platform.demo.reopen')}
                                            </button>
                                        )}
                                    </div>
                                </div>
                            </article>
                        ))}
                    </div>
                )}

                {inquiries.links.length > 3 && (
                    <nav
                        aria-label={t('userApprovals.pagination')}
                        className="mt-6 flex flex-wrap justify-center gap-2"
                    >
                        {inquiries.links.map((link, index) => (
                            <Link
                                key={`${link.label}-${index}`}
                                href={link.url ?? '#'}
                                preserveScroll
                                className={`rounded-lg border px-3 py-2 text-sm ${link.active ? 'border-brand bg-brand text-white' : 'border-border bg-card'} ${!link.url ? 'pointer-events-none opacity-40' : ''}`}
                            >
                                {paginationLabel(link.label)}
                            </Link>
                        ))}
                    </nav>
                )}
            </main>
        </>
    );
}
