import { Head, Link, router } from '@inertiajs/react';
import { BarChart3, Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    OnlineSwitch,
    type Online,
} from '@/components/admissions/online-switch';
import {
    STATUSES,
    StatusBadge,
    type ApplicationStatus,
} from '@/components/admissions/status-badge';
import type { ApplicationRow } from '@/components/admissions/types';
import {
    EmptyCard,
    Pager,
    formatDateTime,
    type Option,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { create, index, show } from '@/routes/admin/admission-applications';
import { dashboard as admissionDashboard } from '@/routes/admin/admissions';
import { isolate } from '@/components/admissions/isolate';

type Filters = {
    search: string;
    status: string;
    channel: string;
    department_id: string;
    branch_id: string;
    academic_session_id: string;
    from: string;
    to: string;
};
type Props = {
    applications: Paginated<ApplicationRow>;
    counts: Partial<Record<ApplicationStatus, number>>;
    filters: Filters;
    departments: Option[];
    branches: Option[];
    sessions: Option[];
    online: Online | null;
};

const NO_FILTERS: Filters = {
    search: '',
    status: '',
    channel: '',
    department_id: '',
    branch_id: '',
    academic_session_id: '',
    from: '',
    to: '',
};

export default function AdmissionApplications({
    applications,
    counts,
    filters,
    departments,
    branches,
    sessions,
    online,
}: Props) {
    const { t, locale } = useI18n();
    const [draft, setDraft] = useState(filters);
    const total = Object.values(counts).reduce(
        (sum, count) => sum + Number(count),
        0,
    );
    const filtered = Object.values(filters).some(Boolean);
    // The dashboard links here with several statuses at once.
    const chosen: string[] = filters.status.split(',');

    function apply(next: Filters) {
        setDraft(next);
        router.get(
            index.url(),
            Object.fromEntries(
                Object.entries(next).filter(([, value]) => value !== ''),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    const select = (
        key: 'department_id' | 'branch_id' | 'academic_session_id' | 'channel',
        label: string,
        items: { id: number | string; name: string }[],
    ) => (
        <label className="text-sm font-medium">
            <span className="mb-1 block">{label}</span>
            <select
                className={inputClass}
                value={draft[key]}
                onChange={(event) =>
                    apply({ ...draft, [key]: event.target.value })
                }
            >
                <option value="">{t('applications.all')}</option>
                {items.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </select>
        </label>
    );

    return (
        <AdminPageContent>
            <Head title={t('applications.heading')} />
            <AdminPageHeader
                title={t('applications.heading')}
                description={t('applications.description')}
                actions={
                    <>
                        <Button asChild variant="outline">
                            <Link href={admissionDashboard.url()}>
                                <BarChart3
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                {t('nav.admissionDashboard')}
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href={create.url()}>
                                <Plus className="size-4" aria-hidden="true" />
                                {t('applications.new')}
                            </Link>
                        </Button>
                    </>
                }
            />
            {online && <OnlineSwitch online={online} />}
            <nav
                aria-label={t('applications.status')}
                className="flex flex-wrap gap-2"
            >
                {[
                    '' as const,
                    // The usual ones always; the rest when there are any.
                    ...STATUSES.filter(
                        (status) =>
                            ['pending', 'under_review', 'approved'].includes(
                                status,
                            ) ||
                            (counts[status] ?? 0) > 0 ||
                            chosen.includes(status),
                    ),
                ].map((status) => (
                    <Button
                        key={status}
                        size="sm"
                        variant={
                            chosen.includes(status) ? 'default' : 'outline'
                        }
                        aria-pressed={chosen.includes(status)}
                        onClick={() => apply({ ...draft, status })}
                    >
                        {status === ''
                            ? t('applications.all')
                            : t(`applications.status.${status}`)}{' '}
                        <span className="tabular-nums">
                            {status === '' ? total : (counts[status] ?? 0)}
                        </span>
                    </Button>
                ))}
            </nav>
            <form
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    apply(draft);
                }}
                className={`${cardClass} grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4`}
            >
                <label className="text-sm font-medium">
                    <span className="mb-1 block">
                        {t('applications.search')}
                    </span>
                    <input
                        type="search"
                        maxLength={150}
                        className={inputClass}
                        value={draft.search}
                        onChange={(event) =>
                            setDraft({ ...draft, search: event.target.value })
                        }
                    />
                </label>
                {departments.length > 0 &&
                    select(
                        'department_id',
                        t('apply.department_id'),
                        departments,
                    )}
                {branches.length > 1 &&
                    select('branch_id', t('apply.branch_id'), branches)}
                {sessions.length > 1 &&
                    select(
                        'academic_session_id',
                        t('applications.session'),
                        sessions,
                    )}
                {select('channel', t('applications.channel'), [
                    { id: 'online', name: t('applications.channel.online') },
                    { id: 'office', name: t('applications.channel.office') },
                ])}
                {(['from', 'to'] as const).map((key) => (
                    <label key={key} className="text-sm font-medium">
                        <span className="mb-1 block">
                            {t(
                                key === 'from'
                                    ? 'applications.dateFrom'
                                    : 'applications.dateTo',
                            )}
                        </span>
                        <input
                            type="date"
                            className={inputClass}
                            min={key === 'to' ? draft.from : undefined}
                            max={key === 'from' ? draft.to : undefined}
                            value={draft[key]}
                            onChange={(event) =>
                                setDraft({
                                    ...draft,
                                    [key]: event.target.value,
                                })
                            }
                        />
                    </label>
                ))}
                <div className="flex flex-wrap gap-2">
                    <Button type="submit">{t('applications.apply')}</Button>
                    {filtered && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => apply(NO_FILTERS)}
                        >
                            {t('applications.reset')}
                        </Button>
                    )}
                </div>
            </form>
            {applications.data.length === 0 ? (
                <EmptyCard>
                    {t(
                        filtered
                            ? 'applications.empty'
                            : 'applications.noneYet',
                    )}
                </EmptyCard>
            ) : (
                <ul className="grid gap-3 lg:grid-cols-2">
                    {applications.data.map((application) => (
                        <li
                            key={application.id}
                            className={`${cardClass} flex min-w-0 flex-col gap-3`}
                        >
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <h2 className="font-semibold break-words">
                                        <bdi>
                                            {application.student ??
                                                t('applications.noName')}
                                        </bdi>
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        {t('applications.father')}:{' '}
                                        <bdi>{application.father ?? '—'}</bdi>
                                    </p>
                                </div>
                                <StatusBadge status={application.status} />
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {[
                                    application.department,
                                    application.branch,
                                    t(
                                        `applications.channel.${application.channel}`,
                                    ),
                                    application.sent_at &&
                                        formatDateTime(
                                            application.sent_at,
                                            locale,
                                        ),
                                ]
                                    .filter(Boolean)
                                    .map(isolate)
                                    .join(' · ')}
                            </p>
                            <div className="mt-auto flex flex-wrap items-center justify-between gap-2">
                                <bdi dir="ltr" className="font-mono text-sm">
                                    {application.number ?? '—'}
                                </bdi>
                                <Button asChild size="sm" variant="outline">
                                    <Link href={show.url(application.id)}>
                                        {t('applications.view')}
                                    </Link>
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <Pager links={applications.links} />
        </AdminPageContent>
    );
}
