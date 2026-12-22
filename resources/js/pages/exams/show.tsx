import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Download, Printer } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    DateSheetTab,
    type SubjectOption,
} from '@/components/exams/date-sheet-tab';
import { MarksTab } from '@/components/exams/marks-tab';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import {
    cardClass,
    formatDate,
    StatusBadge,
    typeKey,
    type ExamHeader,
    type ExamStudent,
    type Paper,
} from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type Named = { id: number; name: string };
type Readiness = {
    papers: number;
    students: number;
    complete: number;
    without_marks: Named[];
    incomplete: (Named & { missing: string[] })[];
};
type HistoryEntry = {
    id: number;
    action: string;
    by: string | null;
    at: string | null;
    reason: string | null;
    student: string | null;
    subject: string | null;
    old: number | null;
    new: number | null;
};
type Props = {
    exam: ExamHeader & { announced: boolean; cancelReason: string | null };
    papers: Paper[];
    subjects: SubjectOption[];
    students: ExamStudent[];
    readiness: Readiness | null;
    history: HistoryEntry[];
    can: { edit: boolean; enterMarks: boolean };
    base: string;
};

type Tab = 'marks' | 'dateSheet' | 'results' | 'history';

export default function ExamShow({
    exam,
    papers,
    subjects,
    students,
    readiness,
    history,
    can,
    base,
}: Props) {
    const { t, locale } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const [tab, setTab] = useState<Tab>(
        exam.status === 'published' ? 'results' : 'marks',
    );
    const [asking, setAsking] = useState<'cancel' | 'unpublish' | null>(null);
    const [processing, setProcessing] = useState(false);
    const url = `${base}/${exam.id}`;
    const published = exam.status === 'published';
    const cancelled = exam.status === 'cancelled';
    const admin = base.startsWith('/admin');
    const tabs: Tab[] = can.edit
        ? ['marks', 'dateSheet', 'results', 'history']
        : ['marks', 'dateSheet', 'results'];

    function act(action: string, data: Record<string, string> = {}) {
        setProcessing(true);
        router.post(`${url}/${action}`, data, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (page) => {
                const flash = page.props.flash as { success?: string };
                if (flash?.success) toast.success(flash.success);
                setAsking(null);
            },
            onFinish: () => setProcessing(false),
        });
    }

    function publish() {
        const skipped = readiness?.without_marks.length ?? 0;
        const message =
            skipped > 0
                ? `${t('exams.publishConfirm')} ${t('exams.withoutMarks', { n: skipped })}`
                : t('exams.publishConfirm');
        if (window.confirm(message)) act('publish');
    }

    const ranked = students
        .filter((student) => student.summary)
        .sort(
            (a, b) =>
                (a.summary?.position ?? 0) - (b.summary?.position ?? 0) ||
                a.name.localeCompare(b.name),
        );
    const blocked =
        !readiness ||
        readiness.papers === 0 ||
        readiness.complete === 0 ||
        readiness.incomplete.length > 0;

    return (
        <>
            <Head title={exam.title} />
            <main className="w-full min-w-0 p-3 sm:p-5 xl:p-6">
                <div className="mx-auto flex max-w-5xl flex-col gap-4">
                    <Link
                        href={base}
                        className="inline-flex w-fit items-center gap-2 text-sm font-medium text-brand"
                    >
                        <ArrowLeft className="size-4 rtl:rotate-180" />
                        {t('exams.back')}
                    </Link>

                    <header
                        className={`${cardClass} flex flex-col justify-between gap-3 sm:flex-row sm:items-center`}
                    >
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-2xl font-bold break-words">
                                    <bdi>{exam.title}</bdi>
                                </h1>
                                <StatusBadge status={exam.status} />
                            </div>
                            <p className="mt-1 text-sm text-muted-foreground">
                                <bdi>{exam.className}</bdi> ·{' '}
                                {t(typeKey(exam.type))} ·{' '}
                                {formatDate(exam.examDate, locale)}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline" size="sm">
                                <a href={`${url}/export`}>
                                    <Download className="size-4" />
                                    {t('exams.export')}
                                </a>
                            </Button>
                            {can.edit && exam.status === 'draft' && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setAsking('cancel')}
                                >
                                    {t('exams.cancelExam')}
                                </Button>
                            )}
                            {can.edit && cancelled && (
                                <Button
                                    size="sm"
                                    disabled={processing}
                                    onClick={() => act('reopen')}
                                >
                                    {t('exams.reopen')}
                                </Button>
                            )}
                        </div>
                    </header>

                    {cancelled && (
                        <p className={`${cardClass} text-sm`} role="status">
                            {t('exams.cancelledNote')}{' '}
                            <bdi>{exam.cancelReason}</bdi>
                        </p>
                    )}

                    <div
                        role="tablist"
                        className="flex w-full flex-wrap gap-1 rounded-xl border border-border bg-card p-1 sm:w-fit"
                    >
                        {tabs.map((item) => (
                            <button
                                key={item}
                                type="button"
                                role="tab"
                                aria-selected={tab === item}
                                onClick={() => setTab(item)}
                                className={`flex-1 rounded-lg px-4 py-2 text-sm font-semibold whitespace-nowrap ${tab === item ? 'bg-brand text-white' : 'hover:bg-muted'}`}
                            >
                                {t(`exams.tab.${item}` as TranslationKey)}
                            </button>
                        ))}
                    </div>

                    {/* Kept mounted so that unsaved marks survive a tab change. */}
                    <div className={tab === 'marks' ? '' : 'hidden'}>
                        <MarksTab
                            url={`${url}/marks`}
                            papers={papers}
                            students={students}
                            editable={can.enterMarks}
                            published={published}
                        />
                    </div>

                    {tab === 'dateSheet' && (
                        <DateSheetTab
                            key={JSON.stringify(papers)}
                            url={`${url}/date-sheet`}
                            papers={papers}
                            subjects={subjects}
                            editable={can.edit && exam.status === 'draft'}
                            canAnnounce={can.edit && !cancelled}
                            announced={exam.announced}
                        />
                    )}

                    {tab === 'results' && (
                        <section className={`${cardClass} grid gap-4`}>
                            {!published && readiness && !cancelled && (
                                <>
                                    <p className="font-semibold">
                                        {t('exams.ready', {
                                            n: readiness.complete,
                                            total: readiness.students,
                                        })}
                                    </p>
                                    {readiness.incomplete.length > 0 && (
                                        <Missing
                                            title={t('exams.incomplete', {
                                                n: readiness.incomplete.length,
                                            })}
                                            lines={readiness.incomplete.map(
                                                (item) =>
                                                    `${item.name}: ${item.missing.join(', ')}`,
                                            )}
                                        />
                                    )}
                                    {readiness.without_marks.length > 0 && (
                                        <Missing
                                            title={t('exams.withoutMarks', {
                                                n: readiness.without_marks
                                                    .length,
                                            })}
                                            lines={readiness.without_marks.map(
                                                (item) => item.name,
                                            )}
                                        />
                                    )}
                                    <InputError message={errors.exam} />
                                    <Button
                                        className="w-fit"
                                        disabled={blocked || processing}
                                        onClick={publish}
                                    >
                                        {t('exams.publish')}
                                    </Button>
                                </>
                            )}
                            {!published && !readiness && (
                                <p className="text-sm text-muted-foreground">
                                    {t('exams.notPublished')}
                                </p>
                            )}
                            {published && (
                                <>
                                    <div className="flex flex-wrap gap-2">
                                        {admin && ranked.length > 0 && (
                                            <Button asChild size="sm">
                                                <a
                                                    href={`${url}/result-cards/print`}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    <Printer className="size-4" />
                                                    {t('exams.printAll')}
                                                </a>
                                            </Button>
                                        )}
                                        {can.edit && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    setAsking('unpublish')
                                                }
                                            >
                                                {t('exams.unpublish')}
                                            </Button>
                                        )}
                                    </div>
                                    <ul className="divide-y divide-border">
                                        {ranked.map((student) => (
                                            <li
                                                key={student.id}
                                                className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2 text-sm"
                                            >
                                                <span
                                                    className="w-8 font-bold"
                                                    title={t('exams.position')}
                                                >
                                                    {student.summary?.position}
                                                </span>
                                                <span className="min-w-40 flex-1 font-medium">
                                                    <bdi>{student.name}</bdi>
                                                </span>
                                                <span dir="ltr">
                                                    {student.summary?.obtained}/
                                                    {student.summary?.total}
                                                </span>
                                                <span>
                                                    {
                                                        student.summary
                                                            ?.percentage
                                                    }
                                                    %
                                                </span>
                                                <bdi className="font-semibold">
                                                    {student.summary?.grade}
                                                </bdi>
                                                <span
                                                    className={
                                                        student.summary?.passed
                                                            ? ''
                                                            : 'font-semibold text-destructive'
                                                    }
                                                >
                                                    {student.summary?.passed
                                                        ? t('exams.pass')
                                                        : t('exams.fail')}
                                                </span>
                                                {admin && (
                                                    <a
                                                        className="font-semibold text-brand underline"
                                                        href={`/admin/documents/result-cards/${exam.id}/${student.id}/print`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    >
                                                        {t('exams.card')}
                                                    </a>
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                </>
                            )}
                        </section>
                    )}

                    {tab === 'history' && (
                        <section className={cardClass}>
                            {history.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('exams.historyEmpty')}
                                </p>
                            ) : (
                                <ul className="divide-y divide-border">
                                    {history.map((entry) => (
                                        <li
                                            key={entry.id}
                                            className="py-2 text-sm"
                                        >
                                            <p className="font-semibold">
                                                {t(
                                                    `exams.history.${entry.action}` as TranslationKey,
                                                )}
                                                {entry.student && (
                                                    <>
                                                        {': '}
                                                        <bdi>
                                                            {entry.student},{' '}
                                                            {entry.subject}
                                                        </bdi>{' '}
                                                        <span dir="ltr">
                                                            ({entry.old ?? '—'}{' '}
                                                            → {entry.new ?? '—'}
                                                            )
                                                        </span>
                                                    </>
                                                )}
                                            </p>
                                            <p className="text-muted-foreground">
                                                <bdi>{entry.by ?? '—'}</bdi> ·{' '}
                                                {formatDate(entry.at, locale)}
                                                {entry.reason && (
                                                    <>
                                                        {' · '}
                                                        <bdi>
                                                            {entry.reason}
                                                        </bdi>
                                                    </>
                                                )}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    )}
                </div>
            </main>

            {asking && (
                <ReasonDialog
                    open
                    title={
                        asking === 'cancel'
                            ? t('exams.cancelExam')
                            : t('exams.unpublish')
                    }
                    description={
                        asking === 'cancel'
                            ? t('exams.cancelHint')
                            : t('exams.unpublishHint')
                    }
                    confirmLabel={
                        asking === 'cancel'
                            ? t('exams.cancelExam')
                            : t('exams.unpublish')
                    }
                    error={errors.reason}
                    processing={processing}
                    onClose={() => setAsking(null)}
                    onConfirm={(reason) => act(asking, { reason })}
                />
            )}
        </>
    );
}

function Missing({ title, lines }: { title: string; lines: string[] }) {
    return (
        <details className="rounded-xl border border-border p-3" open>
            <summary className="cursor-pointer text-sm font-semibold">
                {title}
            </summary>
            <ul className="mt-2 max-h-48 overflow-y-auto text-sm text-muted-foreground">
                {lines.map((line, index) => (
                    <li key={index}>
                        <bdi>{line}</bdi>
                    </li>
                ))}
            </ul>
        </details>
    );
}
