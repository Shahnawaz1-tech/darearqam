import { Head, router, usePage } from '@inertiajs/react';
import { Check, PenLine, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Check as Tick } from '@/components/academics/form';
import { ViewTabs } from '@/components/academics/view-tabs';
import { AttendancePage } from '@/components/attendance/shared';
import {
    LeaveDates,
    LeaveDocument,
    LeaveStatus,
    type Leave,
} from '@/components/classwork/leave-panel';
import {
    EmptyCard,
    Field,
    FormButtons,
    formatDateTime,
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
import { useRefresh } from '@/hooks/use-refresh';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type Request = Leave & {
    student: string | null;
    className: string | null;
    section: string | null;
    requestedBy: string | null;
    askedAt: string | null;
    decidedBy: string | null;
    days: number;
    canAnswer: boolean;
    /** Marks in registers that were handed in; leave does not change them by itself. */
    handedIn: number;
};
type Filters = {
    status: string;
    class_id: string;
    search: string;
    people: string;
};
type Props = {
    leaves: Paginated<Request>;
    classes: Option[];
    filters: Filters;
    /** Only the office also answers the leave of staff. */
    waiting: { students: number; staff: number } | null;
    base: string;
};
type Answer = {
    leave: Request;
    status: 'approved' | 'rejected';
    note: string;
    correct: boolean;
};

export default function LeaveIndex({
    leaves,
    classes,
    filters,
    waiting,
    base,
}: Props) {
    const { t, n, locale } = useI18n();
    const ofStaff = filters.people === 'staff';
    useRefresh(60000, ['leaves', 'waiting']);
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const [search, setSearch] = useState(filters.search);
    const [answer, setAnswer] = useState<Answer | null>(null);
    const asked =
        answer?.status === 'rejected'
            ? t('leave.refuse')
            : answer?.leave.status === 'approved'
              ? t('leave.correctRegisters', { count: n(answer.leave.handedIn) })
              : t('leave.approve');

    function show(change: Partial<Filters>) {
        router.get(
            base,
            Object.fromEntries(
                Object.entries({ ...filters, search, ...change }).filter(
                    ([, value]) => value !== '',
                ),
            ),
            { preserveState: true, replace: true },
        );
    }

    function save(event: FormEvent) {
        event.preventDefault();
        if (!answer) return;
        router.patch(
            `${base}/${answer.leave.id}`,
            {
                status: answer.status,
                note: answer.note,
                correct_handed_in:
                    answer.status === 'approved' && answer.correct,
            },
            options(() => setAnswer(null)),
        );
    }

    return (
        <>
            <Head title={t('leave.title')} />
            <AttendancePage
                title={t('leave.title')}
                hint={t(
                    waiting ? 'leave.officeDescription' : 'leave.description',
                )}
            >
                {waiting && (
                    <ViewTabs
                        label={t('attendance.whose')}
                        items={(['students', 'staff'] as const).map(
                            (people) => ({
                                key: people,
                                label: `${t(people === 'staff' ? 'attendance.view.team' : 'attendance.view.students')} (${n(waiting[people])})`,
                                href: `${base}?people=${people}&status=${filters.status}`,
                                active: filters.people === people,
                            }),
                        )}
                    />
                )}
                <section className={`${cardClass} grid gap-3`}>
                    <div className="flex flex-wrap gap-2">
                        {['pending', 'approved', 'rejected', 'all'].map(
                            (status) => (
                                <Button
                                    key={status}
                                    size="sm"
                                    variant={
                                        filters.status === status
                                            ? 'default'
                                            : 'outline'
                                    }
                                    aria-pressed={filters.status === status}
                                    onClick={() => show({ status })}
                                >
                                    {t(
                                        `leave.status.${status}` as TranslationKey,
                                    )}
                                </Button>
                            ),
                        )}
                    </div>
                    <form
                        className="grid gap-3 sm:grid-cols-[2fr_1fr_auto]"
                        onSubmit={(event) => {
                            event.preventDefault();
                            show({});
                        }}
                    >
                        <input
                            type="search"
                            className={inputClass}
                            aria-label={t(
                                ofStaff
                                    ? 'leave.searchStaff'
                                    : 'classwork.searchStudents',
                            )}
                            placeholder={t(
                                ofStaff
                                    ? 'leave.searchStaff'
                                    : 'classwork.searchStudents',
                            )}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                        {!ofStaff && (
                            <select
                                className={inputClass}
                                aria-label={t('classwork.class')}
                                value={filters.class_id}
                                onChange={(event) =>
                                    show({ class_id: event.target.value })
                                }
                            >
                                <option value="">
                                    {t('classwork.allClasses')}
                                </option>
                                {classes.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                        )}
                        <Button type="submit" variant="outline">
                            {t('classwork.show')}
                        </Button>
                    </form>
                </section>

                {leaves.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            filters.status === 'pending' &&
                                !filters.search &&
                                !filters.class_id
                                ? 'leave.empty'
                                : 'classwork.noMatches',
                        )}
                    </EmptyCard>
                ) : (
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {leaves.data.map((item) => (
                            <li
                                key={item.id}
                                className={`${cardClass} flex flex-col gap-2`}
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <h2 className="font-semibold break-words">
                                            <bdi>{item.student}</bdi>
                                        </h2>
                                        <p className="text-sm text-muted-foreground">
                                            <bdi>
                                                {[item.className, item.section]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </bdi>
                                        </p>
                                    </div>
                                    <LeaveStatus status={item.status} />
                                </div>
                                <p className="text-sm font-medium">
                                    <LeaveDates
                                        from={item.fromDate}
                                        to={item.toDate}
                                    />{' '}
                                    ({t('leave.days', { count: item.days })})
                                </p>
                                <p className="text-sm break-words whitespace-pre-line">
                                    <bdi>{item.reason}</bdi>
                                </p>
                                {item.remarks && (
                                    <p className="text-sm break-words whitespace-pre-line text-muted-foreground">
                                        {t('leave.remarks')}:{' '}
                                        <bdi>{item.remarks}</bdi>
                                    </p>
                                )}
                                <LeaveDocument document={item.document} />
                                {(item.requestedBy || item.askedAt) && (
                                    <p className="text-xs text-muted-foreground">
                                        {t('leave.askedBy')}:{' '}
                                        <bdi>{item.requestedBy ?? '—'}</bdi>
                                        {item.askedAt && (
                                            <>
                                                {' · '}
                                                {formatDateTime(
                                                    item.askedAt,
                                                    locale,
                                                )}
                                            </>
                                        )}
                                    </p>
                                )}
                                {item.status !== 'pending' && (
                                    <p className="text-xs break-words text-muted-foreground">
                                        {t('leave.answeredBy')}:{' '}
                                        <bdi>{item.decidedBy ?? '—'}</bdi>
                                        {item.note && (
                                            <>
                                                {' · '}
                                                <bdi>{item.note}</bdi>
                                            </>
                                        )}
                                    </p>
                                )}
                                <div className="mt-auto flex flex-wrap gap-2 pt-1">
                                    {item.canAnswer &&
                                        item.status !== 'approved' && (
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    setAnswer({
                                                        leave: item,
                                                        status: 'approved',
                                                        note: '',
                                                        correct: false,
                                                    })
                                                }
                                            >
                                                <Check className="size-4" />
                                                {t('leave.approve')}
                                            </Button>
                                        )}
                                    {item.canAnswer &&
                                        item.status === 'approved' &&
                                        item.handedIn > 0 && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setAnswer({
                                                        leave: item,
                                                        status: 'approved',
                                                        note: item.note ?? '',
                                                        correct: true,
                                                    })
                                                }
                                            >
                                                <PenLine className="size-4" />
                                                {t('leave.correctRegisters', {
                                                    count: n(item.handedIn),
                                                })}
                                            </Button>
                                        )}
                                    {item.canAnswer &&
                                        item.status !== 'rejected' && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setAnswer({
                                                        leave: item,
                                                        status: 'rejected',
                                                        note: '',
                                                        correct: false,
                                                    })
                                                }
                                            >
                                                <X className="size-4" />
                                                {t('leave.refuse')}
                                            </Button>
                                        )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <Pager links={leaves.links} />
            </AttendancePage>

            {answer && (
                <Dialog open onOpenChange={(open) => !open && setAnswer(null)}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{asked}</DialogTitle>
                            <DialogDescription>
                                <bdi>{answer.leave.student}</bdi> ·{' '}
                                <LeaveDates
                                    from={answer.leave.fromDate}
                                    to={answer.leave.toDate}
                                />
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={save} className="grid gap-4">
                            <Field
                                label={t('leave.note')}
                                hint={t(
                                    ofStaff
                                        ? 'leave.staffNoteHint'
                                        : 'leave.noteHint',
                                )}
                                error={errors.note}
                            >
                                <textarea
                                    rows={3}
                                    maxLength={1000}
                                    className={`${inputClass} h-auto py-2`}
                                    value={answer.note}
                                    onChange={(event) =>
                                        setAnswer({
                                            ...answer,
                                            note: event.target.value,
                                        })
                                    }
                                />
                            </Field>
                            {answer.status === 'approved' &&
                                answer.leave.handedIn > 0 && (
                                    <Tick
                                        label={t('leave.correctHandedIn', {
                                            count: n(answer.leave.handedIn),
                                        })}
                                        hint={t('leave.correctHandedInHint')}
                                        checked={answer.correct}
                                        onChange={(correct) =>
                                            setAnswer({ ...answer, correct })
                                        }
                                        error={errors.correct_handed_in}
                                    />
                                )}
                            <FormButtons
                                label={asked}
                                destructive={answer.status === 'rejected'}
                                processing={processing}
                                onCancel={() => setAnswer(null)}
                            />
                        </form>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}
