import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    ExternalLink,
    GraduationCap,
    HardDrive,
    Pencil,
    Plus,
    Trash2,
    UserPlus,
    Users,
    UsersRound,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';
import { useQuestion } from '@/components/academics/form';
import { isolate } from '@/components/admissions/isolate';
import {
    ConfirmDialog,
    Pager,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import { ReasonDialog } from '@/components/exams/reason-dialog';
import { cardClass, formatDate } from '@/components/exams/shared';
import { Money, Panel, Stat, Stats } from '@/components/finance/shared';
import InputError from '@/components/input-error';
import { KeepFresh } from '@/components/keep-fresh';
import { AddAdministrator } from '@/components/platform/administrator-fields';
import { DeleteMadrasa } from '@/components/platform/delete-madrasa';
import { GoneNotice, type Erasure } from '@/components/platform/erasure';
import { LogList, type LogEntry } from '@/components/platform/history';
import {
    InvoiceForm,
    InvoiceTable,
    type PlanInvoice,
} from '@/components/platform/invoices';
import {
    PaymentForm,
    PaymentTable,
    type OpenInvoice,
    type PlanPayment,
} from '@/components/platform/payments';
import { RecordsPanel, type Records } from '@/components/platform/records';
import type { MadrasaSummary } from '@/components/platform/shared';
import {
    DatabaseBadge,
    Detail,
    fileSize,
    MadrasaLogo,
    MB,
    PlatformPage,
    StateBadge,
    useCountryName,
    useJoined,
    usePrice,
} from '@/components/platform/shared';
import {
    PeriodTable,
    SubscriptionPanel,
    type PlanOption,
    type Subscription,
} from '@/components/platform/subscription';
import { useNewLogins } from '@/components/students/use-new-logins';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import type { TranslationKey } from '@/lib/i18n';
import { edit, index, restore, status } from '@/routes/platform/madrasas';
import { link as newLink } from '@/routes/platform/madrasas/administrator';

type Action = 'approve' | 'reject' | 'suspend' | 'reactivate';
type Usage = 'students' | 'staff' | 'parents' | 'branches' | 'storage';

type Props = {
    madrasa: MadrasaSummary & {
        reason: string | null;
        email: string | null;
        phone: string | null;
        plan_id: number | null;
        student_limit_override: number | null;
        staff_limit: number | null;
        staff_limit_override: number | null;
        branch_limit: number | null;
        branch_limit_override: number | null;
        /** In MB. */
        storage_limit: number | null;
        storage_limit_override: number | null;
        applied_on: string | null;
        approved_on: string | null;
        whatsapp: string | null;
        /** Digits only, as WhatsApp wants them. */
        whatsapp_link: string | null;
        country: string | null;
        address: string | null;
        slug: string | null;
        web_address: string | null;
        website_open: boolean;
        /** Its people sign in there, also while the website is closed. */
        own_address: boolean;
        deleted_on: string | null;
        kept_until: string | null;
    };
    /** Left out while all madrasas share one database. */
    records: Records | null;
    needsAdministrator: boolean;
    invited: { email: string; expires_on: string }[];
    /** Files in bytes. */
    usage: Record<Usage, number>;
    owners: {
        id: number;
        /** Has not chosen a password yet. */
        can_get_link: boolean;
        name: string;
        email: string;
        phone: string | null;
        verified: boolean;
    }[];
    plans: PlanOption[];
    today: string;
    subscription: Subscription;
    trialDays: number;
    /** Only for the owner. */
    history: LogEntry[] | null;
    deletedBecause: string | null;
    /** Only for the owner, and only once it is deleted. */
    erasure: Erasure | null;
} & Partial<MoneyProps>;

/** Left out for someone who does not deal with money. */
type MoneyProps = {
    paid: number;
    payments: Paginated<PlanPayment>;
    owed: number;
    invoices: Paginated<PlanInvoice>;
    openInvoices: OpenInvoice[];
    /** The end date one more period would give. */
    suggestedEnd: string | null;
};

/** Everything that is different once its database is made, or its records are erased. */
const WHILE_WORKING = [
    'madrasa',
    'records',
    'erasure',
    'usage',
    'owners',
    'invited',
    'needsAdministrator',
    'subscription',
    'history',
];

const ACTIONS: Record<MadrasaSummary['status'], Action[]> = {
    pending: ['approve', 'reject'],
    active: ['suspend'],
    suspended: ['reactivate'],
    rejected: ['approve'],
    deleted: [],
    erasing: [],
    erased: [],
};

const USAGE_ICONS: Record<Usage, LucideIcon> = {
    students: GraduationCap,
    staff: Users,
    parents: UsersRound,
    branches: Building2,
    storage: HardDrive,
};

const linkClass =
    'break-words text-brand-ink underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';

export default function MadrasaDetail({
    madrasa,
    records,
    needsAdministrator,
    invited,
    usage,
    owners,
    plans,
    today,
    subscription,
    trialDays,
    paid = 0,
    payments,
    owed = 0,
    invoices,
    openInvoices = [],
    suggestedEnd = null,
    history,
    deletedBecause,
    erasure,
}: Props) {
    const { t, n, locale } = useI18n();
    const { can } = usePage().props.auth;
    const isOwner = can['platform.manage'] === true;
    const price = usePrice();
    const countryName = useCountryName();
    const joined = useJoined();
    const { processing, options } = useSave();
    const { ask, dialog } = useQuestion();
    const newLogins = useNewLogins();
    const [deleting, setDeleting] = useState(false);
    const [adding, setAdding] = useState(false);
    const [asking, setAsking] = useState<Action | null>(null);
    /** The invoice whose button was pressed, or "any" for the general one. */
    const [paying, setPaying] = useState<number | 'any' | null>(null);
    const [invoicing, setInvoicing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const needsReason = asking === 'reject' || asking === 'suspend';
    const decided =
        madrasa.status === 'active' || madrasa.status === 'suspended';
    const erased = madrasa.status === 'erasing' || madrasa.status === 'erased';
    const deleted = madrasa.status === 'deleted' || erased;
    const working =
        records?.state === 'preparing' ||
        (erasure ? erasure.state === 'working' : madrasa.status === 'erasing');
    const place = joined(madrasa.city, countryName(madrasa.country));

    function run(action: Action, reason = '') {
        const base = options(() => setAsking(null));
        setErrors({});
        router.patch(
            status.url(madrasa.id),
            { action, reason },
            {
                ...base,
                onError: (failed) => {
                    setErrors(failed);
                    if (failed.action) setAsking(null);
                },
            },
        );
    }

    return (
        <>
            <Head title={madrasa.name} />
            <PlatformPage
                title={madrasa.name}
                header={
                    <header className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                        <div className="flex min-w-0 items-center gap-4">
                            <MadrasaLogo
                                src={madrasa.logo}
                                className="size-14 sm:size-16"
                            />
                            <div className="min-w-0">
                                <h1 className="text-xl font-bold tracking-tight break-words text-foreground sm:text-2xl">
                                    <bdi>{madrasa.name}</bdi>
                                </h1>
                                <p className="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                    <StateBadge state={madrasa.state} />
                                    <DatabaseBadge madrasa={madrasa} />
                                    {place}
                                </p>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={index()}>
                                    <ArrowLeft
                                        className="rtl:rotate-180"
                                        aria-hidden="true"
                                    />
                                    {t('nav.madrasas')}
                                </Link>
                            </Button>
                            {!deleted && can['platform.help'] && (
                                <Button asChild variant="outline">
                                    <Link href={edit(madrasa.id)}>
                                        <Pencil aria-hidden="true" />
                                        {t('platform.edit.title')}
                                    </Link>
                                </Button>
                            )}
                            {(isOwner ? ACTIONS[madrasa.status] : []).map(
                                (action) => (
                                    <Button
                                        key={action}
                                        variant={
                                            action === 'reject' ||
                                            action === 'suspend'
                                                ? 'outline'
                                                : 'default'
                                        }
                                        disabled={processing}
                                        onClick={() => {
                                            setErrors({});
                                            setAsking(action);
                                        }}
                                    >
                                        {t(
                                            `platform.action.${action}` as TranslationKey,
                                        )}
                                    </Button>
                                ),
                            )}
                            {isOwner && madrasa.can_delete && (
                                <Button
                                    variant="outline"
                                    className="text-danger-ink hover:text-danger-ink"
                                    onClick={() => setDeleting(true)}
                                >
                                    <Trash2 aria-hidden="true" />
                                    {t('platform.delete.title')}
                                </Button>
                            )}
                        </div>
                    </header>
                }
            >
                {working && <KeepFresh seconds={5} only={WHILE_WORKING} />}
                <InputError message={errors.action} />
                {deleted && (
                    <GoneNotice
                        madrasa={madrasa}
                        erasure={erasure}
                        reason={deletedBecause}
                        onRestore={() =>
                            ask({
                                title: t('platform.restore.title'),
                                text: t('platform.restore.text', {
                                    name: isolate(madrasa.name),
                                }),
                                action: t('platform.restore.title'),
                                url: restore.url(madrasa.id),
                            })
                        }
                    />
                )}
                {!deleted && madrasa.reason && (
                    <p className="rounded-xl border border-danger-border bg-danger-soft p-3 text-sm break-words text-danger-ink">
                        {t('auth.closed.reason', { reason: madrasa.reason })}
                    </p>
                )}

                {!erased && (
                    <Stats>
                        {(Object.keys(usage) as Usage[]).map((key) => {
                            const limit = {
                                students: madrasa.student_limit,
                                staff: madrasa.staff_limit,
                                branches: madrasa.branch_limit,
                                parents: null,
                                storage:
                                    madrasa.storage_limit === null
                                        ? null
                                        : madrasa.storage_limit * MB,
                            }[key];
                            const said = (amount: number) =>
                                key === 'storage'
                                    ? fileSize(amount, locale)
                                    : n(amount);

                            return (
                                <Stat
                                    key={key}
                                    label={t(
                                        `platform.usage.${key}` as TranslationKey,
                                    )}
                                    icon={USAGE_ICONS[key]}
                                    tone={
                                        limit !== null && usage[key] > limit
                                            ? 'bad'
                                            : 'plain'
                                    }
                                    value={
                                        <bdi dir="ltr" className="tabular-nums">
                                            {said(usage[key])}
                                            {limit !== null &&
                                                ` / ${said(limit)}`}
                                        </bdi>
                                    }
                                    bar={
                                        limit
                                            ? Math.min(
                                                  100,
                                                  (usage[key] / limit) * 100,
                                              )
                                            : undefined
                                    }
                                />
                            );
                        })}
                    </Stats>
                )}

                <div className="grid items-start gap-5 lg:grid-cols-2">
                    <div className="min-w-0 lg:row-span-2">
                        <Panel title={t('platform.details')}>
                            <dl className="grid gap-x-4 gap-y-3 text-sm sm:grid-cols-2">
                                <Detail
                                    label={t(
                                        'platform.field.registration_number',
                                    )}
                                >
                                    {madrasa.registration_number && (
                                        <bdi>{madrasa.registration_number}</bdi>
                                    )}
                                </Detail>
                                <Detail
                                    label={t('platform.field.contact_email')}
                                >
                                    {madrasa.email && (
                                        <a
                                            href={`mailto:${madrasa.email}`}
                                            className={linkClass}
                                        >
                                            <bdi>{madrasa.email}</bdi>
                                        </a>
                                    )}
                                </Detail>
                                <Detail
                                    label={t('platform.field.contact_phone')}
                                >
                                    {madrasa.phone && (
                                        <a
                                            href={`tel:${madrasa.phone.replace(/[^+\d]/g, '')}`}
                                            className={linkClass}
                                        >
                                            <bdi dir="ltr">{madrasa.phone}</bdi>
                                        </a>
                                    )}
                                </Detail>
                                <Detail label={t('platform.field.whatsapp')}>
                                    {madrasa.whatsapp &&
                                        (madrasa.whatsapp_link ? (
                                            <a
                                                href={`https://wa.me/${madrasa.whatsapp_link}`}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className={linkClass}
                                            >
                                                <bdi dir="ltr">
                                                    {madrasa.whatsapp}
                                                </bdi>
                                            </a>
                                        ) : (
                                            <bdi dir="ltr">
                                                {madrasa.whatsapp}
                                            </bdi>
                                        ))}
                                </Detail>
                                <Detail
                                    label={t('platform.field.address')}
                                    wide
                                >
                                    {joined(
                                        madrasa.address,
                                        madrasa.city,
                                        countryName(madrasa.country),
                                    )}
                                </Detail>
                                <Detail label={t('platform.field.slug')} wide>
                                    {madrasa.web_address && (
                                        <>
                                            {madrasa.website_open ||
                                            madrasa.own_address ? (
                                                <a
                                                    href={madrasa.web_address}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className={`inline-flex items-center gap-1.5 break-all ${linkClass}`}
                                                >
                                                    <bdi dir="ltr">
                                                        {madrasa.web_address}
                                                    </bdi>
                                                    <ExternalLink
                                                        className="size-3.5 shrink-0"
                                                        aria-hidden="true"
                                                    />
                                                </a>
                                            ) : (
                                                <bdi dir="ltr">
                                                    /m/{madrasa.slug}
                                                </bdi>
                                            )}
                                            {!madrasa.website_open && (
                                                <span className="block text-xs text-muted-foreground">
                                                    {t(
                                                        madrasa.own_address
                                                            ? 'platform.siteClosedOwn'
                                                            : 'platform.siteClosed',
                                                    )}
                                                </span>
                                            )}
                                        </>
                                    )}
                                </Detail>
                                <Detail label={t('platform.registeredOn')}>
                                    {formatDate(madrasa.applied_on, locale)}
                                </Detail>
                                <Detail label={t('platform.approvedOn')}>
                                    {madrasa.approved_on &&
                                        formatDate(madrasa.approved_on, locale)}
                                </Detail>
                            </dl>
                        </Panel>
                    </div>

                    {!erased && (
                        <Panel
                            title={t('platform.administrator')}
                            actions={
                                isOwner &&
                                needsAdministrator && (
                                    <Button
                                        size="sm"
                                        onClick={() => setAdding(true)}
                                    >
                                        <UserPlus aria-hidden="true" />
                                        {t('platform.admin.add')}
                                    </Button>
                                )
                            }
                        >
                            {owners.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    {t('platform.noOwner')}
                                </p>
                            )}
                            <ul className="grid gap-3 text-sm empty:hidden">
                                {owners.map((owner) => (
                                    <li
                                        key={owner.id}
                                        className="flex flex-wrap items-start justify-between gap-3"
                                    >
                                        <div className="min-w-0 break-words">
                                            <p className="font-medium">
                                                <bdi>{owner.name}</bdi>
                                            </p>
                                            <p>
                                                <a
                                                    href={`mailto:${owner.email}`}
                                                    className={linkClass}
                                                >
                                                    <bdi>{owner.email}</bdi>
                                                </a>{' '}
                                                <span className="text-xs text-muted-foreground">
                                                    {t(
                                                        owner.verified
                                                            ? 'platform.emailConfirmed'
                                                            : 'platform.emailNotConfirmed',
                                                    )}
                                                </span>
                                            </p>
                                            {owner.phone && (
                                                <a
                                                    href={`tel:${owner.phone.replace(/[^+\d]/g, '')}`}
                                                    className={linkClass}
                                                >
                                                    <bdi dir="ltr">
                                                        {owner.phone}
                                                    </bdi>
                                                </a>
                                            )}
                                            {owner.can_get_link && (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    {t(
                                                        'platform.admin.waiting',
                                                    )}
                                                </p>
                                            )}
                                        </div>
                                        {isOwner && owner.can_get_link && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    ask({
                                                        title: t(
                                                            'platform.admin.newLink',
                                                        ),
                                                        text: t(
                                                            'platform.admin.newLinkText',
                                                            {
                                                                email: isolate(
                                                                    owner.email,
                                                                ),
                                                            },
                                                        ),
                                                        action: t(
                                                            'platform.admin.newLink',
                                                        ),
                                                        url: newLink.url([
                                                            madrasa.id,
                                                            owner.id,
                                                        ]),
                                                    })
                                                }
                                            >
                                                {t('platform.admin.newLink')}
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                            {invited.map((invitation) => (
                                <p
                                    key={invitation.email}
                                    className="rounded-xl bg-info-soft p-3 text-sm break-words text-info-ink"
                                >
                                    {t('platform.admin.invited', {
                                        email: isolate(invitation.email),
                                        date: formatDate(
                                            invitation.expires_on,
                                            locale,
                                        ),
                                    })}
                                </p>
                            ))}
                        </Panel>
                    )}

                    {decided && (
                        <SubscriptionPanel
                            madrasa={madrasa}
                            subscription={subscription}
                            plans={plans}
                            used={{
                                student: usage.students,
                                staff: usage.staff,
                                branch: usage.branches,
                                storage: usage.storage / MB,
                            }}
                            today={today}
                        />
                    )}
                </div>

                {records && (
                    <RecordsPanel
                        madrasaId={madrasa.id}
                        records={records}
                        isOwner={isOwner}
                    />
                )}

                {subscription.periods.length > 0 && (
                    <Panel
                        title={t('platform.sub.history')}
                        hint={t('platform.sub.historyHint')}
                    >
                        <PeriodTable periods={subscription.periods} />
                    </Panel>
                )}

                {invoices && (decided || invoices.data.length > 0) && (
                    <Panel
                        title={t('platform.invoices.title')}
                        actions={
                            decided && (
                                <Button onClick={() => setInvoicing(true)}>
                                    <Plus
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {t('platform.invoices.add')}
                                </Button>
                            )
                        }
                    >
                        {invoices.data.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('platform.invoices.empty')}
                            </p>
                        ) : (
                            <>
                                <p className="text-sm">
                                    {t('platform.invoices.left')}:{' '}
                                    <Money
                                        value={owed}
                                        className="font-semibold"
                                    />
                                </p>
                                <InvoiceTable
                                    rows={invoices.data}
                                    pay={
                                        decided
                                            ? (row) => (
                                                  <Button
                                                      size="sm"
                                                      onClick={() =>
                                                          setPaying(row.id)
                                                      }
                                                  >
                                                      {t(
                                                          'platform.payments.add',
                                                      )}
                                                  </Button>
                                              )
                                            : undefined
                                    }
                                />
                                <Pager links={invoices.links} />
                            </>
                        )}
                    </Panel>
                )}

                {payments && (decided || payments.data.length > 0) && (
                    <Panel
                        title={t('platform.payments.title')}
                        actions={
                            decided && (
                                <Button onClick={() => setPaying('any')}>
                                    <Plus
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {t('platform.payments.add')}
                                </Button>
                            )
                        }
                    >
                        {payments.data.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('platform.payments.empty')}
                            </p>
                        ) : (
                            <>
                                <p className="text-sm">
                                    {t('platform.payments.received')}:{' '}
                                    <Money
                                        value={paid}
                                        className="font-semibold"
                                    />
                                </p>
                                <PaymentTable rows={payments.data} />
                                <Pager links={payments.links} />
                            </>
                        )}
                    </Panel>
                )}

                {history && (
                    <section className={cardClass}>
                        <h2 className="mb-2 font-semibold">
                            {t('platform.history')}
                        </h2>
                        {history.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('platform.noHistory')}
                            </p>
                        ) : (
                            <LogList entries={history} />
                        )}
                    </section>
                )}
            </PlatformPage>

            {dialog}
            {newLogins}
            {deleting && (
                <DeleteMadrasa
                    madrasa={madrasa}
                    onClose={() => setDeleting(false)}
                />
            )}
            {adding && (
                <AddAdministrator
                    madrasa={madrasa.id}
                    onClose={() => setAdding(false)}
                />
            )}
            {paying !== null && (
                <PaymentForm
                    madrasa={madrasa}
                    price={price(subscription.price, subscription.billing)}
                    invoices={openInvoices}
                    invoice={paying === 'any' ? null : paying}
                    suggested={suggestedEnd}
                    onClose={() => setPaying(null)}
                />
            )}
            {invoicing && (
                <InvoiceForm
                    madrasa={madrasa}
                    price={subscription.price}
                    from={subscription.renews_from}
                    to={suggestedEnd}
                    onClose={() => setInvoicing(false)}
                />
            )}
            {asking && needsReason && (
                <ReasonDialog
                    open
                    title={t(`platform.action.${asking}` as TranslationKey)}
                    description={t(
                        `platform.confirm.${asking}` as TranslationKey,
                    )}
                    confirmLabel={t(
                        `platform.action.${asking}` as TranslationKey,
                    )}
                    error={errors.reason}
                    processing={processing}
                    onClose={() => setAsking(null)}
                    onConfirm={(reason) => run(asking, reason)}
                />
            )}
            {asking && !needsReason && (
                <ConfirmDialog
                    title={t(`platform.action.${asking}` as TranslationKey)}
                    text={t(`platform.confirm.${asking}` as TranslationKey, {
                        count: trialDays,
                    })}
                    action={t(`platform.action.${asking}` as TranslationKey)}
                    processing={processing}
                    destructive={false}
                    onConfirm={() => run(asking)}
                    onClose={() => setAsking(null)}
                />
            )}
        </>
    );
}
