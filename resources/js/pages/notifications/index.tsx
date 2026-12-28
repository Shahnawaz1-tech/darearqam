import { Head, Link, router } from '@inertiajs/react';
import { CheckCheck, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { ViewTabs } from '@/components/academics/view-tabs';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    changeNotification,
    NOTIFICATIONS_CHANGED,
    NotificationIcon,
    type NotificationItem,
} from '@/components/admin/notification-parts';
import {
    EmptyCard,
    formatDateTime,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { directionOf } from '@/lib/utils';

type Item = NotificationItem & { at: string | null };

/** Everything the app told this person, newest first. */
export default function Notifications({
    items,
    notices,
    unread,
    categories,
    filters,
}: {
    items: Paginated<Item>;
    /** New notices, on the first page only. */
    notices: Item[];
    unread: number;
    categories: string[];
    filters: { category: string; show: string };
}) {
    const { t, n, locale, isRtl } = useI18n();
    const [busy, setBusy] = useState(false);
    const url = '/notifications';
    const shown = [...notices, ...items.data];

    // The bell got something new, or something was read there.
    useEffect(() => {
        const refresh = () =>
            router.reload({ only: ['items', 'notices', 'unread'] });
        window.addEventListener(NOTIFICATIONS_CHANGED, refresh);

        return () => window.removeEventListener(NOTIFICATIONS_CHANGED, refresh);
    }, []);

    async function change(path: string, method: 'POST' | 'DELETE' = 'POST') {
        if (busy) return;
        setBusy(true);
        const answer = await changeNotification(path, method);
        setBusy(false);
        // The bell reads the event too, and this page with it.
        if (answer === null) toast.error(t('notifications.failed'));
        else window.dispatchEvent(new Event(NOTIFICATIONS_CHANGED));
    }

    return (
        <AdminPageContent className="space-y-4">
            <Head title={t('notifications.title')} />
            <AdminPageHeader
                title={t('notifications.title')}
                description={
                    unread === 0
                        ? t('notifications.allRead')
                        : t('notifications.unreadCount', { count: n(unread) })
                }
                actions={
                    unread > 0 && (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            onClick={() => void change(`${url}/read-all`)}
                        >
                            <CheckCheck aria-hidden="true" />
                            {t('notifications.readAll')}
                        </Button>
                    )
                }
            />
            <section
                className={`${cardClass} flex flex-wrap items-center justify-between gap-3 !p-3`}
            >
                <ViewTabs
                    label={t('notifications.show')}
                    items={(['', 'unread'] as const).map((show) => ({
                        key: show || 'all',
                        label: t(
                            show === ''
                                ? 'notifications.all'
                                : 'notifications.unread',
                        ),
                        href: address(url, { ...filters, show }),
                        active: filters.show === show,
                    }))}
                />
                <select
                    className={`${inputClass} sm:w-56`}
                    aria-label={t('notifications.category')}
                    value={filters.category}
                    onChange={(event) =>
                        router.get(
                            address(url, {
                                ...filters,
                                category: event.target.value,
                            }),
                            {},
                            { preserveState: true },
                        )
                    }
                >
                    <option value="">{t('notifications.allCategories')}</option>
                    {categories.map((category) => (
                        <option key={category} value={category}>
                            {t(
                                `notifications.category.${category}` as TranslationKey,
                            )}
                        </option>
                    ))}
                </select>
            </section>
            {shown.length === 0 ? (
                <EmptyCard>
                    {t(
                        filters.show || filters.category
                            ? 'notifications.noneHere'
                            : 'notifications.none',
                    )}
                </EmptyCard>
            ) : (
                <ul className="grid gap-2">
                    {shown.map((item) => (
                        <li
                            key={item.id}
                            className={`${cardClass} flex items-start gap-3 !p-4 ${item.is_read ? '' : 'border-brand/40 bg-iris-soft/40'}`}
                        >
                            <NotificationIcon item={item} />
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                                    <h2
                                        className={`break-words ${item.is_read ? 'font-medium' : 'font-bold'}`}
                                    >
                                        {!item.is_read && (
                                            <span className="sr-only">
                                                {t('notifications.unread')}
                                                :{' '}
                                            </span>
                                        )}
                                        <bdi
                                            dir={directionOf(item.title, isRtl)}
                                        >
                                            {item.title}
                                        </bdi>
                                    </h2>
                                    {item.at && (
                                        <time
                                            dateTime={item.at}
                                            className="text-xs text-muted-foreground"
                                        >
                                            {formatDateTime(item.at, locale)}
                                        </time>
                                    )}
                                </div>
                                <p className="mt-0.5 text-sm break-words whitespace-pre-line text-muted-foreground">
                                    <bdi dir={directionOf(item.message, isRtl)}>
                                        {item.message}
                                    </bdi>
                                </p>
                                <div className="mt-2 flex flex-wrap items-center gap-2">
                                    <Button asChild size="sm" variant="outline">
                                        <Link
                                            href={item.action_url}
                                            onClick={() => {
                                                if (!item.is_read)
                                                    void changeNotification(
                                                        `${url}/${item.id}/read`,
                                                    );
                                            }}
                                        >
                                            {item.action_label}
                                        </Link>
                                    </Button>
                                    {!item.is_read && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            disabled={busy}
                                            onClick={() =>
                                                void change(
                                                    `${url}/${item.id}/read`,
                                                )
                                            }
                                        >
                                            {t('notifications.markRead')}
                                        </Button>
                                    )}
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        className="ms-auto size-9"
                                        disabled={busy}
                                        aria-label={t('notifications.remove', {
                                            title: item.title,
                                        })}
                                        onClick={() =>
                                            void change(
                                                `${url}/${item.id}`,
                                                'DELETE',
                                            )
                                        }
                                    >
                                        <Trash2 aria-hidden="true" />
                                    </Button>
                                </div>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <Pager links={items.links} />
        </AdminPageContent>
    );
}
