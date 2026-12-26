import { router } from '@inertiajs/react';
import { ArrowLeftRight, GraduationCap, History, MapPin } from 'lucide-react';
import { useState } from 'react';
import {
    promote,
    reAdmit,
    transfer,
} from '@/actions/App/Http/Controllers/Admin/StudentEnrollmentController';
import { Choices } from '@/components/academics/form';
import {
    OverrideField,
    PlaceFields,
    type PlaceValue,
} from '@/components/academics/place-fields';
import { KindPill, placeText } from '@/components/academics/shared';
import { Field, FormButtons, useSave } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Pill } from '@/components/finance/shared';
import { Facts, Nothing, Section } from '@/components/students/profile/shared';
import type {
    Academic,
    Move,
    Student,
} from '@/components/students/profile/types';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';

export function AcademicTab({
    student,
    academic: { enrollments, history, move },
}: {
    student: Student;
    academic: Academic;
}) {
    const { t, locale } = useI18n();
    const [isMoving, setIsMoving] = useState(false);
    // Somebody who is still waiting gets the class with the admission.
    const waiting = student.status === 'pending_admission';

    return (
        <div className="grid gap-5">
            <Section
                title={t('studentProfile.placeNow')}
                icon={MapPin}
                hint={
                    waiting ? t('studentProfile.classWithAdmission') : undefined
                }
                actions={
                    move &&
                    !waiting && (
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => setIsMoving(true)}
                        >
                            <ArrowLeftRight aria-hidden="true" />
                            {t(
                                student.status === 'active'
                                    ? 'studentProfile.move'
                                    : 'studentProfile.reAdmit',
                            )}
                        </Button>
                    )
                }
            >
                <Facts
                    items={[
                        [t('academics.session'), student.session],
                        [t('dash.class'), student.class],
                        [t('dash.section'), student.section],
                        [t('academics.branch'), student.branch],
                        [
                            t('academics.rollNumber'),
                            student.roll_number && (
                                <bdi dir="ltr">{student.roll_number}</bdi>
                            ),
                        ],
                        [t('admission.form.teacher'), student.teacher],
                    ]}
                />
            </Section>

            <div className="grid items-start gap-5 xl:grid-cols-2">
                <Section
                    title={t('myProfile.classesSoFar')}
                    icon={GraduationCap}
                >
                    {enrollments.length === 0 ? (
                        <Nothing
                            icon={GraduationCap}
                            title={t(
                                'studentProfile.noAcademicEnrollmentHistory',
                            )}
                        />
                    ) : (
                        <ul className="divide-y divide-border">
                            {enrollments.map((place) => (
                                <li
                                    key={place.id}
                                    className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 py-3 text-sm first:pt-0 last:pb-0"
                                >
                                    <div className="min-w-0">
                                        <p className="font-semibold break-words">
                                            <bdi>
                                                {[place.class, place.section]
                                                    .filter(Boolean)
                                                    .join(' · ') || '—'}
                                            </bdi>
                                        </p>
                                        <p className="text-muted-foreground">
                                            {place.session && (
                                                <>
                                                    <bdi>{place.session}</bdi>
                                                    {' · '}
                                                </>
                                            )}
                                            {place.until
                                                ? t('myProfile.fromTo', {
                                                      from: formatDate(
                                                          place.from,
                                                          locale,
                                                      ),
                                                      to: formatDate(
                                                          place.until,
                                                          locale,
                                                      ),
                                                  })
                                                : t('myProfile.since', {
                                                      date: formatDate(
                                                          place.from,
                                                          locale,
                                                      ),
                                                  })}
                                        </p>
                                    </div>
                                    <Pill
                                        tone={
                                            place.status === 'active'
                                                ? 'good'
                                                : place.status === 'withdrawn'
                                                  ? 'wait'
                                                  : 'quiet'
                                        }
                                    >
                                        {t(
                                            `academics.placeStatus.${place.status}` as TranslationKey,
                                        )}
                                    </Pill>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>

                <Section title={t('academics.recent')} icon={History}>
                    {history.length === 0 ? (
                        <Nothing
                            icon={History}
                            title={t('studentProfile.noMoves')}
                        />
                    ) : (
                        <ul className="divide-y divide-border">
                            {history.map((change) => (
                                <li
                                    key={change.id}
                                    className="grid gap-1 py-3 text-sm first:pt-0 last:pb-0"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <KindPill kind={change.kind} />
                                        <span className="text-xs text-muted-foreground">
                                            {formatDate(change.on, locale)}
                                        </span>
                                    </div>
                                    <p className="font-medium break-words">
                                        {change.from && change.to
                                            ? t('academics.fromTo', {
                                                  from: placeText(change.from),
                                                  to: placeText(change.to),
                                              })
                                            : placeText(
                                                  change.to ?? change.from,
                                              )}
                                    </p>
                                    {(change.reason || change.by) && (
                                        <p className="text-xs break-words text-muted-foreground">
                                            <bdi>
                                                {[change.reason, change.by]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </bdi>
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
            </div>

            {move && isMoving && (
                <MoveDialog
                    student={student}
                    move={move}
                    onClose={() => setIsMoving(false)}
                />
            )}
        </div>
    );
}

const routes = { transfer, promote, reAdmit };

function MoveDialog({
    student,
    move,
    onClose,
}: {
    student: Student;
    move: Move;
    onClose: () => void;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const isHere = student.status === 'active';
    const [kind, setKind] = useState<keyof typeof routes>(
        isHere ? 'transfer' : 'reAdmit',
    );
    const current = move.sessions.find(
        (session) => session.is_current && session.is_active,
    );
    const [place, setPlace] = useState<PlaceValue>({
        academic_session_id: current ? String(current.id) : '',
        class_id: '',
        section_id: '',
    });
    const [form, setForm] = useState({
        started_at: '',
        reason: '',
        capacity_override: false,
    });
    const reasonNeeded = kind !== 'promote';

    return (
        <FormDialog
            title={t(isHere ? 'studentProfile.move' : 'studentProfile.reAdmit')}
            text={t('studentProfile.moveText', { name: student.name })}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    routes[kind].url({ student: student.id }),
                    { ...place, ...form },
                    options(onClose),
                )
            }
        >
            {isHere && (
                <div className="@container">
                    <Choices
                        name="kind"
                        value={kind}
                        onChange={setKind}
                        options={[
                            {
                                value: 'transfer',
                                label: t('studentProfile.transfer'),
                                hint: t('studentProfile.transferHint'),
                            },
                            {
                                value: 'promote',
                                label: t('studentProfile.promote'),
                                hint: t('studentProfile.promoteHint'),
                            },
                        ]}
                    />
                </div>
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                <PlaceFields
                    value={place}
                    onChange={setPlace}
                    classes={move.classes}
                    sessions={move.sessions}
                    branchId={move.branch_id}
                    errors={errors}
                />
                <Field
                    label={t('academics.effectiveOn')}
                    hint={t('studentProfile.emptyIsToday')}
                    error={errors.started_at}
                >
                    <input
                        type="date"
                        className={inputClass}
                        value={form.started_at}
                        onChange={(event) =>
                            setForm({ ...form, started_at: event.target.value })
                        }
                    />
                </Field>
            </div>
            <Field
                label={t('academics.reason')}
                hint={reasonNeeded ? undefined : t('academics.optional')}
                error={errors.reason}
            >
                <input
                    className={inputClass}
                    maxLength={255}
                    required={reasonNeeded}
                    value={form.reason}
                    onChange={(event) =>
                        setForm({ ...form, reason: event.target.value })
                    }
                />
            </Field>
            <OverrideField
                allowed={move.may_override}
                checked={form.capacity_override}
                onChange={(capacity_override) =>
                    setForm({ ...form, capacity_override })
                }
                error={errors.capacity_override}
            />
            <FormButtons
                label={t('classwork.save')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
