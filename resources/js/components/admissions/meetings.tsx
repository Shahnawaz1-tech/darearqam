import { router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import {
    ConfirmDialog,
    Field,
    FormButtons,
    formatClock,
    useSave,
} from '@/components/classwork/shared';
import { cardClass, formatDate, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import {
    cancel as cancelMeeting,
    store as storeMeeting,
    update as updateMeeting,
} from '@/routes/admin/admission-applications/meetings';
import { ResultDialog } from './result-dialog';
import type { Assessment, Interview, MeetingKind, Planning } from './types';
import { isolate } from '@/components/admissions/isolate';

type Item = Assessment | Interview;
type Open =
    | { step: 'plan'; meeting: Item | null }
    | { step: 'result' | 'missed' | 'cancel'; meeting: Item };

const TONES: Record<Item['status'], string> = {
    scheduled: 'bg-info-soft text-info-ink',
    completed: 'bg-success-soft text-success-ink',
    missed: 'bg-warning-soft text-warning-ink',
    cancelled: 'bg-muted text-muted-foreground',
};

export function MeetingStatus({ status }: { status: Item['status'] }) {
    const { t } = useI18n();

    return (
        <span
            className={`rounded-md px-2 py-0.5 text-xs font-medium ${TONES[status]}`}
        >
            {t(`applications.meeting.${status}`)}
        </span>
    );
}

/** When, where and with whom, in one line. */
export function useMeetingLine() {
    const { t, locale } = useI18n();

    return (meeting: Item) =>
        [
            formatDate(meeting.date, locale),
            meeting.time && formatClock(meeting.time, locale),
            meeting.place,
            meeting.examiner &&
                t('applications.withPerson', { name: meeting.examiner }),
        ]
            .filter(Boolean)
            .map(isolate)
            .join(' · ');
}

/** The tests or the interviews of one application. */
export function Meetings({
    applicationId,
    kind,
    items,
    planning,
}: {
    applicationId: number;
    kind: MeetingKind;
    items: Item[];
    /** Null: the application is decided, so nothing is planned any more. */
    planning: Planning | null;
}) {
    const { t } = useI18n();
    const line = useMeetingLine();
    const { processing, options } = useSave();
    const [open, setOpen] = useState<Open | null>(null);
    const close = () => setOpen(null);
    const isTest = kind === 'assessments';
    // Another interview only after the planned one; tests can stand side by side.
    const canPlan =
        planning !== null &&
        (isTest || !items.some((item) => item.status === 'scheduled'));

    return (
        <section className={cardClass}>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 className="font-semibold">
                    {t(
                        isTest
                            ? 'applications.tests'
                            : 'applications.interviews',
                    )}
                </h2>
                {canPlan && (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => setOpen({ step: 'plan', meeting: null })}
                    >
                        {t(
                            isTest
                                ? 'applications.planTest'
                                : 'applications.planInterview',
                        )}
                    </Button>
                )}
            </div>
            {items.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t(
                        isTest
                            ? 'applications.noTests'
                            : 'applications.noInterviews',
                    )}
                </p>
            ) : (
                <ul className="divide-y divide-border">
                    {items.map((item) => (
                        <li key={item.id} className="grid gap-2 py-3 text-sm">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="font-medium">
                                    {'name' in item
                                        ? item.name
                                        : t('applications.interview')}
                                </p>
                                <MeetingStatus status={item.status} />
                            </div>
                            <p className="text-muted-foreground">
                                {line(item)}
                            </p>
                            {item.status === 'completed' && (
                                <Result item={item} />
                            )}
                            {planning && (
                                <div className="flex flex-wrap gap-2">
                                    {(item.status === 'scheduled' ||
                                        item.status === 'completed') && (
                                        <Button
                                            size="sm"
                                            variant={
                                                item.status === 'scheduled'
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            onClick={() =>
                                                setOpen({
                                                    step: 'result',
                                                    meeting: item,
                                                })
                                            }
                                        >
                                            {t(
                                                item.status === 'scheduled'
                                                    ? 'applications.enterResult'
                                                    : 'applications.changeResult',
                                            )}
                                        </Button>
                                    )}
                                    {item.status === 'scheduled' && (
                                        <>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setOpen({
                                                        step: 'plan',
                                                        meeting: item,
                                                    })
                                                }
                                            >
                                                {t('applications.changeDay')}
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setOpen({
                                                        step: 'missed',
                                                        meeting: item,
                                                    })
                                                }
                                            >
                                                {t('applications.didNotCome')}
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                className="text-destructive"
                                                onClick={() =>
                                                    setOpen({
                                                        step: 'cancel',
                                                        meeting: item,
                                                    })
                                                }
                                            >
                                                {t(
                                                    'applications.cancelMeeting',
                                                )}
                                            </Button>
                                        </>
                                    )}
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {open?.step === 'plan' && planning && (
                <PlanDialog
                    applicationId={applicationId}
                    kind={kind}
                    meeting={open.meeting}
                    planning={planning}
                    onClose={close}
                />
            )}
            {open?.step === 'result' && (
                <ResultDialog
                    kind={kind}
                    meeting={open.meeting}
                    onClose={close}
                />
            )}
            {(open?.step === 'missed' || open?.step === 'cancel') && (
                <ConfirmDialog
                    title={t(
                        open.step === 'missed'
                            ? 'applications.didNotCome'
                            : 'applications.cancelMeeting',
                    )}
                    text={t(
                        open.step === 'missed'
                            ? 'applications.didNotComeText'
                            : 'applications.cancelMeetingText',
                    )}
                    action={t(
                        open.step === 'missed'
                            ? 'applications.didNotCome'
                            : 'applications.cancelMeeting',
                    )}
                    destructive={open.step === 'cancel'}
                    processing={processing}
                    onClose={close}
                    onConfirm={() =>
                        router.delete(
                            cancelMeeting.url({
                                application: applicationId,
                                type: kind,
                                meeting: open.meeting.id,
                            }),
                            {
                                data: {
                                    missed: open.step === 'missed' ? 1 : 0,
                                },
                                ...options(close),
                            },
                        )
                    }
                />
            )}
        </section>
    );
}

export function Result({ item }: { item: Item }) {
    const { t } = useI18n();

    return (
        <div>
            {'marks' in item ? (
                <p>
                    <span className="font-semibold tabular-nums">
                        {t('applications.marksOf', {
                            marks: item.marks ?? 0,
                            total: item.total,
                        })}
                    </span>{' '}
                    ·{' '}
                    <span
                        className={
                            item.passed ? 'text-success-ink' : 'text-danger-ink'
                        }
                    >
                        {t(
                            item.passed
                                ? 'applications.passed'
                                : 'applications.notPassed',
                        )}
                    </span>
                    {item.scores && (
                        <span className="text-muted-foreground">
                            {' '}
                            (
                            {item.criteria
                                .map(
                                    (part, index) =>
                                        `${part.name}: ${item.scores?.[index] ?? 0}/${part.marks}`,
                                )
                                .join('، ')}
                            )
                        </span>
                    )}
                </p>
            ) : (
                <p>
                    <span className="font-semibold">
                        {item.recommendation &&
                            t(
                                `applications.recommend.${item.recommendation}` as TranslationKey,
                            )}
                    </span>{' '}
                    ·{' '}
                    {t(
                        item.student_attended
                            ? 'applications.childCame'
                            : 'applications.childAbsent',
                    )}{' '}
                    ·{' '}
                    {t(
                        item.parent_attended
                            ? 'applications.parentCame'
                            : 'applications.parentAbsent',
                    )}
                </p>
            )}
            {item.remarks && (
                <p dir="auto" className="mt-1 whitespace-pre-line">
                    {item.remarks}
                </p>
            )}
        </div>
    );
}

function PlanDialog({
    applicationId,
    kind,
    meeting,
    planning,
    onClose,
}: {
    applicationId: number;
    kind: MeetingKind;
    meeting: Item | null;
    planning: Planning;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const { processing, options } = useSave();
    const isTest = kind === 'assessments';
    const [form, setForm] = useState({
        template_id: String(planning.templates[0]?.id ?? ''),
        scheduled_on: meeting?.date ?? '',
        scheduled_time: meeting?.time ?? '',
        place:
            meeting?.place ??
            (meeting
                ? ''
                : ((isTest
                      ? planning.assessment_place
                      : planning.interview_place) ?? '')),
        examiner_id: String(meeting?.examiner_id ?? ''),
    });
    const set = (key: keyof typeof form, value: string) =>
        setForm({ ...form, [key]: value });
    const noTest = isTest && !meeting && planning.templates.length === 0;

    function submit(event: FormEvent) {
        event.preventDefault();
        const data = {
            scheduled_on: form.scheduled_on,
            scheduled_time: form.scheduled_time || null,
            place: form.place || null,
            examiner_id: form.examiner_id || null,
        };
        if (meeting)
            router.put(
                updateMeeting.url({
                    application: applicationId,
                    type: kind,
                    meeting: meeting.id,
                }),
                data,
                options(onClose),
            );
        else
            router.post(
                storeMeeting.url({ application: applicationId, type: kind }),
                isTest ? { ...data, template_id: form.template_id } : data,
                options(onClose),
            );
    }

    return (
        <Dialog open onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {t(
                            meeting
                                ? 'applications.changeDay'
                                : isTest
                                  ? 'applications.planTest'
                                  : 'applications.planInterview',
                        )}
                    </DialogTitle>
                    <DialogDescription>
                        {t(
                            noTest
                                ? 'applications.noTemplates'
                                : 'applications.planText',
                        )}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
                    {isTest && !meeting && (
                        <Field
                            label={t('applications.test')}
                            error={errors.template_id}
                            className="sm:col-span-2"
                        >
                            <select
                                required
                                className={inputClass}
                                value={form.template_id}
                                onChange={(event) =>
                                    set('template_id', event.target.value)
                                }
                            >
                                {planning.templates.map((template) => (
                                    <option
                                        key={template.id}
                                        value={template.id}
                                    >
                                        {t('applications.testChoice', {
                                            name: template.name,
                                            total: template.total,
                                            passing: template.passing,
                                        })}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    <Field
                        label={t('applications.day')}
                        error={errors.scheduled_on}
                    >
                        <input
                            type="date"
                            required
                            min={planning.today}
                            className={inputClass}
                            value={form.scheduled_on}
                            onChange={(event) =>
                                set('scheduled_on', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t('applications.time')}
                        error={errors.scheduled_time}
                    >
                        <input
                            type="time"
                            className={inputClass}
                            value={form.scheduled_time}
                            onChange={(event) =>
                                set('scheduled_time', event.target.value)
                            }
                        />
                    </Field>
                    <Field label={t('applications.place')} error={errors.place}>
                        <input
                            maxLength={150}
                            dir="auto"
                            className={inputClass}
                            value={form.place}
                            onChange={(event) =>
                                set('place', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label={t(
                            isTest
                                ? 'applications.examiner'
                                : 'applications.interviewer',
                        )}
                        error={errors.examiner_id}
                        hint={t('applications.examinerHint')}
                    >
                        <select
                            className={inputClass}
                            value={form.examiner_id}
                            onChange={(event) =>
                                set('examiner_id', event.target.value)
                            }
                        >
                            <option value="">
                                {t('applications.nobodyYet')}
                            </option>
                            {planning.examiners.map((person) => (
                                <option key={person.id} value={person.id}>
                                    {person.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="sm:col-span-2">
                        {errors.status && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {errors.status}
                            </p>
                        )}
                        <FormButtons
                            label={t('applications.savePlan')}
                            processing={processing}
                            disabled={noTest}
                            onCancel={onClose}
                        />
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
