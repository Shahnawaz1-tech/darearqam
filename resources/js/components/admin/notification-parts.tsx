import {
    Bell,
    CalendarCheck,
    CalendarX2,
    ClipboardCheck,
    FileText,
    GraduationCap,
    MessageCircle,
    Sparkles,
    Wallet,
    type LucideIcon,
} from 'lucide-react';

export type NotificationItem = {
    id: string;
    type: string;
    title: string;
    message: string;
    category: string;
    action_url: string;
    action_label: string;
    read_at: string | null;
    is_read: boolean;
    created_at: string | null;
    timestamp: number | null;
};

/** Told to the window when the bell or the page changed something, so the other shows it. */
export const NOTIFICATIONS_CHANGED = 'notifications:changed';

const LOOK: Record<string, [LucideIcon, string]> = {
    fees: [Wallet, 'bg-warning-soft text-warning-ink'],
    attendance: [CalendarCheck, 'bg-success-soft text-success-ink'],
    leave: [CalendarX2, 'bg-warning-soft text-warning-ink'],
    report: [FileText, 'bg-success-soft text-success-ink'],
    reminder: [ClipboardCheck, 'bg-danger-soft text-danger-ink'],
    whatsapp: [MessageCircle, 'bg-success-soft text-success-ink'],
    notices: [Bell, 'bg-iris-soft text-iris-ink'],
    exams: [GraduationCap, 'bg-iris-soft text-iris-ink'],
};

export function NotificationIcon({
    item: { category, type },
}: {
    item: Pick<NotificationItem, 'category' | 'type'>;
}) {
    const [Icon, style] =
        LOOK[category] ??
        (type.includes('fee')
            ? LOOK.fees
            : type.includes('notice')
              ? LOOK.notices
              : type.includes('student')
                ? ([GraduationCap, 'bg-success-soft text-success-ink'] as const)
                : ([Sparkles, 'bg-iris-soft text-iris-ink'] as const));

    return (
        <span
            aria-hidden="true"
            className={`flex size-9 shrink-0 items-center justify-center rounded-xl ${style}`}
        >
            <Icon className="size-4.5" />
        </span>
    );
}

/** Marks as read or removes. Answers how many are unread now, or null when it did not work. */
export async function changeNotification(
    path: string,
    method: 'POST' | 'DELETE' = 'POST',
): Promise<number | null> {
    try {
        const response = await fetch(path, {
            method,
            // The page may already be on its way to another address.
            keepalive: true,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN':
                    document
                        .querySelector('meta[name="csrf-token"]')
                        ?.getAttribute('content') ?? '',
            },
        });
        if (!response.ok) return null;
        const { unread_count } = (await response.json()) as {
            unread_count?: number;
        };

        return unread_count ?? 0;
    } catch {
        return null;
    }
}
