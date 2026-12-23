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

type Props = {
    child: { id: number; name: string };
    conversation: { id: number; subject: string };
    messages: Message[];
};

export default function ParentMessage({
    child,
    conversation,
    messages,
}: Props) {
    const { t } = useI18n();
    const base = `/parent/children/${child.id}/messages`;

    return (
        <>
            <Head title={conversation.subject} />
            <AdminPageContent>
                <AdminPageHeader
                    title={conversation.subject}
                    description={child.name}
                    actions={
                        <Button asChild variant="outline">
                            <Link href={base}>
                                <ArrowLeft className="size-4 rtl:rotate-180" />
                                {t('messages.title')}
                            </Link>
                        </Button>
                    }
                />
                <Conversation
                    messages={messages}
                    url={`${base}/${conversation.id}/reply`}
                />
            </AdminPageContent>
        </>
    );
}
