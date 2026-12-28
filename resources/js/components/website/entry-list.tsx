import { Link, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    EyeOff,
    FileText,
    Pencil,
    Plus,
    Search,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    ConfirmDialog,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { index } from '@/routes/admin/homepage';
import { destroy, move, publish } from '@/routes/admin/homepage/entries';
import { EntryForm } from './entry-form';
import { Switch } from './fields';
import type { ContentType, Entry } from './types';
import { useCodeName } from './words';

export type EntryPage = Paginated<Entry> & {
    /** The place of the first one of this page among all. */
    from: number | null;
};

const nameOf = (entry: Entry) =>
    entry.title.ur || entry.title.en || entry.title.ar || `#${entry.id}`;

/** All entries of one kind: add, change, order, show, hide and delete. */
export function EntryList({
    type,
    definition,
    entries,
    q,
    sortable,
    sectionOff,
}: {
    type: string;
    definition: ContentType;
    entries: EntryPage;
    q: string;
    sortable: boolean;
    /** Its section of the home page is switched off. */
    sectionOff: boolean;
}) {
    const { t, n, locale } = useI18n();
    const codeName = useCodeName();
    const { processing, options } = useSave();
    const [editing, setEditing] = useState<Entry | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Entry | null>(null);
    const [term, setTerm] = useState(q);

    const add = (
        <Button onClick={() => setEditing('new')}>
            <Plus aria-hidden="true" /> {t('homepage.add')}
        </Button>
    );

    function search(event: FormEvent) {
        event.preventDefault();
        router.get(
            index.url({ query: { tab: type, q: term.trim() || undefined } }),
        );
    }

    function facts(entry: Entry): string[] {
        const text = (key: string) =>
            typeof entry[key] === 'string' ? entry[key] : '';

        return [
            type === 'holder'
                ? `${codeName(text('exam'))} · #${String(entry.rank)}`
                : '',
            text('course'),
            text('category') && codeName(text('category')),
            type === 'stat'
                ? entry.source === 'manual'
                    ? n(Number(entry.value ?? 0))
                    : codeName(text('source'))
                : '',
            text('author'),
            type === 'news' || type === 'article' || type === 'question'
                ? formatDate(text('published_at') || null, locale)
                : '',
        ].filter(Boolean);
    }

    return (
        <section aria-labelledby="website-part" className="space-y-4">
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 flex-1 basis-64">
                    <h2 id="website-part" className="text-lg font-semibold">
                        {definition.label}
                    </h2>
                    <p className="mt-0.5 text-sm text-muted-foreground">
                        {t(`websiteEditor.about.${type}` as TranslationKey)}
                    </p>
                </div>
                {add}
            </header>

            {sectionOff && (
                <p className="flex flex-wrap items-center gap-2 rounded-xl border border-warning-border bg-warning-soft p-3 text-sm text-warning-ink">
                    <EyeOff className="size-4 shrink-0" aria-hidden="true" />
                    {t('websiteEditor.sectionOff')}
                    <Link
                        href={index.url({ query: { tab: 'sections' } })}
                        className="font-semibold underline underline-offset-4"
                    >
                        {t('websiteEditor.openSections')}
                    </Link>
                </p>
            )}

            {(entries.total > 5 || q !== '') && (
                <form onSubmit={search} role="search" className="flex gap-2">
                    <input
                        type="search"
                        maxLength={80}
                        className={`${inputClass} max-w-sm`}
                        aria-label={t('scanner.search')}
                        placeholder={t('scanner.search')}
                        value={term}
                        onChange={(event) => setTerm(event.target.value)}
                    />
                    <Button
                        type="submit"
                        variant="outline"
                        className="h-10"
                        aria-label={t('scanner.search')}
                    >
                        <Search aria-hidden="true" />
                    </Button>
                    {q !== '' && (
                        <Button asChild variant="ghost" className="h-10">
                            <Link href={index.url({ query: { tab: type } })}>
                                {t('websiteEditor.showAll')}
                            </Link>
                        </Button>
                    )}
                </form>
            )}

            {entries.data.length === 0 ? (
                <div className={`${cardClass} py-12 text-center`}>
                    <p className="font-semibold">
                        {t(
                            q === ''
                                ? 'websiteEditor.nothingYet'
                                : 'madrasa.noResults',
                        )}
                    </p>
                    {q === '' && (
                        <>
                            <p className="mx-auto mt-1 mb-4 max-w-md text-sm text-muted-foreground">
                                {t('websiteEditor.nothingYetHint')}
                            </p>
                            {add}
                        </>
                    )}
                </div>
            ) : (
                <ul className="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-card">
                    {entries.data.map((entry, i) => {
                        const place = (entries.from ?? 1) + i;
                        const name = nameOf(entry);

                        return (
                            <li
                                key={entry.id}
                                className="flex flex-wrap items-center gap-3 p-3 sm:flex-nowrap sm:px-4"
                            >
                                {sortable && q === '' && (
                                    <div className="flex shrink-0 flex-col">
                                        {(['up', 'down'] as const).map(
                                            (direction) => {
                                                const Icon =
                                                    direction === 'up'
                                                        ? ArrowUp
                                                        : ArrowDown;

                                                return (
                                                    <button
                                                        key={direction}
                                                        type="button"
                                                        disabled={
                                                            processing ||
                                                            (direction === 'up'
                                                                ? place === 1
                                                                : place ===
                                                                  entries.total)
                                                        }
                                                        aria-label={`${t(direction === 'up' ? 'rules.moveUp' : 'rules.moveDown')}: ${name}`}
                                                        onClick={() =>
                                                            router.patch(
                                                                move.url({
                                                                    type,
                                                                    id: entry.id,
                                                                }),
                                                                { direction },
                                                                options(),
                                                            )
                                                        }
                                                        className="flex h-7 w-8 items-center justify-center rounded-md text-muted-foreground outline-none hover:bg-subtle hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-30"
                                                    >
                                                        <Icon className="size-4" />
                                                    </button>
                                                );
                                            },
                                        )}
                                    </div>
                                )}
                                {entry.image_url ? (
                                    <img
                                        src={entry.image_url}
                                        alt=""
                                        loading="lazy"
                                        className="h-14 w-20 shrink-0 rounded-lg bg-subtle object-cover"
                                    />
                                ) : (
                                    definition.fields.some(
                                        (field) => field.kind === 'image',
                                    ) && (
                                        <span className="flex h-14 w-20 shrink-0 items-center justify-center rounded-lg bg-subtle text-foreground-faint">
                                            <FileText
                                                className="size-5"
                                                aria-hidden="true"
                                            />
                                        </span>
                                    )
                                )}
                                <div className="min-w-0 flex-1 basis-40">
                                    <p className="font-medium break-words">
                                        <bdi>{name}</bdi>
                                    </p>
                                    <p className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground">
                                        <Pill
                                            tone={
                                                !entry.is_published
                                                    ? 'quiet'
                                                    : entry.scheduled
                                                      ? 'info'
                                                      : 'good'
                                            }
                                        >
                                            {t(
                                                !entry.is_published
                                                    ? 'websiteEditor.hidden'
                                                    : entry.scheduled
                                                      ? 'websiteEditor.later'
                                                      : 'websiteEditor.visible',
                                            )}
                                        </Pill>
                                        {facts(entry).map((fact) => (
                                            <bdi key={fact}>{fact}</bdi>
                                        ))}
                                    </p>
                                </div>
                                <div className="ms-auto flex shrink-0 items-center gap-2">
                                    <Switch
                                        label={`${t('websiteEditor.show')}: ${name}`}
                                        checked={entry.is_published}
                                        disabled={processing}
                                        onChange={(value) =>
                                            router.patch(
                                                publish.url({
                                                    type,
                                                    id: entry.id,
                                                }),
                                                { is_published: value },
                                                options(),
                                            )
                                        }
                                    />
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        aria-label={`${t('admission.form.edit')}: ${name}`}
                                        onClick={() => setEditing(entry)}
                                    >
                                        <Pencil />
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        aria-label={`${t('branches.delete')}: ${name}`}
                                        onClick={() => setDeleting(entry)}
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}

            {entries.links.length > 3 && (
                <nav
                    aria-label={t('userApprovals.pagination')}
                    className="flex flex-wrap justify-center gap-2"
                >
                    {entries.links.map((link, i) => (
                        <Link
                            key={i}
                            href={link.url ?? '#'}
                            aria-current={link.active ? 'page' : undefined}
                            className={`rounded-lg border px-3 py-1.5 text-sm ${link.active ? 'border-brand bg-brand text-white' : 'border-border bg-card'} ${link.url ? '' : 'pointer-events-none opacity-40'}`}
                        >
                            {link.label
                                .replace('&laquo;', '«')
                                .replace('&raquo;', '»')}
                        </Link>
                    ))}
                </nav>
            )}

            {editing !== null && (
                <EntryForm
                    type={type}
                    definition={definition}
                    entry={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
            {deleting !== null && (
                <ConfirmDialog
                    title={t('websiteEditor.deleteTitle')}
                    text={t('homepage.deleteThisCannotBeUndoneValue', {
                        value: nameOf(deleting),
                    })}
                    action={t('branches.delete')}
                    processing={processing}
                    onClose={() => setDeleting(null)}
                    onConfirm={() =>
                        router.delete(
                            destroy.url({ type, id: deleting.id }),
                            options(() => setDeleting(null)),
                        )
                    }
                />
            )}
        </section>
    );
}
