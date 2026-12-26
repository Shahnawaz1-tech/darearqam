import { usePage } from '@inertiajs/react';
import { UserRound } from 'lucide-react';
import { Pill } from '@/components/finance/shared';
import {
    Facts,
    MailLink,
    PhoneLink,
    useRelation,
    type Fact,
} from '@/components/students/profile/shared';
import type { Guardian, Student } from '@/components/students/profile/types';
import { WhatsAppButton } from '@/components/whatsapp-button';
import { useI18n } from '@/lib/i18n';

/** A parent or guardian, and how to reach them. */
export function GuardianCard({
    guardian,
    student,
    full = false,
}: {
    guardian: Guardian;
    student: Student;
    /** With everything the office wrote down. */
    full?: boolean;
}) {
    const { t } = useI18n();
    const relation = useRelation();
    const madrasa = usePage().props.tenancy.current?.name ?? '';
    const name = guardian.name ?? '—';
    const rest: Fact[] = [
        [
            t('admission.form.email'),
            guardian.email && <MailLink address={guardian.email} />,
        ],
        [
            t('studentProfile.cnic'),
            guardian.cnic && <bdi dir="ltr">{guardian.cnic}</bdi>,
        ],
        [t('studentProfile.occupation'), guardian.occupation],
        [
            t('studentProfile.emergencyContact'),
            guardian.emergency_contact && (
                <PhoneLink number={guardian.emergency_contact} />
            ),
        ],
        [
            t('studentProfile.messages'),
            [
                guardian.attendance_alerts && t('studentProfile.attendance'),
                guardian.fee_alerts && t('studentProfile.fees'),
            ]
                .filter(Boolean)
                .join(' · ') || t('admission.form.no'),
        ],
        [t('studentProfile.address'), guardian.address, true],
    ];

    return (
        <article className="min-w-0">
            <div className="flex items-start gap-3">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-iris-soft text-iris-ink">
                    <UserRound aria-hidden="true" className="size-5" />
                </span>
                <div className="min-w-0 flex-1">
                    <h3 className="flex flex-wrap items-center gap-2 font-semibold break-words">
                        <bdi>{name}</bdi>
                        {guardian.is_primary && (
                            <Pill tone="info">
                                {t('myProfile.mainContact')}
                            </Pill>
                        )}
                    </h3>
                    {guardian.relationship && (
                        <p className="text-sm text-muted-foreground">
                            <bdi>{relation(guardian.relationship)}</bdi>
                        </p>
                    )}
                    <div className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1">
                        {guardian.phone ? (
                            <PhoneLink number={guardian.phone} />
                        ) : (
                            <p className="text-sm text-danger-ink">
                                {t('studentProfile.noPhone')}
                            </p>
                        )}
                        {guardian.whatsapp && (
                            <WhatsAppButton
                                number={guardian.whatsapp}
                                name={name}
                                message={t('whatsapp.hello', {
                                    madrasa,
                                    student: student.name,
                                })}
                            />
                        )}
                    </div>
                </div>
            </div>
            {full && (
                <Facts
                    items={rest}
                    className="mt-4 border-t border-border pt-4"
                />
            )}
        </article>
    );
}
