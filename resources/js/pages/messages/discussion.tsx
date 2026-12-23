import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    Conversation,
    type Message,
} from '@/components/classwork/conversation';
import { ConfirmDialog, useSave } from '@/components/classwork/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import type { Discussion } from '@/pages/messages/discussions';

type Props = { discussion: Discussion; messages: Message[]; base: string };

export default function DiscussionShow({ discussion, messages, base }: Props) {
    const { t } = useI18n();
    const { processing, options } = useSave();
    const [removing, setRemoving] = useState<Message | 'all' | null>(null);
    const url = `${base}/${discussion.id}`;

    return (
        <>
            <Head title={discussion.title} />
            <AdminPageContent>
                <AdminPageHeader
                    title={discussion.title}
                    description={[discussion.className, discussion.author]
                        .filter(Boolean)
                        .join(' · ')}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={base}>
                                    <ArrowLeft className="size-4 rtl:rotate-180" />
                                    {t('messages.classes')}
                                </Link>
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => setRemoving('all')}
                            >
                                <Trash2 className="size-4" />
                                {t('classwork.delete')}
                            </Button>
                        </div>
                    }
                />
                <Conversation
                    messages={messages}
                    url={`${url}/reply`}
                    onRemove={setRemoving}
                />
            </AdminPageContent>
            {removing && (
                <ConfirmDialog
                    title={t(
                        removing === 'all'
                            ? 'messages.deleteClass'
                            : 'messages.remove',
                    )}
                    text={t(
                        removing === 'all'
                            ? 'messages.deleteClassText'
                            : 'messages.removeText',
                    )}
                    action={t('classwork.delete')}
                    processing={processing}
                    onClose={() => setRemoving(null)}
                    onConfirm={() =>
                        router.delete(
                            removing === 'all'
                                ? url
                                : `${url}/messages/${removing.id}`,
                            options(() => setRemoving(null)),
                        )
                    }
                />
            )}
        </>
    );
}
