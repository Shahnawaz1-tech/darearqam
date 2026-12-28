import { useCallback, useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Bell, Check, CheckCheck, ChevronRight, RotateCw, Trash2 } from 'lucide-react';
import {
    changeNotification,
    NOTIFICATIONS_CHANGED,
    NotificationIcon,
    type NotificationItem,
} from '@/components/admin/notification-parts';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Badge } from '@/components/ui/badge';
import { getEcho } from '@/lib/echo';
import { useI18n } from '@/lib/i18n';
import { directionOf } from '@/lib/utils';

interface NotificationResponse {
    notifications: NotificationItem[];
    unread_count: number;
    timestamp: string;
}

/** The office also hears about fees and new students; everybody else has only the own notifications. */
const OFFICE = {
    list: '/admin/notifications',
    readAll: '/admin/notifications/mark-all-read',
    one: '/admin/notifications',
};
const OWN = {
    list: '/notifications/recent',
    readAll: '/notifications/read-all',
    one: '/notifications',
};

// Subtle pleasant web audio chime on new notification
function playNotificationChime() {
    try {
        const AudioCtx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
        if (!AudioCtx) return;
        const ctx = new AudioCtx();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();

        osc.type = 'sine';
        osc.frequency.setValueAtTime(587.33, ctx.currentTime); // D5
        osc.frequency.exponentialRampToValueAtTime(880, ctx.currentTime + 0.15); // A5

        gain.gain.setValueAtTime(0.08, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.35);

        osc.connect(gain);
        gain.connect(ctx.destination);

        osc.start();
        osc.stop(ctx.currentTime + 0.35);
    } catch {
        // Audio might be blocked by browser autoplay policy until user gesture
    }
}

export function AdminHeaderNotifications() {
    const { t, isRtl } = useI18n();
    const { auth } = usePage().props;
    const api = auth.can?.['notifications.view'] ? OFFICE : OWN;
    const [isOpen, setIsOpen] = useState(false);
    const [notifications, setNotifications] = useState<NotificationItem[]>([]);
    const [unreadCount, setUnreadCount] = useState<number>(0);
    const [filter, setFilter] = useState<'all' | 'unread' | 'alerts'>('all');
    const [isRefreshing, setIsRefreshing] = useState(false);
    const prevUnreadRef = useRef<number>(0);
    const isFirstLoadRef = useRef(true);

    // Fetch notifications from server
    const fetchNotifications = useCallback(async (quiet = false) => {
        if (!quiet) setIsRefreshing(true);
        try {
            const res = await fetch(api.list, {
                headers: {
                    Accept: 'application/json',
                },
            });
            if (res.ok) {
                const data: NotificationResponse = await res.json();
                setNotifications(data.notifications || []);
                setUnreadCount(data.unread_count || 0);

                // Play chime if new unread notifications arrived after initial load
                if (!isFirstLoadRef.current && data.unread_count > prevUnreadRef.current) {
                    playNotificationChime();
                }
                prevUnreadRef.current = data.unread_count;
                isFirstLoadRef.current = false;
            }
        } catch (err) {
            console.error('Failed to load notifications', err);
        } finally {
            if (!quiet) setIsRefreshing(false);
        }
    }, [api]);

    // Initial load and periodic real-time polling every 20 seconds
    useEffect(() => {
        void fetchNotifications(true);

        const interval = setInterval(() => {
            // Only poll if document is visible
            if (document.visibilityState === 'visible') {
                void fetchNotifications(true);
            }
        }, 20000);

        // The page of all notifications changed something.
        const changed = () => void fetchNotifications(true);
        window.addEventListener(NOTIFICATIONS_CHANGED, changed);

        return () => {
            clearInterval(interval);
            window.removeEventListener(NOTIFICATIONS_CHANGED, changed);
        };
    }, [fetchNotifications]);

    useEffect(() => {
        if (!auth.user?.id) return;

        const echo = getEcho();
        if (!echo) return;

        const channel = `App.Models.User.${auth.user.id}`;
        echo.private(channel).notification(() => { window.dispatchEvent(new Event(NOTIFICATIONS_CHANGED)); });

        return () => echo.leave(channel);
    }, [auth.user?.id]);

    const markReadHere = (ids: string[]) =>
        setNotifications((prev) =>
            prev.map((item) =>
                ids.includes(item.id) ? { ...item, is_read: true, read_at: new Date().toISOString() } : item,
            ),
        );
    /** The chime is for news, not for a number that the person changed. */
    const countNow = (count: number) => {
        prevUnreadRef.current = count;
        setUnreadCount(count);
    };

    const handleMarkAsRead = async (e: React.MouseEvent, id: string) => {
        e.stopPropagation();
        const count = await changeNotification(`${api.one}/${id}/read`);
        if (count === null) return;
        markReadHere([id]);
        countNow(count);
    };

    const handleMarkAllAsRead = async () => {
        const count = await changeNotification(api.readAll);
        if (count === null) return;
        markReadHere(notifications.map((item) => item.id));
        countNow(count);
    };

    const handleDelete = async (e: React.MouseEvent, id: string) => {
        e.stopPropagation();
        const count = await changeNotification(`${api.one}/${id}`, 'DELETE');
        if (count === null) return;
        setNotifications((prev) => prev.filter((item) => item.id !== id));
        countNow(count);
    };

    // Click on notification to jump to page and mark as read
    const handleNotificationClick = (item: NotificationItem) => {
        if (!item.is_read) {
            void changeNotification(`${api.one}/${item.id}/read`).then((count) => {
                if (count !== null) countNow(count);
            });
            markReadHere([item.id]);
        }
        setIsOpen(false);
        router.visit(item.action_url);
    };

    // Filter notifications based on tab
    const filteredNotifications = notifications.filter((item) => {
        if (filter === 'unread') return !item.is_read;
        if (filter === 'alerts') return ['fees', 'attendance', 'leave', 'reminder'].includes(item.category) || item.type.includes('alert');
        return true;
    });

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className="relative flex size-9.5 shrink-0 items-center justify-center rounded-full border border-border bg-card text-foreground-tertiary shadow-2xs transition-all duration-200 hover:border-border-strong hover:bg-muted hover:text-foreground focus:outline-none focus-visible:ring-2 focus-visible:ring-iris/30"
                    aria-label={t('adminHeaderNotifications.notificationsUnreadUnreadCount', { unreadCount })}
                >
                    <Bell className="size-4.5 transition-transform group-hover:rotate-12" />

                    {unreadCount > 0 && (
                        <span className="absolute -top-1 -end-1 flex size-4.5 items-center justify-center rounded-full bg-rose-500 text-[10px] font-bold text-white shadow-2xs ring-2 ring-card">
                            {unreadCount > 9 ? '9+' : unreadCount}
                        </span>
                    )}
                </button>
            </DropdownMenuTrigger>

            <DropdownMenuContent
                align="end"
                className="w-[min(24rem,calc(100vw-1.5rem))] overflow-hidden rounded-2xl border border-border/90 bg-card p-0 shadow-2xl backdrop-blur-xl"
            >
                {/* Header Bar */}
                <div className="flex items-center justify-between border-b border-border-subtle bg-gradient-to-r from-iris-soft/80 via-card to-iris-soft/80 px-4 py-3">
                    <div className="flex items-center gap-2">
                        <h3 className="text-sm font-bold tracking-tight text-foreground">
                            {t('adminHeaderNotifications.notifications')}
                        </h3>
                        {unreadCount > 0 ? (
                            <Badge className="bg-violet-600 hover:bg-violet-600 text-white text-[11px] font-semibold px-2 py-0.5">
                                {t('adminHeaderNotifications.newUnreadCount', { unreadCount })}
                            </Badge>
                        ) : (
                            <span className="flex items-center gap-1.5 text-[11px] font-medium text-success-ink">
                                <span className="size-1.5 rounded-full bg-emerald-500 animate-pulse" />
                                {t('adminHeaderNotifications.liveSynced')}
                            </span>
                        )}
                    </div>

                    <div className="flex items-center gap-1">
                        <button
                            type="button"
                            onClick={() => fetchNotifications(false)}
                            disabled={isRefreshing}
                            className="rounded-lg p-1.5 text-muted-foreground hover:bg-subtle-strong/60 hover:text-foreground"
                            title={t('adminHeaderNotifications.refreshNotifications')}
                        >
                            <RotateCw
                                className={`size-3.5 ${isRefreshing ? 'animate-spin text-iris-ink' : ''}`}
                            />
                        </button>
                        {unreadCount > 0 && (
                            <button
                                type="button"
                                onClick={handleMarkAllAsRead}
                                className="flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium text-iris-ink hover:bg-iris-soft/60 transition-colors"
                            >
                                <CheckCheck className="size-3.5" />
                                <span>{t('adminHeaderNotifications.markRead')}</span>
                            </button>
                        )}
                    </div>
                </div>

                {/* Filter Tabs */}
                <div className="flex items-center gap-1 border-b border-border-subtle bg-muted/60 px-3 py-1.5">
                    <button
                        type="button"
                        onClick={() => setFilter('all')}
                        className={`rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors ${
                            filter === 'all'
                                ? 'bg-card text-iris-ink shadow-xs'
                                : 'text-muted-foreground hover:text-foreground'
                        }`}
                    >
                        {t('adminHeaderNotifications.allCount', { count: notifications.length })}
                    </button>
                    <button
                        type="button"
                        onClick={() => setFilter('unread')}
                        className={`rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors ${
                            filter === 'unread'
                                ? 'bg-card text-iris-ink shadow-xs'
                                : 'text-muted-foreground hover:text-foreground'
                        }`}
                    >
                        {t('adminHeaderNotifications.unreadUnreadCount', { unreadCount })}
                    </button>
                    <button
                        type="button"
                        onClick={() => setFilter('alerts')}
                        className={`rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors ${
                            filter === 'alerts'
                                ? 'bg-card text-iris-ink shadow-xs'
                                : 'text-muted-foreground hover:text-foreground'
                        }`}
                    >
                        {t('adminHeaderNotifications.urgentAlerts')}
                    </button>
                </div>

                {/* Notification List */}
                <div className="max-h-[380px] overflow-y-auto divide-y divide-border-subtle/80">
                    {filteredNotifications.length === 0 ? (
                        <div className="flex flex-col items-center justify-center py-10 px-4 text-center">
                            <div className="flex size-12 items-center justify-center rounded-2xl bg-success-soft text-success-ink">
                                <Check className="size-6" />
                            </div>
                            <h4 className="mt-3 text-sm font-semibold text-foreground">
                                {t('adminHeaderNotifications.allCaughtUp')}
                            </h4>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {filter === 'unread'
                                    ? t('adminHeaderNotifications.noUnreadNotificationsAtThe')
                                    : t('adminHeaderNotifications.noNotificationsFoundInThis')}
                            </p>
                        </div>
                    ) : (
                        filteredNotifications.map((item) => (
                            <div
                                key={item.id}
                                onClick={() => handleNotificationClick(item)}
                                className={`group relative flex cursor-pointer items-start gap-3 p-3.5 transition-colors ${
                                    !item.is_read
                                        ? 'bg-iris-soft/50 hover:bg-iris-soft/50'
                                        : 'hover:bg-muted'
                                }`}
                            >
                                <NotificationIcon item={item} />

                                <div className="min-w-0 flex-1">
                                    <div className="flex items-center justify-between gap-1">
                                        <p
                                            className={`text-xs font-semibold truncate ${
                                                !item.is_read
                                                    ? 'text-foreground'
                                                    : 'text-foreground-secondary'
                                            }`}
                                        >
                                            {item.title}
                                        </p>
                                        <span className="shrink-0 pe-4 text-[10px] text-foreground-faint">
                                            {item.created_at}
                                        </span>
                                    </div>

                                    <p
                                        dir={directionOf(item.message, isRtl)}
                                        className="mt-0.5 line-clamp-2 text-xs text-muted-foreground leading-relaxed"
                                    >
                                        {item.message}
                                    </p>

                                    <div className="mt-2 flex items-center justify-between">
                                        <span className="inline-flex items-center gap-1 text-[11px] font-medium text-iris-ink hover:text-iris-ink">
                                            {item.action_label}
                                            <ChevronRight className="size-3 rtl:rotate-180" />
                                        </span>

                                        <div className="flex items-center gap-1 opacity-80 group-hover:opacity-100 transition-opacity">
                                            {!item.is_read && (
                                                <button
                                                    type="button"
                                                    onClick={(e) => handleMarkAsRead(e, item.id)}
                                                    className="rounded p-1 text-foreground-faint hover:bg-subtle-strong/80 hover:text-foreground-secondary"
                                                    title={t('adminHeaderNotifications.markAsRead')}
                                                >
                                                    <Check className="size-3.5" />
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                onClick={(e) => handleDelete(e, item.id)}
                                                className="rounded p-1 text-foreground-faint hover:bg-danger-soft hover:text-danger-ink"
                                                title={t('adminHeaderNotifications.dismissNotification')}
                                            >
                                                <Trash2 className="size-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                {!item.is_read && (
                                    <span className="absolute top-4 end-3 size-2 rounded-full bg-violet-600 ring-2 ring-card" />
                                )}
                            </div>
                        ))
                    )}
                </div>

                {/* Footer Bar */}
                <div className="border-t border-border-subtle bg-muted/80 px-4 py-2 text-center">
                    <button
                        type="button"
                        onClick={() => {
                            setIsOpen(false);
                            router.visit('/notifications');
                        }}
                        className="text-xs font-semibold text-iris-ink hover:text-iris-ink hover:underline"
                    >
                        {t('adminHeaderNotifications.viewAll')}
                    </button>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
