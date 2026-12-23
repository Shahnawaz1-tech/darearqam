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
    conversation: {
        id: number;
        subject: string;
        student: string | null;
        className: string | null;
        guardian: string;
        canReply: boolean;
    };
    messages: Message[];
    base: string;
};

export default function MessagesShow({ conversation, messages, base }: Props) {
    const { t } = useI18n();

    return (
        <>
            <Head title={conversation.subject} />
            <AdminPageContent>
                <AdminPageHeader
                    title={conversation.subject}
                    description={[
                        conversation.student,
                        conversation.className,
                        conversation.guardian,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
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
                    closed={
                        conversation.canReply
                            ? undefined
                            : t('messages.noParentAccount')
                    }
                />
            </AdminPageContent>
        </>
    );
}
