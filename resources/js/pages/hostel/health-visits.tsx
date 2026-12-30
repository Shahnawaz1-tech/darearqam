import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, HeartPulse } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { EmptyCard, Field, Pager, useSave, type Paginated } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { Panel, Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

const CATEGORIES = ['routine', 'illness', 'injury', 'other'] as const;
type Category = (typeof CATEGORIES)[number];
const labels = {
    routine: 'hostel.healthRoutine', illness: 'hostel.healthIllness',
    injury: 'hostel.healthInjury', other: 'hostel.healthOther',
} as const;

type Visit = {
    id: number;
    student: string | null;
    category: Category;
    visitedOn: string;
    followUpOn: string | null;
    completedOn: string | null;
    recordedBy: string;
    completedBy: string | null;
};
type Props = {
    hostel: { id: number; name: string };
    today: string;
    pending: boolean;
    residents: { id: number; name: string; number: string | null }[];
    visits: Paginated<Visit>;
};

export default function HealthVisits({ hostel, today, pending, residents, visits }: Props) {
    const { t } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const [student, setStudent] = useState('');
    const [day, setDay] = useState(today);
    const [category, setCategory] = useState<Category>('routine');
    const [followUp, setFollowUp] = useState('');
    const [confirm, setConfirm] = useState<number | null>(null);
    const { processing, options } = useSave();
    const path = `/hostel/${hostel.id}/health-visits`;

    function save(event: FormEvent) {
        event.preventDefault();
        if (processing) return;
        router.post(path, { student_id: student, visited_on: day, category, follow_up_on: followUp || null }, options(() => {
            setStudent('');
            setDay(today);
            setCategory('routine');
            setFollowUp('');
        }));
    }

    return (
        <AdminPageContent>
            <Head title={t('hostel.healthTitle')} />
            <Button asChild variant="ghost" className="w-fit">
                <Link href={`/hostel/${hostel.id}`}><ArrowLeft className="size-4 rtl:rotate-180" />{hostel.name}</Link>
            </Button>
            <AdminPageHeader title={t('hostel.healthTitle')} description={t('hostel.healthHint')} />
            <Panel title={t('hostel.healthRecord')}>
                <form onSubmit={save} className="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Field label={t('hostel.passStudent')} needed error={errors.student_id}>
                        <select className={inputClass} required value={student} onChange={(event) => setStudent(event.target.value)}>
                            <option value="">{t('hostel.passSelect')}</option>
                            {residents.map((resident) => <option key={resident.id} value={resident.id}>{resident.name}{resident.number ? ` · ${resident.number}` : ''}</option>)}
                        </select>
                    </Field>
                    <Field label={t('hostel.healthDate')} needed error={errors.visited_on}>
                        <input className={inputClass} type="date" required min="2000-01-01" max={today} value={day} onChange={(event) => setDay(event.target.value)} />
                    </Field>
                    <Field label={t('hostel.healthCategory')} needed error={errors.category}>
                        <select className={inputClass} value={category} onChange={(event) => setCategory(event.target.value as Category)}>
                            {CATEGORIES.map((value) => <option key={value} value={value}>{t(labels[value])}</option>)}
                        </select>
                    </Field>
                    <Field label={t('hostel.healthFollowUp')} error={errors.follow_up_on}>
                        <input className={inputClass} type="date" min={day} value={followUp} onChange={(event) => setFollowUp(event.target.value)} />
                    </Field>
                    <Button type="submit" disabled={processing || !student} className="w-full sm:w-fit"><HeartPulse className="size-4" />{t('hostel.healthRecord')}</Button>
                </form>
            </Panel>
            <Panel title={t('hostel.healthTitle')}>
                <div className="mb-4 flex flex-wrap gap-2">
                    <Button variant={pending ? 'outline' : 'secondary'} asChild><Link href={path}>{t('hostel.healthAll')}</Link></Button>
                    <Button variant={pending ? 'secondary' : 'outline'} asChild><Link href={`${path}?pending=1`}>{t('hostel.healthPending')}</Link></Button>
                </div>
                {visits.data.length === 0 ? <EmptyCard>{t('hostel.healthEmpty')}</EmptyCard> : (
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {visits.data.map((visit) => (
                            <li key={visit.id} className="min-w-0 rounded-xl border border-border bg-card p-4">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <h3 className="font-semibold break-words"><bdi>{visit.student ?? '—'}</bdi></h3>
                                    <Pill tone="info">{t(labels[visit.category])}</Pill>
                                </div>
                                <dl className="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                                    <div><dt className="text-xs text-muted-foreground">{t('hostel.healthDate')}</dt><dd><bdi>{visit.visitedOn}</bdi> · <bdi>{visit.recordedBy}</bdi></dd></div>
                                    {visit.followUpOn && <div><dt className="text-xs text-muted-foreground">{t('hostel.healthFollowUp')}</dt><dd><bdi>{visit.followUpOn}</bdi></dd></div>}
                                </dl>
                                {visit.completedOn && <p className="mt-3 text-sm text-muted-foreground">{t('hostel.healthCompleted')} · <bdi>{visit.completedOn}</bdi> · <bdi>{visit.completedBy}</bdi></p>}
                                {visit.followUpOn && !visit.completedOn && (confirm === visit.id ? (
                                    <div className="mt-4 flex flex-wrap gap-2">
                                        <Button disabled={processing} onClick={() => router.post(`${path}/${visit.id}/complete`, {}, options(() => setConfirm(null)))}>{t('hostel.healthComplete')}</Button>
                                        <Button variant="ghost" onClick={() => setConfirm(null)}>{t('hostel.passCancel')}</Button>
                                    </div>
                                ) : <Button variant="outline" className="mt-4" onClick={() => setConfirm(visit.id)}>{t('hostel.healthComplete')}</Button>)}
                            </li>
                        ))}
                    </ul>
                )}
                <Pager links={visits.links} />
            </Panel>
        </AdminPageContent>
    );
}
