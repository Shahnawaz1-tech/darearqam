import { Head } from '@inertiajs/react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    NoticeList,
    type NoticeItem,
} from '@/components/classwork/notice-list';
import { Pager, type Paginated } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { useI18n } from '@/lib/i18n';

export default function TeacherNotices({
    notices,
}: {
    notices: Paginated<NoticeItem>;
}) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('nav.announcements')} />
            <AdminPageContent className="max-w-4xl">
                <AdminPageHeader
                    title={t('nav.announcements')}
                    description={t('teacherNotices.about')}
                />
                <section className={cardClass}>
                    <NoticeList notices={notices.data} />
                </section>
                <Pager links={notices.links} />
            </AdminPageContent>
        </>
    );
}
