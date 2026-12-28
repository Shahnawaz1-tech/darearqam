import { Link, usePage } from '@inertiajs/react';
import { BellRing, Check, Minus, School, UserPlus } from 'lucide-react';
import { CountBar } from '@/components/attendance/figures';
import {
    PlaceState,
    placeName,
    useAttendanceWords,
} from '@/components/attendance/shared';
import {
    COLORS,
    type Place,
    type Session,
    type Status,
} from '@/components/attendance/types';
import { formatDateTime } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export type BoardPlace = Place & {
    counts: Partial<Record<Status, number>>;
    /** Its register in every session of the day. */
    sessions: { key: string; state: Place['state'] }[];
};

/** One card for each class: how far its register is, and the way into it. */
export function ClassBoard({
    places,
    sessions,
    session,
    href,
    remind,
}: {
    places: BoardPlace[];
    sessions: Session[];
    session: string;
    href: (place: BoardPlace, session: string) => string;
    /** Asks the teacher of one class now. Only for the office, and only today. */
    remind?: (place: BoardPlace) => void;
}) {
    const { t, n, locale } = useI18n();
    const words = useAttendanceWords();

    return (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {places.map((place) => (
                <li
                    key={`${place.class_id}-${place.section_id}`}
                    className={`${cardClass} flex min-w-0 flex-col gap-3`}
                >
                    <div className="flex items-start justify-between gap-2">
                        <div className="min-w-0">
                            <h3 className="font-semibold break-words">
                                <bdi>{placeName(place)}</bdi>
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {t('attendance.markedOfAll', {
                                    marked: n(place.marked),
                                    students: n(place.students),
                                })}
                            </p>
                        </div>
                        <span className="flex shrink-0 flex-col items-end gap-1">
                            <PlaceState state={place.state} />
                            {place.is_overdue && (
                                <Pill tone="bad">
                                    {t('attendance.overdue')}
                                </Pill>
                            )}
                        </span>
                    </div>
                    <CountBar people={place.students} counts={place.counts} />
                    {place.marked > 0 && (
                        <ul className="flex flex-wrap gap-1.5 text-xs font-semibold">
                            {(
                                [
                                    'present',
                                    'late',
                                    'half_day',
                                    'absent',
                                    'leave',
                                    'excused',
                                ] as const
                            )
                                .filter((key) => (place.counts[key] ?? 0) > 0)
                                .map((key) => (
                                    <li
                                        key={key}
                                        className={`rounded-md px-2 py-0.5 ${COLORS[key]}`}
                                    >
                                        {words.status(key)}{' '}
                                        {n(place.counts[key] ?? 0)}
                                    </li>
                                ))}
                        </ul>
                    )}
                    {place.at && (
                        <p className="text-xs text-muted-foreground">
                            {t('attendance.handedInBy')}:{' '}
                            <bdi>{place.by ?? '—'}</bdi> ·{' '}
                            {formatDateTime(place.at, locale)}
                        </p>
                    )}
                    {!place.at && place.reminded_at && (
                        <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <BellRing
                                className="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            {t('attendance.remindedAt', {
                                time: formatDateTime(place.reminded_at, locale),
                                count: n(place.reminders ?? 0),
                            })}
                        </p>
                    )}
                    <div className="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3">
                        {place.sessions.length > 1 ? (
                            <ul
                                aria-label={t('attendance.sessions')}
                                className="flex flex-wrap gap-1"
                            >
                                {place.sessions.map((one) => {
                                    const done =
                                        one.state === 'marked' ||
                                        one.state === 'submitted';
                                    const name =
                                        sessions.find(
                                            (item) => item.key === one.key,
                                        )?.name ?? one.key;

                                    return (
                                        <li key={one.key}>
                                            <Link
                                                href={href(place, one.key)}
                                                title={`${name}: ${t(`attendance.state.${one.state}`)}`}
                                                aria-label={`${name}: ${t(`attendance.state.${one.state}`)}`}
                                                className={`flex min-h-7 items-center gap-1 rounded-md px-1.5 text-xs font-medium ${done ? 'bg-success-soft text-success-ink' : one.state === 'partial' ? 'bg-warning-soft text-warning-ink' : 'bg-muted text-muted-foreground'} ${one.key === session ? 'ring-1 ring-current' : ''}`}
                                            >
                                                {done ? (
                                                    <Check
                                                        className="size-3"
                                                        aria-hidden="true"
                                                    />
                                                ) : (
                                                    <Minus
                                                        className="size-3"
                                                        aria-hidden="true"
                                                    />
                                                )}
                                                <bdi>{name}</bdi>
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        ) : (
                            <span />
                        )}
                        {remind &&
                            (place.state === 'none' ||
                                place.state === 'partial') && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="ms-auto h-10 sm:h-8"
                                    aria-label={t('attendance.remindOf', {
                                        name: placeName(place),
                                    })}
                                    onClick={() => remind(place)}
                                >
                                    <BellRing aria-hidden="true" />
                                    {t('attendance.remind')}
                                </Button>
                            )}
                        <Button
                            asChild
                            size="sm"
                            className="ms-auto h-10 max-sm:flex-1 sm:h-8"
                            variant={
                                place.state === 'none' ||
                                place.state === 'partial'
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            <Link href={href(place, session)}>
                                {t(
                                    place.state === 'none'
                                        ? 'attendance.markNow'
                                        : place.state === 'partial'
                                          ? 'attendance.goOn'
                                          : 'attendance.openRegister',
                                )}
                            </Link>
                        </Button>
                    </div>
                </li>
            ))}
        </ul>
    );
}

/** Nothing to mark yet: says why, and where to begin. */
export function EmptyBoard({ hasClasses }: { hasClasses: boolean }) {
    const { t } = useI18n();
    const can = usePage().props.auth.can as Partial<Record<string, boolean>>;
    const isOffice = can['attendance.view'] === true;
    const step = hasClasses
        ? {
              text: t('attendance.emptyStudents'),
              href: '/admin/students',
              label: t('attendance.goStudents'),
              allowed: can['students.view'],
              Icon: UserPlus,
          }
        : {
              text: t('attendance.emptyClasses'),
              href: '/admin/classes',
              label: t('attendance.goClasses'),
              allowed: can['classes.view'],
              Icon: School,
          };

    return (
        <section
            className={`${cardClass} grid justify-items-center gap-2 !py-10 text-center`}
        >
            <span className="flex size-14 items-center justify-center rounded-full bg-brand/10 text-brand-ink">
                <step.Icon className="size-7" aria-hidden="true" />
            </span>
            <h2 className="text-lg font-semibold">
                {t('attendance.emptyTitle')}
            </h2>
            <p className="max-w-md text-sm text-muted-foreground">
                {isOffice ? step.text : t('attendance.noClasses')}
            </p>
            {isOffice && step.allowed && (
                <Button asChild className="mt-2">
                    <Link href={step.href}>{step.label}</Link>
                </Button>
            )}
        </section>
    );
}
