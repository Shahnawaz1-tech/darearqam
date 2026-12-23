import { Head } from '@inertiajs/react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { EmptyCard } from '@/components/classwork/shared';
import { cardClass, formatDate } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

type Stay = {
    id: number;
    student: string;
    hostel: string;
    room: string;
    warden: string | null;
    since: string;
};

export default function MyHostel({ stays }: { stays: Stay[] }) {
    const { t, locale } = useI18n();

    return (
        <AdminPageContent>
            <Head title={t('hostel.myTitle')} />
            <AdminPageHeader
                title={t('hostel.myTitle')}
                description={t('hostel.myDescription')}
            />
            {stays.length === 0 ? (
                <EmptyCard>{t('hostel.myEmpty')}</EmptyCard>
            ) : (
                <ul className="grid gap-3 md:grid-cols-2">
                    {stays.map((stay) => (
                        <li key={stay.id} className={`${cardClass} min-w-0`}>
                            <h2 className="text-lg font-semibold break-words">
                                <bdi>{stay.student}</bdi>
                            </h2>
                            <p className="mt-1 break-words">
                                <bdi>{stay.hostel}</bdi>
                                {' · '}
                                <bdi>
                                    {t('hostel.roomNamed', { name: stay.room })}
                                </bdi>
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {t('hostel.since', {
                                    date: formatDate(stay.since, locale),
                                })}
                                {stay.warden && (
                                    <>
                                        {' · '}
                                        {t('hostel.warden')}:{' '}
                                        <bdi>{stay.warden}</bdi>
                                    </>
                                )}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </AdminPageContent>
    );
}
