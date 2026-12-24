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
    number: string | null;
    marks: Record<string, Mark>;
    summary: Summary | null;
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

export function StatusBadge({ status }: { status: ExamStatus }) {
    const { t } = useI18n();
    const tone = {
        draft: 'bg-muted text-muted-foreground',
        published: 'bg-brand text-white',
        cancelled: 'bg-destructive text-white',
    }[status];

    return (
        <span
            className={`rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${tone}`}
        >
            {t(`exams.status.${status}` as TranslationKey)}
        </span>
    );
}
