import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, DoorOpen } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { EmptyCard, Field, Pager, useSave, type Paginated } from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import InputError from '@/components/input-error';
import { Panel, Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/components/classwork/shared';
import { useI18n } from '@/lib/i18n';

type Pass = {
    id: number;
    student: string | null;
    issuedAt: string;
    expectedOn: string;
    reason: string;
    returnedAt: string | null;
    issuedBy: string;
    returnedBy: string | null;
};

type Props = {
    hostel: { id: number; name: string };
    today: string;
    onlyOpen: boolean;
    residents: { id: number; name: string; number: string | null; out: boolean }[];
    passes: Paginated<Pass>;
};

export default function GatePasses({ hostel, today, onlyOpen, residents, passes }: Props) {
    const { t, locale } = useI18n();
    const errors = usePage().props.errors as Record<string, string>;
    const [student, setStudent] = useState('');
    const [expected, setExpected] = useState(today);
    const [reason, setReason] = useState('');
    const [confirm, setConfirm] = useState<number | null>(null);
    const { processing, options } = useSave();
    const path = `/hostel/${hostel.id}/gate-passes`;

    function issue(event: FormEvent) {
        event.preventDefault();
        if (processing) return;
        router.post(path, { student_id: student, expected_on: expected, reason }, options(() => {
            setStudent('');
            setReason('');
            setExpected(today);
        }));
    }

    return (
        <AdminPageContent>
            <Head title={t('hostel.gatePasses')} />
            <Button asChild variant="ghost" className="w-fit">
                <Link href={`/hostel/${hostel.id}`}><ArrowLeft className="size-4 rtl:rotate-180" />{hostel.name}</Link>
            </Button>
            <AdminPageHeader title={t('hostel.gatePasses')} description={t('hostel.gateHint')} />
            <Panel title={t('hostel.issuePass')}>
                <form onSubmit={issue} className="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Field label={t('hostel.passStudent')} needed error={errors.student_id}>
                        <select className={inputClass} required value={student} onChange={(event) => setStudent(event.target.value)}>
                            <option value="">{t('hostel.passSelect')}</option>
                            {residents.filter((resident) => !resident.out).map((resident) => (
                                <option key={resident.id} value={resident.id}>{resident.name}{resident.number ? ` · ${resident.number}` : ''}</option>
                            ))}
                        </select>
                    </Field>
                    <Field label={t('hostel.expectedOn')} needed error={errors.expected_on}>
                        <input className={inputClass} type="date" required min={today} value={expected} onChange={(event) => setExpected(event.target.value)} />
                    </Field>
                    <Field label={t('hostel.passReason')} needed error={errors.reason}>
                        <input className={inputClass} required maxLength={255} value={reason} onChange={(event) => setReason(event.target.value)} />
                    </Field>
                    <Button type="submit" disabled={processing || !student} className="w-full sm:w-fit">
                        <DoorOpen className="size-4" />{t('hostel.issuePass')}
                    </Button>
                </form>
            </Panel>
            <Panel title={t('hostel.gatePasses')}>
                <div className="mb-4 flex flex-wrap gap-2">
                    <Button variant={onlyOpen ? 'outline' : 'secondary'} asChild><Link href={path}>{t('hostel.passAll')}</Link></Button>
                    <Button variant={onlyOpen ? 'secondary' : 'outline'} asChild><Link href={`${path}?open=1`}>{t('hostel.passOpen')}</Link></Button>
                </div>
                {passes.data.length === 0 ? <EmptyCard>{t('hostel.passEmpty')}</EmptyCard> : (
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {passes.data.map((pass) => (
                            <li key={pass.id} className="min-w-0 rounded-xl border border-border bg-card p-4">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <h3 className="font-semibold break-words"><bdi>{pass.student ?? '—'}</bdi></h3>
                                    <Pill tone={pass.returnedAt ? 'quiet' : 'info'}>{t(pass.returnedAt ? 'hostel.passReturned' : 'hostel.passOpen')}</Pill>
                                </div>
                                <p className="mt-2 text-sm break-words">{pass.reason}</p>
                                <dl className="mt-3 grid gap-2 text-sm">
                                    <div><dt className="text-xs text-muted-foreground">{t('hostel.expectedOn')}</dt><dd>{pass.expectedOn}</dd></div>
                                    <div><dt className="text-xs text-muted-foreground">{t('hostel.issuePass')}</dt><dd>{formatDateTime(pass.issuedAt, locale)} · <bdi>{pass.issuedBy}</bdi></dd></div>
                                    {pass.returnedAt && <div><dt className="text-xs text-muted-foreground">{t('hostel.passReturned')}</dt><dd>{formatDateTime(pass.returnedAt, locale)} · <bdi>{pass.returnedBy}</bdi></dd></div>}
                                </dl>
                                {!pass.returnedAt && (confirm === pass.id ? (
                                    <div className="mt-4 flex flex-wrap gap-2">
                                        <Button disabled={processing} onClick={() => router.post(`${path}/${pass.id}/return`, {}, options(() => setConfirm(null)))}>{t('hostel.passConfirm')}</Button>
                                        <Button variant="ghost" onClick={() => setConfirm(null)}>{t('hostel.passCancel')}</Button>
                                    </div>
                                ) : <Button variant="outline" className="mt-4" onClick={() => setConfirm(pass.id)}>{t('hostel.passReturn')}</Button>)}
                                <InputError message={errors.message} />
                            </li>
                        ))}
                    </ul>
                )}
                <Pager links={passes.links} />
            </Panel>
        </AdminPageContent>
    );
}
