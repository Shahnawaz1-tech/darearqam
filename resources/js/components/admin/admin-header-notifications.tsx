import { useCallback, useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Bell,
    CalendarCheck,
    Check,
    CheckCheck,
    ChevronRight,
    GraduationCap,
    Info,
    RotateCw,
    Sparkles,
    Trash2,
    Wallet,
} from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Badge } from '@/components/ui/badge';
import { getEcho } from '@/lib/echo';
import { useI18n } from '@/lib/i18n';

export interface NotificationItem {
    id: string;
    type: string;
    title: string;
    message: string;
    category: 'fees' | 'attendance' | 'notices' | 'system' | 'general';
    action_url: string;
    action_label: string;
    read_at: string | null;
    is_read: boolean;
    created_at: string;
    timestamp: number;
}

interface NotificationResponse {
    notifications: NotificationItem[];
    unread_count: number;
    timestamp: string;
}

function getCsrfToken(): string {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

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
    const { t } = useI18n();
    const { auth } = usePage().props as unknown as { auth: { user: { id: number } | null } };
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
            const res = await fetch('/admin/notifications', {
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
    }, []);

    // Initial load and periodic real-time polling every 20 seconds
    useEffect(() => {
        fetchNotifications(true);

        const interval = setInterval(() => {
            // Only poll if document is visible
            if (document.visibilityState === 'visible') {
                fetchNotifications(true);
            }
        }, 20000);

        return () => clearInterval(interval);
    }, [fetchNotifications]);

    useEffect(() => {
        if (!auth.user?.id) return;

        const echo = getEcho();
        if (!echo) return;

        const channel = `App.Models.User.${auth.user.id}`;
        echo.private(channel).notification(() => { void fetchNotifications(true); });

        return () => echo.leave(channel);
    }, [auth.user?.id, fetchNotifications]);

    // Mark single notification as read
    const handleMarkAsRead = async (e: React.MouseEvent, id: string) => {
        e.stopPropagation();
        try {
            const res = await fetch(`/admin/notifications/${id}/read`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
            });
            if (res.ok) {
                const data = await res.json();
                setNotifications((prev) =>
                    prev.map((item) => (item.id === id ? { ...item, is_read: true, read_at: new Date().toISOString() } : item)),
                );
                setUnreadCount(data.unread_count ?? Math.max(0, unreadCount - 1));
            }
        } catch (err) {
            console.error('Failed to mark notification as read', err);
        }
    };

    // Mark all notifications as read
    const handleMarkAllAsRead = async () => {
        try {
            const res = await fetch('/admin/notifications/mark-all-read', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
            });
            if (res.ok) {
                setNotifications((prev) =>
                    prev.map((item) => ({ ...item, is_read: true, read_at: new Date().toISOString() })),
                );
                setUnreadCount(0);
            }
        } catch (err) {
            console.error('Failed to mark all as read', err);
        }
    };

    // Delete a notification
    const handleDelete = async (e: React.MouseEvent, id: string) => {
        e.stopPropagation();
        try {
            const res = await fetch(`/admin/notifications/${id}`, {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
            });
            if (res.ok) {
                const data = await res.json();
                setNotifications((prev) => prev.filter((item) => item.id !== id));
                setUnreadCount(data.unread_count ?? unreadCount);
            }
        } catch (err) {
            console.error('Failed to delete notification', err);
        }
    };

    // Click on notification to jump to page and mark as read
    const handleNotificationClick = (item: NotificationItem) => {
        if (!item.is_read) {
            fetch(`/admin/notifications/${item.id}/read`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
            }).catch(() => {});
        }
        setIsOpen(false);
        router.visit(item.action_url);
    };

    // Filter notifications based on tab
    const filteredNotifications = notifications.filter((item) => {
        if (filter === 'unread') return !item.is_read;
        if (filter === 'alerts') return item.category === 'fees' || item.type.includes('alert') || item.category === 'attendance';
        return true;
    });

    // Helper for category icon styling
    const renderCategoryIcon = (category: string, type: string) => {
        if (category === 'fees' || type.includes('fee')) {
            return (
                <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-warning-soft text-warning-ink">
                    <Wallet className="size-4.5" />
                </div>
            );
        }
        if (category === 'attendance') {
            return (
                <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-success-soft text-success-ink">
                    <CalendarCheck className="size-4.5" />
                </div>
            );
        }
        if (category === 'notices' || type.includes('notice')) {
            return (
                <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-iris-soft text-iris-ink">
                    <Bell className="size-4.5" />
                </div>
            );
        }
        if (type.includes('student')) {
            return (
                <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-success-soft text-success-ink">
                    <GraduationCap className="size-4.5" />
                </div>
            );
        }
        return (
            <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-iris-soft text-iris-ink">
                <Sparkles className="size-4.5" />
            </div>
        );
    };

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
                        <span className="absolute -top-1 -right-1 flex size-4.5 items-center justify-center rounded-full bg-rose-500 text-[10px] font-bold text-white shadow-2xs ring-2 ring-card">
                            {unreadCount > 9 ? '9+' : unreadCount}
                        </span>
                    )}
                </button>
            </DropdownMenuTrigger>

            <DropdownMenuContent
                align="end"
                className="w-84 sm:w-96 overflow-hidden rounded-2xl border border-border/90 bg-card p-0 shadow-2xl backdrop-blur-xl"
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
                                {renderCategoryIcon(item.category, item.type)}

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
                                        <span className="shrink-0 text-[10px] text-foreground-faint">
                                            {item.created_at}
                                        </span>
                                    </div>

                                    <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground leading-relaxed">
                                        {item.message}
                                    </p>

                                    <div className="mt-2 flex items-center justify-between">
                                        <span className="inline-flex items-center gap-1 text-[11px] font-medium text-iris-ink hover:text-iris-ink">
                                            {item.action_label}
                                            <ChevronRight className="size-3" />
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
                                    <span className="absolute top-4 right-3 size-2 rounded-full bg-violet-600 ring-2 ring-card" />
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
                            router.visit('/admin/notices');
                        }}
                        className="text-xs font-semibold text-iris-ink hover:text-iris-ink hover:underline"
                    >
                        {t('adminHeaderNotifications.viewAllMadrasaAnnouncementsNotices')}
                    </button>
                </div>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
