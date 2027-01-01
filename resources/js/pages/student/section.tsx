import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { HifzLessons } from '@/components/classwork/hifz-lessons';
import { FamilyReport } from '@/components/attendance/family-report';
import { DiaryList } from '@/components/classwork/diary-list';
import {
    LeaveDates,
    LeavePanel,
    LeaveStatus,
} from '@/components/classwork/leave-panel';
import { NoticeList } from '@/components/classwork/notice-list';
import { RemarkList } from '@/components/classwork/remark-list';
import { EmptyCard } from '@/components/classwork/shared';
import { WeekTimetable } from '@/components/classwork/week-timetable';
import { FamilyResults } from '@/components/exams/family-results';
import { cardClass, inputClass } from '@/components/exams/shared';
import { FamilyFees } from '@/components/finance/family-fees';
import { Panel } from '@/components/finance/shared';
import { ExamDates, SubjectGrid } from '@/components/student/dashboard-widgets';
import { HomeworkList } from '@/components/student/homework-list';
import { HomeworkHistoryControls, HomeworkPages } from '@/components/student/homework-history-controls';
import { useRefresh } from '@/hooks/use-refresh';
import { useStudentShell } from '@/layouts/student-layout';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import type { Props } from '@/pages/student/dashboard';

export type StudentSection =
    | 'courses'
    | 'hifz'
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
    hifz: 'studentHome.hifz',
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
const SEARCHED: StudentSection[] = ['courses'];

export default function StudentSectionPage(
    props: Props & { section: StudentSection },
) {
    const { section, student } = props;
    const { search, setSearch } = useStudentShell();
    const { t } = useI18n();
    const [noticeSearch, setNoticeSearch] = useState(props.historySearch ?? '');
    useRefresh(
        60000,
        [
            'student',
            'historyPagination',
            'historySearch',
            'hifz',
            'currentDarja',
            'subjects',
            'timetable',
            'homework',
            'homeworkPagination',
            'homeworkFilters',
            'attendance',
            'report',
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
            <AdminPageContent className="min-w-0 break-words">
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
                        section === 'notices' ? (
                            <form className="flex min-w-0 flex-wrap gap-2" onSubmit={(event) => {
                                event.preventDefault();
                                router.get('/student/notices', { search: noticeSearch.trim() }, { preserveScroll: true });
                            }}>
                                <input type="search" className={`${inputClass} min-w-0 flex-1 sm:w-56`}
                                    value={noticeSearch} onChange={(event) => setNoticeSearch(event.target.value)}
                                    aria-label={t('finance.search')} placeholder={t('finance.search')} />
                                <Button type="submit">{t('finance.search')}</Button>
                            </form>
                        ) : SEARCHED.includes(section) && (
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
                <div className="min-w-0 space-y-4">
                    <Content {...props} search={search} />
                    {props.historyPagination && <HomeworkPages pagination={props.historyPagination} />}
                </div>
            </AdminPageContent>
        </>
    );
}

function Content({
    search,
    ...props
}: Props & { section: StudentSection; search: string }) {
    const { t } = useI18n();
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
        case 'hifz':
            return (
                <section className={`${cardClass} space-y-4`}>
                    <HifzLessons lessons={props.hifz.recent} />
                    {props.hifz.pagination && <HomeworkPages pagination={props.hifz.pagination} />}
                </section>
            );
        case 'timetable':
            return (
                <section className={cardClass}>
                    <WeekTimetable periods={props.timetable} />
                </section>
            );
        case 'attendance':
            return (
                <>
                    {props.attendance.trend === 'dropping' && (
                        <p
                            role="status"
                            className={`${cardClass} border-warning-border bg-warning-soft !p-3 text-sm text-warning-ink`}
                        >
                            {t('studentHome.attendanceLow')}
                        </p>
                    )}
                    {props.report ? (
                        <FamilyReport
                            report={props.report}
                            url="/student/attendance"
                        />
                    ) : (
                        <EmptyCard>{t('parent.noAttendance')}</EmptyCard>
                    )}
                    {props.leave.length > 0 && (
                        <Panel title={t('leave.title')}>
                            <ul className="divide-y divide-border text-sm">
                                {props.leave.map((item) => (
                                    <li
                                        key={item.id}
                                        className="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0"
                                    >
                                        <span>
                                            <LeaveDates
                                                from={item.fromDate}
                                                to={item.toDate}
                                            />
                                        </span>
                                        <LeaveStatus status={item.status} />
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                </>
            );
        case 'homework':
            return (
                <section className={`${cardClass} space-y-4`}>
                    {props.homeworkPagination && props.homeworkFilters && (
                        <HomeworkHistoryControls key={JSON.stringify(props.homeworkFilters)} filters={props.homeworkFilters} />
                    )}
                    <HomeworkList
                        items={props.homework}
                        empty={t(
                            props.homework.length > 0
                                ? 'studentHome.nothingFound'
                                : 'studentProfile.noHomework',
                        )}
                    />
                    {props.homeworkPagination && <HomeworkPages pagination={props.homeworkPagination} />}
                </section>
            );
        case 'results':
            return (
                <>
                    <Panel title={t('parent.nextExams')}>
                        <ExamDates exams={props.upcomingExams} />
                    </Panel>
                    <FamilyResults
                        internal={props.resultsHistory}
                        wifaq={props.wifaqResults}
                        cardUrl={(id) => `/student/result/${id}/print`}
                    />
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
                        notices={props.notices}
                    />
                </section>
            );
    }
}
