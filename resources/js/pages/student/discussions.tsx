import { Head } from '@inertiajs/react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    EmptyCard,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { useI18n } from '@/lib/i18n';
import { DiscussionList, type Discussion } from '@/pages/messages/discussions';

export default function StudentDiscussions({
    discussions,
}: {
    discussions: Paginated<Discussion>;
}) {
    const { t } = useI18n();

    return (
        <>
            <Head title={t('messages.classes')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('messages.classes')}
                    description={t('messages.studentDescription')}
                />
                {discussions.data.length === 0 ? (
                    <EmptyCard>{t('messages.emptyStudent')}</EmptyCard>
                ) : (
                    <DiscussionList
                        items={discussions.data}
                        base="/student/discussions"
                    />
                )}
                <Pager links={discussions.links} />
            </AdminPageContent>
        </>
    );
}
