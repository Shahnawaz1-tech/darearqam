import { Head, Link } from '@inertiajs/react';
import { Eye, IdCard, Printer, RefreshCw, X } from 'lucide-react';
import { useState } from 'react';
import {
    index as idCardsIndex,
    reissue,
} from '@/actions/App/Http/Controllers/AttendanceQrController';
import { Filters } from '@/components/academics/filters';
import { useQuestion } from '@/components/academics/form';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { Pager } from '@/components/classwork/shared';
import { formatDate } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { IdCardPreview } from '@/components/id-cards/card-preview';
import {
    cardText,
    initials,
    placeOf,
    type CardPerson,
    type CardSchool,
    type CardType,
} from '@/components/id-cards/card-text';
import { IdCardPrintSheet } from '@/components/id-cards/print-sheet';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { EmptyState } from '@/components/ui/empty-state';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Choice = { id: number; name: string };

type Props = {
    people: {
        data: CardPerson[];
        total: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: {
        type: CardType;
        search: string;
        class_id: number | null;
        branch_id: number | null;
        person_id: number | null;
    };
    classes: Choice[];
    branches: Choice[];
    school: CardSchool;
};

const TYPES = [
    { value: 'student', label: 'offline.students' },
    { value: 'staff', label: 'idCards.teachersStaff' },
] as const;

const options = (list: Choice[]) =>
    list.map((item) => ({ value: item.id, label: item.name }));

export default function AttendanceIdCards({
    people,
    filters,
    classes,
    branches,
    school,
}: Props) {
    const { t, n, locale } = useI18n();
    const { ask, dialog } = useQuestion();
    // A link to one person's card opens that card.
    const [openId, setOpenId] = useState(filters.person_id);
    const [chosen, setChosen] = useState<number[]>([]);
    const [printing, setPrinting] = useState<CardPerson[] | null>(null);
    const isStudents = filters.type === 'student';
    const open = people.data.find((person) => person.id === openId);
    // Only what is on the page can be printed, also after the list has changed.
    const selected = people.data.filter((person) => chosen.includes(person.id));
    const isAll = selected.length === people.data.length;
    const textOf = (person: CardPerson) =>
        cardText(person, filters.type, t, (day) => formatDate(day, locale));

    const askReissue = (person: CardPerson) =>
        ask({
            title: t('idCards.reissueTitle', { name: person.name }),
            text: t('idCards.reissueWarning'),
            action: t('idCards.reissueQr'),
            url: reissue.url({ type: filters.type, subjectId: person.id }),
            destructive: true,
        });

    const askBlock = (person: CardPerson) =>
        ask({
            title: t(
                person.is_blocked
                    ? 'idCards.unblockTitle'
                    : 'idCards.blockTitle',
                { name: person.name },
            ),
            text: t(
                person.is_blocked ? 'idCards.unblockText' : 'idCards.blockText',
            ),
            action: t(person.is_blocked ? 'idCards.unblock' : 'idCards.block'),
            url: `/admin/attendance/id-cards/${filters.type}/${person.id}/block`,
            data: { blocked: !person.is_blocked },
            destructive: !person.is_blocked,
        });
    const today = new Date().toLocaleDateString('en-CA');

    return (
        <AdminPageContent>
            <Head title={t('nav.documents.idCards')} />
            <AdminPageHeader
                eyebrow={t('nav.group.documents')}
                title={t('nav.documents.idCards')}
                description={t('idCards.createPreviewAndPrintSecure')}
                actions={
                    people.data.length > 0 && (
                        <Button
                            type="button"
                            className="min-h-10"
                            disabled={printing !== null}
                            onClick={() =>
                                setPrinting(
                                    selected.length > 0
                                        ? selected
                                        : people.data,
                                )
                            }
                        >
                            <Printer aria-hidden />
                            {selected.length > 0
                                ? t('idCards.printSelected', {
                                      total: n(selected.length),
                                  })
                                : t('idCards.printPage')}
                        </Button>
                    )
                }
            />

            <nav
                aria-label={t('idCards.idCardCategory')}
                className="flex w-full max-w-md gap-1 rounded-xl border bg-card p-1"
            >
                {TYPES.map((tab) => {
                    const isActive = filters.type === tab.value;

                    return (
                        <Link
                            key={tab.value}
                            href={idCardsIndex.url({
                                query: {
                                    type: tab.value,
                                    branch_id: filters.branch_id ?? undefined,
                                },
                            })}
                            preserveScroll
                            aria-current={isActive ? 'page' : undefined}
                            className={cn(
                                'flex min-h-10 flex-1 items-center justify-center rounded-lg px-4 text-center text-sm font-semibold outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                isActive
                                    ? 'bg-brand text-white'
                                    : 'text-foreground-tertiary hover:bg-subtle hover:text-foreground',
                            )}
                        >
                            {t(tab.label)}
                        </Link>
                    );
                })}
            </nav>

            <Filters
                key={filters.type}
                url={idCardsIndex.url()}
                values={{
                    search: filters.search,
                    branch_id: String(filters.branch_id ?? ''),
                    class_id: String(filters.class_id ?? ''),
                }}
                keep={{ type: filters.type }}
                search={
                    isStudents
                        ? t('idCards.searchStudents')
                        : t('idCards.searchStaff')
                }
                fields={[
                    {
                        name: 'branch_id',
                        label: t('finance.branch'),
                        options: options(branches),
                        clears: ['class_id'],
                    },
                    {
                        name: 'class_id',
                        label: t('dash.class'),
                        options: isStudents ? options(classes) : [],
                    },
                ]}
            />

            {filters.person_id !== null && (
                <Button asChild variant="outline" className="w-fit">
                    <Link
                        href={idCardsIndex.url({
                            query: { type: filters.type },
                        })}
                    >
                        <X aria-hidden />
                        {t('idCards.showAll')}
                    </Link>
                </Button>
            )}

            {people.data.length === 0 ? (
                <EmptyState
                    icon={IdCard}
                    title={
                        isStudents
                            ? t('idCards.noStudents')
                            : t('idCards.noStaff')
                    }
                    description={
                        filters.search ||
                        filters.class_id ||
                        filters.branch_id ||
                        filters.person_id
                            ? t('idCards.tryAnotherSearchTermOr')
                            : t('idCards.thereAreNoActiveRecords')
                    }
                />
            ) : (
                <>
                    <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <label className="flex min-h-10 cursor-pointer items-center gap-3 font-medium">
                            <Checkbox
                                checked={isAll}
                                onCheckedChange={() =>
                                    setChosen(
                                        isAll
                                            ? []
                                            : people.data.map(({ id }) => id),
                                    )
                                }
                            />
                            {t('idCards.selectPage')}
                        </label>
                        <p className="text-muted-foreground">
                            {t('idCards.total', { total: n(people.total) })}
                        </p>
                    </div>

                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {people.data.map((person) => (
                            <li
                                key={person.id}
                                className="flex min-w-0 flex-col rounded-2xl border bg-card p-4"
                            >
                                <div className="flex min-w-0 items-start gap-3">
                                    <Checkbox
                                        className="mt-1"
                                        aria-label={t('idCards.select', {
                                            name: person.name,
                                        })}
                                        checked={chosen.includes(person.id)}
                                        onCheckedChange={(next) =>
                                            setChosen((now) =>
                                                next === true
                                                    ? [...now, person.id]
                                                    : now.filter(
                                                          (id) =>
                                                              id !== person.id,
                                                      ),
                                            )
                                        }
                                    />
                                    <div className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-(--brand-soft) text-sm font-bold text-brand-ink">
                                        {person.photo ? (
                                            <img
                                                src={person.photo}
                                                alt=""
                                                className="size-full object-cover"
                                            />
                                        ) : (
                                            initials(person.name)
                                        )}
                                    </div>
                                    <div className="min-w-0 flex-1 text-sm text-muted-foreground">
                                        <h2 className="truncate text-base font-semibold text-foreground">
                                            <bdi>{person.name}</bdi>
                                        </h2>
                                        <p className="truncate">
                                            <bdi>
                                                {placeOf(person) ??
                                                    t(
                                                        `role.${person.role}` as TranslationKey,
                                                    )}
                                            </bdi>
                                        </p>
                                        <p className="truncate">
                                            <bdi>
                                                {isStudents
                                                    ? (person.admission_number ??
                                                      person.roll_number ??
                                                      t('index.noId'))
                                                    : (person.email ?? '—')}
                                            </bdi>
                                        </p>
                                        <p className="mt-1 text-xs">
                                            {t('idCards.issued', {
                                                date: formatDate(
                                                    person.issued_at,
                                                    locale,
                                                ),
                                            })}
                                            {person.expires_on &&
                                                ` · ${t('idCards.validTo', { date: formatDate(person.expires_on, locale) })}`}
                                        </p>
                                        {person.is_blocked ? (
                                            <Pill tone="bad">
                                                {t('idCards.blocked')}
                                            </Pill>
                                        ) : (
                                            person.expires_on !== null &&
                                            person.expires_on < today && (
                                                <Pill tone="wait">
                                                    {t('idCards.expired')}
                                                </Pill>
                                            )
                                        )}
                                    </div>
                                </div>
                                <div className="mt-4 flex gap-2 border-t pt-3">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="min-h-10 flex-1"
                                        onClick={() => setOpenId(person.id)}
                                    >
                                        <Eye aria-hidden />
                                        {t('idCards.previewCard')}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className="min-h-10"
                                        onClick={() => askReissue(person)}
                                    >
                                        <RefreshCw aria-hidden />
                                        {t('idCards.reissue')}
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                    <Pager links={people.links} />
                </>
            )}

            {open && (
                <IdCardPreview
                    person={open}
                    school={school}
                    text={textOf(open)}
                    onClose={() => setOpenId(null)}
                    onPrint={() => setPrinting([open])}
                    onReissue={() => askReissue(open)}
                    onBlock={() => askBlock(open)}
                />
            )}
            {dialog}
            {printing && (
                <IdCardPrintSheet
                    cards={printing.map((person) => ({
                        person,
                        text: textOf(person),
                    }))}
                    school={school}
                    onDone={() => setPrinting(null)}
                />
            )}
        </AdminPageContent>
    );
}
