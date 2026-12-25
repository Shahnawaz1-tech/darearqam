import { Link } from '@inertiajs/react';
import {
    Download,
    IdCard,
    KeyRound,
    Loader2,
    Mail,
    MapPin,
    Phone,
    Printer,
    Users,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Field } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { CardBack, CardFront } from '@/components/id-cards/card-faces';
import {
    cardText,
    type CardPerson,
    type CardSchool,
} from '@/components/id-cards/card-text';
import { IdCardPrintSheet } from '@/components/id-cards/print-sheet';
import { useCardDownload } from '@/components/id-cards/use-card-download';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { useDraft } from '@/hooks/use-draft';
import { useStudentShell } from '@/layouts/student-layout';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { useStatusWords } from '@/lib/status-words';
import { cn } from '@/lib/utils';
import { edit as security } from '@/routes/security';
import { update } from '@/routes/student/profile';
import type { User } from '@/types';

export type StudentRecord = {
    name: string;
    status: string;
    admissionNumber: string | null;
    rollNumber: string | null;
    admissionDate: string | null;
    className: string | null;
    sectionName: string | null;
    sessionName: string | null;
    branchName: string | null;
    fatherName: string | null;
    dateOfBirth: string | null;
    gender: string | null;
    bloodGroup: string | null;
    phone: string | null;
    address: string | null;
    city: string | null;
    emergencyContact: string | null;
};

export type Guardian = {
    id: number;
    name: string;
    relationship: string | null;
    phone: string | null;
    isPrimary: boolean;
};

export type ClassSoFar = {
    id: number;
    session: string | null;
    class: string | null;
    section: string | null;
    status: string;
    from: string;
    to: string | null;
};

export type School = CardSchool & { email: string | null };

const RELATIONS: Record<string, TranslationKey> = {
    father: 'admission.form.father',
    mother: 'mobileStudentProfile.mother',
    guardian: 'studentProfile.guardian',
};

export function Panel({
    title,
    children,
    className,
}: {
    title: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            className={cn(
                'min-w-0 rounded-xl border border-(--student-border) bg-(--student-card) p-4 shadow-(--student-shadow) sm:p-6',
                className,
            )}
        >
            <h2 className="mb-4 text-base font-bold">{title}</h2>
            {children}
        </section>
    );
}

/** What the office has written down. Anything missing is said, so it can be reported. */
function Facts({ items }: { items: [string, string | null, boolean?][] }) {
    const { t } = useI18n();

    return (
        <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
            {items.map(([label, value, wide]) => (
                <div
                    key={label}
                    className={cn('min-w-0', wide && 'sm:col-span-2')}
                >
                    <dt className="text-xs text-muted-foreground">{label}</dt>
                    <dd
                        className={cn(
                            'mt-0.5 text-sm break-words',
                            value ? 'font-semibold' : 'text-muted-foreground',
                        )}
                    >
                        {value ? (
                            <bdi>{value}</bdi>
                        ) : (
                            t('myProfile.notRecorded')
                        )}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** A number that a phone can call. It reads from left to right in every language. */
function PhoneLink({ number }: { number: string }) {
    return (
        <a
            href={`tel:${number.replace(/[^\d+]/g, '')}`}
            className="inline-flex min-h-10 items-center gap-2 text-sm font-semibold text-brand-ink hover:underline"
        >
            <Phone className="size-4 shrink-0" aria-hidden />
            <bdi dir="ltr">{number}</bdi>
        </a>
    );
}

export function DetailsView({
    student,
    guardians,
    classes,
    school,
}: {
    student: StudentRecord;
    guardians: Guardian[];
    classes: ClassSoFar[];
    school: School;
}) {
    const { t, locale } = useI18n();
    const say = useStatusWords();
    const day = (value: string | null) => value && formatDate(value, locale);
    const relation = (value: string | null) => {
        const known = RELATIONS[value?.trim().toLowerCase() ?? ''];

        return known ? t(known) : value;
    };

    return (
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <div className="grid min-w-0 gap-5">
                <Panel title={t('myProfile.study')}>
                    <Facts
                        items={[
                            [t('dash.class'), student.className],
                            [t('dash.section'), student.sectionName],
                            [t('academics.session'), student.sessionName],
                            ...(student.branchName
                                ? ([
                                      [t('finance.branch'), student.branchName],
                                  ] as [string, string][])
                                : []),
                            [
                                t('dash.admissionNumber'),
                                student.admissionNumber,
                            ],
                            [t('mobile.rollNo'), student.rollNumber],
                            [
                                t('mobile.admissionDate'),
                                day(student.admissionDate),
                            ],
                        ]}
                    />
                </Panel>
                <Panel title={t('myProfile.personal')}>
                    <Facts
                        items={[
                            [
                                t('admission.form.copy.fatherName'),
                                student.fatherName,
                            ],
                            [
                                t('admission.form.copy.dob'),
                                day(student.dateOfBirth),
                            ],
                            [t('mobile.gender'), say(student.gender) || null],
                            [
                                t('studentProfile.bloodGroup'),
                                student.bloodGroup,
                            ],
                            [t('mobile.phone'), student.phone],
                            [
                                t('studentProfile.emergencyContact'),
                                student.emergencyContact,
                            ],
                            [
                                t('mobile.address'),
                                [student.address, student.city]
                                    .filter(Boolean)
                                    .join(', ') || null,
                                true,
                            ],
                        ]}
                    />
                </Panel>
                {classes.length > 0 && (
                    <Panel title={t('myProfile.classesSoFar')}>
                        <ol className="divide-y divide-border">
                            {classes.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 text-sm first:pt-0 last:pb-0"
                                >
                                    <div className="min-w-0">
                                        <p className="font-semibold break-words">
                                            <bdi>{item.class ?? '—'}</bdi>
                                            {item.section && (
                                                <>
                                                    {' · '}
                                                    <bdi>{item.section}</bdi>
                                                </>
                                            )}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {item.session && (
                                                <>
                                                    <bdi>{item.session}</bdi>
                                                    {' · '}
                                                </>
                                            )}
                                            {item.to
                                                ? t('myProfile.fromTo', {
                                                      from:
                                                          day(item.from) ?? '',
                                                      to: day(item.to) ?? '',
                                                  })
                                                : t('myProfile.since', {
                                                      date:
                                                          day(item.from) ?? '',
                                                  })}
                                        </p>
                                    </div>
                                    <span className="rounded-full bg-muted px-2.5 py-1 text-xs font-medium">
                                        {say(item.status)}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    </Panel>
                )}
            </div>

            <div className="grid min-w-0 gap-5">
                <Panel title={t('myProfile.guardians')}>
                    {guardians.length === 0 ? (
                        <p className="flex items-start gap-2 text-sm text-muted-foreground">
                            <Users
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden
                            />
                            {t('myProfile.noGuardians')}
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {guardians.map((guardian) => (
                                <li
                                    key={guardian.id}
                                    className="py-3 first:pt-0 last:pb-0"
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-semibold break-words">
                                            <bdi>{guardian.name}</bdi>
                                        </p>
                                        {guardian.isPrimary && (
                                            <span className="rounded-full bg-success-soft px-2 py-0.5 text-xs font-medium text-success-ink">
                                                {t('myProfile.mainContact')}
                                            </span>
                                        )}
                                    </div>
                                    {guardian.relationship && (
                                        <p className="text-xs text-muted-foreground">
                                            {relation(guardian.relationship)}
                                        </p>
                                    )}
                                    {guardian.phone && (
                                        <PhoneLink number={guardian.phone} />
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
                <Panel title={t('myProfile.wrongTitle')}>
                    <p className="text-sm text-muted-foreground">
                        {t('myProfile.wrongText')}
                    </p>
                    <div className="mt-3 grid justify-items-start gap-1">
                        {school.phone && <PhoneLink number={school.phone} />}
                        {school.email && (
                            <a
                                href={`mailto:${school.email}`}
                                className="inline-flex min-h-10 max-w-full items-center gap-2 text-sm font-semibold break-all text-brand-ink hover:underline"
                            >
                                <Mail className="size-4 shrink-0" aria-hidden />
                                <bdi>{school.email}</bdi>
                            </a>
                        )}
                        {school.address && (
                            <p className="flex min-h-10 items-center gap-2 text-sm">
                                <MapPin
                                    className="size-4 shrink-0 text-brand-ink"
                                    aria-hidden
                                />
                                <bdi>{school.address}</bdi>
                            </p>
                        )}
                    </div>
                </Panel>
            </div>
        </div>
    );
}

export function CardView({
    card,
    school,
}: {
    card: CardPerson | null;
    school: School;
}) {
    const { t } = useI18n();

    if (!card)
        return (
            <EmptyState
                icon={IdCard}
                title={t('myProfile.noCard')}
                description={t('myProfile.noCardText')}
            />
        );

    return <OwnCard card={card} school={school} />;
}

function OwnCard({ card, school }: { card: CardPerson; school: School }) {
    const { t, locale } = useI18n();
    const { t: copy } = useStudentShell();
    const [isPrinting, setIsPrinting] = useState(false);
    const text = cardText(card, 'student', t, (day) => formatDate(day, locale));
    const { isDrawing, download } = useCardDownload(card, school, text);

    return (
        <Panel title={copy.studentIdCard}>
            <div className="mx-auto grid max-w-md gap-4 lg:max-w-none lg:grid-cols-2">
                <CardFront person={card} school={school} text={text} />
                <CardBack person={card} school={school} text={text} />
            </div>
            <div className="mt-5 grid gap-1 text-sm text-muted-foreground">
                <p>{copy.selfCheckInOff}</p>
                <p>
                    {card.photo
                        ? t('myProfile.cardPhotoFromOffice')
                        : t('myProfile.cardWithoutPhoto')}
                </p>
            </div>
            <div className="mt-5 flex flex-col gap-2 sm:flex-row">
                <Button
                    type="button"
                    className="min-h-11 sm:min-h-10"
                    disabled={isDrawing}
                    onClick={() => void download()}
                >
                    {isDrawing ? (
                        <Loader2 className="animate-spin" aria-hidden />
                    ) : (
                        <Download aria-hidden />
                    )}
                    {isDrawing
                        ? t('common.generating')
                        : t('myProfile.downloadCard')}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 sm:min-h-10"
                    disabled={isPrinting}
                    onClick={() => setIsPrinting(true)}
                >
                    <Printer aria-hidden />
                    {t('myProfile.printCard')}
                </Button>
            </div>
            {isPrinting && (
                <IdCardPrintSheet
                    cards={[{ person: card, text }]}
                    school={school}
                    onDone={() => setIsPrinting(false)}
                />
            )}
        </Panel>
    );
}

export function AccountView({ user }: { user: User }) {
    const { t } = useI18n();
    const { form, set, changed, processing, fields, refused, save } = useDraft({
        name: user.name,
        email: user.email,
        phone: user.phone ?? '',
    });
    const isNewEmail =
        form.email.trim().toLowerCase() !== user.email.toLowerCase();

    return (
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <Panel title={t('myProfile.account')}>
                <p className="-mt-2 mb-5 text-sm text-muted-foreground">
                    {t('myProfile.accountText')}
                </p>
                <form
                    className="grid gap-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!processing) save('patch', update.url(), form);
                    }}
                >
                    <div ref={fields} className="grid gap-5 sm:grid-cols-2">
                        <Field
                            className="sm:col-span-2"
                            label={t('myProfile.shownName')}
                            hint={t('myProfile.shownNameHint')}
                            error={refused('name')}
                        >
                            <input
                                className={inputClass}
                                value={form.name}
                                autoComplete="name"
                                required
                                maxLength={255}
                                aria-invalid={Boolean(refused('name'))}
                                onChange={(event) =>
                                    set({ name: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('profile.emailAddress')}
                            hint={
                                isNewEmail
                                    ? undefined
                                    : t('myProfile.emailHint')
                            }
                            error={refused('email')}
                        >
                            <input
                                type="email"
                                dir="ltr"
                                className={cn(inputClass, 'rtl:text-right')}
                                value={form.email}
                                autoComplete="email"
                                required
                                maxLength={255}
                                aria-invalid={Boolean(refused('email'))}
                                onChange={(event) =>
                                    set({ email: event.target.value })
                                }
                            />
                        </Field>
                        <Field
                            label={t('profile.phoneNumber')}
                            error={refused('phone')}
                        >
                            <input
                                type="tel"
                                dir="ltr"
                                className={cn(inputClass, 'rtl:text-right')}
                                value={form.phone}
                                autoComplete="tel"
                                maxLength={32}
                                aria-invalid={Boolean(refused('phone'))}
                                onChange={(event) =>
                                    set({ phone: event.target.value })
                                }
                            />
                        </Field>
                        {isNewEmail && (
                            <p
                                role="status"
                                className="rounded-lg border border-warning-border bg-warning-soft p-3 text-sm text-warning-ink sm:col-span-2 rtl:leading-7"
                            >
                                {t('myProfile.emailWarning')}
                            </p>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <Button
                            type="submit"
                            className="min-h-11 w-full sm:min-h-10 sm:w-auto"
                            disabled={processing || !changed}
                        >
                            {processing
                                ? t('classwork.saving')
                                : t('profile.saveChanges')}
                        </Button>
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            {changed && t('branding.youHaveUnsavedChanges')}
                        </p>
                    </div>
                </form>
            </Panel>
            <Panel title={t('myProfile.password')}>
                <p className="text-sm text-muted-foreground">
                    {t('myProfile.passwordText')}
                </p>
                <Button
                    asChild
                    variant="outline"
                    className="mt-4 min-h-11 w-full sm:min-h-10 sm:w-auto"
                >
                    <Link href={security()}>
                        <KeyRound aria-hidden />
                        {t('myProfile.changePassword')}
                    </Link>
                </Button>
            </Panel>
        </div>
    );
}
