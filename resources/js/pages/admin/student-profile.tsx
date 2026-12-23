import { useI18n } from '@/lib/i18n';
import { RemarkList, type Remark } from '@/components/classwork/remark-list';
import { StudentLogins, type Logins } from '@/components/admin/student-logins';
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
import {
    applyDiscount,
    recordPayment,
    reversePayment,
} from '@/actions/App/Http/Controllers/Admin/FeeController';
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
    fees: Record<string, any>[];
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

function StudentProfileDesktop({
    student,
    guardians,
    logins,
    documents,
    attendance,
    fees,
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

    const { t } = useI18n();
    const info = (label: string, value: unknown) => (
        <div className="rounded-lg border border-border p-3">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 font-medium text-foreground">{value ? String(value) : '—'}</p>
        </div>
    );

    function removeDocument(documentId: number) {
        if (!window.confirm('Remove this student document?')) return;
        router.delete(destroyDocument.url({ student: student.id, document: documentId }));
    }

    return (
        <>
            <Head title={`${student.name} - Student Profile`} />
            <main className="min-h-full p-4 sm:p-6">
                <div className="mb-5 flex items-center gap-3">
                    <Link href={studentsIndex.url()} className="rounded-md border p-2">
                        <ArrowLeft className="size-4" />
                    </Link>
                    <div>
                        <h1 className="text-2xl font-bold">{student.name}</h1>
                        <p className="text-sm text-muted-foreground">{student.admission_number || 'No admission number'} · {student.status}</p>
                    </div>
                </div>

                <nav className="mb-5 flex gap-2 overflow-x-auto border-b pb-2">
                    {tabs.filter((name) => name !== 'Logins' || logins !== null).map((name) => (
                        <button key={name} type="button" onClick={() => setTab(name)} className={`whitespace-nowrap rounded-lg px-3 py-2 text-sm ${tab === name ? 'bg-brand text-white' : 'hover:bg-subtle'}`}>
                            {name === 'Logins' ? t('logins.title') : name}
                        </button>
                    ))}
                </nav>

                {tab === 'Overview' && (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {info('Admission Number', student.admission_number)}
                        {info('Class', student.class?.name)}
                        {info('Section', student.section?.name)}
                        {info('Academic Year', student.academic_year)}
                        {info('Attendance', `${attendance.percentage}%`)}
                        {info('Fee Balance', fees.reduce((total, fee) => total + Math.max(0, Number(fee.amount) - Number(fee.paid_amount)), 0))}
                        {info('Hifz Enrollment', hifz.enrollment?.hifz_program ? 'Enrolled' : 'Not enrolled')}
                        {info('Latest Result', results[0]?.exam?.title)}
                    </div>
                )}

                {tab === 'Personal' && (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {info('Full Name', student.name)}
                        {info('Date of Birth', student.date_of_birth)}
                        {info('Gender', student.gender)}
                        {info('Phone', student.phone)}
                        {info('Email', student.email)}
                        {info('Address', student.address)}
                        {info('City', student.city)}
                        {info('Province', student.province)}
                        {info('Country', student.country)}
                        {info('Blood Group', student.blood_group)}
                        {info('Nationality', student.nationality)}
                        {info('Emergency Contact', student.emergency_contact)}
                    </div>
                )}

                {tab === 'Guardian' && (
                    <div className="space-y-3">
                        {guardians.length === 0 && info('Guardian', student.guardian_name)}
                        {guardians.map((guardian) => (
                            <div key={guardian.id} className="grid gap-3 rounded-xl border p-4 sm:grid-cols-3">
                                {info('Name', guardian.name)}
                                {info('Relationship', guardian.relationship)}
                                {info('Phone', guardian.phone)}
                                {info('Email', guardian.email)}
                                {info('Address', guardian.address)}
                            </div>
                        ))}
                    </div>
                )}

                {tab === 'Logins' && logins && <StudentLogins studentId={student.id} logins={logins} />}

                {tab === 'Academic' && (
                    <div className="space-y-3">
                        {enrollments.map((enrollment) => (
                            <div key={enrollment.id} className="grid gap-3 rounded-xl border p-4 sm:grid-cols-4">
                                {info('Academic Year', enrollment.academic_year)}
                                {info('Status', enrollment.status)}
                                {info('Started', enrollment.started_at)}
                                {info('Ended', enrollment.ended_at)}
                            </div>
                        ))}
                        {enrollments.length === 0 && <p className="text-sm text-muted-foreground">No academic enrollment history.</p>}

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
                                <option value="promote">Promote</option>
                                <option value="transfer">Transfer</option>
                                <option value="re-admit">Re-admit</option>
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
                                <option value="">Select academic session</option>
                                {academicOptions.sessions.map((session) => (
                                    <option key={session.id} value={session.id}>
                                        {session.name}{session.is_current ? ' (Current)' : ''}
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
                                <option value="">Select target class</option>
                                {availableClasses.map((classOption) => (
                                    <option key={classOption.id} value={classOption.id}>
                                        {classOption.name} — {classOption.session ?? 'No session'}
                                    </option>
                                ))}
                            </select>
                            <select value={academicForm.data.section_id} onChange={(event) => academicForm.setData('section_id', event.target.value)} className="h-9 rounded-md border px-3">
                                <option value="">No section</option>
                                {academicOptions.sections
                                    .filter((section) => section.class_id === Number(academicForm.data.class_id))
                                    .map((section) => (
                                        <option key={section.id} value={section.id}>
                                            {section.name}{section.capacity === null ? '' : ` · ${section.active_students_count}/${section.capacity}`}
                                        </option>
                                    ))}
                            </select>
                            <Input type="date" value={academicForm.data.started_at} onChange={(event) => academicForm.setData('started_at', event.target.value)} />
                            <Input value={academicForm.data.reason} onChange={(event) => academicForm.setData('reason', event.target.value)} placeholder={academicAction === 'promote' ? 'Reason (optional)' : 'Reason (required)'} />
                            {targetClass && <p className="text-sm text-muted-foreground">Class capacity: {targetClass.capacity === null ? 'Unlimited' : `${targetClass.active_students_count}/${targetClass.capacity}`}</p>}
                            {targetAtCapacity && canOverrideCapacity && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={academicForm.data.capacity_override} onChange={(event) => academicForm.setData('capacity_override', event.target.checked)} /> Authorize capacity override</label>}
                            {targetAtCapacity && !canOverrideCapacity && <p className="text-sm text-warning-ink">Selected placement is at capacity. Ask a madrasa administrator.</p>}
                            <Button type="submit" disabled={academicForm.processing || !academicForm.data.class_id || !academicForm.data.academic_session_id || (targetAtCapacity && !canOverrideCapacity)}>
                                Apply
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
                            {info('Percentage', `${attendance.percentage}%`)}
                            {info('Present', attendance.present)}
                            {info('Absent', attendance.absent)}
                            {info('Leave', attendance.leave)}
                        </div>
                        {attendance.records.map((record: Record<string, any>) => (
                            <div key={record.id} className="grid grid-cols-1 gap-3 rounded-lg border p-3 text-sm sm:grid-cols-4">
                                <span>{record.date}</span><span className="capitalize">{record.session === 'daily' ? 'Legacy daily' : record.session}</span><span className="capitalize">{record.status}</span><span>{record.note || '—'}</span>
                            </div>
                        ))}
                        {attendance.history?.map((history: Record<string, any>) => (
                            <div key={history.id} className="grid grid-cols-1 gap-3 rounded-lg border p-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                                <span>{history.date}</span>
                                <span>{history.previous_status || 'Unmarked'} → {history.new_status}</span>
                                <span>{history.session}</span>
                                <span>{history.reason || 'Attendance updated'}</span>
                            </div>
                        ))}
                    </div>
                )}

                {tab === 'Fees' && (
                    <div className="space-y-2">
                        {feeInvoices.map((invoice) => (
                            <div key={invoice.id} className="space-y-3 rounded-lg border p-3">
                                <div className="grid gap-2 sm:grid-cols-6">
                                    {info('Invoice', invoice.invoice_number)}
                                    {info('Fee', invoice.title)}
                                    {info('Total', invoice.total)}
                                    {info('Paid', invoice.paid)}
                                    {info('Balance', invoice.balance)}
                                    {info('Status', invoice.status)}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {invoice.balance > 0 && (
                                        <Button type="button" size="sm" onClick={() => {
                                            const amount = window.prompt('Payment amount');
                                            if (!amount) return;
                                            router.post(recordPayment.url({ invoice: invoice.id }), {
                                                amount: Number(amount),
                                                paid_at: new Date().toISOString().slice(0, 10),
                                                method: 'cash',
                                            });
                                        }}>Record Payment</Button>
                                    )}
                                    <Button type="button" size="sm" variant="outline" onClick={() => {
                                        const amount = window.prompt('Discount amount');
                                        const reason = window.prompt('Authorization reason');
                                        if (!amount || !reason) return;
                                        router.post(applyDiscount.url({ invoice: invoice.id }), {
                                            amount: Number(amount),
                                            reason,
                                        });
                                    }}>Apply Discount</Button>
                                </div>
                                {invoice.payments?.map((payment: Record<string, any>) => (
                                    <div key={payment.id} className="flex items-center justify-between rounded-md bg-muted p-2 text-sm">
                                        <span>{payment.receipt_number}: {payment.amount} PKR · {payment.paid_at} · {payment.method}</span>
                                        {payment.reversed < payment.amount && (
                                            <Button type="button" size="sm" variant="ghost" onClick={() => {
                                                const amount = window.prompt('Reversal amount');
                                                const reason = window.prompt('Reversal reason');
                                                if (!amount || !reason) return;
                                                router.post(reversePayment.url({ payment: payment.id }), {
                                                    amount: Number(amount),
                                                    reason,
                                                });
                                            }}>Reverse</Button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        ))}
                        {feeInvoices.length === 0 && fees.length === 0 && (
                            <EmptyState title="No fee records" description="This student has no fee invoices or payment history." />
                        )}
                    </div>
                )}

                {tab === 'Results' && (
                    <div className="space-y-2">
                        {examSummaries.map((summary) => (
                            <div key={summary.id} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-6">
                                {info('Exam', summary.exam?.title)}
                                {info('Obtained', summary.obtained_marks)}
                                {info('Total', summary.total_marks)}
                                {info('Percentage', `${summary.percentage}%`)}
                                {info('Position', summary.position)}
                                {info('Result', summary.passed ? 'Pass' : 'Fail')}
                            </div>
                        ))}
                        {results.map((result) => (
                            <div key={result.id} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-4">
                                {info('Exam', result.exam?.title)}
                                {info('Subject', result.subject?.name)}
                                {info('Marks', result.marks_obtained)}
                                {info('Grade', result.grade)}
                            </div>
                        ))}
                        {results.length === 0 && examSummaries.length === 0 && (
                            <EmptyState title="No examination results" description="Published or recorded results will appear here." />
                        )}
                    </div>
                )}

                {tab === 'Hifz' && (
                    <div className="space-y-3">
                        <form
                            className="grid gap-3 rounded-xl border p-4 sm:grid-cols-3"
                            onSubmit={(event) => {
                                event.preventDefault();
                                hifzEnrollmentForm.patch(updateEnrollment.url({ student: student.id }));
                            }}
                        >
                            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={hifzEnrollmentForm.data.hifz_program === '1'} onChange={(event) => hifzEnrollmentForm.setData('hifz_program', event.target.checked ? '1' : '0')} /> Hifz enrolled</label>
                            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={hifzEnrollmentForm.data.nazra_program === '1'} onChange={(event) => hifzEnrollmentForm.setData('nazra_program', event.target.checked ? '1' : '0')} /> Nazra enrolled</label>
                            <Input type="date" value={hifzEnrollmentForm.data.hifz_start_date} onChange={(event) => hifzEnrollmentForm.setData('hifz_start_date', event.target.value)} />
                            <Input value={hifzEnrollmentForm.data.quran_learning_level} onChange={(event) => hifzEnrollmentForm.setData('quran_learning_level', event.target.value)} placeholder="Quran learning level" />
                            <Input value={hifzEnrollmentForm.data.assigned_hifz_teacher_id} onChange={(event) => hifzEnrollmentForm.setData('assigned_hifz_teacher_id', event.target.value)} placeholder="Assigned Hifz teacher user ID" />
                            <Input value={hifzEnrollmentForm.data.previous_hifz_progress} onChange={(event) => hifzEnrollmentForm.setData('previous_hifz_progress', event.target.value)} placeholder="Previous progress" />
                            <Input type="date" value={hifzEnrollmentForm.data.hifz_completion_date} onChange={(event) => hifzEnrollmentForm.setData('hifz_completion_date', event.target.value)} aria-label="Hifz completion date" />
                            <Input type="date" value={hifzEnrollmentForm.data.dastarbandi_date} onChange={(event) => hifzEnrollmentForm.setData('dastarbandi_date', event.target.value)} aria-label="Dastarbandi date" />
                            <Button type="submit" disabled={hifzEnrollmentForm.processing}>Save enrollment</Button>
                        </form>

                        {hifz.enrollment?.hifz_program ? (
                            <>
                                <form dir="rtl"
                                    className="grid gap-3 rounded-xl border p-4 sm:grid-cols-3"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        hifzLogForm.post(storeLog.url({ student: student.id }), { onSuccess: () => hifzLogForm.reset() });
                                    }}
                                >
                                    <Input type="date" value={hifzLogForm.data.date} onChange={(event) => hifzLogForm.setData('date', event.target.value)} />
                                    <select value={hifzLogForm.data.type} onChange={(event) => hifzLogForm.setData('type', event.target.value)} className="h-9 rounded-md border px-3">
                                        <option value="sabaq">Sabaq</option>
                                        <option value="sabqi">Sabqi</option>
                                        <option value="manzil">Manzil</option>
                                    </select>
                                    <Input type="number" min="1" max="30" value={hifzLogForm.data.para} onChange={(event) => hifzLogForm.setData('para', event.target.value)} placeholder="Para" />
                                    <Input type="number" min="1" max="604" value={hifzLogForm.data.page_from} onChange={(event) => hifzLogForm.setData('page_from', event.target.value)} placeholder="Page from" />
                                    <Input type="number" min="1" max="604" value={hifzLogForm.data.page_to} onChange={(event) => hifzLogForm.setData('page_to', event.target.value)} placeholder="Page to" />
                                    <Input type="number" min="1" max="16" value={hifzLogForm.data.line_from} onChange={(event) => hifzLogForm.setData('line_from', event.target.value)} placeholder="Line from" />
                                    <Input type="number" min="1" max="16" value={hifzLogForm.data.line_to} onChange={(event) => hifzLogForm.setData('line_to', event.target.value)} placeholder="Line to" />
                                    <Input type="number" min="1" value={hifzLogForm.data.total_lines} onChange={(event) => hifzLogForm.setData('total_lines', event.target.value)} placeholder="Total lines" />
                                    <Input type="number" min="0" value={hifzLogForm.data.mistakes} onChange={(event) => hifzLogForm.setData('mistakes', event.target.value)} placeholder="Mistakes" />
                                    <Input type="number" min="0" value={hifzLogForm.data.prompts} onChange={(event) => hifzLogForm.setData('prompts', event.target.value)} placeholder="Prompts" />
                                    <select value={hifzLogForm.data.status} onChange={(event) => hifzLogForm.setData('status', event.target.value)} className="h-9 rounded-md border px-3">
                                        <option value="completed">Completed</option><option value="not_done">Not done</option>
                                    </select>
                                    {hifzLogForm.data.status === 'not_done' && <Input value={hifzLogForm.data.not_done_reason} onChange={(event) => hifzLogForm.setData('not_done_reason', event.target.value)} placeholder="Reason not done" />}
                                    <Input type="checkbox" checked={hifzLogForm.data.para_completed} onChange={(event) => hifzLogForm.setData('para_completed', event.target.checked)} />
                                    <Input value={hifzLogForm.data.surah} onChange={(event) => hifzLogForm.setData('surah', event.target.value)} placeholder="Surah" />
                                    <Input value={hifzLogForm.data.ayat_from} onChange={(event) => hifzLogForm.setData('ayat_from', event.target.value)} placeholder="Ayat from" />
                                    <Input value={hifzLogForm.data.ayat_to} onChange={(event) => hifzLogForm.setData('ayat_to', event.target.value)} placeholder="Ayat to" />
                                    <Input value={hifzLogForm.data.sabaq_para} onChange={(event) => hifzLogForm.setData('sabaq_para', event.target.value)} placeholder="Sabaq para" />
                                    <Input value={hifzLogForm.data.sabaq_revision} onChange={(event) => hifzLogForm.setData('sabaq_revision', event.target.value)} placeholder="Revision" />
                                    <Input value={hifzLogForm.data.from_ref} onChange={(event) => hifzLogForm.setData('from_ref', event.target.value)} placeholder="From reference" />
                                    <Input value={hifzLogForm.data.to_ref} onChange={(event) => hifzLogForm.setData('to_ref', event.target.value)} placeholder="To reference" />
                                    <select value={hifzLogForm.data.rating} onChange={(event) => hifzLogForm.setData('rating', event.target.value)} className="h-9 rounded-md border px-3">
                                        <option value="excellent">Excellent</option>
                                        <option value="good">Good</option>
                                        <option value="needs_work">Needs Work</option>
                                    </select>
                                    <Input type="number" min="1" max="5" value={hifzLogForm.data.memorization_quality} onChange={(event) => hifzLogForm.setData('memorization_quality', event.target.value)} placeholder="Quality 1-5" />
                                    <Input value={hifzLogForm.data.remarks} onChange={(event) => hifzLogForm.setData('remarks', event.target.value)} placeholder="Teacher remarks" />
                                    <Button type="submit" disabled={hifzLogForm.processing}>Save Hifz log</Button>
                                </form>

                                {hifz.monthly?.map((month: Record<string, any>) => (
                                    <div key={month.id} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-6">
                                        {info('Month', month.month)}
                                        {info('Sabaq', month.sabaq_count)}
                                        {info('Sabqi', month.sabqi_count)}
                                        {info('Manzil', month.manzil_count)}
                                        {info('Excellent', month.excellent_count)}
                                        {info('Needs Work', month.needs_work_count)}
                                    </div>
                                ))}
                                {hifz.logs.map((log: Record<string, any>) => (
                                    <div key={log.id} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-6">
                                        {info('Date', log.date)}
                                        {info('Type', log.type)}
                                        {info('Surah', log.surah)}
                                        {info('Ayat', `${log.ayat_from || ''}-${log.ayat_to || ''}`)}
                                        {info('Rating', log.rating)}
                                        {info('Remarks', log.remarks)}
                                    </div>
                                ))}
                            </>
                        ) : <p className="text-sm text-muted-foreground">The student is not enrolled in Hifz.</p>}
                    </div>
                )}

                {tab === 'Assignments' && (
                    <div className="space-y-2">
                        {assignments.map((assignment) => (
                            <div key={assignment.id} className="grid gap-2 rounded-lg border p-3 sm:grid-cols-4">
                                {info('Assignment', assignment.title)}
                                {info('Course', assignment.course)}
                                {info('Status', assignment.status)}
                                {info('Marks', assignment.marks)}
                            </div>
                        ))}
                        {assignments.length === 0 && (
                            <EmptyState title="No assignment submissions" description="Homework submissions and grades will appear here." />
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
                                <option value="birth_certificate">Birth Certificate</option>
                                <option value="b_form">B-Form</option>
                                <option value="previous_certificate">Previous Certificate</option>
                                <option value="photograph">Photograph</option>
                                <option value="other">Other</option>
                            </select>
                            <Input value={documentForm.data.title} onChange={(event) => documentForm.setData('title', event.target.value)} placeholder="Document title" />
                            <Input type="file" accept=".jpg,.jpeg,.png,.pdf" onChange={(event) => documentForm.setData('file', event.target.files?.[0] ?? null)} />
                            <Button type="submit" disabled={documentForm.processing || !documentForm.data.file}>
                                <Upload className="size-4" /> Upload
                            </Button>
                            <InputError message={documentForm.errors.file} />
                            <InputError message={documentForm.errors.title} />
                        </form>
                        {documents.map((document) => (
                            <div key={document.id} className="flex items-center justify-between gap-3 rounded-lg border p-3">
                                <div>
                                    <p className="font-medium">{document.title}</p>
                                    <p className="text-xs text-muted-foreground">{document.type} · {document.file_size ? `${Math.ceil(document.file_size / 1024)} KB` : 'Unknown size'}</p>
                                </div>
                                <div className="flex gap-2">
                                    <a href={document.url} target="_blank" rel="noreferrer"><Button type="button" variant="outline"><Download className="size-4" /> View</Button></a>
                                    <Button type="button" variant="ghost" className="text-danger-ink" onClick={() => removeDocument(document.id)}><Trash2 className="size-4" /></Button>
                                </div>
                            </div>
                        ))}
                        {documents.length === 0 && <p className="text-sm text-muted-foreground">No documents uploaded.</p>}
                    </div>
                )}

                {tab === 'Activity' && (
                    <div className="space-y-3">
                        {activityHistory.map((activity) => (
                            <div key={activity.id} className="rounded-lg border p-3">
                                <p className="text-sm font-medium">{activity.description}</p>
                                <p className="text-xs text-muted-foreground">{activity.action} · {activity.created_at}</p>
                            </div>
                        ))}
                        {statusHistory.map((history) => (
                            <div key={history.id} className="rounded-lg border p-3">
                                <p className="text-sm font-medium">{history.previous_status || 'None'} → {history.new_status}</p>
                                <p className="text-xs text-muted-foreground">{history.reason} · {history.created_at}</p>
                            </div>
                        ))}
                        {activityHistory.length === 0 && statusHistory.length === 0 && <p className="text-sm text-muted-foreground">No activity history.</p>}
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
