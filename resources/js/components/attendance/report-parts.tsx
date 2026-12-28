import { Download, FileText, MessageCircle } from 'lucide-react';
import { useAttendanceWords } from '@/components/attendance/shared';
import type { Status } from '@/components/attendance/types';
import { Table } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export type Counted = {
    counts: Partial<Record<Status, number>>;
    marked: number;
    rate: number | null;
};

const USUAL = ['present', 'late', 'absent', 'leave'] as const;
const RARE = ['half_day', 'excused'] as const;

/** One line for each session, section or month, with its numbers. */
export function CountTable({
    label,
    first,
    rows,
}: {
    label: string;
    /** What stands in the first column. */
    first: string;
    rows: (Counted & { name: string })[];
}) {
    const { n, t } = useI18n();
    const words = useAttendanceWords();
    const shown: Status[] = [
        ...USUAL,
        ...RARE.filter((status) =>
            rows.some((row) => (row.counts[status] ?? 0) > 0),
        ),
    ];

    return (
        <Table
            label={label}
            rows={rows.map((row) => ({ ...row, id: row.name }))}
            columns={[
                {
                    label: first,
                    main: true,
                    cell: (row) => (
                        <bdi className="font-medium">{row.name}</bdi>
                    ),
                },
                ...shown.map((status) => ({
                    label: words.status(status),
                    amount: true,
                    cell: (row: Counted) => (
                        <span className="tabular-nums">
                            {n(row.counts[status] ?? 0)}
                        </span>
                    ),
                })),
                {
                    label: t('nav.attendance'),
                    amount: true,
                    cell: (row: Counted) => (
                        <span className="font-bold tabular-nums">
                            {words.percent(row.rate)}
                        </span>
                    ),
                },
            ]}
        />
    );
}

/** To paper, to a file, and to a chat the person chooses in WhatsApp. */
export function ReportButtons({
    print,
    pdf,
    share,
}: {
    print?: string;
    pdf: string;
    share: string | null;
}) {
    const { t } = useI18n();

    return (
        <>
            {print && (
                <Button asChild size="sm" variant="outline">
                    <a href={print} target="_blank" rel="noreferrer">
                        <FileText aria-hidden="true" />
                        {t('attendance.openToPrint')}
                    </a>
                </Button>
            )}
            <Button asChild size="sm" variant="outline">
                <a href={pdf}>
                    <Download aria-hidden="true" />
                    {t('attendance.downloadPdf')}
                </a>
            </Button>
            {share && (
                <Button
                    asChild
                    size="sm"
                    className="bg-emerald-700 text-white hover:bg-emerald-800"
                >
                    <a
                        href={`https://wa.me/?text=${encodeURIComponent(share)}`}
                        target="_blank"
                        rel="noopener noreferrer"
                        title={t('attendance.shareHint')}
                    >
                        <MessageCircle aria-hidden="true" />
                        {t('attendance.shareWhatsApp')}
                    </a>
                </Button>
            )}
        </>
    );
}
