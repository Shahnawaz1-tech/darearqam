import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { EmptyCard, Field, formatDateTime, useSave } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

const PRAYERS = ['fajr', 'dhuhr', 'asr', 'maghrib', 'isha'] as const;
const STATUSES = ['present', 'absent', 'excused'] as const;
type Prayer = (typeof PRAYERS)[number];
type Status = (typeof STATUSES)[number];
type Row = {
    studentId: number;
    name: string | null;
    number: string | null;
    status: Status | null;
    by: string | null;
    changes: { status: Status; by: string; at: string }[];
};
type Props = {
    hostel: { id: number; name: string };
    day: string;
    today: string;
    prayer: Prayer;
    rows: Row[];
};

export default function PrayerAttendance({ hostel, day, today, prayer, rows }: Props) {
    const { t } = useI18n();
    const path = `/hostel/${hostel.id}/prayer-attendance`;
    function select(nextDay: string, nextPrayer: Prayer) {
        if (nextDay) router.get(path, { day: nextDay, prayer: nextPrayer }, { replace: true, preserveScroll: true });
    }

    return (
        <AdminPageContent>
            <Head title={t('hostel.prayerTitle')} />
            <Button asChild variant="ghost" className="w-fit">
                <Link href={`/hostel/${hostel.id}`}><ArrowLeft className="size-4 rtl:rotate-180" />{hostel.name}</Link>
            </Button>
            <AdminPageHeader title={t('hostel.prayerTitle')} description={t('hostel.prayerHint')} />
            <div className="grid gap-4 rounded-xl border border-border bg-card p-4 sm:grid-cols-2">
                <Field label={t('hostel.prayerDay')}>
                    <input className={inputClass} type="date" min="2000-01-01" max={today} value={day} onChange={(event) => select(event.target.value, prayer)} />
                </Field>
                <Field label={t('hostel.prayerName')}>
                    <select className={inputClass} value={prayer} onChange={(event) => select(day, event.target.value as Prayer)}>
                        {PRAYERS.map((value) => <option key={value} value={value}>{t(`hostel.${value}`)}</option>)}
                    </select>
                </Field>
            </div>
            {rows.length === 0 ? <EmptyCard>{t('hostel.prayerEmpty')}</EmptyCard> : (
                <Sheet key={`${day}-${prayer}`} path={path} day={day} prayer={prayer} rows={rows} />
            )}
        </AdminPageContent>
    );
}

function Sheet({ path, day, prayer, rows }: { path: string; day: string; prayer: Prayer; rows: Row[] }) {
    const { t, locale } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const { processing, options } = useSave();
    const [marks, setMarks] = useState<Record<number, Status | ''>>({});
    const changed = rows.filter((row) => marks[row.studentId] && marks[row.studentId] !== row.status);

    function save(event: FormEvent) {
        event.preventDefault();
        if (!changed.length || processing) return;
        router.post(path, { day, prayer, marks: changed.map((row) => ({ student_id: row.studentId, status: marks[row.studentId] })) },
            options(() => setMarks({})));
    }

    return (
        <form onSubmit={save} className="grid gap-4">
            <InputError message={errors.marks ?? Object.entries(errors).find(([key]) => key.startsWith('marks.'))?.[1]} />
            <ul className="grid gap-3 lg:grid-cols-2">
                {rows.map((row) => (
                    <li key={row.studentId} className="grid min-w-0 gap-3 rounded-xl border border-border bg-card p-4">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="min-w-0">
                                <h2 className="font-semibold break-words"><bdi>{row.name ?? '—'}</bdi></h2>
                                {row.number && <p className="text-xs text-muted-foreground"><bdi>{row.number}</bdi></p>}
                            </div>
                            <select aria-label={`${t('hostel.prayerName')}: ${row.name ?? ''}`} className={`${inputClass} w-auto max-w-full`}
                                value={marks[row.studentId] ?? row.status ?? ''}
                                onChange={(event) => setMarks((current) => ({ ...current, [row.studentId]: event.target.value as Status | '' }))}>
                                <option value="" disabled={row.status !== null}>{t('hostel.prayerUnmarked')}</option>
                                {STATUSES.map((status) => <option key={status} value={status}>
                                    {t(status === 'present' ? 'hostel.prayerPresent' : status === 'absent' ? 'hostel.prayerAbsent' : 'hostel.prayerExcused')}
                                </option>)}
                            </select>
                        </div>
                        {row.changes.length > 0 && <details className="text-sm text-muted-foreground">
                            <summary className="cursor-pointer">{t('hostel.prayerHistory')}</summary>
                            <ul className="mt-2 grid gap-1">
                                {row.changes.map((change, index) => <li key={index}>
                                    {t(change.status === 'present' ? 'hostel.prayerPresent' : change.status === 'absent' ? 'hostel.prayerAbsent' : 'hostel.prayerExcused')}
                                    {' · '}<bdi>{change.by}</bdi>{' · '}{formatDateTime(change.at, locale)}
                                </li>)}
                            </ul>
                        </details>}
                    </li>
                ))}
            </ul>
            <Button type="submit" disabled={processing || !changed.length} className="w-full sm:w-fit">{t('hostel.prayerSave')}</Button>
        </form>
    );
}
