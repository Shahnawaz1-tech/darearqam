import { Head, Link } from '@inertiajs/react';
import { GraduationCap } from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { Badge } from '@/components/classwork/conversation';
import { EmptyCard } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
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

export default function ParentDashboard({
    children,
}: {
    children: ChildSummary[];
}) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('parent.title')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('parent.title')}
                    description={t('parent.description')}
                />
                {children.length === 0 ? (
                    <EmptyCard>{t('parent.noChildren')}</EmptyCard>
                ) : (
                    <ul className="grid gap-4 md:grid-cols-2">
                        {children.map((child) => (
                            <li key={child.id}>
                                <Link
                                    href={`/parent/children/${child.id}`}
                                    className={`${cardClass} block h-full transition hover:border-brand focus-visible:outline-2 focus-visible:outline-brand`}
                                >
                                    <div className="flex items-center gap-4">
                                        {child.photo ? (
                                            <img
                                                src={child.photo}
                                                alt=""
                                                className="size-14 rounded-full object-cover"
                                            />
                                        ) : (
                                            <span className="flex size-14 shrink-0 items-center justify-center rounded-full bg-brand/10 text-brand">
                                                <GraduationCap className="size-6" />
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
                                                    count: child.unreadMessages,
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
                                                        : `${child.attendance.percent}%`}
                                                </bdi>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                {t('parent.feesLeft')}
                                            </dt>
                                            <dd className="mt-0.5 font-medium">
                                                <bdi>
                                                    {(
                                                        child.fees.total -
                                                        child.fees.paid
                                                    ).toLocaleString('en-PK')}
                                                </bdi>
                                            </dd>
                                        </div>
                                    </dl>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </AdminPageContent>
        </>
    );
}
