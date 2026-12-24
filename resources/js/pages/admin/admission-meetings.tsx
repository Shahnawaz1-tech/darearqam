import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { AdminPageContent } from '@/components/admin/admin-page-content';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    MeetingStatus,
    Result,
    useMeetingLine,
} from '@/components/admissions/meetings';
import { ResultDialog } from '@/components/admissions/result-dialog';
import type {
    Assessment,
    Interview,
    MeetingKind,
} from '@/components/admissions/types';
import { EmptyCard } from '@/components/classwork/shared';
import { cardClass } from '@/components/exams/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { isolate } from '@/components/admissions/isolate';

type Meeting = (Assessment | Interview) & {
    kind: MeetingKind;
    /** False once the application is decided: the result can be read, not changed. */
    open: boolean;
    number: string | null;
    student: string | null;
    father: string | null;
    age: number | null;
    department: string | null;
    hifz_status: string | null;
    current_para: number | null;
};

/** The admission tests and interviews given to the person who is signed in. */
export default function AdmissionMeetings({
    meetings,
    today,
}: {
    meetings: Meeting[];
    today: string;
}) {
    const { t } = useI18n();
    const line = useMeetingLine();
    const [entering, setEntering] = useState<Meeting | null>(null);
    const waiting = meetings.filter((item) => item.status === 'scheduled');
    const groups = [
        {
            title: t('meetings.today'),
            items: waiting.filter((item) => item.date === today),
        },
        {
            title: t('meetings.late'),
            items: waiting.filter((item) => item.date < today),
        },
        {
            title: t('meetings.later'),
            items: waiting.filter((item) => item.date > today),
        },
        {
            title: t('meetings.done'),
            items: meetings.filter((item) => item.status === 'completed'),
        },
    ].filter((group) => group.items.length > 0);

    return (
        <AdminPageContent>
            <Head title={t('nav.admissionMeetings')} />
            <AdminPageHeader
                title={t('nav.admissionMeetings')}
                description={t('meetings.description')}
            />
            {groups.length === 0 && <EmptyCard>{t('meetings.none')}</EmptyCard>}
            {groups.map((group) => (
                <section key={group.title}>
                    <h2 className="mb-2 font-semibold">{group.title}</h2>
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {group.items.map((item) => (
                            <li
                                key={`${item.kind}-${item.id}`}
                                className={`${cardClass} flex min-w-0 flex-col gap-2 text-sm`}
                            >
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <h3 className="text-base font-semibold break-words">
                                            <bdi>{item.student}</bdi>
                                        </h3>
                                        <p className="text-muted-foreground">
                                            {t('applications.father')}:{' '}
                                            <bdi>{item.father}</bdi>
                                        </p>
                                    </div>
                                    <MeetingStatus status={item.status} />
                                </div>
                                <p className="font-medium">
                                    {'name' in item
                                        ? item.name
                                        : t('applications.interview')}
                                </p>
                                <p>{line({ ...item, examiner: null })}</p>
                                <p className="text-muted-foreground">
                                    {[
                                        item.age !== null &&
                                            t('meetings.age', {
                                                years: item.age,
                                            }),
                                        item.department,
                                        item.hifz_status &&
                                            `${t('apply.hifz_status')}: ${t(`apply.hifz.${item.hifz_status}` as TranslationKey)}${item.current_para ? ` (${item.current_para})` : ''}`,
                                    ]
                                        .filter(Boolean)
                                        .map(isolate)
                                        .join(' · ')}
                                </p>
                                {item.status === 'completed' && (
                                    <Result item={item} />
                                )}
                                <div className="mt-auto flex flex-wrap items-center justify-between gap-2">
                                    <bdi dir="ltr" className="font-mono">
                                        {item.number}
                                    </bdi>
                                    {item.open && (
                                        <Button
                                            size="sm"
                                            variant={
                                                item.status === 'scheduled'
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            onClick={() => setEntering(item)}
                                        >
                                            {t(
                                                item.status === 'scheduled'
                                                    ? 'applications.enterResult'
                                                    : 'applications.changeResult',
                                            )}
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
            {entering && (
                <ResultDialog
                    kind={entering.kind}
                    meeting={entering}
                    onClose={() => setEntering(null)}
                />
            )}
        </AdminPageContent>
    );
}
