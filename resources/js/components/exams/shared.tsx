import type { TranslationKey } from '@/lib/i18n';
import { useI18n } from '@/lib/i18n';

export type ExamStatus = 'draft' | 'published' | 'cancelled';

export type ExamHeader = {
    id: number;
    title: string;
    type: string;
    classId: number;
    className: string | null;
    examDate: string | null;
    academicYear: string | null;
    hall: string | null;
    status: ExamStatus;
};

export type Paper = {
    id: number | null;
    subject_id: number;
    name: string;
    total_marks: number;
    passing_marks: number;
    date: string | null;
    time: string | null;
    ends_at: string | null;
    hall: string | null;
};

export type Mark = { marks: number | null; absent: boolean };

export type Summary = {
    obtained: number;
    total: number;
    percentage: number;
    grade: string | null;
    passed: boolean;
    position: number | null;
};

export type ExamStudent = {
    id: number;
    name: string;
    father: string | null;
    number: string | null;
    marks: Record<string, Mark>;
    /** Subjects that only other sections learn. */
    skips: number[];
    summary: Summary | null;
};

/** Whether this student writes the paper. */
export const writesPaper = (student: Pick<ExamStudent, 'skips'>, id: number) =>
    !student.skips.includes(id);

export type Rules = {
    grades: { name: string; min: number }[];
    pass_percentage: number;
    position_basis: 'class' | 'section';
};

/** Counted by the server, for the students this user may see. */
export type Progress = {
    papers: number;
    students: number;
    entered: number;
    expected: number;
    complete: boolean;
    firstDate: string | null;
    lastDate: string | null;
    results: number | null;
    passed: number | null;
};

export const inputClass =
    'h-10 w-full rounded-lg border border-input bg-background px-3 text-sm text-foreground outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/40 disabled:opacity-60 aria-invalid:border-destructive';

export const cardClass = 'rounded-2xl border border-border bg-card p-4 sm:p-5';

export function formatDate(value: string | null, locale: string): string {
    if (!value) return '—';

    return new Intl.DateTimeFormat(locale === 'en' ? 'en-PK' : `${locale}-PK`, {
        dateStyle: 'medium',
        numberingSystem: 'latn',
    }).format(new Date(value.length === 10 ? `${value}T00:00:00` : value));
}

/** "Mon, 4 Jan": enough for a date sheet, where the year is known. */
export function formatDay(value: string, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'en' ? 'en-PK' : `${locale}-PK`, {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        numberingSystem: 'latn',
        calendar: 'gregory',
    }).format(new Date(`${value}T00:00:00`));
}

/** The grade the madrasa's own rules give to a percentage. */
export function gradeFor(percentage: number, rules: Rules): string {
    return (
        rules.grades.find((grade) => percentage >= grade.min)?.name ??
        rules.grades.at(-1)?.name ??
        ''
    );
}

export function percent(part: number, whole: number): number {
    return whole === 0 ? 0 : Math.round((part / whole) * 1000) / 10;
}

export function formatDateTime(value: string | number, locale: string): string {
    return new Intl.DateTimeFormat(locale === 'en' ? 'en-PK' : `${locale}-PK`, {
        dateStyle: 'medium',
        timeStyle: 'short',
        numberingSystem: 'latn',
    }).format(new Date(value));
}

export function typeKey(type: string): TranslationKey {
    return `exams.type.${type}` as TranslationKey;
}

export type Stage = 'planned' | 'marking' | 'ready' | 'published' | 'cancelled';

/** Where an exam stands, worked out from its marks and not typed by anyone. */
export function stageOf(
    status: ExamStatus,
    progress: { entered: number; complete: boolean },
): Stage {
    if (status !== 'draft') return status;
    if (progress.entered === 0) return 'planned';

    return progress.complete ? 'ready' : 'marking';
}

export function StagePill({ stage }: { stage: Stage }) {
    const { t } = useI18n();
    const tone = {
        planned: 'bg-info-soft text-info-ink',
        marking: 'bg-warning-soft text-warning-ink',
        ready: 'bg-iris-soft text-iris-ink',
        published: 'bg-success-soft text-success-ink',
        cancelled: 'bg-danger-soft text-danger-ink',
    }[stage];

    return (
        <span
            className={`inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap ${tone}`}
        >
            <span
                aria-hidden="true"
                className="size-1.5 rounded-full bg-current"
            />
            {t(`exams.stage.${stage}`)}
        </span>
    );
}

/** A thin bar. The words beside it say the same, so it is hidden from readers. */
export function Bar({
    value,
    tone = 'brand',
}: {
    value: number;
    tone?: 'brand' | 'good' | 'bad';
}) {
    const color = {
        brand: 'bg-brand',
        good: 'bg-success-ink',
        bad: 'bg-danger-ink',
    }[tone];

    return (
        <span
            aria-hidden="true"
            className="block h-1.5 w-full overflow-hidden rounded-full bg-subtle"
        >
            <span
                className={`block h-full rounded-full transition-[width] duration-300 ${color}`}
                style={{ width: `${Math.max(0, Math.min(100, value))}%` }}
            />
        </span>
    );
}
