import { Link, router, usePage } from '@inertiajs/react';
import { Send, X } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { formatDateTime, useSave } from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';

export type Message = {
    id: number;
    author: string | null;
    body: string;
    sentAt: string | null;
    mine: boolean;
    /** Written by the madrasa, in a class discussion. */
    staff?: boolean;
    /** Opened by the other side, in a conversation with parents. */
    read?: boolean;
};

/** Messages with a box to answer. Checks for new messages while it is open. */
export function Conversation({
    messages,
    url,
    closed,
    onRemove,
}: {
    messages: Message[];
    url: string;
    /** Why nobody can answer here, when that is so. */
    closed?: string;
    onRemove?: (message: Message) => void;
}) {
    const { t, locale } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const [body, setBody] = useState('');
    useRefresh(20000, ['messages']);

    function send(event: FormEvent) {
        event.preventDefault();
        if (!body.trim()) return;
        router.post(
            url,
            { body },
            options(() => setBody('')),
        );
    }

    return (
        <section className={`${cardClass} flex flex-col gap-4`}>
            <ol className="flex flex-col gap-3">
                {messages.map((message) => (
                    <li
                        key={message.id}
                        className={`flex max-w-[90%] flex-col gap-1 rounded-xl p-3 sm:max-w-[75%] ${message.mine ? 'self-end bg-brand/10' : 'self-start bg-muted'}`}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <p className="text-xs font-semibold">
                                <bdi>
                                    {message.mine
                                        ? t('messages.you')
                                        : (message.author ??
                                          t('messages.unknown'))}
                                </bdi>
                                {message.staff && !message.mine && (
                                    <span className="ms-2 font-normal text-muted-foreground">
                                        {t('messages.teacher')}
                                    </span>
                                )}
                            </p>
                            {onRemove && (
                                <button
                                    type="button"
                                    className="-m-1 rounded p-1 text-muted-foreground hover:text-foreground"
                                    aria-label={t('messages.remove')}
                                    title={t('messages.remove')}
                                    onClick={() => onRemove(message)}
                                >
                                    <X className="size-4" />
                                </button>
                            )}
                        </div>
                        <p className="text-sm break-words whitespace-pre-line">
                            <bdi>{message.body}</bdi>
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {message.sentAt &&
                                formatDateTime(message.sentAt, locale)}
                            {message.mine &&
                                message.read !== undefined &&
                                ` · ${t(message.read ? 'messages.read' : 'messages.unread')}`}
                        </p>
                    </li>
                ))}
            </ol>
            {closed ? (
                <p className="rounded-lg bg-warning-soft p-3 text-sm text-warning-ink">
                    {closed}
                </p>
            ) : (
                <form
                    onSubmit={send}
                    className="flex flex-col gap-2 border-t border-border pt-4 sm:flex-row sm:items-end"
                >
                    <div className="flex-1">
                        <textarea
                            rows={2}
                            required
                            maxLength={2000}
                            className={`${inputClass} h-auto py-2`}
                            aria-label={t('messages.write')}
                            placeholder={t('messages.write')}
                            value={body}
                            onChange={(event) => setBody(event.target.value)}
                        />
                        <InputError message={errors.body} className="mt-1" />
                    </div>
                    <Button type="submit" disabled={processing}>
                        <Send className="size-4 rtl:-scale-x-100" />
                        {t(processing ? 'messages.sending' : 'messages.send')}
                    </Button>
                </form>
            )}
        </section>
    );
}

/** One conversation in a list. */
export function ConversationRow({
    href,
    title,
    detail,
    last,
    at,
    badge,
}: {
    href: string;
    title: string;
    detail?: string;
    last: string | null;
    at: string | null;
    badge?: ReactNode;
}) {
    const { locale } = useI18n();

    return (
        <li>
            <Link
                href={href}
                className={`${cardClass} block transition hover:border-brand focus-visible:outline-2 focus-visible:outline-brand`}
            >
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <h2 className="font-semibold break-words">
                            <bdi>{title}</bdi>
                        </h2>
                        {detail && (
                            <p className="text-sm break-words text-muted-foreground">
                                <bdi>{detail}</bdi>
                            </p>
                        )}
                    </div>
                    {badge}
                </div>
                {last && (
                    <p className="mt-2 line-clamp-2 text-sm break-words">
                        <bdi>{last}</bdi>
                    </p>
                )}
                {at && (
                    <p className="mt-1 text-xs text-muted-foreground">
                        {formatDateTime(at, locale)}
                    </p>
                )}
            </Link>
        </li>
    );
}

export function Badge({ children }: { children: ReactNode }) {
    return (
        <span className="shrink-0 rounded-md bg-warning-soft px-2 py-0.5 text-xs font-semibold text-warning-ink">
            {children}
        </span>
    );
}

/** Staff switch between parents and classes. */
export function MessageTabs({ base }: { base: string }) {
    const { t } = useI18n();
    const area = base.startsWith('/teacher') ? '/teacher' : '/admin';
    const tabs = [
        [`${area}/messages`, t('messages.parents')],
        [`${area}/discussions`, t('messages.classes')],
    ];

    return (
        <nav className="flex gap-2" aria-label={t('messages.title')}>
            {tabs.map(([href, label]) => (
                <Button
                    key={href}
                    asChild
                    size="sm"
                    variant={href === base ? 'default' : 'outline'}
                >
                    <Link
                        href={href}
                        aria-current={href === base ? 'page' : undefined}
                    >
                        {label}
                    </Link>
                </Button>
            ))}
        </nav>
    );
}
