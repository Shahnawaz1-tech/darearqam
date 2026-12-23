import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    Conversation,
    type Message,
} from '@/components/classwork/conversation';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import type { Discussion } from '@/pages/messages/discussions';

export default function StudentDiscussion({
    discussion,
    messages,
}: {
    discussion: Discussion;
    messages: Message[];
}) {
    const { t } = useI18n();

    return (
        <>
            <Head title={discussion.title} />
            <AdminPageContent>
                <AdminPageHeader
                    title={discussion.title}
                    description={t('messages.classSees')}
                    actions={
                        <Button asChild variant="outline">
                            <Link href="/student/discussions">
                                <ArrowLeft className="size-4 rtl:rotate-180" />
                                {t('messages.classes')}
                            </Link>
                        </Button>
                    }
                />
                <Conversation
                    messages={messages}
                    url={`/student/threads/${discussion.id}/reply`}
                />
            </AdminPageContent>
        </>
    );
}
