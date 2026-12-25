import { Link } from '@inertiajs/react';
import {
    AlarmClock,
    CalendarCheck,
    CalendarX,
    CheckCircle2,
    ChevronRight,
    FileSearch,
    Inbox,
    School,
    ShieldCheck,
    type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { isolate } from '@/components/admissions/isolate';
import type { Task, Upcoming } from '@/components/admissions/overview/types';
import { StatusBadge } from '@/components/admissions/status-badge';
import type { ApplicationRow } from '@/components/admissions/types';
import { formatClock, formatDateTime } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { StudentAvatar } from '@/components/students/student-identity';
import { useI18n } from '@/lib/i18n';
import { show } from '@/routes/admin/admission-applications';

const row =
    'group flex min-h-11 items-center gap-3 rounded-xl px-2 py-2.5 text-sm transition-colors outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring';

function Arrow() {
    return (
        <ChevronRight
            className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 motion-reduce:transition-none rtl:rotate-180 rtl:group-hover:-translate-x-0.5"
            aria-hidden="true"
        />
    );
}

function Quiet({
    icon: Icon,
    children,
}: {
    icon: LucideIcon;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-2 px-4 py-6 text-center text-sm text-muted-foreground">
            <Icon className="size-7 text-success-ink" aria-hidden="true" />
            {children}
        </div>
    );
}

const TASKS: Record<Task['key'], { icon: LucideIcon; tone: string }> = {
    new: { icon: Inbox, tone: 'bg-warning-soft text-warning-ink' },
    papers: { icon: FileSearch, tone: 'bg-iris-soft text-iris-ink' },
    late_results: { icon: AlarmClock, tone: 'bg-danger-soft text-danger-ink' },
    today: { icon: CalendarCheck, tone: 'bg-info-soft text-info-ink' },
    to_enroll: { icon: School, tone: 'bg-success-soft text-success-ink' },
    to_confirm: { icon: ShieldCheck, tone: 'bg-success-soft text-success-ink' },
};

/** What the office can do now. Each line opens exactly the applications it counts. */
export function TodoCard({
    tasks,
    href,
}: {
    tasks: Task[];
    href: (key: Task['key']) => string;
}) {
    const { t, n } = useI18n();
    const waiting = tasks.filter((task) => task.total > 0);

    return (
        <section className={cardClass}>
            <h2 className="mb-2 font-semibold">{t('admissions.todo')}</h2>
            {waiting.length === 0 ? (
                <Quiet icon={CheckCircle2}>{t('admissions.nothingToDo')}</Quiet>
            ) : (
                <ul className="-mx-2">
                    {waiting.map(({ key, total }) => {
                        const { icon: Icon, tone } = TASKS[key];

                        return (
                            <li key={key}>
                                <Link href={href(key)} className={row}>
                                    <span
                                        className={`flex size-8 shrink-0 items-center justify-center rounded-lg ${tone}`}
                                    >
                                        <Icon
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        {t(`admissions.todo.${key}`)}
                                    </span>
                                    <span className="font-bold tabular-nums">
                                        {n(total)}
                                    </span>
                                    <Arrow />
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}

/** The next tests and interviews, with the day on a small calendar leaf. */
export function UpcomingCard({
    items,
    today,
}: {
    items: Upcoming[];
    /** The madrasa's day, not the reader's. */
    today: string;
}) {
    const { t, locale } = useI18n();
    const tag = locale === 'en' ? 'en-PK' : `${locale}-PK`;
    const part = (date: string, options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat(tag, {
            ...options,
            numberingSystem: 'latn',
        }).format(new Date(`${date}T00:00:00`));

    return (
        <section className={cardClass}>
            <h2 className="mb-2 font-semibold">{t('admissions.upcoming')}</h2>
            {items.length === 0 ? (
                <div className="flex flex-col items-center gap-2 px-4 py-6 text-center text-sm text-muted-foreground">
                    <CalendarX className="size-7" aria-hidden="true" />
                    {t('admissions.noUpcoming')}
                </div>
            ) : (
                <ul className="-mx-2">
                    {items.map((item) => (
                        <li key={`${item.kind}-${item.id}`}>
                            <Link
                                href={show.url(item.application_id)}
                                className={row}
                            >
                                <span
                                    className={`flex w-12 shrink-0 flex-col items-center rounded-lg py-1 ${item.date === today ? 'bg-brand text-brand-foreground' : 'bg-subtle text-foreground'}`}
                                >
                                    <span className="text-base leading-tight font-bold">
                                        {part(item.date, { day: 'numeric' })}
                                    </span>
                                    <span className="text-xs rtl:pb-1">
                                        {part(item.date, { month: 'short' })}
                                    </span>
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block font-medium break-words">
                                        <bdi>
                                            {item.student ??
                                                t('applications.noName')}
                                        </bdi>
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {[
                                            item.date === today
                                                ? t('admissions.today')
                                                : part(item.date, {
                                                      weekday: 'long',
                                                  }),
                                            item.time &&
                                                formatClock(item.time, locale),
                                            item.name ??
                                                t('applications.interview'),
                                            item.place,
                                        ]
                                            .filter(Boolean)
                                            .map(isolate)
                                            .join(' · ')}
                                    </span>
                                </span>
                                <Arrow />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

export function LatestCard({
    rows,
    all,
    empty,
}: {
    rows: ApplicationRow[];
    /** Where every application is listed. */
    all: string;
    empty: ReactNode;
}) {
    const { t, locale } = useI18n();

    return (
        <section className={`${cardClass} min-w-0`}>
            <div className="mb-2 flex items-center justify-between gap-3">
                <h2 className="font-semibold">{t('admissions.recent')}</h2>
                <Link
                    href={all}
                    className="inline-flex min-h-9 items-center text-sm font-medium text-brand-ink underline-offset-4 hover:underline focus-visible:underline"
                >
                    {t('admissions.seeAll')}
                </Link>
            </div>
            {rows.length === 0 ? (
                empty
            ) : (
                <ul className="-mx-2">
                    {rows.map((item) => (
                        <li
                            key={item.id}
                            className="border-b border-border last:border-0"
                        >
                            <Link href={show.url(item.id)} className={row}>
                                <StudentAvatar
                                    name={item.student ?? '?'}
                                    photo={null}
                                    className="size-10"
                                />
                                {/* One under the other on a phone, in columns from a tablet up. */}
                                <span className="grid min-w-0 flex-1 gap-x-4 gap-y-0.5 sm:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1fr)] sm:items-center">
                                    <span className="min-w-0">
                                        <span className="block font-medium break-words">
                                            <bdi>
                                                {item.student ??
                                                    t('applications.noName')}
                                            </bdi>
                                        </span>
                                        <span className="block text-xs break-words text-muted-foreground">
                                            <bdi>{item.father}</bdi>
                                        </span>
                                    </span>
                                    <span className="min-w-0 text-xs text-muted-foreground sm:text-sm">
                                        <span className="break-words sm:block sm:text-foreground">
                                            <bdi>
                                                {item.department ??
                                                    t('admissions.notChosen')}
                                            </bdi>
                                        </span>
                                        {item.branch && (
                                            <span className="text-xs break-words text-muted-foreground sm:block">
                                                <span className="sm:hidden">
                                                    {' · '}
                                                </span>
                                                <bdi>{item.branch}</bdi>
                                            </span>
                                        )}
                                    </span>
                                    <span className="min-w-0 text-xs text-muted-foreground">
                                        <bdi
                                            dir="ltr"
                                            className="hidden font-mono sm:block"
                                        >
                                            {item.number}
                                        </bdi>
                                        {/* The time stays in one piece when the line breaks. */}
                                        {item.sent_at &&
                                            formatDateTime(
                                                item.sent_at,
                                                locale,
                                            ).replace(/\s(?=\S+$)/u, '\u00a0')}
                                    </span>
                                </span>
                                {/* The same width in every row, so that the columns line up. */}
                                <span className="shrink-0 text-end sm:w-36">
                                    <StatusBadge status={item.status} />
                                </span>
                                <span className="hidden sm:block">
                                    <Arrow />
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
