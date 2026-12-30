import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Award,
    BarChart3,
    CheckCircle2,
    CreditCard,
    ExternalLink,
    FileText,
    Printer,
    ReceiptText,
    Search,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { index as idCards } from '@/actions/App/Http/Controllers/AttendanceQrController';
import { formatDate } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type StudentRow = {
    id: number;
    name: string;
    father_name: string | null;
    admission_number: string | null;
    roll_number: string | null;
    class_name: string | null;
    section_name: string | null;
    session_name: string | null;
    status: string;
    /** When its QR code was made; null while there is none. */
    card_issued_at: string | null;
};
type PaginationLink = { url: string | null; label: string; active: boolean };
type Paginator<T> = {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
};

type PageProps = {
    section: string;
    students: Paginator<StudentRow>;
    classes: { id: number; name: string }[];
    sessions: { id: number; name: string }[];
    exams: {
        id: number;
        title: string;
        class_name: string | null;
        exam_date: string | null;
        type: string;
    }[];
    invoices: {
        id: number;
        invoice_number: string;
        title: string;
        student_name: string | null;
        admission_number: string | null;
        class_name: string | null;
        total: number;
        paid: number;
        balance: number;
        status: string;
        due_date: string | null;
    }[];
    payments: {
        id: number;
        receipt_number: string;
        student_name: string | null;
        admission_number: string | null;
        invoice_number: string | null;
        amount: number;
        method: string;
        paid_at: string | null;
    }[];
    certificates: Paginator<{
        id: number;
        certificate_number: string;
        type: string;
        title: string;
        student_name: string | null;
        issue_date: string;
        verification_token: string;
    }>;
    summary: {
        students: number;
        active_students: number;
        published_exams: number;
        open_invoices: number;
        certificates: number;
    };
    filters: { search?: string; class_id?: number; certificate_type?: string };
};

const CERTIFICATE_TYPES: Record<string, TranslationKey> = {
    character: 'index.character',
    school_leaving: 'index.schoolLeaving',
    bonafide: 'index.bonafide',
    admission: 'nav.admission',
    hifz_completion: 'index.hifzCompletion',
    darja_completion: 'index.darjaCompletion',
    dars_nizami_completion: 'index.darsNizamiCompletion',
};

function PaginationControls({
    links,
    currentPage,
    lastPage,
    from,
    to,
    total,
}: {
    links: PaginationLink[];
    currentPage: number;
    lastPage: number;
    from: number | null;
    to: number | null;
    total: number;
}) {
    const { t } = useI18n();
    if (lastPage < 2) return null;
    const navigate = (url: string | null) =>
        url && router.visit(url, { preserveState: true, preserveScroll: true });

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 text-xs text-muted-foreground">
            <span>
                {t('index.showingOfValueValue2Total', { value: from ?? 0, value2: to ?? 0, total })}
            </span>
            <div className="flex items-center gap-2">
                <button
                    type="button"
                    disabled={!links[0]?.url}
                    onClick={() => navigate(links[0]?.url ?? null)}
                    className="min-h-10 rounded-lg border px-3 font-semibold text-foreground disabled:opacity-40"
                >
                    {t('admission.form.previous')}
                </button>
                <span>
                    {t('index.pageOfCurrentPageLastPage', { currentPage, lastPage })}
                </span>
                <button
                    type="button"
                    disabled={!links.at(-1)?.url}
                    onClick={() => navigate(links.at(-1)?.url ?? null)}
                    className="min-h-10 rounded-lg border px-3 font-semibold text-foreground disabled:opacity-40"
                >
                    {t('admission.form.next')}
                </button>
            </div>
        </div>
    );
}

const tabs = [
    { key: 'id-cards', labelKey: 'nav.documents.idCards' as const, icon: CreditCard },
    { key: 'result-cards', labelKey: 'index.resultCards' as const, icon: FileText },
    { key: 'fee-vouchers', labelKey: 'index.feeVouchers' as const, icon: ReceiptText },
    { key: 'fee-receipts', labelKey: 'index.feeReceipts' as const, icon: ReceiptText },
    { key: 'certificates', labelKey: 'index.certificates' as const, icon: Award },
    { key: 'student-reports', labelKey: 'index.studentReports' as const, icon: BarChart3 },
];

export default function DocumentsIndex(props: PageProps) {
    const { t, locale } = useI18n();
    const { flash, auth } = usePage<{ flash: { success?: string } }>().props;
    const canManageCards = auth.can['attendance.view'] === true;
    const studentPages = (
        <PaginationControls
            links={props.students.links}
            currentPage={props.students.current_page}
            lastPage={props.students.last_page}
            from={props.students.from}
            to={props.students.to}
            total={props.students.total}
        />
    );
    const [search, setSearch] = useState(props.filters.search ?? '');
    const [certificateType, setCertificateType] = useState(
        props.filters.certificate_type ?? '',
    );
    const form = useForm({
        student_id: '',
        type: 'character',
        title: t('index.characterCertificate'),
        content: '',
        issue_date: new Date().toISOString().slice(0, 10),
        principal_name: '',
        hifz_completion_date: '',
        quran_status: '',
        examiner_name: '',
        program_name: '',
        program_completion_date: '',
    });

    function changeSection(section: string) {
        router.get(`/admin/documents/${section}`, {}, { preserveState: false });
    }

    function applyFilters(event: FormEvent) {
        event.preventDefault();
        router.get(
            `/admin/documents/${props.section}`,
            {
                search,
                class_id: props.filters.class_id,
                certificate_type:
                    props.section === 'certificates'
                        ? certificateType
                        : undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function openPrint(url: string) {
        window.open(url, '_blank', 'noopener,noreferrer');
    }

    return (
        <>
            <Head title={t('index.documentsCards')} />
            <main className="min-w-0 p-4 sm:p-6">
                <div className="mx-auto max-w-7xl">
                    <header className="mb-5 rounded-2xl border bg-card p-5">
                        <p className="text-sm text-muted-foreground">
                            {t('userApprovals.administration')}
                        </p>
                        <h1 className="text-2xl font-bold">
                            {t('index.documentsCards')}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('index.generateAndPrintOfficialStudent')}
                        </p>
                    </header>

                    <nav className="mb-5 grid grid-cols-2 gap-2 md:grid-cols-3 xl:grid-cols-6">
                        {tabs.map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => changeSection(tab.key)}
                                className={`flex min-h-16 items-center gap-2 rounded-xl border p-3 text-start text-sm font-semibold transition ${
                                    props.section === tab.key
                                        ? 'border-brand bg-brand text-white shadow-sm'
                                        : 'bg-card text-foreground-secondary hover:bg-muted'
                                }`}
                            >
                                <tab.icon className="size-4 shrink-0" />
                                <span>{t(tab.labelKey)}</span>
                            </button>
                        ))}
                    </nav>

                    {props.section !== 'student-reports' && (
                        <form
                            onSubmit={applyFilters}
                            className="mb-4 flex flex-col gap-2 sm:flex-row"
                        >
                            <div className="relative max-w-md flex-1">
                                <Search className="absolute start-3 top-3 size-4 text-muted-foreground" />
                                <input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder={t('index.searchNameOrAdmissionNumber')}
                                    aria-label={t('index.searchNameOrAdmissionNumber')}
                                    className="h-10 w-full rounded-lg border bg-background ps-9 pe-3 text-sm"
                                />
                            </div>
                            <select
                                value={props.filters.class_id ?? ''}
                                onChange={(event) =>
                                    router.get(
                                        `/admin/documents/${props.section}`,
                                        {
                                            search,
                                            class_id:
                                                event.target.value || undefined,
                                            certificate_type:
                                                props.section === 'certificates'
                                                    ? certificateType ||
                                                      undefined
                                                    : undefined,
                                        },
                                        { preserveState: true, replace: true },
                                    )
                                }
                                className="h-10 rounded-lg border bg-background px-3 text-sm"
                            >
                                <option value="">{t('exams.allClasses')}</option>
                                {props.classes.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                            {props.section === 'certificates' && (
                                <select
                                    aria-label={t('index.filterByCertificateType')}
                                    value={certificateType}
                                    onChange={(event) => {
                                        setCertificateType(event.target.value);
                                        router.get(
                                            '/admin/documents/certificates',
                                            {
                                                search,
                                                class_id:
                                                    props.filters.class_id,
                                                certificate_type:
                                                    event.target.value ||
                                                    undefined,
                                            },
                                            {
                                                preserveState: true,
                                                replace: true,
                                            },
                                        );
                                    }}
                                    className="h-10 rounded-lg border bg-background px-3 text-sm"
                                >
                                    <option value="">
                                        {t('index.allCertificateTypes')}
                                    </option>
                                    <option value="character">{t('index.character')}</option>
                                    <option value="school_leaving">
                                        {t('index.schoolLeaving')}
                                    </option>
                                    <option value="bonafide">{t('index.bonafide')}</option>
                                    <option value="admission">{t('nav.admission')}</option>
                                    <option value="hifz_completion">
                                        {t('index.hifzCompletion')}
                                    </option>
                                    <option value="darja_completion">{t('index.darjaCompletion')}</option>
                                    <option value="dars_nizami_completion">{t('index.darsNizamiCompletion')}</option>
                                </select>
                            )}
                        </form>
                    )}

                    {props.section === 'id-cards' && (
                        <section className="overflow-hidden rounded-2xl border bg-card">
                            {canManageCards && (
                                <div className="flex flex-col gap-3 border-b bg-subtle p-4 sm:flex-row sm:items-center sm:justify-between">
                                    <p className="text-sm text-muted-foreground">
                                        {t('idCards.manageHint')}
                                    </p>
                                    <Button asChild className="min-h-10">
                                        <Link href={idCards.url()}>
                                            <CreditCard aria-hidden />
                                            {t('idCards.manageAll')}
                                        </Link>
                                    </Button>
                                </div>
                            )}
                            <ul className="grid gap-px bg-border md:grid-cols-2">
                                {props.students.data.map((student) => (
                                    <li
                                        key={student.id}
                                        className="flex items-center justify-between gap-3 bg-card p-4"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold">
                                                <bdi>{student.name}</bdi>
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {student.class_name ??
                                                    t('index.noClass')}{' '}
                                                ·{' '}
                                                <bdi>
                                                    {student.admission_number ??
                                                        student.roll_number ??
                                                        t('index.noId')}
                                                </bdi>
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {student.card_issued_at
                                                    ? t('idCards.issued', {
                                                          date: formatDate(
                                                              student.card_issued_at,
                                                              locale,
                                                          ),
                                                      })
                                                    : t('idCards.notMade')}
                                            </p>
                                        </div>
                                        {canManageCards && (
                                            <Button
                                                asChild
                                                variant="outline"
                                                className="min-h-10 shrink-0"
                                            >
                                                <Link
                                                    href={idCards.url({
                                                        query: {
                                                            type: 'student',
                                                            person_id:
                                                                student.id,
                                                        },
                                                    })}
                                                >
                                                    {t('idCards.viewCard')}
                                                </Link>
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                            {props.students.data.length === 0 && (
                                <p className="p-8 text-center text-sm text-muted-foreground">
                                    {t('mobile.noStudents')}
                                </p>
                            )}
                            {studentPages}
                        </section>
                    )}

                    {props.section === 'result-cards' && (
                        <section className="overflow-x-auto rounded-2xl border bg-card">
                            <table className="w-full text-start text-sm">
                                <thead className="bg-muted text-xs text-muted-foreground uppercase">
                                    <tr>
                                        <th className="p-3">{t('role.student')}</th>
                                        <th className="p-3">{t('dash.class')}</th>
                                        <th className="p-3">{t('madrasa.category.exam')}</th>
                                        <th className="p-3">{t('index.action')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {props.students.data.map((student) => {
                                        const exam = props.exams.find(
                                            (item) =>
                                                item.class_name ===
                                                student.class_name,
                                        );
                                        return (
                                            <tr
                                                key={student.id}
                                                className="border-t"
                                            >
                                                <td className="p-3 font-medium">
                                                    {student.name}
                                                </td>
                                                <td className="p-3">
                                                    {student.class_name ?? '—'}
                                                </td>
                                                <td className="p-3">
                                                    {exam?.title ??
                                                        t('index.noPublishedExam')}
                                                </td>
                                                <td className="p-3">
                                                    {exam && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                openPrint(
                                                                    `/admin/documents/result-cards/${exam.id}/${student.id}/print`,
                                                                )
                                                            }
                                                            className="flex items-center gap-1 rounded-lg border px-3 py-1.5"
                                                        >
                                                            <Printer className="size-3" />{t('exams.print')}
                                                        </button>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                            {studentPages}
                        </section>
                    )}

                    {(props.section === 'fee-vouchers' ||
                        props.section === 'fee-receipts') && (
                        <section className="overflow-x-auto rounded-2xl border bg-card">
                            {props.section === 'fee-vouchers' ? (
                                <table className="w-full text-start text-sm">
                                    <thead className="bg-muted text-xs text-muted-foreground uppercase">
                                        <tr>
                                            <th className="p-3">{t('index.invoice')}</th>
                                            <th className="p-3">{t('role.student')}</th>
                                            <th className="p-3">{t('madrasa.total')}</th>
                                            <th className="p-3">{t('index.balance')}</th>
                                            <th className="p-3">{t('index.action')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {props.invoices.map((invoice) => (
                                            <tr
                                                key={invoice.id}
                                                className="border-t"
                                            >
                                                <td className="p-3 font-medium">
                                                    {invoice.invoice_number}
                                                </td>
                                                <td className="p-3">
                                                    {invoice.student_name}
                                                </td>
                                                <td className="p-3">
                                                    {invoice.total}
                                                </td>
                                                <td className="p-3">
                                                    {invoice.balance}
                                                </td>
                                                <td className="p-3">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            openPrint(
                                                                `/admin/documents/fee-vouchers/${invoice.id}/print`,
                                                            )
                                                        }
                                                        className="flex items-center gap-1 rounded-lg border px-3 py-1.5"
                                                    >
                                                        <Printer className="size-3" />{t('exams.print')}
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            ) : (
                                <table className="w-full text-start text-sm">
                                    <thead className="bg-muted text-xs text-muted-foreground uppercase">
                                        <tr>
                                            <th className="p-3">{t('finance.receipt')}</th>
                                            <th className="p-3">{t('role.student')}</th>
                                            <th className="p-3">{t('index.amount')}</th>
                                            <th className="p-3">{t('index.method')}</th>
                                            <th className="p-3">{t('index.action')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {props.payments.map((payment) => (
                                            <tr
                                                key={payment.id}
                                                className="border-t"
                                            >
                                                <td className="p-3 font-medium">
                                                    {payment.receipt_number}
                                                </td>
                                                <td className="p-3">
                                                    {payment.student_name}
                                                </td>
                                                <td className="p-3">
                                                    {payment.amount}
                                                </td>
                                                <td className="p-3">
                                                    {t(`finance.method.${payment.method}` as TranslationKey)}
                                                </td>
                                                <td className="p-3">
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            openPrint(
                                                                `/admin/documents/fee-receipts/${payment.id}/print`,
                                                            )
                                                        }
                                                        className="flex items-center gap-1 rounded-lg border px-3 py-1.5"
                                                    >
                                                        <Printer className="size-3" />{t('exams.print')}
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </section>
                    )}

                    {props.section === 'certificates' && (
                        <div className="space-y-5">
                            {flash.success && (
                                <div className="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                                    <CheckCircle2 className="size-5 shrink-0" />
                                    <span>{flash.success}</span>
                                </div>
                            )}
                            <div className="grid gap-5 xl:grid-cols-[380px_1fr]">
                                <form
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        form.post(
                                            '/admin/documents/certificates',
                                            {
                                                preserveScroll: true,
                                                onSuccess: () => form.reset(),
                                            },
                                        );
                                    }}
                                    className="h-fit overflow-hidden rounded-2xl border bg-card shadow-sm"
                                >
                                    <div className="border-b bg-muted/40 px-5 py-4">
                                        <h2 className="font-semibold">
                                            {t('index.generateCertificate')}
                                        </h2>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {t('index.createAnOfficialVerifiableDocument')}
                                        </p>
                                    </div>
                                    <div className="grid gap-4 p-5">
                                        <label className="grid gap-1.5 text-xs font-semibold">
                                            {t('index.student')}
                                            <select
                                                value={form.data.student_id}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'student_id',
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-xl border bg-background px-3 text-sm"
                                            >
                                                <option value="">
                                                    {t('index.selectStudent')}
                                                </option>
                                                {props.students.data.map(
                                                    (student) => (
                                                        <option
                                                            key={student.id}
                                                            value={student.id}
                                                        >
                                                            {student.name}
                                                            {student.admission_number
                                                                ? ` · ${student.admission_number}`
                                                                : student.roll_number
                                                                  ? ` · ${student.roll_number}`
                                                                  : ''}
                                                            {student.class_name
                                                                ? ` · ${student.class_name}`
                                                                : ''}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                            {form.errors.student_id && (
                                                <span className="text-xs text-red-600">
                                                    {form.errors.student_id}
                                                </span>
                                            )}
                                        </label>
                                        <div className="-mt-3 space-y-1 text-[11px] text-muted-foreground">
                                            <p>
                                                {t('index.useSearchAndClassFilters')}
                                            </p>
                                            {props.students.last_page > 1 && (
                                                <PaginationControls
                                                    links={props.students.links}
                                                    currentPage={
                                                        props.students
                                                            .current_page
                                                    }
                                                    lastPage={
                                                        props.students.last_page
                                                    }
                                                    from={props.students.from}
                                                    to={props.students.to}
                                                    total={props.students.total}
                                                />
                                            )}
                                        </div>
                                        <label className="grid gap-1.5 text-xs font-semibold">
                                            {t('index.certificateType')}
                                            <select
                                                value={form.data.type}
                                                onChange={(event) => {
                                                    const type =
                                                        event.target.value;
                                                    const label =
                                                        event.target.options[
                                                            event.target
                                                                .selectedIndex
                                                        ].text;
                                                    form.setData((data) => ({
                                                        ...data,
                                                        type,
                                                        title: type === 'darja_completion' ? t('index.darjaCertificate')
                                                            : type === 'dars_nizami_completion' ? t('index.darsNizamiCertificate')
                                                              : `${label} Certificate`,
                                                    }));
                                                }}
                                                className="h-11 rounded-xl border bg-background px-3 text-sm"
                                            >
                                                <option value="character">
                                                    {t('index.character')}
                                                </option>
                                                <option value="school_leaving">
                                                    {t('index.schoolLeaving2')}
                                                </option>
                                                <option value="bonafide">
                                                    {t('index.bonafide')}
                                                </option>
                                                <option value="admission">
                                                    {t('nav.admission')}
                                                </option>
                                                <option value="hifz_completion">
                                                    {t('index.hifzCompletion2')}
                                                </option>
                                                <option value="darja_completion">{t('index.darjaCompletion')}</option>
                                                <option value="dars_nizami_completion">{t('index.darsNizamiCompletion')}</option>
                                            </select>
                                        </label>
                                        <label className="grid gap-1.5 text-xs font-semibold">
                                            {t('index.certificateTitle')}
                                            <input
                                                value={form.data.title}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'title',
                                                        event.target.value,
                                                    )
                                                }
                                                className="h-11 rounded-xl border bg-background px-3 text-sm"
                                            />
                                            {form.errors.title && (
                                                <span className="text-xs text-red-600">
                                                    {form.errors.title}
                                                </span>
                                            )}
                                        </label>
                                        <label className="grid gap-1.5 text-xs font-semibold">
                                            {t('index.certificateText')}
                                            <textarea
                                                maxLength={5000}
                                                value={form.data.content}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'content',
                                                        event.target.value,
                                                    )
                                                }
                                                rows={5}
                                                placeholder={t('index.describeTheStudentAndThe')}
                                                className="rounded-xl border bg-background p-3 text-sm"
                                            />
                                            <span className="text-right text-[11px] font-normal text-muted-foreground">
                                                {form.data.content.length} /
                                                5,000
                                            </span>
                                            {form.errors.content && (
                                                <span className="text-xs text-red-600">
                                                    {form.errors.content}
                                                </span>
                                            )}
                                        </label>
                                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-1">
                                            <label className="grid gap-1.5 text-xs font-semibold">
                                                {t('index.issueDate')}
                                                <input
                                                    type="date"
                                                    value={form.data.issue_date}
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'issue_date',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-11 rounded-xl border bg-background px-3 text-sm"
                                                />
                                                {form.errors.issue_date && (
                                                    <span className="text-xs text-red-600">
                                                        {form.errors.issue_date}
                                                    </span>
                                                )}
                                            </label>
                                            <label className="grid gap-1.5 text-xs font-semibold">
                                                {t('index.principalAuthorizedSignatory')}
                                                <input
                                                    value={
                                                        form.data.principal_name
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'principal_name',
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder={t('index.principalName')}
                                                    className="h-11 rounded-xl border bg-background px-3 text-sm"
                                                />
                                            </label>
                                        </div>
                                        {form.data.type ===
                                            'hifz_completion' && (
                                            <div className="grid gap-3 rounded-xl border bg-muted/30 p-3">
                                                <p className="text-xs font-semibold">
                                                    {t('index.hifzCompletionDetails')}
                                                    <span className="font-normal text-muted-foreground">
                                                        {t('index.allRequiredInBrackets')}
                                                    </span>
                                                </p>
                                                <label className="grid gap-1 text-xs">
                                                    {t('index.completionDate')}
                                                    <input
                                                        type="date"
                                                        value={
                                                            form.data
                                                                .hifz_completion_date
                                                        }
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'hifz_completion_date',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        className="h-11 rounded-xl border bg-background px-3 text-sm"
                                                    />
                                                    {form.errors
                                                        .hifz_completion_date && (
                                                        <span className="text-red-600">
                                                            {
                                                                form.errors
                                                                    .hifz_completion_date
                                                            }
                                                        </span>
                                                    )}
                                                </label>
                                                <label className="grid gap-1 text-xs">
                                                    {t('index.memorizationStatus')}
                                                    <input
                                                        value={
                                                            form.data
                                                                .quran_status
                                                        }
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'quran_status',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder={t('index.forExample30JuzCompleted')}
                                                        className="h-11 rounded-xl border bg-background px-3 text-sm"
                                                    />
                                                    {form.errors
                                                        .quran_status && (
                                                        <span className="text-red-600">
                                                            {
                                                                form.errors
                                                                    .quran_status
                                                            }
                                                        </span>
                                                    )}
                                                </label>
                                                <label className="grid gap-1 text-xs">
                                                    {t('index.examinerName')}
                                                    <input
                                                        value={
                                                            form.data
                                                                .examiner_name
                                                        }
                                                        onChange={(event) =>
                                                            form.setData(
                                                                'examiner_name',
                                                                event.target
                                                                    .value,
                                                            )
                                                        }
                                                        placeholder={t('index.nameOfTheExaminer')}
                                                        className="h-11 rounded-xl border bg-background px-3 text-sm"
                                                    />
                                                    {form.errors
                                                        .examiner_name && (
                                                        <span className="text-red-600">
                                                            {
                                                                form.errors
                                                                    .examiner_name
                                                            }
                                                        </span>
                                                    )}
                                                </label>
                                            </div>
                                        )}
                                        <button
                                            type="submit"
                                            disabled={form.processing}
                                            className="h-11 rounded-xl bg-brand text-sm font-semibold text-white shadow-sm transition hover:opacity-90 disabled:opacity-60"
                                        >
                                            {form.processing
                                                ? t('common.generating')
                                                : t('index.generateCertificate')}
                                        </button>
                                    </div>
                                </form>

                                <section className="min-w-0 overflow-hidden rounded-2xl border bg-card shadow-sm">
                                    <div className="flex items-center justify-between gap-3 border-b px-5 py-4">
                                        <div>
                                            <h2 className="font-semibold">
                                                {t('index.issuedCertificates')}
                                            </h2>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {props.certificates.total}{' '}
                                                matching certificate
                                                {props.certificates.total === 1
                                                    ? ''
                                                    : 's'}
                                            </p>
                                        </div>
                                        <Award className="size-5 text-brand" />
                                    </div>
                                    {props.certificates.data.length > 0 ? (
                                        <>
                                            <div className="hidden overflow-x-auto md:block">
                                                <table className="w-full text-start text-sm">
                                                    <thead className="bg-muted/50 text-[11px] tracking-wide text-muted-foreground uppercase">
                                                        <tr>
                                                            <th className="px-5 py-3">
                                                                {t('index.certificate')}
                                                            </th>
                                                            <th className="px-5 py-3">
                                                                {t('role.student')}
                                                            </th>
                                                            <th className="px-5 py-3">
                                                                {t('index.issueDate2')}
                                                            </th>
                                                            <th className="px-5 py-3 text-right">
                                                                {t('index.action')}
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {props.certificates.data.map(
                                                            (certificate) => (
                                                                <tr
                                                                    key={
                                                                        certificate.id
                                                                    }
                                                                    className="border-t"
                                                                >
                                                                    <td className="px-5 py-4">
                                                                        <p className="font-semibold">
                                                                            {
                                                                                certificate.certificate_number
                                                                            }
                                                                        </p>
                                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                                            {t(CERTIFICATE_TYPES[certificate.type] ?? 'index.character')}
                                                                        </p>
                                                                    </td>
                                                                    <td className="px-5 py-4">
                                                                        {certificate.student_name ??
                                                                            '—'}
                                                                    </td>
                                                                    <td className="px-5 py-4">
                                                                        {
                                                                            certificate.issue_date
                                                                        }
                                                                    </td>
                                                                    <td className="px-5 py-4 text-right">
                                                                        <div className="inline-flex gap-2">
                                                                            <a
                                                                                href={`/documents/verify-certificate/${certificate.verification_token}`}
                                                                                target="_blank"
                                                                                rel="noreferrer"
                                                                                className="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-xs font-semibold hover:bg-muted"
                                                                            >
                                                                                {t('index.verify')}
                                                                                <ExternalLink className="size-3" />
                                                                            </a>
                                                                            <button
                                                                                type="button"
                                                                                onClick={() =>
                                                                                    openPrint(
                                                                                        `/admin/documents/certificates/${certificate.id}/print`,
                                                                                    )
                                                                                }
                                                                                className="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-xs font-semibold hover:bg-muted"
                                                                            >
                                                                                <Printer className="size-3.5" />{t('exams.print')}
                                                                            </button>
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            ),
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                            <div className="divide-y md:hidden">
                                                {props.certificates.data.map(
                                                    (certificate) => (
                                                        <article
                                                            key={certificate.id}
                                                            className="p-4"
                                                        >
                                                            <div className="flex items-start justify-between gap-3">
                                                                <div>
                                                                    <p className="font-semibold">
                                                                        {
                                                                            certificate.certificate_number
                                                                        }
                                                                    </p>
                                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                                        {t(CERTIFICATE_TYPES[certificate.type] ?? 'index.character')}
                                                                    </p>
                                                                </div>
                                                                <div className="flex gap-2">
                                                                    <a
                                                                        href={`/documents/verify-certificate/${certificate.verification_token}`}
                                                                        target="_blank"
                                                                        rel="noreferrer"
                                                                        className="inline-flex min-h-10 items-center gap-1.5 rounded-lg border px-3 py-2 text-xs font-semibold"
                                                                    >
                                                                        {t('index.verify')}
                                                                    </a>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            openPrint(
                                                                                `/admin/documents/certificates/${certificate.id}/print`,
                                                                            )
                                                                        }
                                                                        className="inline-flex min-h-10 items-center gap-1.5 rounded-lg border px-3 py-2 text-xs font-semibold"
                                                                    >
                                                                        <Printer className="size-3.5" />{t('exams.print')}
                                                                    </button>
                                                                </div>
                                                            </div>
                                                            <dl className="mt-3 grid grid-cols-2 gap-2 text-xs">
                                                                <div>
                                                                    <dt className="text-muted-foreground">
                                                                        {t('role.student')}
                                                                    </dt>
                                                                    <dd className="mt-1 font-medium">
                                                                        {certificate.student_name ??
                                                                            '—'}
                                                                    </dd>
                                                                </div>
                                                                <div>
                                                                    <dt className="text-muted-foreground">
                                                                        {t('index.issueDate2')}
                                                                    </dt>
                                                                    <dd className="mt-1 font-medium">
                                                                        {
                                                                            certificate.issue_date
                                                                        }
                                                                    </dd>
                                                                </div>
                                                            </dl>
                                                        </article>
                                                    ),
                                                )}
                                            </div>
                                        </>
                                    ) : (
                                        <div className="grid min-h-64 place-items-center p-8 text-center">
                                            <div>
                                                <Award className="mx-auto size-10 text-muted-foreground" />
                                                <h3 className="mt-3 font-semibold">
                                                    {t('index.noCertificatesIssued')}
                                                </h3>
                                                <p className="mt-1 text-sm text-muted-foreground">
                                                    {t('index.generateTheFirstCertificateUsing')}
                                                </p>
                                            </div>
                                        </div>
                                    )}
                                    <PaginationControls
                                        links={props.certificates.links}
                                        currentPage={
                                            props.certificates.current_page
                                        }
                                        lastPage={props.certificates.last_page}
                                        from={props.certificates.from}
                                        to={props.certificates.to}
                                        total={props.certificates.total}
                                    />
                                </section>
                            </div>
                        </div>
                    )}

                    {props.section === 'student-reports' && (
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                            {[
                                [t('offline.students'), props.summary.students],
                                [
                                    t('index.activeStudents'),
                                    props.summary.active_students,
                                ],
                                [
                                    t('index.publishedExams'),
                                    props.summary.published_exams,
                                ],
                                [t('index.openInvoices'), props.summary.open_invoices],
                                [t('index.certificates'), props.summary.certificates],
                            ].map(([label, value]) => (
                                <article
                                    key={String(label)}
                                    className="rounded-2xl border bg-card p-5"
                                >
                                    <p className="text-xs text-muted-foreground uppercase">
                                        {label}
                                    </p>
                                    <p className="mt-2 text-3xl font-bold">
                                        {value}
                                    </p>
                                </article>
                            ))}
                        </div>
                    )}
                </div>
            </main>
        </>
    );
}
