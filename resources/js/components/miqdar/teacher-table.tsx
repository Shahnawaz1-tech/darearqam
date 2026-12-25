import { Link } from '@inertiajs/react';
import { linkClass } from '@/components/academics/shared';
import { Table } from '@/components/finance/shared';
import { Difference, Meter } from '@/components/miqdar/shared';
import type { TeacherRow } from '@/components/miqdar/types';
import { address } from '@/components/miqdar/words';
import { useI18n } from '@/lib/i18n';

/** How far each teacher's classes are, and the lessons recorded in the period. */
export function TeacherTable({
    rows,
    base,
    keep,
}: {
    rows: TeacherRow[];
    base: string;
    keep: Record<string, string>;
}) {
    const { t, n } = useI18n();

    return (
        <Table
            label={t('miqdar.byTeacher')}
            rows={rows.map((row) => ({ ...row, id: row.teacher_id }))}
            columns={[
                {
                    label: t('academics.teacher'),
                    main: true,
                    cell: (row) => (
                        <Link
                            href={address(`${base}/classes`, {
                                ...keep,
                                teacher: row.teacher_id,
                            })}
                            className={linkClass}
                        >
                            <bdi>{row.teacher}</bdi>
                        </Link>
                    ),
                },
                {
                    label: t('miqdar.classesAndSubjects'),
                    amount: true,
                    cell: (row) => n(row.classes),
                },
                {
                    label: t('miqdar.completed'),
                    cell: (row) => (
                        <Meter
                            percent={row.percent}
                            planned={row.planned_percent}
                        />
                    ),
                },
                {
                    label: t('miqdar.difference'),
                    amount: true,
                    cell: (row) => <Difference value={row.difference} />,
                },
                {
                    label: t('miqdar.behindCount'),
                    amount: true,
                    cell: (row) => n(row.statuses.behind),
                },
                {
                    label: t('miqdar.lessonsInPeriod'),
                    amount: true,
                    cell: (row) => n(row.lessons),
                },
                {
                    label: t('miqdar.periods'),
                    amount: true,
                    cell: (row) => n(row.periods),
                },
            ]}
        />
    );
}
