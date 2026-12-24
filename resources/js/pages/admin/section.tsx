import { isolate } from '@/components/admissions/isolate';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Filters } from '@/components/academics/filters';
import {
    OverrideField,
    useSeatLabel,
} from '@/components/academics/place-fields';
import {
    AcademicPage,
    AssignmentList,
    Facts,
    KindPill,
    RecordPill,
    Seats,
    linkClass,
    placeText,
} from '@/components/academics/shared';
import {
    StudentTable,
    type StudentRow,
} from '@/components/academics/student-table';
import type { Assignment, Placement } from '@/components/academics/types';
import {
    EmptyCard,
    Field,
    FormButtons,
    Pager,
    useSave,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { FormDialog, useErrors } from '@/components/finance/dialogs';
import { Panel } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { useSectionQuestion, type SectionRow } from '@/pages/admin/sections';
import { show as showClass } from '@/routes/admin/classes';
import { edit, moveStudents, show } from '@/routes/admin/sections';

type Student = StudentRow & { can_move: boolean };
type Other = Option & { seats: number | null };

export default function SectionPage({
    section,
    students,
    others,
    teachers,
    moves,
    filters,
    canManage,
    canOverride,
}: {
    section: SectionRow;
    students: Paginated<Student>;
    others: Other[];
    teachers: Assignment[];
    moves: Placement[];
    filters: { search: string };
    canManage: boolean;
    canOverride: boolean;
}) {
    const { t, n, locale } = useI18n();
    const { toggle, dialog } = useSectionQuestion();
    const [chosen, setChosen] = useState<number[]>([]);
    const [moving, setMoving] = useState(false);
    const movable = students.data.filter((row) => row.can_move);
    // A page change leaves nobody chosen who is not on the screen.
    const picked = movable
        .map((row) => row.id)
        .filter((id) => chosen.includes(id));
    const canMove = movable.length > 0 && others.length > 0;

    return (
        <AcademicPage
            title={section.name}
            hint={section.description ?? undefined}
            actions={
                canManage && (
                    <>
                        <Button
                            variant="outline"
                            onClick={() => toggle(section)}
                        >
                            {t(
                                section.status === 'archived'
                                    ? 'academics.restore'
                                    : 'academics.archive',
                            )}
                        </Button>
                        <Button asChild>
                            <Link href={edit.url(section.id)}>
                                {t('classwork.edit')}
                            </Link>
                        </Button>
                    </>
                )
            }
        >
            <Head title={section.name} />
            <Facts
                items={[
                    [
                        t('classwork.class'),
                        <Link
                            key="class"
                            href={showClass.url(section.class_id)}
                            className={linkClass}
                        >
                            <bdi>{section.class_name}</bdi>
                        </Link>,
                    ],
                    [t('academics.session'), section.class_session],
                    [t('academics.department'), section.department_name],
                    [
                        t('academics.statusLabel'),
                        <RecordPill key="status" status={section.status} />,
                    ],
                    [t('academics.role.section_teacher'), section.teacher_name],
                    [
                        t('academics.role.assistant_teacher'),
                        section.assistant_teacher_name,
                    ],
                    [t('academics.room'), section.room_number],
                    [
                        t('nav.students'),
                        <Seats
                            key="seats"
                            students={section.active_students_count}
                            capacity={section.capacity}
                        />,
                    ],
                ]}
            />
            <section className="grid gap-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-lg font-semibold">
                        {t('nav.students')}
                    </h2>
                    {canMove && (
                        <Button
                            size="sm"
                            disabled={picked.length === 0}
                            onClick={() => setMoving(true)}
                        >
                            {t('academics.moveChosen', {
                                count: n(picked.length),
                            })}
                        </Button>
                    )}
                </div>
                {section.active_students_count > 0 && (
                    <Filters
                        url={show.url(section.id)}
                        values={filters}
                        fields={[]}
                        search={t('classwork.searchStudents')}
                    />
                )}
                {movable.length > 0 && others.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        {t('academics.noOtherSection')}
                    </p>
                )}
                {students.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            section.active_students_count > 0
                                ? 'classwork.noMatches'
                                : 'academics.noStudentsHere',
                        )}
                    </EmptyCard>
                ) : (
                    <>
                        {canMove && (
                            <label className="flex min-h-8 w-fit items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={picked.length === movable.length}
                                    onChange={(event) =>
                                        setChosen(
                                            event.target.checked
                                                ? movable.map((row) => row.id)
                                                : [],
                                        )
                                    }
                                />
                                {t('academics.choosePage')}
                            </label>
                        )}
                        <StudentTable
                            rows={students.data}
                            before={
                                canMove
                                    ? [
                                          {
                                              label: t('academics.choose'),
                                              cell: (row) => (
                                                  <input
                                                      type="checkbox"
                                                      className="size-4"
                                                      aria-label={t(
                                                          'academics.chooseName',
                                                          {
                                                              name: isolate(
                                                                  row.name,
                                                              ),
                                                          },
                                                      )}
                                                      disabled={!row.can_move}
                                                      checked={picked.includes(
                                                          row.id,
                                                      )}
                                                      onChange={(event) =>
                                                          setChosen(
                                                              event.target
                                                                  .checked
                                                                  ? [
                                                                        ...picked,
                                                                        row.id,
                                                                    ]
                                                                  : picked.filter(
                                                                        (id) =>
                                                                            id !==
                                                                            row.id,
                                                                    ),
                                                          )
                                                      }
                                                  />
                                              ),
                                          },
                                      ]
                                    : []
                            }
                        />
                    </>
                )}
                <Pager links={students.links} />
            </section>
            <div className="grid gap-6 lg:grid-cols-2">
                <Panel title={t('academics.teachers')}>
                    <AssignmentList items={teachers} />
                </Panel>
                <Panel title={t('academics.moves')}>
                    {moves.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('academics.noMoves')}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border text-sm">
                            {moves.map((move) => (
                                <li
                                    key={move.id}
                                    className="grid gap-0.5 py-2.5 first:pt-0 last:pb-0"
                                >
                                    <span className="flex flex-wrap items-center gap-2">
                                        <bdi className="font-medium">
                                            {move.student}
                                        </bdi>
                                        <KindPill kind={move.kind} />
                                    </span>
                                    <span className="text-xs text-muted-foreground">
                                        {t('academics.fromTo', {
                                            from: placeText(move.from),
                                            to: placeText(move.to),
                                        })}
                                        {' · '}
                                        {formatDate(move.on, locale)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
            {moving && (
                <MoveDialog
                    section={section}
                    ids={picked}
                    others={others}
                    canOverride={canOverride}
                    onClose={() => setMoving(false)}
                    onDone={() => {
                        setMoving(false);
                        setChosen([]);
                    }}
                />
            )}
            {dialog}
        </AcademicPage>
    );
}

function MoveDialog({
    section,
    ids,
    others,
    canOverride,
    onClose,
    onDone,
}: {
    section: SectionRow;
    ids: number[];
    others: Other[];
    canOverride: boolean;
    onClose: () => void;
    onDone: () => void;
}) {
    const { t, n } = useI18n();
    const errors = useErrors();
    const seatLabel = useSeatLabel();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        section_id: '',
        reason: '',
        capacity_override: false,
    });

    return (
        <FormDialog
            title={t('academics.moveStudents')}
            text={t('academics.moveStudentsText', {
                count: n(ids.length),
                name: isolate(section.name),
            })}
            onClose={onClose}
            onSubmit={() =>
                router.post(
                    moveStudents.url(section.id),
                    { ...form, student_ids: ids },
                    options(onDone),
                )
            }
        >
            <Field
                label={t('academics.toSection')}
                error={errors.section_id ?? errors.student_ids}
            >
                <select
                    required
                    className={inputClass}
                    value={form.section_id}
                    onChange={(event) =>
                        setForm({ ...form, section_id: event.target.value })
                    }
                >
                    <option value="">{t('classwork.choose')}</option>
                    {others.map((other) => (
                        <option key={other.id} value={other.id}>
                            {seatLabel(other)}
                        </option>
                    ))}
                </select>
            </Field>
            <Field label={t('academics.reason')} error={errors.reason}>
                <input
                    maxLength={255}
                    className={inputClass}
                    value={form.reason}
                    onChange={(event) =>
                        setForm({ ...form, reason: event.target.value })
                    }
                />
            </Field>
            <OverrideField
                allowed={canOverride}
                checked={form.capacity_override}
                error={errors.capacity ?? errors.capacity_override}
                onChange={(capacity_override) =>
                    setForm({ ...form, capacity_override })
                }
            />
            <FormButtons
                label={t('academics.moveStudents')}
                processing={processing}
                onCancel={onClose}
            />
        </FormDialog>
    );
}
