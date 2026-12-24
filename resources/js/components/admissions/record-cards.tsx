import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    Check,
    Clock3,
    Mail,
    MessageCircle,
    MinusCircle,
    Smartphone,
} from 'lucide-react';
import {
    formatClock,
    formatDateTime,
    useSave,
} from '@/components/classwork/shared';
import { cardClass, formatDate } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { resend } from '@/routes/admin/admission-applications/messages';
import { useFieldWords } from './form';
import type { Application, HistoryEntry, SentMessage } from './types';
import { isolate } from '@/components/admissions/isolate';

/** What the family and the office wrote, question by question. */
export function Answers({ sections }: Pick<Application, 'sections'>) {
    const { t, locale } = useI18n();
    const words = useFieldWords();

    return (
        <>
            {sections.map((section, index) => (
                <section key={`${section.key}-${index}`} className={cardClass}>
                    <h2 className="mb-3 font-semibold">
                        {words.title(section)}
                    </h2>
                    <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                        {section.answers.map((answer) => {
                            const phone =
                                answer.type === 'mobile' ||
                                answer.type === 'phone';
                            const value = String(answer.value);

                            return (
                                <div key={answer.key} className="min-w-0">
                                    <dt className="text-sm text-muted-foreground">
                                        {words.label(answer)}
                                    </dt>
                                    <dd className="font-medium break-words whitespace-pre-line">
                                        {typeof answer.value === 'boolean' ? (
                                            t(
                                                answer.value
                                                    ? 'apply.yes'
                                                    : 'apply.no',
                                            )
                                        ) : phone ? (
                                            <a
                                                href={`tel:${value}`}
                                                className="text-brand-ink underline underline-offset-4"
                                            >
                                                <bdi dir="ltr">{value}</bdi>
                                            </a>
                                        ) : (
                                            <bdi>
                                                {answer.type === 'date'
                                                    ? formatDate(value, locale)
                                                    : [
                                                            'gender',
                                                            'hifz',
                                                            'sources',
                                                        ].includes(
                                                            answer.choice ?? '',
                                                        )
                                                      ? words.option(answer, {
                                                            value,
                                                            label: null,
                                                        })
                                                      : value}
                                            </bdi>
                                        )}
                                    </dd>
                                </div>
                            );
                        })}
                    </dl>
                </section>
            ))}
        </>
    );
}

const CHANNELS = { email: Mail, whatsapp: MessageCircle, sms: Smartphone };
const STATES = {
    queued: { icon: Clock3, tone: 'text-warning-ink' },
    sent: { icon: Check, tone: 'text-success-ink' },
    failed: { icon: AlertTriangle, tone: 'text-danger-ink' },
    skipped: { icon: MinusCircle, tone: 'text-muted-foreground' },
};
/** Reasons the software gives itself. Anything else is what the provider said. */
const REASONS = ['no_address', 'not_set_up', 'madrasa_closed'];

export function Messages({
    applicationId,
    messages,
}: {
    applicationId: number;
    messages: SentMessage[];
}) {
    const { t, locale } = useI18n();
    const { processing, options } = useSave();
    if (messages.length === 0) return null;

    return (
        <section className={cardClass}>
            <h2 className="font-semibold">{t('applications.messages')}</h2>
            <p className="mt-1 mb-3 text-sm text-muted-foreground">
                {t('applications.messagesHint')}
            </p>
            <ul className="divide-y divide-border text-sm">
                {messages.map((message) => {
                    const Channel = CHANNELS[message.channel];
                    const { icon: State, tone } = STATES[message.status];

                    return (
                        <li key={message.id} className="grid gap-1 py-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="flex min-w-0 items-center gap-2 font-medium">
                                    <Channel
                                        className="size-4 shrink-0"
                                        aria-label={t(
                                            `applications.channel.${message.channel}`,
                                        )}
                                    />
                                    {t(
                                        `applications.event.${message.event}` as TranslationKey,
                                    )}
                                </p>
                                <span
                                    className={`inline-flex items-center gap-1 text-xs font-medium ${tone}`}
                                >
                                    <State
                                        className="size-3.5"
                                        aria-hidden="true"
                                    />
                                    {t(`applications.sent.${message.status}`)}
                                </span>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {message.to && (
                                    <bdi dir="ltr">{message.to}</bdi>
                                )}
                                {message.to && message.at && ' · '}
                                {message.at &&
                                    formatDateTime(message.at, locale)}
                            </p>
                            {message.error && (
                                <p className="text-xs text-danger-ink">
                                    {REASONS.includes(message.error)
                                        ? t(
                                              `applications.notSent.${message.error}` as TranslationKey,
                                          )
                                        : message.error}
                                </p>
                            )}
                            <details>
                                <summary className="min-h-8 cursor-pointer text-xs text-muted-foreground">
                                    {t('applications.readMessage')}
                                </summary>
                                <p
                                    dir="auto"
                                    className="mt-1 rounded-lg bg-muted/50 p-3 break-words whitespace-pre-line"
                                >
                                    {message.body}
                                </p>
                            </details>
                            {message.can_retry && (
                                <div>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={processing}
                                        onClick={() =>
                                            router.post(
                                                resend.url({
                                                    application: applicationId,
                                                    message: message.id,
                                                }),
                                                {},
                                                options(),
                                            )
                                        }
                                    >
                                        {t('applications.sendAgain')}
                                    </Button>
                                </div>
                            )}
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}

export function History({ history }: { history: HistoryEntry[] }) {
    const { t, locale } = useI18n();
    const words = useFieldWords();

    /** The facts of one step in words. */
    function facts({ details }: HistoryEntry): string {
        if (!details) return '';

        return [
            details.document ?? details.name,
            typeof details.date === 'string' &&
                formatDate(details.date, locale),
            typeof details.time === 'string' &&
                formatClock(details.time, locale),
            details.place,
            details.marks !== undefined &&
                t('applications.marksOf', {
                    marks: Number(details.marks),
                    total: Number(details.total),
                }),
            details.recommendation &&
                t(
                    `applications.recommend.${details.recommendation}` as TranslationKey,
                ),
        ]
            .filter(Boolean)
            .map(isolate)
            .join(' · ');
    }

    return (
        <section className={cardClass}>
            <h2 className="mb-3 font-semibold">{t('applications.history')}</h2>
            <ol className="grid gap-3">
                {history.map((entry) => (
                    <li
                        key={entry.id}
                        className="border-s-2 border-border ps-3 text-sm"
                    >
                        <p className="font-medium">
                            {t(
                                `applications.action.${entry.action}` as TranslationKey,
                            )}
                        </p>
                        {facts(entry) && <p dir="auto">{facts(entry)}</p>}
                        {entry.from && entry.to && entry.from !== entry.to && (
                            <p className="text-muted-foreground">
                                {t('applications.fromTo', {
                                    from: t(
                                        `applications.status.${entry.from}` as TranslationKey,
                                    ),
                                    to: t(
                                        `applications.status.${entry.to}` as TranslationKey,
                                    ),
                                })}
                            </p>
                        )}
                        {entry.changed.length > 0 && (
                            <p className="text-muted-foreground">
                                {t('applications.changedFields', {
                                    fields: entry.changed
                                        .map((key) =>
                                            key.startsWith('c_') ||
                                            key === 'custom_fields'
                                                ? t('applications.ownQuestions')
                                                : words.label({
                                                      key,
                                                      label: null,
                                                  }),
                                        )
                                        .filter(
                                            (label, at, all) =>
                                                all.indexOf(label) === at,
                                        )
                                        .join('، '),
                                })}
                            </p>
                        )}
                        <p className="text-muted-foreground">
                            {[
                                entry.by ?? t('applications.byFamily'),
                                entry.at && formatDateTime(entry.at, locale),
                            ]
                                .filter(Boolean)
                                .map(isolate)
                                .join(' · ')}
                        </p>
                        {entry.remarks && (
                            <p dir="auto" className="whitespace-pre-line">
                                {entry.remarks}
                            </p>
                        )}
                    </li>
                ))}
            </ol>
        </section>
    );
}
