import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, UserRoundCheck } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { EmptyCard, Field, formatDateTime, Pager, useSave, type Paginated } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { Panel, Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

type Visit = {
    id: number;
    visitor: string;
    relationship: string;
    student: string | null;
    arrivedAt: string;
    departedAt: string | null;
    recordedBy: string;
    departureBy: string | null;
};

type Props = {
    hostel: { id: number; name: string };
    present: boolean;
    residents: { id: number; name: string; number: string | null }[];
    visits: Paginated<Visit>;
};

export default function Visits({ hostel, present, residents, visits }: Props) {
    const { t, locale } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const [student, setStudent] = useState('');
    const [visitor, setVisitor] = useState('');
    const [relationship, setRelationship] = useState('');
    const [confirm, setConfirm] = useState<number | null>(null);
    const { processing, options } = useSave();
    const path = `/hostel/${hostel.id}/visits`;

    function arrive(event: FormEvent) {
        event.preventDefault();
        if (processing) return;
        router.post(path, { student_id: student, visitor_name: visitor, relationship }, options(() => {
            setStudent('');
            setVisitor('');
            setRelationship('');
        }));
    }

    return (
        <AdminPageContent>
            <Head title={t('hostel.visits')} />
            <Button asChild variant="ghost" className="w-fit">
                <Link href={`/hostel/${hostel.id}`}><ArrowLeft className="size-4 rtl:rotate-180" />{hostel.name}</Link>
            </Button>
            <AdminPageHeader title={t('hostel.visits')} description={t('hostel.visitHint')} />
            <Panel title={t('hostel.arrival')}>
                <form onSubmit={arrive} className="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Field label={t('hostel.visitorName')} needed error={errors.visitor_name}>
                        <input className={inputClass} required maxLength={100} value={visitor} onChange={(event) => setVisitor(event.target.value)} />
                    </Field>
                    <Field label={t('hostel.passStudent')} needed error={errors.student_id}>
                        <select className={inputClass} required value={student} onChange={(event) => setStudent(event.target.value)}>
                            <option value="">{t('hostel.passSelect')}</option>
                            {residents.map((resident) => <option key={resident.id} value={resident.id}>{resident.name}{resident.number ? ` · ${resident.number}` : ''}</option>)}
                        </select>
                    </Field>
                    <Field label={t('hostel.visitRelationship')} needed error={errors.relationship}>
                        <input className={inputClass} required maxLength={80} value={relationship} onChange={(event) => setRelationship(event.target.value)} />
                    </Field>
                    <Button type="submit" disabled={processing || !student} className="w-full sm:w-fit">
                        <UserRoundCheck className="size-4" />{t('hostel.arrival')}
                    </Button>
                </form>
            </Panel>
            <Panel title={t('hostel.visits')}>
                <div className="mb-4 flex flex-wrap gap-2">
                    <Button variant={present ? 'outline' : 'secondary'} asChild><Link href={path}>{t('hostel.allVisits')}</Link></Button>
                    <Button variant={present ? 'secondary' : 'outline'} asChild><Link href={`${path}?present=1`}>{t('hostel.presentVisitors')}</Link></Button>
                </div>
                {visits.data.length === 0 ? <EmptyCard>{t('hostel.noVisits')}</EmptyCard> : (
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {visits.data.map((visit) => (
                            <li key={visit.id} className="min-w-0 rounded-xl border border-border bg-card p-4">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <h3 className="font-semibold break-words"><bdi>{visit.visitor}</bdi></h3>
                                    <Pill tone={visit.departedAt ? 'quiet' : 'info'}>{t(visit.departedAt ? 'hostel.visitEnded' : 'hostel.visiting')}</Pill>
                                </div>
                                <p className="mt-2 text-sm break-words"><bdi>{visit.relationship}</bdi> · <bdi>{visit.student ?? '—'}</bdi></p>
                                <dl className="mt-3 grid gap-2 text-sm">
                                    <div><dt className="text-xs text-muted-foreground">{t('hostel.arrival')}</dt><dd>{formatDateTime(visit.arrivedAt, locale)} · <bdi>{visit.recordedBy}</bdi></dd></div>
                                    {visit.departedAt && <div><dt className="text-xs text-muted-foreground">{t('hostel.departure')}</dt><dd>{formatDateTime(visit.departedAt, locale)} · <bdi>{visit.departureBy}</bdi></dd></div>}
                                </dl>
                                {!visit.departedAt && (confirm === visit.id ? (
                                    <div className="mt-4 flex flex-wrap gap-2">
                                        <Button disabled={processing} onClick={() => router.post(`${path}/${visit.id}/depart`, {}, options(() => setConfirm(null)))}>{t('hostel.confirmDeparture')}</Button>
                                        <Button variant="ghost" onClick={() => setConfirm(null)}>{t('hostel.passCancel')}</Button>
                                    </div>
                                ) : <Button variant="outline" className="mt-4" onClick={() => setConfirm(visit.id)}>{t('hostel.departure')}</Button>)}
                            </li>
                        ))}
                    </ul>
                )}
                <Pager links={visits.links} />
            </Panel>
        </AdminPageContent>
    );
}
