import { Pill } from '@/components/finance/shared';
import { useI18n } from '@/lib/i18n';

export type WifaqResult = {
    id: number;
    year: number;
    /** The darja and the result word arrive already translated. */
    level: string;
    rollNumber: string | null;
    outcome: string;
    passed: boolean;
    obtained: number | null;
    total: number | null;
    grade: string | null;
};

/** Published Wifaq results, for the student and parent pages. */
export function WifaqResultList({ results }: { results: WifaqResult[] }) {
    const { t } = useI18n();

    return (
        <ul className="divide-y divide-border">
            {results.map((result) => (
                <li key={result.id} className="py-3 text-sm first:pt-0">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="font-medium">
                            <bdi>{result.level}</bdi>
                            {' · '}
                            <bdi>{result.year}</bdi>
                        </p>
                        <Pill tone={result.passed ? 'good' : 'wait'}>
                            {result.outcome}
                        </Pill>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {result.rollNumber && (
                            <>
                                {t('wifaq.rollNumber')}:{' '}
                                <bdi>{result.rollNumber}</bdi>
                            </>
                        )}
                        {result.obtained !== null && (
                            <>
                                {' · '}
                                <bdi dir="ltr">
                                    {result.obtained} / {result.total ?? '—'}
                                </bdi>
                            </>
                        )}
                        {result.grade && (
                            <>
                                {' · '}
                                <bdi>{result.grade}</bdi>
                            </>
                        )}
                    </p>
                </li>
            ))}
        </ul>
    );
}
