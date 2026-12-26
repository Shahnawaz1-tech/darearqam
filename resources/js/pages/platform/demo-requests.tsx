import { Head, router } from '@inertiajs/react';
import { Inbox, Mail, Phone } from 'lucide-react';
import { EmptyCard, Pager, useSave } from '@/components/classwork/shared';
import {
    Choices,
    ClearFilters,
    FilterCard,
    SearchBox,
    useFilters,
} from '@/components/finance/page';
import { PlatformPage } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { index, update } from '@/routes/platform/demo-requests';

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
    filters: { search: string; status: '' | Status };
    /** Of all requests, whatever the list below is showing. */
    counts: Partial<Record<Status, number>>;
};

const STATUSES: Status[] = ['new', 'in_progress', 'resolved'];

const NEXT: Record<Status, { status: Status; label: TranslationKey }[]> = {
    new: [
        { status: 'in_progress', label: 'platform.demo.start' },
        { status: 'resolved', label: 'platform.demo.resolve' },
    ],
    in_progress: [{ status: 'resolved', label: 'platform.demo.resolve' }],
    resolved: [{ status: 'new', label: 'platform.demo.reopen' }],
};

export default function DemoRequests({ requests, filters, counts }: Props) {
    const { t, n, locale } = useI18n();
    const { processing, options } = useSave();
    const list = useFilters(index.url(), filters);
    const filtered = filters.search !== '' || filters.status !== '';
    const all = STATUSES.reduce((sum, item) => sum + (counts[item] ?? 0), 0);
    useRefresh(60000, ['requests', 'counts']);

    return (
        <>
            <Head title={t('nav.demoRequests')} />
            <PlatformPage
                title={t('nav.demoRequests')}
                description={t('platform.demo.description')}
                action={
                    <span className="rounded-full border border-border bg-card px-3 py-1 text-sm text-muted-foreground">
                        {t('platform.demo.total', { count: n(all) })}
                    </span>
                }
            >
                {all > 0 && (
                    <FilterCard loading={list.loading}>
                        <Choices<'' | Status>
                            label={t('platform.status')}
                            value={list.chosen.status}
                            onChange={(status) => list.apply({ status })}
                            options={[
                                {
                                    value: '',
                                    label: t('madrasa.all'),
                                    count: all,
                                },
                                ...STATUSES.map((status) => ({
                                    value: status,
                                    label: t(
                                        `platform.demo.status.${status}` as TranslationKey,
                                    ),
                                    count: counts[status] ?? 0,
                                })),
                            ]}
                        />
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <SearchBox
                                value={list.chosen.search}
                                placeholder={t('platform.demo.search')}
                                onType={list.type}
                            />
                            {filtered && (
                                <ClearFilters
                                    onClear={() =>
                                        list.apply({ search: '', status: '' })
                                    }
                                />
                            )}
                        </div>
                    </FilterCard>
                )}

                {requests.data.length === 0 && all > 0 ? (
                    <EmptyCard>{t('finance.noMatches')}</EmptyCard>
                ) : requests.data.length === 0 ? (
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
                    <ul
                        aria-busy={list.loading}
                        className={`grid gap-4 transition-opacity lg:grid-cols-2 ${list.loading ? 'opacity-60' : ''}`}
                    >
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
                                                count: n(item.branches),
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
                                        className="inline-flex min-h-6 items-center gap-1.5 break-all text-brand-ink hover:underline"
                                    >
                                        <Mail className="size-4" aria-hidden />
                                        {item.email}
                                    </a>
                                    <a
                                        href={`tel:${item.phone.replace(/[^+\d]/g, '')}`}
                                        dir="ltr"
                                        className="inline-flex min-h-6 items-center gap-1.5 text-brand-ink hover:underline"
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
                                            disabled={processing}
                                            onClick={() =>
                                                router.patch(
                                                    update.url(item.id),
                                                    { status: action.status },
                                                    options(),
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

                <Pager links={requests.links} />
            </PlatformPage>
        </>
    );
}
