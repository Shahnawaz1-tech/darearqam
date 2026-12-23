import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Send } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { Badge, ConversationRow } from '@/components/classwork/conversation';
import {
    EmptyCard,
    Field,
    Pager,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

type Props = {
    child: { id: number; name: string; hasClass: boolean };
    conversations: Paginated<{
        id: number;
        subject: string;
        last: string;
        at: string | null;
        isNew: boolean;
    }>;
};

export default function ParentMessages({ child, conversations }: Props) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const [form, setForm] = useState({ subject: '', body: '' });
    const base = `/parent/children/${child.id}/messages`;

    function send(event: FormEvent) {
        event.preventDefault();
        router.post(base, form, options());
    }

    return (
        <>
            <Head title={`${t('messages.title')} · ${child.name}`} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('messages.title')}
                    description={child.name}
                    actions={
                        <Button asChild variant="outline">
                            <Link href={`/parent/children/${child.id}`}>
                                <ArrowLeft className="size-4 rtl:rotate-180" />
                                <bdi>{child.name}</bdi>
                            </Link>
                        </Button>
                    }
                />
                {child.hasClass ? (
                    <form onSubmit={send} className={`${cardClass} grid gap-4`}>
                        <div>
                            <h2 className="font-semibold">
                                {t('messages.askMadrasa')}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {t('messages.askHint')}
                            </p>
                        </div>
                        <Field
                            label={t('messages.subject')}
                            error={errors.subject}
                        >
                            <input
                                required
                                maxLength={180}
                                className={inputClass}
                                value={form.subject}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        subject: event.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label={t('messages.body')}
                            error={errors.body ?? errors.student_id}
                        >
                            <textarea
                                required
                                rows={4}
                                maxLength={2000}
                                className={`${inputClass} h-auto py-2`}
                                value={form.body}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        body: event.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Button
                            type="submit"
                            className="w-fit"
                            disabled={processing}
                        >
                            <Send className="size-4 rtl:-scale-x-100" />
                            {t(
                                processing
                                    ? 'messages.sending'
                                    : 'messages.send',
                            )}
                        </Button>
                    </form>
                ) : (
                    <EmptyCard>{t('messages.noClassYet')}</EmptyCard>
                )}
                {conversations.data.length > 0 && (
                    <ul className="grid gap-3">
                        {conversations.data.map((item) => (
                            <ConversationRow
                                key={item.id}
                                href={`${base}/${item.id}`}
                                title={item.subject}
                                last={item.last}
                                at={item.at}
                                badge={
                                    item.isNew ? (
                                        <Badge>{t('messages.new')}</Badge>
                                    ) : undefined
                                }
                            />
                        ))}
                    </ul>
                )}
                <Pager links={conversations.links} />
            </AdminPageContent>
        </>
    );
}
