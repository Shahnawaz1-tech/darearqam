import { useI18n, type TranslationKey } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { RemarkList, type Remark } from '@/components/classwork/remark-list';
import { StudentLogins, type Logins } from '@/components/admin/student-logins';
import { Field } from '@/components/classwork/shared';
import AlertError from '@/components/alert-error';
import { reveal } from '@/lib/utils';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, Trash2, Upload } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { MobileStudentProfile } from '@/components/mobile/screens/MobileStudentProfile';
import { useIsMobile } from '@/hooks/use-mobile';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { EmptyState } from '@/components/ui/empty-state';
import { index as studentsIndex } from '@/routes/admin/students';
import {
    destroyDocument,
    storeDocument,
} from '@/actions/App/Http/Controllers/Admin/StudentProfileController';
import {
    promote,
    reAdmit,
    transfer,
} from '@/actions/App/Http/Controllers/Admin/StudentEnrollmentController';
import { formatDate } from '@/components/exams/shared';
import { BillPill, Money } from '@/components/finance/shared';
import { show as showBill } from '@/routes/admin/fees';
import {
    storeLog,
    updateEnrollment,
} from '@/actions/App/Http/Controllers/Admin/HifzController';

type DocumentRecord = {
    id: number;
    type: string;
    title: string;
    mime_type: string | null;
    file_size: number | null;
    url: string;
    uploaded_by: string | null;
    created_at: string | null;
};

type Props = Record<string, unknown> & {
    student: Record<string, any>;
    guardians: Record<string, any>[];
    logins: Logins | null;
    documents: DocumentRecord[];
    attendance: Record<string, any>;
    feeInvoices: Record<string, any>[];
    results: Record<string, any>[];
    examSummaries: Record<string, any>[];
    hifz: Record<string, any>;
    assignments: Record<string, any>[];
    remarks: Record<string, any>[];
    enrollments: Record<string, any>[];
    statusHistory: Record<string, any>[];
    activityHistory: Record<string, any>[];
    canOverrideCapacity: boolean;
    academicOptions: {
        classes: {
            id: number;
            name: string;
            academic_session_id: number | null;
            academic_session_ids: number[];
            session: string | null;
            capacity: number | null;
            active_students_count: number;
        }[];
        sections: {
            id: number;
            class_id: number;
            name: string;
            capacity: number | null;
            active_students_count: number;
        }[];
        sessions: { id: number; name: string; code: string; is_current: boolean }[];
    };
};

const tabs = [
    'Overview',
    'Personal',
    'Guardian',
    'Logins',
    'Academic',
    'Attendance',
    'Fees',
    'Results',
    'Hifz',
    'Assignments',
    'Documents',
    'Activity',
];

const tabLabels: Record<string, TranslationKey> = {
    Overview: 'studentProfile.overview',
    Personal: 'studentProfile.personal',
    Guardian: 'studentProfile.guardian',
    Logins: 'logins.title',
    Academic: 'studentProfile.academic',
    Attendance: 'studentProfile.attendance',
    Fees: 'studentProfile.fees',
    Results: 'studentProfile.results',
    Hifz: 'studentProfile.hifz',
    Assignments: 'studentProfile.assignments',
    Documents: 'studentProfile.documents',
    Activity: 'studentProfile.activity',
};

function StudentProfileDesktop({
    student,
    guardians,
    logins,
    documents,
    attendance,
    feeInvoices,
    results,
    hifz,
    examSummaries,
    assignments,
    remarks,
    enrollments,
    statusHistory,
    activityHistory,
    canOverrideCapacity,
    academicOptions,
}: Props) {
    const [tab, setTab] = useState('Overview');
    const [academicAction, setAcademicAction] = useState<'promote' | 'transfer' | 're-admit'>('promote');
    const academicForm = useForm({
        class_id: student.class?.id?.toString() ?? '',
        section_id: '',
        academic_session_id: student.academic_session_id?.toString() ?? '',
        started_at: '',
        reason: '',
        capacity_override: false,
    });
    const availableClasses = academicOptions.classes.filter((classOption) =>
        !academicForm.data.academic_session_id ||
        classOption.academic_session_ids.length === 0 ||
        classOption.academic_session_ids.includes(Number(academicForm.data.academic_session_id)),
    );
    const targetClass = academicOptions.classes.find((classOption) =>
        String(classOption.id) === academicForm.data.class_id,
    );
    const targetSection = academicOptions.sections.find((section) =>
        String(section.id) === academicForm.data.section_id,
    );
    const targetAtCapacity =
        (targetClass !== undefined && targetClass.capacity !== null && targetClass.active_students_count >= targetClass.capacity) ||
        (targetSection !== undefined && targetSection.capacity !== null && targetSection.active_students_count >= targetSection.capacity);
    const documentForm = useForm({
        type: 'other',
        title: '',
        file: null as File | null,
    });
    const hifzEnrollmentForm = useForm({
        hifz_program: hifz.enrollment?.hifz_program ? '1' : '0',
        nazra_program: hifz.enrollment?.nazra_program ? '1' : '0',
        hifz_start_date: hifz.enrollment?.hifz_start_date ?? '',
        quran_learning_level: hifz.enrollment?.quran_learning_level ?? '',
        assigned_hifz_teacher_id: hifz.enrollment?.assigned_hifz_teacher_id?.toString() ?? '',
        previous_hifz_progress: hifz.enrollment?.previous_hifz_progress ?? '',
        hifz_completion_date: hifz.hifz_completion_date ?? '',
        dastarbandi_date: hifz.dastarbandi_date ?? '',
    });
    const hifzLogForm = useForm({
        date: new Date().toISOString().slice(0, 10),
        type: 'sabaq',
        surah: '',
        ayat_from: '',
        ayat_to: '',
        sabaq_para: '',
        sabaq_revision: '',
        from_ref: '',
        to_ref: '',
        rating: 'good',
        memorization_quality: '3',
        para: '',
        page_from: '',
        page_to: '',
        line_from: '',
        line_to: '',
        total_lines: '',
        mistakes: '0',
        prompts: '0',
        status: 'completed',
        not_done_reason: '',
        para_completed: false,
        grade: '',
        remarks: '',
    });

    const { t, locale } = useI18n();
    const word = useStatusWords();
    const info = (label: string, value: unknown) => (
        <div className="rounded-lg border border-border p-3">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 font-medium text-foreground">{value ? String(value) : '—'}</p>
        </div>
    );

    function removeDocument(documentId: number) {
        if (!window.confirm(t('studentProfile.removeThisStudentDocument'))) return;
        router.delete(destroyDocument.url({ student: student.id, document: documentId }));
    }

    return (
        <>
            <Head title={t('studentProfile.studentProfile', { name: student.name })} />
            <main className="min-h-full p-4 sm:p-6">
                <div className="mb-5 flex items-center gap-3">
                    <Link href={studentsIndex.url()} className="rounded-md border p-2">
                        <ArrowLeft className="size-4" />
                    </Link>
                    <div>
                        <h1 className="text-2xl font-bold">{student.name}</h1>
                        <p className="text-sm text-muted-foreground">{student.admission_number || t('studentProfile.noAdmissionNumber')} · {word(student.status)}</p>
                    </div>
                </div>

                <nav className="mb-5 flex gap-2 overflow-x-auto border-b pb-2">
                    {tabs.filter((name) => name !== 'Logins' || logins !== null).map((name) => (
                        <button key={name} type="button" onClick={() => setTab(name)} className={`whitespace-nowrap rounded-lg px-3 py-2 text-sm ${tab === name ? 'bg-brand text-white' : 'hover:bg-subtle'}`}>
                            {t(tabLabels[name])}
                        </button>
                    ))}
                </nav>

                {tab === 'Overview' && (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {info(t('studentProfile.admissionNumber'), student.admission_number)}
                        {info(t('dash.class'), student.class?.name)}
                        {info(t('dash.section'), student.section?.name)}
                        {info(t('studentProfile.academicYear'), student.academic_year)}
                        {info(t('studentProfile.attendance'), attendance.percentage === null ? '—' : `${attendance.percentage}%`)}
                        {info(t('studentProfile.feeBalance'), feeInvoices.reduce((total, bill) => total + Number(bill.balance), 0))}
                        {info(t('studentProfile.hifzEnrollment'), hifz.enrollment?.hifz_program
                            ? t('studentProfile.enrolled')
                            : t('studentProfile.notEnrolled'))}
                        {info(t('studentProfile.latestResult'), results[0]?.exam?.title)}
                    </div>
                )}

                {tab === 'Personal' && (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {info(t('studentProfile.fullName'), student.name)}
                        {info(t('studentProfile.dateOfBirth'), student.date_of_birth)}
                        {info(t('studentProfile.gender'), word(student.gender))}
                        {info(t('studentProfile.phone'), student.phone)}
                        {info(t('common.email'), student.email)}
                        {info(t('studentProfile.address'), student.address)}
                        {info(t('studentProfile.city'), student.city)}
                        {info(t('studentProfile.province'), student.province)}
                        {info(t('studentProfile.country'), student.country)}
                        {info(t('studentProfile.bloodGroup'), student.blood_group)}
                        {info(t('studentProfile.nationality'), student.nationality)}
                        {info(t('studentProfile.emergencyContact'), student.emergency_contact)}
                    </div>
                )}

                {tab === 'Guardian' && (
                    <div className="space-y-3">
                        {guardians.length === 0 && info(t('studentProfile.guardian'), student.guardian_name)}
                        {guardians.map((guardian) => (
                            <div key={guardian.id} className="grid gap-3 rounded-xl border p-4 sm:grid-cols-3">
                                {info(t('studentProfile.name'), guardian.name)}
                                {info(t('studentProfile.relationship'), guardian.relationship)}
                                {info(t('studentProfile.phone'), guardian.phone)}
                                {info(t('common.email'), guardian.email)}
                                {info(t('studentProfile.address'), guardian.address)}
                            </div>
                        ))}
                    </div>
                )}

                {tab === 'Logins' && logins && <StudentLogins studentId={student.id} logins={logins} />}

                {tab === 'Academic' && (
                    <div className="space-y-3">
                        {enrollments.map((enrollment) => (
                            <div key={enrollment.id} className="grid gap-3 rounded-xl border p-4 sm:grid-cols-4">
                                {info(t('studentProfile.academicYear'), enrollment.academic_year)}
                                {info(t('dash.status'), word(enrollment.status))}
                                {info(t('studentProfile.started'), enrollment.started_at)}
                                {info(t('studentProfile.ended'), enrollment.ended_at)}
                            </div>
                        ))}
                        {enrollments.length === 0 && <p className="text-sm text-muted-foreground">{t('studentProfile.noAcademicEnrollmentHistory')}</p>}

                        <form
                            className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-3"
                            onSubmit={(event) => {
                                event.preventDefault();
                                const routeDefinition =
                                    academicAction === 'promote'
                                        ? promote
                                        : academicAction === 'transfer'
                                          ? transfer
                                          : reAdmit;
                                academicForm.post(routeDefinition.url({ student: student.id }), {
                                    onSuccess: () => academicForm.reset(),
                                });
                            }}
                        >
                            <select value={academicAction} onChange={(event) => setAcademicAction(event.target.value as typeof academicAction)} className="h-9 rounded-md border px-3">
                                <option value="promote">{t('studentProfile.promote')}</option>
                                <option value="transfer">{t('studentProfile.transfer')}</option>
                                <option value="re-admit">{t('studentProfile.reAdmit')}</option>
                            </select>
                            <select
                                required
                                value={academicForm.data.academic_session_id}
                                onChange={(event) => {
                                    const sessionId = event.target.value;
                                    const nextClass = sessionId
                                        ? academicOptions.classes.find((classOption) =>
                                            classOption.academic_session_ids.length === 0 ||
                                            classOption.academic_session_ids.includes(Number(sessionId)),
                                        )
                                        : undefined;
                                    academicForm.setData((current) => ({
                                        ...current,
                                        academic_session_id: sessionId,
                                        class_id: nextClass ? String(nextClass.id) : '',
                                        section_id: '',
                                    }));
                                }}
                                className="h-9 rounded-md border px-3"
                            >
                                <option value="">{t('studentProfile.selectAcademicSession')}</option>
                                {academicOptions.sessions.map((session) => (
                                    <option key={session.id} value={session.id}>
                                        {session.name}{session.is_current ? t('common.currentInBrackets') : ''}
                                    </option>
                                ))}
                            </select>
                            <select
                                value={academicForm.data.class_id}
                                onChange={(event) => academicForm.setData((current) => ({
                                    ...current,
                                    class_id: event.target.value,
                                    section_id: '',
                                }))}
                                className="h-9 rounded-md border px-3"
                            >
                                <option value="">{t('studentProfile.selectTargetClass')}</option>
                                {availableClasses.map((classOption) => (
                                    <option key={classOption.id} value={classOption.id}>
                                        {classOption.name} — {classOption.session ?? t('studentProfile.noSession')}
                                    </option>
                                ))}
                            </select>
                            <select value={academicForm.data.section_id} onChange={(event) => academicForm.setData('section_id', event.target.value)} className="h-9 rounded-md border px-3">
                                <option value="">{t('common.noSection')}</option>
                                {academicOptions.sections
                                    .filter((section) => section.class_id === Number(academicForm.data.class_id))
                                    .map((section) => (
                                        <option key={section.id} value={section.id}>
                                            {section.name}{section.capacity === null ? '' : ` · ${section.active_students_count}/${section.capacity}`}
                                        </option>
                                    ))}
                            </select>
                            <Input type="date" value={academicForm.data.started_at} onChange={(event) => academicForm.setData('started_at', event.target.value)} />
                            <Input value={academicForm.data.reason} onChange={(event) => academicForm.setData('reason', event.target.value)} placeholder={academicAction === 'promote' ? t('hostel.reason') : t('common.reasonRequired')} />
                            {targetClass && <p className="text-sm text-muted-foreground">{t('studentProfile.classCapacity')}{' '} {targetClass.capacity === null ? t('admission.form.unlimited') : `${targetClass.active_students_count}/${targetClass.capacity}`}</p>}
                            {targetAtCapacity && canOverrideCapacity && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={academicForm.data.capacity_override} onChange={(event) => academicForm.setData('capacity_override', event.target.checked)} /> {' '}{t('studentProfile.authorizeCapacityOverride')}</label>}
                            {targetAtCapacity && !canOverrideCapacity && <p className="text-sm text-warning-ink">{t('studentProfile.selectedPlacementIsAtCapacity')}</p>}
                            <Button type="submit" disabled={academicForm.processing || !academicForm.data.class_id || !academicForm.data.academic_session_id || (targetAtCapacity && !canOverrideCapacity)}>
                                {t('dash.applyFilters')}
                            </Button>
                            <InputError message={academicForm.errors.class_id} />
                            <InputError message={academicForm.errors.academic_session_id} />
                            <InputError message={academicForm.errors.section_id} />
                            <InputError message={academicForm.errors.reason} />
                        </form>
                    </div>
                )}

                {tab === 'Attendance' && (
                    <div className="space-y-3">
                        <div className="grid gap-3 sm:grid-cols-4">
                            {info(t('studentProfile.percentage'), attendance.percentage === null ? '—' : `${attendance.percentage}%`)}
                            {info(t('offline.present'), attendance.present)}
                            {info(t('offline.absent'), attendance.absent)}
                            {info(t('offline.leave'), attendance.leave)}
                        </div>
                        {attendance.records.map((record: Record<string, any>) => (
                            <div key={record.id} className="grid grid-cols-1 gap-3 rounded-lg border p-3 text-sm sm:grid-cols-4">
                                <span>{record.date}</span><span>{attendance.sessionNames[record.session] ?? record.session}</span><span>{word(record.status)}</span><span>{record.note || '—'}</span>
                            </div>
                        ))}
                        {attendance.history?.map((history: Record<string, any>) => (
                            <div key={history.id} className="grid grid-cols-1 gap-3 rounded-lg border p-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                                <span>{history.date}</span>
                                <span>{history.previous_status ? word(history.previous_status) : t('mobile.unmarked')} <span aria-hidden="true" className="inline-block rtl:rotate-180">→</span> {word(history.new_status)}</span>
                                <span>{attendance.sessionNames[history.session] ?? history.session}</span>
                                <span>{history.reason || t('studentProfile.attendanceUpdated')}</span>
                            </div>
                        ))}
                    </div>
                )}

                {tab === 'Fees' && (
                    <div className="space-y-2">
                        {feeInvoices.map((invoice) => (
                            <div key={invoice.id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3 text-sm">
                                <div className="min-w-0">
                                    <p className="font-medium break-words"><bdi>{invoice.title}</bdi></p>
                                    <p className="text-xs text-muted-foreground">
                                        <bdi dir="ltr">{invoice.invoice_number}</bdi> · {t('finance.dueDate')}: {formatDate(invoice.due_date, locale)}
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-3">
                                    <span>{t('finance.total')}: <Money value={invoice.total} /></span>
                                    <span>{t('finance.left')}: <Money value={invoice.balance} className="font-semibold" /></span>
                                    <BillPill status={invoice.status} />
                                    <Button asChild size="sm" variant="outline">
                                        <Link href={showBill.url(invoice.id)}>{t('finance.open')}</Link>
                                    </Button>
                                </div>
                            </div>
                        ))}
                        {feeInvoices.length === 0 && (
                            <EmptyState title={t('finance.bills.empty')} description="" />
                        )}
                    </div>
                )}

                {tab === 'Results' && (
                    <div className="space-y-2">
                        {examSummaries.map((summary) => (
                            <div key={summary.id} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-6">
                                {info(t('studentProfile.exam'), summary.exam?.title)}
                                {info(t('studentProfile.obtained'), summary.obtained_marks)}
                                {info(t('studentProfile.total'), summary.total_marks)}
                                {info(t('studentProfile.percentage'), `${summary.percentage}%`)}
                                {info(t('exams.position'), summary.position)}
                                {info(t('studentProfile.result'), summary.passed ? t('exams.pass') : t('exams.fail'))}
                            </div>
                        ))}
                        {results.map((result) => (
                            <div key={result.id} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-4">
                                {info(t('studentProfile.exam'), result.exam?.title)}
                                {info(t('studentProfile.subject'), result.subject?.name)}
                                {info(t('studentProfile.marks'), result.marks_obtained)}
                                {info(t('studentProfile.grade'), result.grade)}
                            </div>
                        ))}
                        {results.length === 0 && examSummaries.length === 0 && (
                            <EmptyState title={t('studentProfile.noExaminationResults')} description={t('studentProfile.publishedOrRecordedResultsWill')} />
                        )}
                    </div>
                )}

                {tab === 'Hifz' && (
                    <div className="space-y-3">
                        <form
                            className="grid items-end gap-3 rounded-xl border p-4 sm:grid-cols-3"
                            onSubmit={(event) => {
                                event.preventDefault();
                                hifzEnrollmentForm.patch(updateEnrollment.url({ student: student.id }), { preserveScroll: true });
                            }}
                        >
                            <label className="flex h-9 items-center gap-2 text-sm"><input type="checkbox" checked={hifzEnrollmentForm.data.hifz_program === '1'} onChange={(event) => hifzEnrollmentForm.setData('hifz_program', event.target.checked ? '1' : '0')} /> {' '}{t('studentProfile.hifzEnrolled')}</label>
                            <label className="flex h-9 items-center gap-2 text-sm"><input type="checkbox" checked={hifzEnrollmentForm.data.nazra_program === '1'} onChange={(event) => hifzEnrollmentForm.setData('nazra_program', event.target.checked ? '1' : '0')} /> {' '}{t('studentProfile.nazraEnrolled')}</label>
                            <Field label={t('studentProfile.hifzStartDate')} error={hifzEnrollmentForm.errors.hifz_start_date}><Input type="date" value={hifzEnrollmentForm.data.hifz_start_date} onChange={(event) => hifzEnrollmentForm.setData('hifz_start_date', event.target.value)} /></Field>
                            <Field label={t('studentProfile.quranLearningLevel')} error={hifzEnrollmentForm.errors.quran_learning_level}><Input value={hifzEnrollmentForm.data.quran_learning_level} onChange={(event) => hifzEnrollmentForm.setData('quran_learning_level', event.target.value)} /></Field>
                            <Field label={t('studentProfile.assignedHifzTeacherUserId')} error={hifzEnrollmentForm.errors.assigned_hifz_teacher_id}><Input value={hifzEnrollmentForm.data.assigned_hifz_teacher_id} onChange={(event) => hifzEnrollmentForm.setData('assigned_hifz_teacher_id', event.target.value)} /></Field>
                            <Field label={t('studentProfile.previousProgress')} error={hifzEnrollmentForm.errors.previous_hifz_progress}><Input value={hifzEnrollmentForm.data.previous_hifz_progress} onChange={(event) => hifzEnrollmentForm.setData('previous_hifz_progress', event.target.value)} /></Field>
                            <Field label={t('studentProfile.hifzCompletionDate')} error={hifzEnrollmentForm.errors.hifz_completion_date}><Input type="date" value={hifzEnrollmentForm.data.hifz_completion_date} onChange={(event) => hifzEnrollmentForm.setData('hifz_completion_date', event.target.value)} /></Field>
                            <Field label={t('studentProfile.dastarbandiDate')} error={hifzEnrollmentForm.errors.dastarbandi_date}><Input type="date" value={hifzEnrollmentForm.data.dastarbandi_date} onChange={(event) => hifzEnrollmentForm.setData('dastarbandi_date', event.target.value)} /></Field>
                            {hifzEnrollmentForm.hasErrors && <div ref={reveal} className="sm:col-span-3"><AlertError title={t('studentProfile.notSaved')} errors={Object.values(hifzEnrollmentForm.errors)} /></div>}
                            <Button type="submit" disabled={hifzEnrollmentForm.processing}>{t('studentProfile.saveEnrollment')}</Button>
                        </form>

                        {hifz.enrollment?.hifz_program ? (
                            <>
                                <form
                                    className="grid items-end gap-3 rounded-xl border p-4 sm:grid-cols-3"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        hifzLogForm.post(storeLog.url({ student: student.id }), { preserveScroll: true, onSuccess: () => hifzLogForm.reset() });
                                    }}
                                >
                                    <Field label={t('studentProfile.date')} error={hifzLogForm.errors.date}><Input type="date" value={hifzLogForm.data.date} onChange={(event) => hifzLogForm.setData('date', event.target.value)} /></Field>
                                    <Field label={t('hifzDaily.lessonType')} error={hifzLogForm.errors.type}>
                                        <select value={hifzLogForm.data.type} onChange={(event) => hifzLogForm.setData('type', event.target.value)} className="h-9 w-full rounded-md border px-3">
                                            <option value="sabaq">{t('parent.sabaq')}</option>
                                            <option value="sabqi">{t('parent.sabqi')}</option>
                                            <option value="manzil">{t('parent.manzil')}</option>
                                        </select>
                                    </Field>
                                    <Field label={t('studentProfile.para')} error={hifzLogForm.errors.para}><Input type="number" min="1" max="30" value={hifzLogForm.data.para} onChange={(event) => hifzLogForm.setData('para', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.pageFrom')} error={hifzLogForm.errors.page_from}><Input type="number" min="1" max="604" value={hifzLogForm.data.page_from} onChange={(event) => hifzLogForm.setData('page_from', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.pageTo')} error={hifzLogForm.errors.page_to}><Input type="number" min="1" max="604" value={hifzLogForm.data.page_to} onChange={(event) => hifzLogForm.setData('page_to', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.lineFrom')} error={hifzLogForm.errors.line_from}><Input type="number" min="1" max="16" value={hifzLogForm.data.line_from} onChange={(event) => hifzLogForm.setData('line_from', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.lineTo')} error={hifzLogForm.errors.line_to}><Input type="number" min="1" max="16" value={hifzLogForm.data.line_to} onChange={(event) => hifzLogForm.setData('line_to', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.totalLines')} error={hifzLogForm.errors.total_lines}><Input type="number" min="1" value={hifzLogForm.data.total_lines} onChange={(event) => hifzLogForm.setData('total_lines', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.mistakes')} error={hifzLogForm.errors.mistakes}><Input type="number" min="0" value={hifzLogForm.data.mistakes} onChange={(event) => hifzLogForm.setData('mistakes', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.prompts')} error={hifzLogForm.errors.prompts}><Input type="number" min="0" value={hifzLogForm.data.prompts} onChange={(event) => hifzLogForm.setData('prompts', event.target.value)} /></Field>
                                    <Field label={t('dash.status')} error={hifzLogForm.errors.status}>
                                        <select value={hifzLogForm.data.status} onChange={(event) => hifzLogForm.setData('status', event.target.value)} className="h-9 w-full rounded-md border px-3">
                                            <option value="completed">{t('apply.hifz.completed')}</option><option value="not_done">{t('studentProfile.notDone')}</option>
                                        </select>
                                    </Field>
                                    {hifzLogForm.data.status === 'not_done' && <Field label={t('studentProfile.reasonNotDone')} error={hifzLogForm.errors.not_done_reason}><Input value={hifzLogForm.data.not_done_reason} onChange={(event) => hifzLogForm.setData('not_done_reason', event.target.value)} /></Field>}
                                    <label className="flex h-9 items-center gap-2 text-sm"><input type="checkbox" checked={hifzLogForm.data.para_completed} onChange={(event) => hifzLogForm.setData('para_completed', event.target.checked)} />{t('hifzDaily.paraCompleted')}</label>
                                    <Field label={t('studentProfile.surah')} error={hifzLogForm.errors.surah}><Input value={hifzLogForm.data.surah} onChange={(event) => hifzLogForm.setData('surah', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.ayatFrom')} error={hifzLogForm.errors.ayat_from}><Input value={hifzLogForm.data.ayat_from} onChange={(event) => hifzLogForm.setData('ayat_from', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.ayatTo')} error={hifzLogForm.errors.ayat_to}><Input value={hifzLogForm.data.ayat_to} onChange={(event) => hifzLogForm.setData('ayat_to', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.sabaqPara')} error={hifzLogForm.errors.sabaq_para}><Input value={hifzLogForm.data.sabaq_para} onChange={(event) => hifzLogForm.setData('sabaq_para', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.revision')} error={hifzLogForm.errors.sabaq_revision}><Input value={hifzLogForm.data.sabaq_revision} onChange={(event) => hifzLogForm.setData('sabaq_revision', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.fromReference')} error={hifzLogForm.errors.from_ref}><Input value={hifzLogForm.data.from_ref} onChange={(event) => hifzLogForm.setData('from_ref', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.toReference')} error={hifzLogForm.errors.to_ref}><Input value={hifzLogForm.data.to_ref} onChange={(event) => hifzLogForm.setData('to_ref', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.rating')} error={hifzLogForm.errors.rating}>
                                        <select value={hifzLogForm.data.rating} onChange={(event) => hifzLogForm.setData('rating', event.target.value)} className="h-9 w-full rounded-md border px-3">
                                            <option value="excellent">{t('studentProfile.excellent')}</option>
                                            <option value="good">{t('studentProfile.good')}</option>
                                            <option value="needs_work">{t('studentProfile.needsWork')}</option>
                                        </select>
                                    </Field>
                                    <Field label={t('studentProfile.quality15')} error={hifzLogForm.errors.memorization_quality}><Input type="number" min="1" max="5" value={hifzLogForm.data.memorization_quality} onChange={(event) => hifzLogForm.setData('memorization_quality', event.target.value)} /></Field>
                                    <Field label={t('studentProfile.teacherRemarks')} error={hifzLogForm.errors.remarks}><Input value={hifzLogForm.data.remarks} onChange={(event) => hifzLogForm.setData('remarks', event.target.value)} /></Field>
                                    {hifzLogForm.hasErrors && <div ref={reveal} className="sm:col-span-3"><AlertError title={t('studentProfile.notSaved')} errors={Object.values(hifzLogForm.errors)} /></div>}
                                    <Button type="submit" disabled={hifzLogForm.processing}>{t('studentProfile.saveHifzLog')}</Button>
                                </form>

                                {hifz.monthly?.map((month: Record<string, any>) => (
                                    <div key={month.id} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-6">
                                        {info(t('studentProfile.month'), month.month)}
                                        {info(t('parent.sabaq'), month.sabaq_count)}
                                        {info(t('parent.sabqi'), month.sabqi_count)}
                                        {info(t('parent.manzil'), month.manzil_count)}
                                        {info(t('studentProfile.excellent'), month.excellent_count)}
                                        {info(t('studentProfile.needsWork'), month.needs_work_count)}
                                    </div>
                                ))}
                                {hifz.logs.map((log: Record<string, any>) => (
                                    <div key={log.id} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-6">
                                        {info(t('studentProfile.date'), log.date)}
                                        {info(t('exams.field.type'), word(log.type))}
                                        {info(t('studentProfile.surah'), log.surah)}
                                        {info(t('studentProfile.ayat'), `${log.ayat_from || ''}-${log.ayat_to || ''}`)}
                                        {info(t('studentProfile.rating'), word(log.rating))}
                                        {info(t('studentProfile.remarks'), log.remarks)}
                                    </div>
                                ))}
                            </>
                        ) : <p className="text-sm text-muted-foreground">{t('studentProfile.theStudentIsNotEnrolled')}</p>}
                    </div>
                )}

                {tab === 'Assignments' && (
                    <div className="space-y-2">
                        {assignments.map((assignment) => (
                            <div key={assignment.id} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-4">
                                {info(t('studentProfile.assignment'), assignment.title)}
                                {info(t('studentProfile.course'), assignment.course)}
                                {info(t('dash.status'), word(assignment.status))}
                                {info(t('studentProfile.marks'), assignment.marks)}
                            </div>
                        ))}
                        {assignments.length === 0 && (
                            <EmptyState title={t('studentProfile.noAssignmentSubmissions')} description={t('studentProfile.homeworkSubmissionsAndGradesWill')} />
                        )}
                    </div>
                )}

                {tab === 'Documents' && (
                    <div className="space-y-5">
                        <form
                            className="grid gap-3 rounded-xl border p-4 sm:grid-cols-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                documentForm.post(storeDocument.url({ student: student.id }), {
                                    forceFormData: true,
                                    onSuccess: () => documentForm.reset(),
                                });
                            }}
                        >
                            <select value={documentForm.data.type} onChange={(event) => documentForm.setData('type', event.target.value)} className="h-9 rounded-md border px-3">
                                <option value="birth_certificate">{t('studentProfile.birthCertificate')}</option>
                                <option value="b_form">{t('studentProfile.bForm')}</option>
                                <option value="previous_certificate">{t('studentProfile.previousCertificate')}</option>
                                <option value="photograph">{t('studentProfile.photograph')}</option>
                                <option value="other">{t('admission.form.other')}</option>
                            </select>
                            <Input value={documentForm.data.title} onChange={(event) => documentForm.setData('title', event.target.value)} placeholder={t('rules.documentTitle')} />
                            <Input type="file" accept=".jpg,.jpeg,.png,.pdf" onChange={(event) => documentForm.setData('file', event.target.files?.[0] ?? null)} />
                            <Button type="submit" disabled={documentForm.processing || !documentForm.data.file}>
                                <Upload className="size-4" /> {' '}{t('studentProfile.upload')}
                            </Button>
                            <InputError message={documentForm.errors.file} />
                            <InputError message={documentForm.errors.title} />
                        </form>
                        {documents.map((document) => (
                            <div key={document.id} className="flex items-center justify-between gap-3 rounded-lg border p-3">
                                <div>
                                    <p className="font-medium">{document.title}</p>
                                    <p className="text-xs text-muted-foreground">{word(document.type)} · {document.file_size ? `${Math.ceil(document.file_size / 1024)} KB` : t('studentProfile.unknownSize')}</p>
                                </div>
                                <div className="flex gap-2">
                                    <a href={document.url} target="_blank" rel="noreferrer"><Button type="button" variant="outline"><Download className="size-4" /> {' '}{t('common.view')}</Button></a>
                                    <Button type="button" variant="ghost" className="text-danger-ink" onClick={() => removeDocument(document.id)}><Trash2 className="size-4" /></Button>
                                </div>
                            </div>
                        ))}
                        {documents.length === 0 && <p className="text-sm text-muted-foreground">{t('studentProfile.noDocumentsUploaded')}</p>}
                    </div>
                )}

                {tab === 'Activity' && (
                    <div className="space-y-3">
                        {activityHistory.map((activity) => (
                            <div key={activity.id} className="rounded-lg border p-3">
                                <p className="text-sm font-medium">{activity.description}</p>
                                <p className="text-xs text-muted-foreground">{word(activity.action)} · {activity.created_at}</p>
                            </div>
                        ))}
                        {statusHistory.map((history) => (
                            <div key={history.id} className="rounded-lg border p-3">
                                <p className="text-sm font-medium">{history.previous_status || t('platform.none')} → {history.new_status}</p>
                                <p className="text-xs text-muted-foreground">{history.reason} · {history.created_at}</p>
                            </div>
                        ))}
                        {activityHistory.length === 0 && statusHistory.length === 0 && <p className="text-sm text-muted-foreground">{t('studentProfile.noActivityHistory')}</p>}
                        <div>
                            <h3 className="mb-3 font-semibold">{t('remarks.title')}</h3>
                            <RemarkList remarks={remarks as Remark[]} />
                        </div>
                    </div>
                )}
            </main>
        </>
    );
}

export default function StudentProfile(props: Props) {
    const isMobile = useIsMobile();

    if (isMobile) {
        return (
            <MobileStudentProfile
                student={props.student}
                guardians={props.guardians ?? []}
                logins={props.logins ?? null}
                enrollments={props.enrollments ?? []}
                attendancePercentage={props.attendance?.percentage ?? null}
            />
        );
    }

    return <StudentProfileDesktop {...props} />;
}
