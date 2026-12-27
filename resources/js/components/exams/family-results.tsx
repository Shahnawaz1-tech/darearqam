import { ChevronDown, Printer } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { EmptyCard, Field } from '@/components/classwork/shared';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { cardClass, formatDate, inputClass, typeKey } from './shared';

/** One published exam of the madrasa, as the student and the parents see it. */
export type StudentResult = {
    examId: number;
    exam: string;
    type: string;
    date: string | null;
    session: string | null;
    class: string | null;
    section: string | null;
    marks: number;
    total: number;
    /** None while marks are missing, like the grade and the position. */
    percent: number | null;
    grade: string | null;
    position: number | null;
    status: 'pass' | 'fail' | 'incomplete' | null;
    /** Whether there is a card to print. */
    card: boolean;
    subjects: {
        name: string;
        marks: number | null;
        total: number;
        passing: number;
        absent: boolean;
        grade: string | null;
        passed: boolean;
    }[];
};

/** A published result of Wifaq ul Madaris, recorded by the office. */
export type WifaqResult = {
    id: number;
    year: number;
    /** The darja and the result word arrive already translated. */
    level: string;
    rollNumber: string | null;
    registration: string | null;
    outcome: string;
    status: string;
    passed: boolean;
    obtained: number | null;
    total: number | null;
    percentage: number | null;
    grade: string | null;
    /** Empty where only the totals were recorded. */
    subjects: {
        name: string;
        total: number;
        marks: number | null;
        absent: boolean;
    }[];
};

export function StatusPill({ status }: { status: StudentResult['status'] }) {
    const { t } = useI18n();

    return status === null ? null : (
        <Pill
            tone={
                ({ pass: 'good', fail: 'bad', incomplete: 'wait' } as const)[
                    status
                ]
            }
        >
            {t(
                status === 'incomplete'
                    ? 'exams.incompleteResult'
                    : `exams.${status}`,
            )}
        </Pill>
    );
}

/** The madrasa's own exams and Wifaq ul Madaris, kept clearly apart. */
export function FamilyResults({
    internal,
    wifaq,
    cardUrl,
}: {
    internal: StudentResult[];
    wifaq: WifaqResult[];
    cardUrl: (examId: number) => string;
}) {
    const { t, n } = useI18n();
    const [tab, setTab] = useState<'internal' | 'wifaq'>(
        internal.length === 0 && wifaq.length > 0 ? 'wifaq' : 'internal',
    );
    const [search, setSearch] = useState('');
    const [session, setSession] = useState('');
    const query = search.trim().toLocaleLowerCase();
    const matches = (...values: (string | null)[]) =>
        values.some((value) => value?.toLocaleLowerCase().includes(query));

    const sessions = [
        ...new Set(
            tab === 'internal'
                ? internal.flatMap((result) => result.session ?? [])
                : wifaq.map((result) => String(result.year)),
        ),
    ];
    const exams = internal.filter(
        (result) =>
            (session === '' || result.session === session) &&
            matches(
                result.exam,
                result.session,
                result.class,
                result.section,
                ...result.subjects.map((subject) => subject.name),
            ),
    );
    const announced = wifaq.filter(
        (result) =>
            (session === '' || String(result.year) === session) &&
            matches(
                result.level,
                String(result.year),
                result.rollNumber,
                result.registration,
                ...result.subjects.map((subject) => subject.name),
            ),
    );
    const all = tab === 'internal' ? internal : wifaq;
    const shown = tab === 'internal' ? exams : announced;

    return (
        <section className="exam-page grid gap-3" aria-label={t('nav.results')}>
            <div className="flex flex-wrap gap-2">
                {(['internal', 'wifaq'] as const).map((key) => (
                    <Button
                        key={key}
                        type="button"
                        variant={tab === key ? 'default' : 'outline'}
                        aria-pressed={tab === key}
                        onClick={() => {
                            setTab(key);
                            setSession('');
                            setSearch('');
                        }}
                    >
                        {t(`familyResults.${key}`)} (
                        {n(key === 'internal' ? internal.length : wifaq.length)}
                        )
                    </Button>
                ))}
            </div>
            <p className="text-sm text-muted-foreground">
                {t(`familyResults.${tab}Text`)}
            </p>

            {all.length > 1 && (
                <div
                    className={`${cardClass} grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(10rem,16rem)]`}
                >
                    <Field label={t('finance.search')}>
                        <input
                            type="search"
                            maxLength={100}
                            className={inputClass}
                            placeholder={t(`familyResults.${tab}Search`)}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </Field>
                    <Field
                        label={t(
                            tab === 'internal'
                                ? 'familyResults.session'
                                : 'wifaq.year',
                        )}
                    >
                        <select
                            className={inputClass}
                            value={session}
                            onChange={(event) => setSession(event.target.value)}
                        >
                            <option value="">
                                {t('familyResults.allSessions')}
                            </option>
                            {sessions.map((name) => (
                                <option key={name} value={name}>
                                    {name}
                                </option>
                            ))}
                        </select>
                    </Field>
                </div>
            )}

            {shown.length === 0 && (
                <EmptyCard>
                    {t(
                        all.length > 0
                            ? 'studentHome.nothingFound'
                            : `familyResults.${tab}Empty`,
                    )}
                </EmptyCard>
            )}
            {tab === 'internal'
                ? exams.map((result, index) => (
                      <Internal
                          key={result.examId}
                          result={result}
                          open={index === 0 || query !== ''}
                          cardUrl={cardUrl(result.examId)}
                      />
                  ))
                : announced.map((result, index) => (
                      <Announced
                          key={result.id}
                          result={result}
                          open={index === 0 || query !== ''}
                      />
                  ))}
        </section>
    );
}

function Internal({
    result,
    open,
    cardUrl,
}: {
    result: StudentResult;
    open: boolean;
    cardUrl: string;
}) {
    const { t, n, locale } = useI18n();

    return (
        <Sheet
            open={open}
            title={result.exam}
            subtitle={[
                t(typeKey(result.type)),
                result.date && formatDate(result.date, locale),
            ]}
            percent={result.percent}
            pill={<StatusPill status={result.status} />}
            facts={[
                [t('familyResults.session'), result.session],
                [
                    t('familyResults.class'),
                    [result.class, result.section].filter(Boolean).join(' · '),
                ],
                [
                    t('exams.position'),
                    result.position === null ? null : n(result.position),
                ],
            ]}
            subjects={result.subjects}
            totals={[
                [
                    t('wifaq.obtained'),
                    `${n(result.marks)} / ${n(result.total)}`,
                ],
                [
                    t('exams.percentage'),
                    result.percent === null ? null : `${n(result.percent)}%`,
                ],
                [t('exams.grade'), result.grade],
            ]}
        >
            {result.status === 'incomplete' && (
                <p className="text-sm text-muted-foreground">
                    {t('familyResults.incomplete')}
                </p>
            )}
            {result.card && (
                <Button asChild size="sm" variant="outline" className="w-fit">
                    <a href={cardUrl} target="_blank" rel="noreferrer">
                        <Printer aria-hidden="true" />
                        {t('exams.card')}
                    </a>
                </Button>
            )}
        </Sheet>
    );
}

function Announced({ result, open }: { result: WifaqResult; open: boolean }) {
    const { t, n } = useI18n();

    return (
        <Sheet
            open={open}
            title={result.level}
            subtitle={[t('wifaq.title'), String(result.year)]}
            percent={result.percentage}
            pill={
                <Pill
                    tone={
                        result.passed
                            ? 'good'
                            : result.status === 'supplementary'
                              ? 'wait'
                              : 'bad'
                    }
                >
                    {result.outcome}
                </Pill>
            }
            facts={[
                [t('wifaq.year'), String(result.year)],
                [t('wifaq.rollNumber'), result.rollNumber],
                [t('wifaq.registration'), result.registration],
            ]}
            subjects={result.subjects}
            totals={[
                [
                    t('wifaq.obtained'),
                    result.obtained === null
                        ? null
                        : `${n(result.obtained)} / ${result.total === null ? '—' : n(result.total)}`,
                ],
                [
                    t('exams.percentage'),
                    result.percentage === null
                        ? null
                        : `${n(result.percentage)}%`,
                ],
                [t('exams.grade'), result.grade],
            ]}
        >
            <p className="text-xs text-muted-foreground">
                {t('familyResults.wifaqNote')}
            </p>
        </Sheet>
    );
}

type Fact = [label: string, value: string | null];

/** One result: closed it tells how it went, open it has every subject. */
function Sheet({
    open,
    title,
    subtitle,
    percent,
    pill,
    facts,
    subjects,
    totals,
    children,
}: {
    open: boolean;
    title: string;
    subtitle: (string | null)[];
    percent: number | null;
    pill: ReactNode;
    facts: Fact[];
    subjects: {
        name: string;
        total: number;
        marks: number | null;
        absent: boolean;
        passing?: number;
        grade?: string | null;
        passed?: boolean;
    }[];
    totals: Fact[];
    children: ReactNode;
}) {
    const { t, n } = useI18n();
    const graded = subjects.some((subject) => subject.passing !== undefined);

    return (
        <details open={open} className={`${cardClass} group min-w-0`}>
            <summary className="flex cursor-pointer list-none items-start justify-between gap-3 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring [&::-webkit-details-marker]:hidden">
                <span className="min-w-0">
                    <span className="block font-semibold break-words">
                        <bdi>{title}</bdi>
                    </span>
                    <span className="block text-sm text-muted-foreground">
                        {subtitle.filter(Boolean).join(' · ')}
                    </span>
                </span>
                <span className="flex shrink-0 items-center gap-2">
                    {percent !== null && (
                        <bdi className="font-semibold tabular-nums">
                            {n(percent)}%
                        </bdi>
                    )}
                    {pill}
                    <ChevronDown
                        aria-hidden="true"
                        className="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                    />
                </span>
            </summary>
            <div className="mt-4 grid min-w-0 gap-4">
                <Facts items={facts} />
                {subjects.length > 0 && (
                    <div className="overflow-x-auto rounded-xl border border-border">
                        <table className="w-full text-sm">
                            <caption className="sr-only">{title}</caption>
                            <thead className="bg-muted text-xs text-muted-foreground">
                                <tr>
                                    <th
                                        scope="col"
                                        className="px-3 py-2 text-start font-medium"
                                    >
                                        {t('familyResults.subject')}
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-3 py-2 text-end font-medium"
                                    >
                                        {t('madrasa.marks')}
                                    </th>
                                    {graded && (
                                        <>
                                            <th
                                                scope="col"
                                                className="hidden px-3 py-2 text-end font-medium sm:table-cell"
                                            >
                                                {t('exams.passMarks')}
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2 text-end font-medium"
                                            >
                                                {t('exams.grade')}
                                            </th>
                                        </>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {subjects.map((subject, index) => {
                                    const waiting =
                                        subject.marks === null &&
                                        !subject.absent;
                                    const failed =
                                        subject.absent ||
                                        (subject.passed === false && !waiting);

                                    return (
                                        <tr key={index}>
                                            <th
                                                scope="row"
                                                className="px-3 py-2.5 text-start font-medium break-words"
                                            >
                                                <bdi>{subject.name}</bdi>
                                            </th>
                                            <td
                                                className={`px-3 py-2.5 text-end whitespace-nowrap tabular-nums ${failed ? 'font-semibold text-danger-ink' : ''}`}
                                            >
                                                {waiting ? (
                                                    <span className="text-muted-foreground">
                                                        {t(
                                                            'studentProfile.notEntered',
                                                        )}
                                                    </span>
                                                ) : subject.absent ? (
                                                    t('exams.absent')
                                                ) : (
                                                    <bdi dir="ltr">
                                                        {n(subject.marks ?? 0)}{' '}
                                                        / {n(subject.total)}
                                                    </bdi>
                                                )}
                                            </td>
                                            {graded && (
                                                <>
                                                    <td className="hidden px-3 py-2.5 text-end text-muted-foreground tabular-nums sm:table-cell">
                                                        {n(
                                                            subject.passing ??
                                                                0,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-end">
                                                        <bdi>
                                                            {subject.grade ??
                                                                '—'}
                                                        </bdi>
                                                    </td>
                                                </>
                                            )}
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
                <Facts items={totals} strong />
                {children}
            </div>
        </details>
    );
}

function Facts({ items, strong = false }: { items: Fact[]; strong?: boolean }) {
    return (
        <dl className="grid grid-cols-1 gap-px overflow-hidden rounded-xl border border-border bg-border min-[26rem]:grid-cols-3">
            {items.map(([label, value]) => (
                <div
                    key={label}
                    className={`flex min-w-0 items-baseline justify-between gap-2 px-3 py-2 min-[26rem]:block ${strong ? 'bg-subtle' : 'bg-card'}`}
                >
                    <dt className="text-xs text-muted-foreground">{label}</dt>
                    <dd
                        className={`text-sm break-words ${strong ? 'font-bold tabular-nums' : 'font-medium'}`}
                    >
                        <bdi>{value || '—'}</bdi>
                    </dd>
                </div>
            ))}
        </dl>
    );
}
