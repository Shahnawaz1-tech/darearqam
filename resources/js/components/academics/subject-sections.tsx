import { CheckList, TeacherSelect } from '@/components/academics/form';
import type { ClassOption, TeacherOption } from '@/components/academics/types';
import { isolate } from '@/components/admissions/isolate';
import { useI18n } from '@/lib/i18n';

/** The teacher of a subject in one section, where it is not the usual one. */
export type SectionTeacher = {
    section_id: number;
    teacher_id: number;
    teacher_name?: string | null;
};

/** The sections of these classes that can be chosen, and those that are chosen already. */
export const sectionsOfClasses = (
    classes: ClassOption[],
    classIds: number[],
    kept: number[] = [],
) =>
    classes
        .filter((item) => classIds.includes(item.id))
        .flatMap((item) =>
            item.sections
                .filter((one) => one.is_active || kept.includes(one.id))
                .map((one) => ({
                    id: one.id,
                    name: one.name,
                    classId: item.id,
                    className: item.name,
                    branchId: item.branch_id,
                })),
        );

/** The sections where a subject is learnt: the ticked ones, or all of a class with none ticked. */
export const learningSections = (
    sections: ReturnType<typeof sectionsOfClasses>,
    chosen: number[],
) => {
    const limited = new Set(
        sections
            .filter((one) => chosen.includes(one.id))
            .map((one) => one.classId),
    );

    return sections.filter(
        (one) => !limited.has(one.classId) || chosen.includes(one.id),
    );
};

/** Ticks for the sections that learn the subject. No tick means the whole class. */
export function SectionChecks({
    sections,
    chosen,
    onChange,
    error,
}: {
    sections: ReturnType<typeof sectionsOfClasses>;
    chosen: number[];
    onChange: (ids: number[]) => void;
    error?: string;
}) {
    const { t } = useI18n();
    const several = new Set(sections.map((one) => one.classId)).size > 1;

    return (
        <CheckList
            label={t('nav.sections')}
            items={sections.map((one) => ({
                id: one.id,
                name: one.name,
                group: several ? one.className : undefined,
            }))}
            chosen={chosen}
            onChange={onChange}
            empty={t('academics.noSections')}
            hint={t(
                chosen.length > 0
                    ? 'academics.form.onlyTheseSections'
                    : 'academics.form.allSections',
            )}
            error={error}
        />
    );
}

/** One teacher for each section that does not have the usual one. */
export function SectionTeachers({
    sections,
    value,
    onChange,
    teachers,
    usual,
    kept,
    error,
}: {
    sections: ReturnType<typeof sectionsOfClasses>;
    value: SectionTeacher[];
    onChange: (value: SectionTeacher[]) => void;
    teachers: TeacherOption[];
    /** The teacher of the subject: nobody else has to be named for that one. */
    usual: string;
    /** As they are saved now, for a teacher who is no longer on the list. */
    kept: SectionTeacher[];
    error?: string;
}) {
    const { t } = useI18n();
    const several = new Set(sections.map((one) => one.classId)).size > 1;

    return (
        <fieldset className="grid gap-3 sm:col-span-2 sm:grid-cols-2">
            <legend className="mb-2 text-sm font-medium">
                {t('academics.form.otherTeachers')}
                <span className="block text-xs font-normal text-muted-foreground">
                    {t('academics.form.otherTeachersHint')}
                </span>
            </legend>
            {sections.map((one) => {
                const before = kept.find((row) => row.section_id === one.id);

                return (
                    <TeacherSelect
                        key={one.id}
                        label={
                            several
                                ? `${isolate(one.className)} · ${isolate(one.name)}`
                                : one.name
                        }
                        value={String(
                            value.find((row) => row.section_id === one.id)
                                ?.teacher_id ?? '',
                        )}
                        onChange={(teacher) =>
                            onChange([
                                ...value.filter(
                                    (row) => row.section_id !== one.id,
                                ),
                                ...(teacher === ''
                                    ? []
                                    : [
                                          {
                                              section_id: one.id,
                                              teacher_id: Number(teacher),
                                          },
                                      ]),
                            ])
                        }
                        teachers={teachers}
                        branchId={one.branchId}
                        without={usual}
                        nobody={t('academics.form.sameTeacher')}
                        current={{
                            id: before?.teacher_id ?? null,
                            name: before?.teacher_name ?? null,
                        }}
                    />
                );
            })}
            {error && (
                <p
                    role="alert"
                    className="text-sm text-destructive sm:col-span-2"
                >
                    {error}
                </p>
            )}
        </fieldset>
    );
}
