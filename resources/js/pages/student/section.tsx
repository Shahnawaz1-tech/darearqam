import { Head } from '@inertiajs/react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { AttendanceDays } from '@/components/attendance/day-list';
import { DiaryList } from '@/components/classwork/diary-list';
import { LeavePanel } from '@/components/classwork/leave-panel';
import { NoticeList } from '@/components/classwork/notice-list';
import { RemarkList } from '@/components/classwork/remark-list';
import { EmptyCard } from '@/components/classwork/shared';
import { WeekTimetable } from '@/components/classwork/week-timetable';
import { cardClass, inputClass } from '@/components/exams/shared';
import { WifaqResultList } from '@/components/exams/wifaq-results';
import { FamilyFees } from '@/components/finance/family-fees';
import { Panel, Stat, Stats } from '@/components/finance/shared';
import {
    ExamDates,
    ResultCard,
    SubjectGrid,
} from '@/components/student/dashboard-widgets';
import { HomeworkList } from '@/components/student/homework-list';
import { useRefresh } from '@/hooks/use-refresh';
import { useStudentShell } from '@/layouts/student-layout';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { Props } from '@/pages/student/dashboard';

export type StudentSection =
    | 'courses'
    | 'timetable'
    | 'attendance'
    | 'homework'
    | 'results'
    | 'fees'
    | 'diary'
    | 'remarks'
    | 'leave'
    | 'notices';

const TITLES: Record<StudentSection, TranslationKey> = {
    courses: 'nav.courses',
    timetable: 'timetable.title',
    attendance: 'nav.attendance',
    homework: 'homework.title',
    results: 'parent.tab.results',
    fees: 'nav.fees',
    diary: 'diary.title',
    remarks: 'remarks.title',
    leave: 'leave.title',
    notices: 'nav.notices',
};
/** Lists that can grow long. */
const SEARCHED: StudentSection[] = ['courses', 'homework', 'notices'];

export default function StudentSectionPage(
    props: Props & { section: StudentSection },
) {
    const { section, student } = props;
    const { search, setSearch } = useStudentShell();
    const { t } = useI18n();
    useRefresh(
        30000,
        [
            'student',
            'currentDarja',
            'subjects',
            'timetable',
            'homework',
            'attendance',
            'fees',
            'resultsHistory',
            'wifaqResults',
            'howToPay',
            'upcomingExams',
            'diary',
            'remarks',
            'leave',
            'notices',
        ],
        { background: 'pause' },
    );

    return (
        <>
            <Head title={t(TITLES[section])} />
            <AdminPageContent>
                <AdminPageHeader
                    title={t(TITLES[section])}
                    description={[
                        student.name,
                        (section === 'courses' && props.currentDarja?.name) ||
                            student.class,
                        student.roll,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                    actions={
                        SEARCHED.includes(section) && (
                            <input
                                type="search"
                                className={`${inputClass} sm:w-64`}
                                aria-label={t('finance.search')}
                                placeholder={t('finance.search')}
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        )
                    }
                />
                <Content {...props} search={search} />
            </AdminPageContent>
        </>
    );
}

function Content({
    search,
    ...props
}: Props & { section: StudentSection; search: string }) {
    const { t, n } = useI18n();
    const query = search.trim().toLocaleLowerCase();
    const matches = (...values: (string | null)[]) =>
        query === '' ||
        values.some((value) => value?.toLocaleLowerCase().includes(query));

    switch (props.section) {
        case 'courses': {
            const subjects = props.subjects.filter((item) =>
                matches(item.name, item.code, item.description, item.teacher),
            );

            return subjects.length > 0 ? (
                <SubjectGrid items={subjects} />
            ) : (
                <EmptyCard>
                    {t(
                        !props.currentDarja
                            ? 'studentHome.noClassHint'
                            : props.subjects.length > 0
                              ? 'studentHome.nothingFound'
                              : 'studentHome.noSubjects',
                    )}
                </EmptyCard>
            );
        }
        case 'timetable':
            return (
                <section className={cardClass}>
                    <WeekTimetable periods={props.timetable} />
                </section>
            );
        case 'attendance': {
            const { percent, present, absent, other, total, trend, days } =
                props.attendance;

            return (
                <>
                    <Stats>
                        <Stat
                            label={t('nav.attendance')}
                            value={
                                percent === null ? (
                                    '—'
                                ) : (
                                    <bdi>{n(percent)}%</bdi>
                                )
                            }
                            tone={trend === 'dropping' ? 'bad' : 'plain'}
                            bar={percent ?? undefined}
                            hint={
                                trend === 'dropping'
                                    ? t('studentHome.attendanceLow')
                                    : t('studentHome.ofSessions', {
                                          count: n(total),
                                      })
                            }
                        />
                        <Stat label={t('offline.present')} value={n(present)} />
                        <Stat label={t('offline.absent')} value={n(absent)} />
                        <Stat
                            label={t('studentHome.halfOrLeave')}
                            value={n(other)}
                        />
                    </Stats>
                    <Panel title={t('studentHome.dayByDay')}>
                        <AttendanceDays days={days} />
                    </Panel>
                </>
            );
        }
        case 'homework':
            return (
                <section className={cardClass}>
                    <HomeworkList
                        items={props.homework.filter((item) =>
                            matches(item.title, item.description, item.course),
                        )}
                        empty={t(
                            props.homework.length > 0
                                ? 'studentHome.nothingFound'
                                : 'studentProfile.noHomework',
                        )}
                    />
                </section>
            );
        case 'results':
            return (
                <>
                    <Panel title={t('parent.nextExams')}>
                        <ExamDates exams={props.upcomingExams} />
                    </Panel>
                    <Panel title={t('nav.results')}>
                        {props.resultsHistory.length === 0 ? (
                            <p className="py-3 text-sm text-muted-foreground">
                                {t('studentHome.noResults')}
                            </p>
                        ) : (
                            <ul className="grid items-start gap-3 lg:grid-cols-2">
                                {props.resultsHistory.map((result) => (
                                    <li
                                        key={result.examId}
                                        className="min-w-0 rounded-xl border border-border p-3"
                                    >
                                        <ResultCard result={result} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                    {props.wifaqResults.length > 0 && (
                        <Panel title={t('wifaq.title')}>
                            <WifaqResultList results={props.wifaqResults} />
                        </Panel>
                    )}
                </>
            );
        case 'fees':
            return (
                <FamilyFees
                    total={props.fees.amount}
                    paid={props.fees.paid}
                    bills={props.fees.history}
                    howToPay={props.howToPay}
                />
            );
        case 'diary':
            return (
                <section className={cardClass}>
                    <DiaryList entries={props.diary} />
                </section>
            );
        case 'remarks':
            return (
                <section className={cardClass}>
                    <RemarkList remarks={props.remarks} />
                </section>
            );
        case 'leave':
            return (
                <section className={cardClass}>
                    <LeavePanel
                        leave={props.leave}
                        url="/student/leave-requests"
                    />
                </section>
            );
        case 'notices':
            return (
                <section className={cardClass}>
                    <NoticeList
                        notices={props.notices.filter((item) =>
                            matches(item.title, item.body),
                        )}
                    />
                </section>
            );
    }
}
