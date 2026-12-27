import { Head, Link } from '@inertiajs/react';
import {
    Award,
    Bell,
    BookOpenCheck,
    CalendarCheck,
    GraduationCap,
    MessageCircle,
    Wallet,
} from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { Badge } from '@/components/classwork/conversation';
import { EmptyCard, formatDateTime } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { Money, Panel } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n } from '@/lib/i18n';

export type ChildSummary = {
    id: number;
    name: string;
    photo: string | null;
    admissionNumber: string | null;
    class: string | null;
    section: string | null;
    session: string | null;
    attendance: { present: number; sessions: number; percent: number | null };
    fees: { total: number; paid: number };
    unreadMessages: number;
};

type News = {
    id: string;
    title: string;
    message: string;
    child: number | null;
    report: string | null;
    at: string | null;
    isNew: boolean;
};

/** What parents come for most, one click away. */
const LINKS = [
    { label: 'nav.attendance', to: '?view=attendance', icon: CalendarCheck },
    { label: 'nav.homework', to: '?view=studies', icon: BookOpenCheck },
    { label: 'nav.results', to: '?view=results', icon: Award },
    { label: 'nav.fees', to: '?view=fees', icon: Wallet },
    { label: 'nav.notices', to: '?view=notices', icon: Bell },
    { label: 'messages.title', to: '/messages', icon: MessageCircle },
] as const;

export default function ParentDashboard({
    children,
    news,
}: {
    children: ChildSummary[];
    news: News[];
}) {
    const { t, n } = useI18n();
    useRefresh(60000, ['children', 'news']);
    // What the parents have not seen yet comes first; the rest waits below the children.
    const fresh = news.filter((item) => item.isNew);
    const seen = news.filter((item) => !item.isNew);

    return (
        <>
            <Head title={t('parent.title')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('parent.title')}
                    description={t('parent.description')}
                />
                {fresh.length > 0 && (
                    <AttendanceNews
                        title={t('parent.attendanceNews')}
                        news={fresh}
                    />
                )}
                {children.length === 0 ? (
                    <EmptyCard>{t('parent.noChildren')}</EmptyCard>
                ) : (
                    <ul className="grid gap-4 md:grid-cols-2">
                        {children.map((child) => (
                            <li
                                key={child.id}
                                className={`${cardClass} flex min-w-0 flex-col`}
                            >
                                <Link
                                    href={`/parent/children/${child.id}`}
                                    className="block rounded-lg hover:text-brand-ink focus-visible:outline-2 focus-visible:outline-brand"
                                >
                                    <div className="flex items-center gap-4">
                                        {child.photo ? (
                                            <img
                                                src={child.photo}
                                                alt=""
                                                className="size-14 rounded-full object-cover"
                                            />
                                        ) : (
                                            <span className="flex size-14 shrink-0 items-center justify-center rounded-full bg-brand/10 text-brand-ink">
                                                <GraduationCap
                                                    className="size-6"
                                                    aria-hidden="true"
                                                />
                                            </span>
                                        )}
                                        <div className="min-w-0 flex-1">
                                            <h2 className="text-lg font-semibold break-words">
                                                <bdi>{child.name}</bdi>
                                            </h2>
                                            <p className="text-sm text-muted-foreground">
                                                <bdi>
                                                    {[
                                                        child.class,
                                                        child.section,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') ||
                                                        t('parent.noClass')}
                                                </bdi>
                                            </p>
                                        </div>
                                        {child.unreadMessages > 0 && (
                                            <Badge>
                                                {t('parent.newMessages', {
                                                    count: n(
                                                        child.unreadMessages,
                                                    ),
                                                })}
                                            </Badge>
                                        )}
                                    </div>
                                    <dl className="mt-4 grid grid-cols-2 gap-3 border-t border-border pt-4 text-sm">
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                {t('parent.attendance30')}
                                            </dt>
                                            <dd className="mt-0.5 font-medium">
                                                <bdi>
                                                    {child.attendance
                                                        .percent === null
                                                        ? '—'
                                                        : `${n(child.attendance.percent)}%`}
                                                </bdi>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                {t('parent.feesLeft')}
                                            </dt>
                                            <dd className="mt-0.5 font-medium">
                                                <Money
                                                    value={
                                                        child.fees.total -
                                                        child.fees.paid
                                                    }
                                                />
                                            </dd>
                                        </div>
                                    </dl>
                                </Link>
                                <nav
                                    aria-label={child.name}
                                    className="mt-4 grid grid-cols-2 gap-2"
                                >
                                    {LINKS.map(({ label, to, icon: Icon }) => (
                                        <Button
                                            key={to}
                                            asChild
                                            size="sm"
                                            variant="outline"
                                            className="justify-start"
                                        >
                                            <Link
                                                href={`/parent/children/${child.id}${to}`}
                                            >
                                                <Icon aria-hidden="true" />
                                                {t(label)}
                                            </Link>
                                        </Button>
                                    ))}
                                </nav>
                            </li>
                        ))}
                    </ul>
                )}
                {seen.length > 0 && (
                    <AttendanceNews
                        title={t('parent.earlierNews')}
                        news={seen}
                    />
                )}
            </AdminPageContent>
        </>
    );
}

/** The direction most of a text is written in; an Urdu name may begin an English one. */
function directionOf(text: string): 'rtl' | 'ltr' {
    const count = (letters: RegExp) => text.match(letters)?.length ?? 0;

    return count(/\p{Script=Arabic}/gu) > count(/\p{Script=Latin}/gu)
        ? 'rtl'
        : 'ltr';
}

/** What the madrasa told this parent about attendance. */
function AttendanceNews({ title, news }: { title: string; news: News[] }) {
    const { t, locale } = useI18n();

    return (
        <Panel
            title={title}
            actions={
                news.some((item) => item.isNew) && (
                    <Button asChild size="sm" variant="outline">
                        <Link
                            href="/parent/attendance-news/read"
                            method="post"
                            as="button"
                            preserveScroll
                        >
                            {t('parent.markSeen')}
                        </Link>
                    </Button>
                )
            }
        >
            <ul className="divide-y divide-border text-sm">
                {news.map((item) => (
                    <li key={item.id} className="grid gap-1 py-2">
                        <div className="flex items-start justify-between gap-2">
                            <p className="font-semibold break-words">
                                <bdi>{item.title}</bdi>
                            </p>
                            {item.isNew && <Badge>{t('parent.new')}</Badge>}
                        </div>
                        <p className="break-words">
                            <bdi dir={directionOf(item.message)}>
                                {item.message}
                            </bdi>
                        </p>
                        <p className="flex flex-wrap gap-x-3 text-xs text-muted-foreground">
                            {item.at && formatDateTime(item.at, locale)}
                            {item.report && (
                                <a
                                    href={item.report}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="font-medium text-brand-ink underline-offset-4 hover:underline"
                                >
                                    {t('parent.openReport')}
                                </a>
                            )}
                            {item.child !== null && (
                                <Link
                                    href={`/parent/children/${item.child}?view=attendance`}
                                    className="font-medium text-brand-ink underline-offset-4 hover:underline"
                                >
                                    {t('parent.openChild')}
                                </Link>
                            )}
                        </p>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}
