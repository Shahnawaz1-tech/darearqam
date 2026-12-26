import { Link } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useRef, type ReactNode } from 'react';
import { Suggestions, TeacherSelect } from '@/components/academics/form';
import { RecordPill, linkClass } from '@/components/academics/shared';
import type { RecordStatus, TeacherOption } from '@/components/academics/types';
import { Field } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type Locale } from '@/lib/i18n';

/** A line of a list that is written on the form of the class. The key only tells the lines apart. */
type Line = { key: number; name: string; teacher_id: string };
export type SectionLine = Line & { capacity: string; room_number: string };
export type SubjectLine = Line & { weekly_periods: string };

/** What the server said about one field of one line. */
type Refused = (line: number, field: string) => string | undefined;

const LETTERS: Record<Locale, string[]> = {
    en: ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'],
    ur: ['الف', 'ب', 'ج', 'د', 'ہ', 'و', 'ز', 'ح'],
    ar: ['أ', 'ب', 'ج', 'د', 'هـ', 'و', 'ز', 'ح'],
};

/** What is written decides the direction. An empty field follows the page, or its hint would stand on the wrong side. */
export const textDir = (text: string) => (text === '' ? undefined : 'auto');

export const plain = (name: string) =>
    name.trim().replace(/\s+/g, ' ').toLowerCase();

/** The next letters that no section of the class has yet. */
export function nextLetters(locale: Locale, taken: string[]): string[] {
    const used = new Set(taken.map(plain));

    return LETTERS[locale]
        .filter((letter) => !used.has(plain(letter)))
        .slice(0, 3);
}

/** Lines to fill in, with the ways to add and remove one. */
function Lines<Item extends Line>({
    lines,
    onChange,
    blank,
    add,
    empty,
    columns,
    children,
}: {
    lines: Item[];
    onChange: (lines: Item[]) => void;
    blank: Omit<Item, 'key'>;
    /** The words on the button. */
    add: string;
    /** Said when there is nothing at all, neither here nor in the class already. */
    empty: string | false;
    /** The widths where the fields of a line stand beside each other. */
    columns: string;
    children: (
        line: Item,
        place: number,
        set: (change: Partial<Item>) => void,
    ) => ReactNode;
}) {
    const { t } = useI18n();
    const list = useRef<HTMLUListElement>(null);

    return (
        <div className="@container col-span-full grid gap-3">
            {lines.length === 0 && empty && (
                <p className="rounded-xl border border-dashed border-border-strong px-4 py-5 text-center text-sm text-muted-foreground">
                    {empty}
                </p>
            )}
            <ul ref={list} className="grid gap-3 empty:hidden @xl:gap-2">
                {lines.map((line, place) => (
                    <li
                        key={line.key}
                        className={`rounded-xl border border-border p-3 @xl:border-0 @xl:p-0 ${place > 0 ? '@xl:[&_[data-slot=label]]:sr-only' : ''}`}
                    >
                        <div
                            className={`grid grid-cols-2 items-start gap-3 @xl:gap-2.5 ${columns}`}
                        >
                            {children(line, place, (change) =>
                                onChange(
                                    lines.map((one) =>
                                        one.key === line.key
                                            ? { ...one, ...change }
                                            : one,
                                    ),
                                ),
                            )}
                            <Button
                                type="button"
                                variant="ghost"
                                className={`col-span-2 h-10 text-muted-foreground hover:text-destructive @xl:col-span-1 @xl:px-0 ${place === 0 ? '@xl:mt-6' : ''}`}
                                aria-label={t('academics.form.removeLine', {
                                    name: line.name || String(place + 1),
                                })}
                                onClick={() =>
                                    onChange(
                                        lines.filter(
                                            (one) => one.key !== line.key,
                                        ),
                                    )
                                }
                            >
                                <Trash2 aria-hidden="true" className="size-4" />
                                <span className="@xl:hidden">
                                    {t('exams.remove')}
                                </span>
                            </Button>
                        </div>
                    </li>
                ))}
            </ul>
            <div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => {
                        onChange([...lines, withKey(lines, blank)]);
                        requestAnimationFrame(() =>
                            list.current
                                ?.querySelector<HTMLElement>(
                                    'li:last-child input',
                                )
                                ?.focus(),
                        );
                    }}
                >
                    <Plus aria-hidden="true" className="size-4" />
                    {add}
                </Button>
            </div>
        </div>
    );
}

function withKey<Item extends Line>(
    lines: Item[],
    values: Omit<Item, 'key'>,
): Item {
    return {
        ...values,
        key: Math.max(0, ...lines.map((one) => one.key)) + 1,
    } as Item;
}

/** Taken in the class, or written on an earlier line. */
function useNameError(lines: Line[], taken: string[], message: string) {
    const { t } = useI18n();
    const before = new Set(taken.map(plain));

    return (place: number) => {
        const name = plain(lines[place].name);
        if (name === '') return undefined;
        if (before.has(name)) return message;

        return lines.slice(0, place).some((one) => plain(one.name) === name)
            ? t('academics.form.twice')
            : undefined;
    };
}

export function SectionLines({
    lines,
    onChange,
    taken,
    teachers,
    branchId,
    refused,
}: {
    lines: SectionLine[];
    onChange: (lines: SectionLine[]) => void;
    /** Names of the sections the class has already. */
    taken: string[];
    teachers: TeacherOption[];
    branchId: number | null;
    refused: Refused;
}) {
    const { t, locale } = useI18n();
    const nameError = useNameError(
        lines,
        taken,
        t('academics.form.sectionTaken'),
    );
    const blank = { name: '', capacity: '', room_number: '', teacher_id: '' };

    return (
        <>
            <Lines
                lines={lines}
                onChange={onChange}
                blank={blank}
                add={t('sections.addSection')}
                empty={taken.length === 0 && t('academics.form.noSectionLines')}
                columns="@xl:grid-cols-[minmax(0,1.6fr)_5rem_minmax(0,1fr)_minmax(0,2fr)_2.5rem]"
            >
                {(item, place, set) => {
                    const error = nameError(place) ?? refused(place, 'name');
                    const seats = refused(place, 'capacity');
                    const room = refused(place, 'room_number');

                    return (
                        <>
                            <Field
                                label={t('academics.name')}
                                needed
                                error={error}
                                className="col-span-2 @xl:col-span-1"
                            >
                                <input
                                    required
                                    maxLength={60}
                                    dir={textDir(item.name)}
                                    className={inputClass}
                                    aria-invalid={Boolean(error)}
                                    value={item.name}
                                    onChange={(event) =>
                                        set({ name: event.target.value })
                                    }
                                />
                            </Field>
                            <Field
                                label={t('academics.capacity')}
                                error={seats}
                            >
                                <input
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={100000}
                                    className={inputClass}
                                    aria-invalid={Boolean(seats)}
                                    value={item.capacity}
                                    onChange={(event) =>
                                        set({ capacity: event.target.value })
                                    }
                                />
                            </Field>
                            <Field label={t('academics.room')} error={room}>
                                <input
                                    maxLength={60}
                                    dir={textDir(item.room_number)}
                                    className={inputClass}
                                    aria-invalid={Boolean(room)}
                                    value={item.room_number}
                                    onChange={(event) =>
                                        set({ room_number: event.target.value })
                                    }
                                />
                            </Field>
                            <TeacherSelect
                                label={t('academics.teacher')}
                                className="col-span-2 @xl:col-span-1"
                                hint=""
                                error={refused(place, 'teacher_id')}
                                value={item.teacher_id}
                                onChange={(teacher_id) => set({ teacher_id })}
                                teachers={teachers}
                                branchId={branchId}
                            />
                        </>
                    );
                }}
            </Lines>
            <Suggestions
                label={t('academics.form.suggested')}
                words={nextLetters(locale, [
                    ...taken,
                    ...lines.map((one) => one.name),
                ])}
                onPick={(name) =>
                    onChange([...lines, withKey(lines, { ...blank, name })])
                }
            />
        </>
    );
}

export function SubjectLines({
    lines,
    onChange,
    taken,
    known,
    teachers,
    branchId,
    refused,
}: {
    lines: SubjectLine[];
    onChange: (lines: SubjectLine[]) => void;
    /** Names of the subjects the class has already. */
    taken: string[];
    /** Subjects of other classes in the department, the first ones to think of. */
    known: string[];
    teachers: TeacherOption[];
    branchId: number | null;
    refused: Refused;
}) {
    const { t } = useI18n();
    const nameError = useNameError(
        lines,
        taken,
        t('academics.form.subjectTaken'),
    );
    const blank = { name: '', weekly_periods: '', teacher_id: '' };
    const used = new Set(
        [...taken, ...lines.map((one) => one.name)].map(plain),
    );

    return (
        <>
            <Lines
                lines={lines}
                onChange={onChange}
                blank={blank}
                add={t('subjects.addSubject')}
                empty={taken.length === 0 && t('academics.form.noSubjectLines')}
                columns="@xl:grid-cols-[minmax(0,1.6fr)_7.5rem_minmax(0,2fr)_2.5rem]"
            >
                {(item, place, set) => {
                    const error = nameError(place) ?? refused(place, 'name');
                    const periods = refused(place, 'weekly_periods');

                    return (
                        <>
                            <Field
                                label={t('academics.name')}
                                needed
                                error={error}
                                className="col-span-2 @xl:col-span-1"
                            >
                                <input
                                    required
                                    maxLength={100}
                                    dir={textDir(item.name)}
                                    className={inputClass}
                                    aria-invalid={Boolean(error)}
                                    value={item.name}
                                    onChange={(event) =>
                                        set({ name: event.target.value })
                                    }
                                />
                            </Field>
                            <Field
                                label={t('subjects.weeklyPeriods')}
                                error={periods}
                                className="col-span-2 @xl:col-span-1"
                            >
                                <input
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={60}
                                    className={inputClass}
                                    aria-invalid={Boolean(periods)}
                                    value={item.weekly_periods}
                                    onChange={(event) =>
                                        set({
                                            weekly_periods: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <TeacherSelect
                                label={t('academics.teacher')}
                                className="col-span-2 @xl:col-span-1"
                                hint=""
                                error={refused(place, 'teacher_id')}
                                value={item.teacher_id}
                                onChange={(teacher_id) => set({ teacher_id })}
                                teachers={teachers}
                                branchId={branchId}
                            />
                        </>
                    );
                }}
            </Lines>
            <Suggestions
                label={t('academics.form.suggested')}
                words={known
                    .filter((name) => !used.has(plain(name)))
                    .slice(0, 8)}
                onPick={(name) =>
                    onChange([...lines, withKey(lines, { ...blank, name })])
                }
            />
        </>
    );
}

/** What the class has already. It is changed on its own page. */
export function PartList({
    label,
    items,
}: {
    label: string;
    items: {
        id: number;
        name: string;
        href: string;
        teacher: string | null;
        note?: string;
        status?: RecordStatus;
    }[];
}) {
    const { t } = useI18n();
    if (items.length === 0) return null;

    return (
        <ul
            aria-label={label}
            className="col-span-full divide-y divide-border rounded-xl border border-border text-sm"
        >
            {items.map((item) => (
                <li
                    key={item.id}
                    className="flex flex-wrap items-center gap-x-4 gap-y-1 px-3 py-2.5"
                >
                    <Link
                        href={item.href}
                        className={`${linkClass} min-w-0 break-words`}
                    >
                        <bdi>{item.name}</bdi>
                    </Link>
                    {item.status && item.status !== 'active' && (
                        <RecordPill status={item.status} />
                    )}
                    <span
                        className={`min-w-0 break-words ${item.teacher ? '' : 'text-muted-foreground'}`}
                    >
                        {item.teacher ? (
                            <bdi>{item.teacher}</bdi>
                        ) : (
                            t('academics.form.nobodyYet')
                        )}
                    </span>
                    {item.note && (
                        <span className="ms-auto text-xs text-muted-foreground tabular-nums">
                            <bdi>{item.note}</bdi>
                        </span>
                    )}
                </li>
            ))}
        </ul>
    );
}
