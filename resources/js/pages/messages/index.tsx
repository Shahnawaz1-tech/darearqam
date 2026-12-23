import { Head, router, usePage } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    Badge,
    ConversationRow,
    MessageTabs,
} from '@/components/classwork/conversation';
import {
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import {
    StudentPicker,
    type StudentChoice,
} from '@/components/classwork/student-picker';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n } from '@/lib/i18n';

type Conversation = {
    id: number;
    subject: string;
    student: string | null;
    className: string | null;
    guardian: string;
    startedBy: string | null;
    last: string;
    at: string | null;
    waiting: boolean;
    isNew: boolean;
};
type Filters = { search: string; class_id: string; state: string };
type Props = {
    conversations: Paginated<Conversation>;
    classes: Option[];
    students?: StudentChoice[];
    filters: Filters;
    base: string;
};

export default function MessagesIndex({
    conversations,
    classes,
    students,
    filters,
    base,
}: Props) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const [query, setQuery] = useState(filters);
    const [form, setForm] = useState<{
        student_id: string;
        subject: string;
        body: string;
    } | null>(null);
    const filtered = Object.values(filters).some(Boolean);

    function applyFilters(event: FormEvent) {
        event.preventDefault();
        router.get(
            base,
            Object.fromEntries(
                Object.entries(query).filter(([, value]) => value !== ''),
            ),
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <Head title={t('messages.title')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('messages.title')}
                    description={t('messages.parentsDescription')}
                    actions={
                        classes.length > 0 ? (
                            <Button
                                onClick={() =>
                                    setForm({
                                        student_id: '',
                                        subject: '',
                                        body: '',
                                    })
                                }
                            >
                                <Plus className="size-4" />
                                {t('messages.newParent')}
                            </Button>
                        ) : undefined
                    }
                />
                <MessageTabs base={base} />
                <form
                    onSubmit={applyFilters}
                    className={`${cardClass} grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto]`}
                >
                    <input
                        type="search"
                        className={inputClass}
                        aria-label={t('messages.search')}
                        placeholder={t('messages.search')}
                        value={query.search}
                        onChange={(event) =>
                            setQuery({ ...query, search: event.target.value })
                        }
                    />
                    <select
                        className={inputClass}
                        aria-label={t('classwork.class')}
                        value={query.class_id}
                        onChange={(event) =>
                            setQuery({ ...query, class_id: event.target.value })
                        }
                    >
                        <option value="">{t('classwork.allClasses')}</option>
                        {classes.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                    <select
                        className={inputClass}
                        aria-label={t('messages.state')}
                        value={query.state}
                        onChange={(event) =>
                            setQuery({ ...query, state: event.target.value })
                        }
                    >
                        <option value="">{t('messages.all')}</option>
                        <option value="waiting">{t('messages.waiting')}</option>
                    </select>
                    <Button type="submit" variant="outline">
                        <Search className="size-4" />
                        {t('classwork.show')}
                    </Button>
                </form>

                {conversations.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            filtered
                                ? 'classwork.noMatches'
                                : 'messages.emptyParents',
                        )}
                    </EmptyCard>
                ) : (
                    <ul className="grid gap-3">
                        {conversations.data.map((item) => (
                            <ConversationRow
                                key={item.id}
                                href={`${base}/${item.id}`}
                                title={item.subject}
                                detail={[
                                    item.student,
                                    item.className,
                                    item.guardian,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                                last={item.last}
                                at={item.at}
                                badge={
                                    item.isNew ? (
                                        <Badge>{t('messages.new')}</Badge>
                                    ) : item.waiting ? (
                                        <Badge>{t('messages.waiting')}</Badge>
                                    ) : undefined
                                }
                            />
                        ))}
                    </ul>
                )}
                <Pager links={conversations.links} />
            </AdminPageContent>

            {form && (
                <Dialog open onOpenChange={(open) => !open && setForm(null)}>
                    <DialogContent className="max-h-[90svh] overflow-y-auto">
                        <DialogHeader>
                            <DialogTitle>{t('messages.newParent')}</DialogTitle>
                            <DialogDescription>
                                {t('messages.parentHint')}
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            className="grid gap-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                router.post(base, form, options());
                            }}
                        >
                            <StudentPicker
                                needsParent
                                classes={classes}
                                students={students}
                                value={form.student_id}
                                error={errors.student_id}
                                onChange={(student_id) =>
                                    setForm({ ...form, student_id })
                                }
                            />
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
                                error={errors.body}
                            >
                                <textarea
                                    required
                                    rows={5}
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
                            <FormButtons
                                label={t('messages.send')}
                                processing={processing}
                                onCancel={() => setForm(null)}
                            />
                        </form>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}
