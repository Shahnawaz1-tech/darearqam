import { Link } from '@inertiajs/react';
import {
    BookOpen,
    CalendarClock,
    Check,
    Layers,
    School,
    UserCheck,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { cardClass } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import {
    create as createClass,
    index as classesIndex,
} from '@/routes/admin/classes';
import { index as enrollments } from '@/routes/admin/enrollments';
import {
    create as createSection,
    index as sectionsIndex,
} from '@/routes/admin/sections';
import {
    create as createSubject,
    index as subjectsIndex,
} from '@/routes/admin/subjects';
import { index as teachersIndex } from '@/routes/admin/teacher-assignments';
import { index as timetable } from '@/routes/admin/timetable';

export type Setup = {
    classes: number;
    sections: number;
    subjects: number;
    students: number;
    without_teacher: number;
    without_subjects: number;
    without_timetable: number;
};
type Step = {
    title: string;
    icon: LucideIcon;
    done: boolean;
    /** What is there, or what is missing. */
    text: string;
    href: string;
    action: string;
    optional?: boolean;
};

/** What a session needs before lessons begin, in the order in which it is done. */
export function SessionSetup({
    sessionId,
    setup,
}: {
    sessionId: number;
    setup: Setup;
}) {
    const { t, n } = useI18n();
    const query = { academic_session_id: sessionId };
    const some = setup.classes > 0;
    const open = t('classwork.show');
    const missing = (
        count: number,
        key:
            | 'academics.setup.noSubjects'
            | 'academics.setup.noTeacher'
            | 'academics.setup.noTimetable',
        ready: string,
    ) =>
        !some
            ? t('academics.setup.classesFirst')
            : count > 0
              ? t(key, { count: n(count) })
              : ready;
    const steps: Step[] = [
        {
            title: t('nav.classes'),
            icon: School,
            done: some,
            text: some
                ? t('academics.setup.classes', { count: n(setup.classes) })
                : t('academics.setup.addClasses'),
            href: some
                ? classesIndex.url({ query })
                : createClass.url({ query }),
            action: some ? open : t('classes.addClass'),
        },
        {
            title: t('nav.sections'),
            icon: Layers,
            done: setup.sections > 0,
            optional: true,
            text:
                setup.sections > 0
                    ? t('academics.setup.sections', {
                          count: n(setup.sections),
                      })
                    : t(
                          some
                              ? 'academics.setup.sectionsHint'
                              : 'academics.setup.classesFirst',
                      ),
            href:
                setup.sections > 0
                    ? sectionsIndex.url({ query })
                    : createSection.url(),
            action: setup.sections > 0 ? open : t('sections.addSection'),
        },
        {
            title: t('nav.subjects'),
            icon: BookOpen,
            done: some && setup.without_subjects === 0,
            text: missing(
                setup.without_subjects,
                'academics.setup.noSubjects',
                t('academics.setup.subjects', { count: n(setup.subjects) }),
            ),
            href:
                setup.subjects > 0
                    ? subjectsIndex.url({ query })
                    : createSubject.url(),
            action: setup.subjects > 0 ? open : t('subjects.addSubject'),
        },
        {
            title: t('academics.teachers'),
            icon: UserCheck,
            done: some && setup.without_teacher === 0,
            text: missing(
                setup.without_teacher,
                'academics.setup.noTeacher',
                t('academics.setup.allTeachers'),
            ),
            href: teachersIndex.url(),
            action: open,
        },
        {
            title: t('nav.timetable'),
            icon: CalendarClock,
            done: some && setup.without_timetable === 0,
            text: missing(
                setup.without_timetable,
                'academics.setup.noTimetable',
                t('academics.setup.allTimetable'),
            ),
            href: timetable.url(),
            action: open,
        },
        {
            title: t('nav.students'),
            icon: Users,
            done: setup.students > 0,
            text:
                setup.students > 0
                    ? t('academics.setup.students', {
                          count: n(setup.students),
                      })
                    : t(
                          some
                              ? 'academics.setup.noStudents'
                              : 'academics.setup.classesFirst',
                      ),
            href: enrollments.url({ query }),
            action: open,
        },
    ];
    const needed = steps.filter((step) => !step.optional);
    const done = needed.filter((step) => step.done).length;
    // The one to do now; the others can wait.
    const next = needed.find((step) => !step.done);

    return (
        <section aria-labelledby="session-setup" className={cardClass}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="min-w-0">
                    <h2 id="session-setup" className="text-lg font-semibold">
                        {t('academics.setup.title')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            next
                                ? 'academics.setup.hint'
                                : 'academics.setup.ready',
                        )}
                    </p>
                </div>
                <Pill tone={next ? 'wait' : 'good'}>
                    {t('academics.setup.progress', {
                        done: n(done),
                        all: n(needed.length),
                    })}
                </Pill>
            </div>
            <ol className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {steps.map((step) => (
                    <li
                        key={step.title}
                        className={`flex min-w-0 items-start gap-3 rounded-xl border p-3 ${step === next ? 'border-brand-ink bg-brand/5' : 'border-border'}`}
                    >
                        <span
                            className={`flex size-10 shrink-0 items-center justify-center rounded-xl ${step.done ? 'bg-success-soft text-success-ink' : 'bg-brand/10 text-brand-ink'}`}
                        >
                            {step.done ? (
                                <Check className="size-5" aria-hidden="true" />
                            ) : (
                                <step.icon
                                    className="size-5"
                                    aria-hidden="true"
                                />
                            )}
                        </span>
                        <div className="min-w-0 flex-1">
                            <p className="flex flex-wrap items-center gap-x-2 text-sm font-semibold">
                                {step.title}
                                {step.done ? (
                                    <span className="sr-only">
                                        {t('academics.setup.done')}
                                    </span>
                                ) : (
                                    step.optional && (
                                        <span className="text-xs font-normal text-muted-foreground">
                                            {t('academics.setup.optional')}
                                        </span>
                                    )
                                )}
                            </p>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {step.text}
                            </p>
                        </div>
                        {/* Nothing else can be done before there is a class. */}
                        {(some || step === next) && (
                            <Button
                                asChild
                                size="sm"
                                variant={step === next ? 'default' : 'outline'}
                            >
                                <Link
                                    href={step.href}
                                    aria-label={`${step.action}: ${step.title}`}
                                >
                                    {step.action}
                                </Link>
                            </Button>
                        )}
                    </li>
                ))}
            </ol>
        </section>
    );
}
