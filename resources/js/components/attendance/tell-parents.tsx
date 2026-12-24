import { usePage } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';
import { useState } from 'react';
import { formatDate } from '@/components/exams/shared';
import { Pill } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { WhatsAppButton } from '@/components/whatsapp-button';
import { useI18n } from '@/lib/i18n';

type Row = {
    id: number;
    name: string;
    father_name: string | null;
    class_name: string | null;
    section_name: string | null;
    status: string | null;
    whatsapp: string | null;
};

const SESSIONS = {
    morning: 'attendance.reports.morning',
    evening: 'attendance.reports.evening',
    daily: 'attendance.reports.daily',
} as const;

/** The absent and late students of the saved roll call, each with a message to the parent. */
export function TellParents({
    students,
    date,
    session,
    className = 'h-8',
}: {
    students: Row[];
    date: string;
    session: string;
    className?: string;
}) {
    const { t, n, locale } = useI18n();
    const madrasa = usePage().props.tenancy?.current?.name ?? '';
    const [open, setOpen] = useState(false);
    const rows = students.filter(
        (student) => student.status === 'absent' || student.status === 'late',
    );

    if (rows.length === 0) {
        return null;
    }

    const when = {
        date: formatDate(date, locale),
        session: t(
            SESSIONS[session as keyof typeof SESSIONS] ?? SESSIONS.daily,
        ),
    };

    return (
        <>
            <Button
                type="button"
                variant="outline"
                size="sm"
                className={className}
                onClick={() => setOpen(true)}
            >
                <MessageCircle className="size-3.5" aria-hidden />
                {t('whatsapp.tell', { count: n(rows.length) })}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90svh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>
                            {t('whatsapp.tellTitle', when)}
                        </DialogTitle>
                        <DialogDescription>
                            {t('whatsapp.tellHint')}
                        </DialogDescription>
                    </DialogHeader>
                    <ul className="divide-y divide-border">
                        {rows.map((student) => (
                            <li
                                key={student.id}
                                className="flex flex-wrap items-center justify-between gap-2 py-2"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium break-words">
                                        <bdi>{student.name}</bdi>{' '}
                                        <Pill
                                            tone={
                                                student.status === 'absent'
                                                    ? 'bad'
                                                    : 'quiet'
                                            }
                                        >
                                            {t(
                                                student.status === 'absent'
                                                    ? 'whatsapp.isAbsent'
                                                    : 'whatsapp.isLate',
                                            )}
                                        </Pill>
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        <bdi>
                                            {[
                                                student.father_name,
                                                student.class_name,
                                                student.section_name,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </bdi>
                                    </p>
                                </div>
                                {student.whatsapp ? (
                                    <WhatsAppButton
                                        number={student.whatsapp}
                                        name={student.name}
                                        message={t(
                                            student.status === 'absent'
                                                ? 'whatsapp.absent'
                                                : 'whatsapp.late',
                                            {
                                                ...when,
                                                madrasa,
                                                student: student.name,
                                            },
                                        )}
                                    />
                                ) : (
                                    <span className="text-xs text-muted-foreground">
                                        {t('whatsapp.noNumber')}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </DialogContent>
            </Dialog>
        </>
    );
}
