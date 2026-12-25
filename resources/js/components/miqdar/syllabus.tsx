import { Pill } from '@/components/finance/shared';
import { useI18n, type TranslationKey } from '@/lib/i18n';

export type SyllabusStatus = 'draft' | 'published' | 'archived';
export type SyllabusSummary = {
    id: number;
    title: string;
    program: string;
    program_name: string | null;
    status: SyllabusStatus;
    is_template: boolean;
    session: string | null;
    department: string | null;
    branch: string | null;
    version: number | null;
    starts_on: string | null;
    target_on: string | null;
};

export const MEASURES = [
    'lesson',
    'chapter',
    'page',
    'topic',
    'surah',
    'ayat',
    'para',
    'custom',
] as const;

/** The madrasa's own name for a program, or the name of the built-in one. */
export function useProgramName() {
    const { t } = useI18n();

    return (program: string, own?: string | null) =>
        own ?? t(`miqdar.program.${program}` as TranslationKey);
}

export function SyllabusPill({
    status,
}: {
    status: SyllabusStatus | 'superseded';
}) {
    const { t } = useI18n();
    const tone = {
        draft: 'wait',
        published: 'good',
        archived: 'quiet',
        superseded: 'quiet',
    } as const;

    return (
        <Pill tone={tone[status]}>{t(`miqdar.syllabusStatus.${status}`)}</Pill>
    );
}
