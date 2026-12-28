import {
    CalendarSearch,
    ChevronUp,
    Eye,
    PencilLine,
    Trash2,
} from 'lucide-react';
import type { ReactNode } from 'react';
import {
    Face,
    StatusPill,
    useAttendanceWords,
} from '@/components/attendance/shared';
import type { Person, RegisterRules } from '@/components/attendance/register';
import {
    CHOSEN,
    COMMON,
    STATUSES,
    type Status,
} from '@/components/attendance/types';
import {
    Field,
    formatClock,
    formatDateTime,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useI18n } from '@/lib/i18n';
import { cn, isolate } from '@/lib/utils';

export type Entry = Pick<Person, 'status' | 'note' | 'check_in' | 'check_out'>;
export type Row = Person & { saved: Person };

/**
 * One line for each person: name, roll number, status, time and the way to
 * change more. On a phone every line becomes a small card of the same parts.
 */
export function RegisterTable({
    kind,
    rows,
    label,
    date,
    closed,
    rules,
    canRemove,
    isChanged,
    picked,
    onPick,
    opened,
    onOpen,
    onSet,
    onMonth,
    onCorrect,
    onRemove,
}: {
    kind: 'student' | 'staff';
    rows: Row[];
    label: string;
    /** The day of the register, as 2026-03-10. */
    date: string;
    /** Only to read. */
    closed: boolean;
    rules: RegisterRules;
    canRemove: boolean;
    isChanged: (id: number) => boolean;
    picked: number[];
    onPick: (ids: number[]) => void;
    opened: number | null;
    onOpen: (id: number | null) => void;
    onSet: (id: number, change: Partial<Entry>) => void;
    onMonth: (row: Row) => void;
    onCorrect: (row: Row) => void;
    onRemove: (row: Row) => void;
}) {
    const { t, n, locale } = useI18n();
    const ofStudents = kind === 'student';
    const columns = 4 + (ofStudents ? 1 : 0) + (closed ? 0 : 1);
    const here = rows.filter((row) => picked.includes(row.id)).length;
    const head = 'px-3 py-2.5 text-start text-xs font-semibold';

    return (
        <div className={`${cardClass} overflow-hidden !p-0`}>
            {!closed && (
                <label className="flex min-h-11 items-center gap-3 border-b border-border bg-subtle px-3 text-sm font-medium lg:hidden">
                    <Checkbox
                        className="size-5"
                        checked={
                            here === 0
                                ? false
                                : here === rows.length || 'indeterminate'
                        }
                        onCheckedChange={(on) =>
                            onPick(on === true ? rows.map((row) => row.id) : [])
                        }
                    />
                    {t('attendance.pickAll')}
                </label>
            )}
            <table role="table" className="w-full max-lg:block">
                <caption className="sr-only">{label}</caption>
                <thead
                    role="rowgroup"
                    className="border-b border-border bg-subtle text-muted-foreground max-lg:sr-only"
                >
                    <tr role="row">
                        {!closed && (
                            <th
                                role="columnheader"
                                scope="col"
                                className="w-10 ps-3 text-start"
                            >
                                <Checkbox
                                    aria-label={t('attendance.pickAll')}
                                    checked={
                                        here === 0
                                            ? false
                                            : here === rows.length ||
                                              'indeterminate'
                                    }
                                    onCheckedChange={(on) =>
                                        onPick(
                                            on === true
                                                ? rows.map((row) => row.id)
                                                : [],
                                        )
                                    }
                                />
                            </th>
                        )}
                        <th role="columnheader" scope="col" className={head}>
                            {t(
                                ofStudents
                                    ? 'attendance.studentName'
                                    : 'attendance.person',
                            )}
                        </th>
                        {ofStudents && (
                            <th
                                role="columnheader"
                                scope="col"
                                className={head}
                            >
                                {t('attendance.rollNumber')}
                            </th>
                        )}
                        <th role="columnheader" scope="col" className={head}>
                            {t('attendance.stateOf')}
                        </th>
                        <th role="columnheader" scope="col" className={head}>
                            {t('attendance.time')}
                        </th>
                        <th
                            role="columnheader"
                            scope="col"
                            className={cn(head, 'text-end')}
                        >
                            {t('attendance.action')}
                        </th>
                    </tr>
                </thead>
                <tbody
                    role="rowgroup"
                    className="divide-y divide-border max-lg:block"
                >
                    {rows.map((row) => {
                        const isOpen = opened === row.id;
                        const clock = row.check_in ?? markedOn(row, date);
                        const time = clock ? formatClock(clock, locale) : null;

                        return (
                            <Line
                                key={row.id}
                                closed={closed}
                                className={
                                    isChanged(row.id)
                                        ? 'bg-brand/5'
                                        : picked.includes(row.id)
                                          ? 'bg-subtle'
                                          : ''
                                }
                                columns={columns}
                                details={
                                    isOpen && (
                                        <Details
                                            row={row}
                                            ofStudents={ofStudents}
                                            closed={closed}
                                            rules={rules}
                                            canRemove={canRemove}
                                            onSet={(change) =>
                                                onSet(row.id, change)
                                            }
                                            onMonth={() => onMonth(row)}
                                            onCorrect={() => onCorrect(row)}
                                            onRemove={() => onRemove(row)}
                                        />
                                    )
                                }
                            >
                                {!closed && (
                                    <td role="cell" className="lg:w-10 lg:ps-3">
                                        <Checkbox
                                            className="size-5 lg:size-4"
                                            aria-label={t('attendance.pick', {
                                                name: row.name,
                                            })}
                                            checked={picked.includes(row.id)}
                                            onCheckedChange={(on) =>
                                                onPick(
                                                    on === true
                                                        ? [...picked, row.id]
                                                        : picked.filter(
                                                              (id) =>
                                                                  id !== row.id,
                                                          ),
                                                )
                                            }
                                        />
                                    </td>
                                )}
                                <th
                                    role="rowheader"
                                    scope="row"
                                    className="min-w-0 text-start font-normal lg:px-3 lg:py-2.5"
                                >
                                    <span className="flex min-w-0 items-center gap-3">
                                        <Face
                                            name={row.name}
                                            photo={row.photo}
                                        />
                                        <span className="min-w-0">
                                            <span className="block font-semibold break-words">
                                                <bdi>{row.name}</bdi>{' '}
                                                {row.on_leave && (
                                                    <Pill tone="info">
                                                        {t(
                                                            'attendance.onLeave',
                                                        )}
                                                    </Pill>
                                                )}
                                            </span>
                                            <span className="block text-xs break-words text-muted-foreground">
                                                {row.roll_number && (
                                                    <span className="lg:hidden">
                                                        {t('attendance.roll', {
                                                            number: row.roll_number,
                                                        })}
                                                        {(row.about || time) &&
                                                            ' · '}
                                                    </span>
                                                )}
                                                <bdi>{row.about}</bdi>
                                                {time && (
                                                    <span className="lg:hidden">
                                                        {row.about && ' · '}
                                                        {time}
                                                    </span>
                                                )}
                                            </span>
                                        </span>
                                    </span>
                                </th>
                                {ofStudents && (
                                    <td
                                        role="cell"
                                        className="px-3 py-2.5 text-sm tabular-nums max-lg:hidden"
                                    >
                                        <bdi>{row.roll_number ?? '—'}</bdi>
                                    </td>
                                )}
                                <td
                                    role="cell"
                                    className={
                                        closed
                                            ? 'lg:px-3 lg:py-2.5'
                                            : 'max-lg:col-span-3 max-lg:row-start-2 lg:px-3 lg:py-2.5'
                                    }
                                >
                                    {closed ? (
                                        <StatusPill status={row.status} />
                                    ) : (
                                        <Statuses
                                            name={row.name}
                                            chosen={row.status}
                                            onChoose={(status) =>
                                                onSet(row.id, { status })
                                            }
                                        />
                                    )}
                                </td>
                                <td
                                    role="cell"
                                    className="px-3 py-2.5 text-sm whitespace-nowrap tabular-nums max-lg:hidden"
                                >
                                    {time ?? '—'}
                                    {row.check_out && (
                                        <span className="block text-xs text-muted-foreground">
                                            {t('attendance.leftAt', {
                                                time: formatClock(
                                                    row.check_out,
                                                    locale,
                                                ),
                                            })}
                                        </span>
                                    )}
                                </td>
                                <td
                                    role="cell"
                                    className="text-end lg:px-3 lg:py-2.5"
                                >
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={isOpen ? 'secondary' : 'ghost'}
                                        className="h-11 sm:h-9"
                                        aria-expanded={isOpen}
                                        aria-label={t(
                                            closed
                                                ? 'attendance.moreAbout'
                                                : 'attendance.editOf',
                                            { name: row.name },
                                        )}
                                        onClick={() =>
                                            onOpen(isOpen ? null : row.id)
                                        }
                                    >
                                        {isOpen ? (
                                            <ChevronUp aria-hidden="true" />
                                        ) : closed ? (
                                            <Eye aria-hidden="true" />
                                        ) : (
                                            <PencilLine aria-hidden="true" />
                                        )}
                                        <span className="max-sm:sr-only">
                                            {t(
                                                isOpen
                                                    ? 'attendance.close'
                                                    : closed
                                                      ? 'attendance.details'
                                                      : 'attendance.edit',
                                            )}
                                        </span>
                                    </Button>
                                </td>
                            </Line>
                        );
                    })}
                </tbody>
            </table>
            <span className="sr-only" role="status">
                {here > 0 && t('attendance.pickedCount', { count: n(here) })}
            </span>
        </div>
    );
}

/** When a student was marked by hand. Marked on a later day, it says nothing. */
function markedOn(row: Row, date: string): string | null {
    if (!row.marked_at || row.status === null) return null;
    const at = new Date(row.marked_at);
    const two = (value: number) => String(value).padStart(2, '0');
    const day = `${at.getFullYear()}-${two(at.getMonth() + 1)}-${two(at.getDate())}`;

    return day === date
        ? `${two(at.getHours())}:${two(at.getMinutes())}`
        : null;
}

function Line({
    closed,
    className,
    columns,
    details,
    children,
}: {
    /** Without a box to tick the name comes first. */
    closed: boolean;
    className: string;
    columns: number;
    details: ReactNode;
    children: ReactNode;
}) {
    return (
        <>
            <tr
                role="row"
                className={`${className} max-lg:grid max-lg:items-center max-lg:gap-3 max-lg:p-3 ${closed ? 'max-lg:grid-cols-[minmax(0,1fr)_auto_auto]' : 'max-lg:grid-cols-[auto_minmax(0,1fr)_auto]'}`}
            >
                {children}
            </tr>
            {details && (
                <tr role="row" className={`${className} max-lg:block`}>
                    <td
                        role="cell"
                        colSpan={columns}
                        className="px-3 pb-3 max-lg:block"
                    >
                        {details}
                    </td>
                </tr>
            )}
        </>
    );
}

/** The usual statuses as buttons. A rare one shows itself once it is chosen. */
function Statuses({
    name,
    chosen,
    onChoose,
}: {
    name: string;
    chosen: Status | null;
    onChoose: (status: Status) => void;
}) {
    const { t } = useI18n();
    const offered = STATUSES.filter(
        (status) => COMMON.includes(status) || status === chosen,
    );

    return (
        <div
            role="group"
            aria-label={t('attendance.statusOf', { name })}
            className={`grid gap-1.5 lg:flex ${offered.length > 4 ? 'grid-cols-5' : 'grid-cols-4'}`}
        >
            {offered.map((status) => (
                <StatusButton
                    key={status}
                    status={status}
                    chosen={status === chosen}
                    onClick={() => onChoose(status)}
                />
            ))}
        </div>
    );
}

export function StatusButton({
    status,
    chosen,
    onClick,
}: {
    status: Status;
    chosen?: boolean;
    onClick: () => void;
}) {
    const words = useAttendanceWords();

    return (
        <button
            type="button"
            aria-pressed={chosen}
            onClick={onClick}
            className={`min-h-11 rounded-lg border px-1.5 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:min-h-9 sm:px-3 ${chosen ? CHOSEN[status] : 'border-input bg-background text-foreground-secondary hover:border-border-strong hover:bg-subtle'}`}
        >
            {words.status(status)}
        </button>
    );
}

/** What is needed less often: rare statuses, times, a remark, and what was there before. */
function Details({
    row,
    ofStudents,
    closed,
    rules,
    canRemove,
    onSet,
    onMonth,
    onCorrect,
    onRemove,
}: {
    row: Row;
    ofStudents: boolean;
    closed: boolean;
    rules: RegisterRules;
    canRemove: boolean;
    onSet: (change: Partial<Entry>) => void;
    onMonth: () => void;
    onCorrect: () => void;
    onRemove: () => void;
}) {
    const { t, locale } = useI18n();

    return (
        <div className="grid gap-3 rounded-xl bg-subtle p-3">
            {!closed && (
                <>
                    <div
                        role="group"
                        aria-label={t('attendance.otherMarks')}
                        className="flex flex-wrap items-center gap-2"
                    >
                        <span className="text-sm font-medium">
                            {t('attendance.otherMarks')}
                        </span>
                        {STATUSES.filter(
                            (status) => !COMMON.includes(status),
                        ).map((status) => (
                            <StatusButton
                                key={status}
                                status={status}
                                chosen={status === row.status}
                                onClick={() => onSet({ status })}
                            />
                        ))}
                    </div>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-[1fr_1fr_2fr]">
                        <Field label={t('attendance.checkIn')}>
                            <input
                                type="time"
                                className={inputClass}
                                value={row.check_in ?? ''}
                                onChange={(event) =>
                                    onSet({
                                        check_in: event.target.value || null,
                                    })
                                }
                            />
                        </Field>
                        <Field label={t('attendance.checkOut')}>
                            <input
                                type="time"
                                className={inputClass}
                                value={row.check_out ?? ''}
                                onChange={(event) =>
                                    onSet({
                                        check_out: event.target.value || null,
                                    })
                                }
                            />
                        </Field>
                        <Field
                            label={t('attendance.note')}
                            hint={
                                row.status === null
                                    ? t('attendance.statusFirst')
                                    : undefined
                            }
                            className="col-span-2 sm:col-span-1"
                        >
                            <input
                                className={inputClass}
                                dir="auto"
                                maxLength={200}
                                value={row.note ?? ''}
                                onChange={(event) =>
                                    onSet({ note: event.target.value || null })
                                }
                            />
                        </Field>
                    </div>
                </>
            )}
            {closed && row.note && (
                <p className="text-sm">
                    <bdi>{row.note}</bdi>
                </p>
            )}
            {row.marked_at && (
                <p className="text-xs text-muted-foreground">
                    {t('attendance.markedBy', {
                        name: isolate(row.marked_by ?? '—'),
                        time: formatDateTime(row.marked_at, locale),
                    })}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                {ofStudents && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={onMonth}
                    >
                        <CalendarSearch aria-hidden="true" />
                        {t('attendance.monthOf')}
                    </Button>
                )}
                {rules.corrections && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={onCorrect}
                    >
                        <PencilLine aria-hidden="true" />
                        {t('attendance.askCorrection')}
                    </Button>
                )}
                {canRemove && !closed && row.attendance_id !== null && (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={onRemove}
                    >
                        <Trash2 aria-hidden="true" />
                        {t('attendance.remove')}
                    </Button>
                )}
            </div>
        </div>
    );
}
