import { Head, router, usePage } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { SelectField } from '@/components/classwork/class-fields';
import {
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

export type Discussion = {
    id: number;
    title: string;
    className: string | null;
    author: string | null;
    last: string | null;
    lastAuthor: string | null;
    at: string | null;
    messages: number;
};
type Filters = { search: string; class_id: string };
type Props = {
    discussions: Paginated<Discussion>;
    classes: Option[];
    filters: Filters;
    base: string;
};

export default function Discussions({
    discussions,
    classes,
    filters,
    base,
}: Props) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const [query, setQuery] = useState(filters);
    const [form, setForm] = useState<{
        class_id: string;
        title: string;
        body: string;
    } | null>(null);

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
            <Head title={t('messages.classes')} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t('messages.title')}
                    description={t('messages.classesDescription')}
                    actions={
                        classes.length > 0 ? (
                            <Button
                                onClick={() =>
                                    setForm({
                                        class_id:
                                            classes.length === 1
                                                ? String(classes[0].id)
                                                : '',
                                        title: '',
                                        body: '',
                                    })
                                }
                            >
                                <Plus className="size-4" />
                                {t('messages.newClass')}
                            </Button>
                        ) : undefined
                    }
                />
                <MessageTabs base={base} />
                <form
                    onSubmit={applyFilters}
                    className={`${cardClass} grid gap-3 sm:grid-cols-[2fr_1fr_auto]`}
                >
                    <input
                        type="search"
                        className={inputClass}
                        aria-label={t('messages.searchClasses')}
                        placeholder={t('messages.searchClasses')}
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
                    <Button type="submit" variant="outline">
                        <Search className="size-4" />
                        {t('classwork.show')}
                    </Button>
                </form>

                {classes.length === 0 ? (
                    <EmptyCard>{t('classwork.noClasses')}</EmptyCard>
                ) : discussions.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            filters.search || filters.class_id
                                ? 'classwork.noMatches'
                                : 'messages.emptyClasses',
                        )}
                    </EmptyCard>
                ) : (
                    <DiscussionList items={discussions.data} base={base} />
                )}
                <Pager links={discussions.links} />
            </AdminPageContent>

            {form && (
                <Dialog open onOpenChange={(open) => !open && setForm(null)}>
                    <DialogContent className="max-h-[90svh] overflow-y-auto">
                        <DialogHeader>
                            <DialogTitle>{t('messages.newClass')}</DialogTitle>
                            <DialogDescription>
                                {t('messages.classHint')}
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            className="grid gap-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                router.post(base, form, options());
                            }}
                        >
                            <SelectField
                                label={t('classwork.class')}
                                value={form.class_id}
                                options={classes}
                                required
                                error={errors.class_id}
                                onChange={(class_id) =>
                                    setForm({ ...form, class_id })
                                }
                            />
                            <Field
                                label={t('messages.subject')}
                                error={errors.title}
                            >
                                <input
                                    required
                                    maxLength={180}
                                    className={inputClass}
                                    value={form.title}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            title: event.target.value,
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

export function DiscussionList({
    items,
    base,
}: {
    items: Discussion[];
    base: string;
}) {
    const { t } = useI18n();

    return (
        <ul className="grid gap-3">
            {items.map((item) => (
                <ConversationRow
                    key={item.id}
                    href={`${base}/${item.id}`}
                    title={item.title}
                    detail={[
                        item.className,
                        item.author,
                        t('messages.count', { count: item.messages }),
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                    last={
                        item.last && item.lastAuthor
                            ? `${item.lastAuthor}: ${item.last}`
                            : item.last
                    }
                    at={item.at}
                />
            ))}
        </ul>
    );
}
