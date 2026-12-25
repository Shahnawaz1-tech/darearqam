import { isolate } from '@/components/admissions/isolate';
import { formatDate } from '@/components/exams/shared';
import { Table, type Column } from '@/components/finance/shared';
import {
    Difference,
    Meter,
    StatusPill,
    Title,
    TopicName,
} from '@/components/miqdar/shared';
import type { TrackRow } from '@/components/miqdar/types';
import { placeName, useWords } from '@/components/miqdar/words';
import { useI18n } from '@/lib/i18n';

/** Where each class and subject stands. The name opens every topic and lesson of it. */
export function TrackTable({
    rows,
    base,
    label,
    by,
    dates = false,
}: {
    rows: TrackRow[];
    base: string;
    label: string;
    /** What the rows differ in: the subjects of a class, the classes of a subject, or both. */
    by: 'subject' | 'class' | 'both';
    /** Target and expected finish instead of the topics. */
    dates?: boolean;
}) {
    const { t, n, locale } = useI18n();
    const words = useWords();
    const name = (row: TrackRow) =>
        by === 'subject'
            ? row.subject
            : by === 'class'
              ? placeName(row)
              : `${placeName(row)} · ${row.subject}`;
    const columns: Column<TrackRow & { id: string }>[] = [
        {
            label: t(by === 'class' ? 'classwork.class' : 'miqdar.subject'),
            main: true,
            cell: (row) => (
                <span className="block min-w-32">
                    <Title
                        href={`${base}/progress/${row.assignment_id}${row.section_id ? `/${row.section_id}` : ''}`}
                    >
                        {name(row)}
                    </Title>
                    <span className="block text-xs font-normal text-muted-foreground">
                        {row.teachers.length > 0
                            ? row.teachers.map(isolate).join(', ')
                            : t('miqdar.noTeacher')}
                    </span>
                </span>
            ),
        },
        {
            label: t('miqdar.completed'),
            cell: (row) => (
                <Meter percent={row.percent} planned={row.planned_percent} />
            ),
        },
        ...(dates
            ? [
                  {
                      label: t('miqdar.difference'),
                      amount: true,
                      cell: (row: TrackRow) => (
                          <Difference value={row.difference} />
                      ),
                  },
                  {
                      label: t('miqdar.lateTopics'),
                      amount: true,
                      cell: (row: TrackRow) => n(row.topics.late),
                  },
                  {
                      label: t('miqdar.targetOn'),
                      cell: (row: TrackRow) =>
                          formatDate(row.target_on, locale),
                  },
                  {
                      label: t('miqdar.estimatedOn'),
                      cell: (row: TrackRow) =>
                          formatDate(row.estimated_on, locale),
                  },
              ]
            : [
                  {
                      label: t('miqdar.remaining'),
                      cell: (row: TrackRow) => (
                          <bdi>{words.totals(row.totals, 'remaining')}</bdi>
                      ),
                  },
                  {
                      label: t('miqdar.currentTopic'),
                      cell: (row: TrackRow) => (
                          <TopicName
                              topic={row.current ?? row.last_completed}
                          />
                      ),
                  },
                  {
                      label: t('miqdar.nextTopic'),
                      cell: (row: TrackRow) => <TopicName topic={row.next} />,
                  },
              ]),
        {
            label: t('miqdar.statusLabel'),
            cell: (row) => <StatusPill status={row.status} />,
        },
    ];

    return (
        <Table
            label={label}
            rows={rows.map((row) => ({ ...row, id: row.key }))}
            columns={columns}
        />
    );
}
