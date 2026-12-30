import { Head, Link, router } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Check, FormSection, MoreFields } from '@/components/academics/form';
import { ViewTabs } from '@/components/academics/view-tabs';
import { AttendancePage } from '@/components/attendance/shared';
import { why } from '@/components/attendance/why';
import {
    EmptyCard,
    Field,
    formatDateTime,
    Pager,
    useSave,
    type Paginated,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { Pill, Table } from '@/components/finance/shared';
import { address } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';

const CHANNELS = ['app', 'email', 'whatsapp', 'sms'] as const;
type Channel = (typeof CHANNELS)[number];
/** The messages of every day, and those that need a limit. */
const DAILY = ['tell_absent', 'tell_late', 'tell_leave'] as const;
const RARE = [
    'tell_early',
    'tell_repeated',
    'tell_consecutive',
    'tell_low',
] as const;
/** What becomes of a leave request. */
const LEAVE = ['tell_leave_asked', 'tell_leave_answer'] as const;
const REPORTS = ['report_weekly', 'report_monthly'] as const;
type Type =
    | (typeof DAILY)[number]
    | (typeof RARE)[number]
    | (typeof LEAVE)[number]
    | (typeof REPORTS)[number];
const NUMBERS = [
    'absent_threshold',
    'late_threshold',
    'lookback_days',
    'consecutive_threshold',
    'low_percent',
    'low_min_sessions',
] as const;
type NumberName = (typeof NUMBERS)[number];
const LIMITS: Record<NumberName, [number, number]> = {
    absent_threshold: [2, 20],
    late_threshold: [2, 20],
    lookback_days: [1, 90],
    consecutive_threshold: [2, 30],
    low_percent: [1, 99],
    low_min_sessions: [1, 100],
};
const STATUSES = ['pending', 'sent', 'partial', 'failed', 'skipped'] as const;
type DeliveryStatus = (typeof STATUSES)[number];

type Settings = { enabled: boolean } & Record<Type, boolean> &
    Record<`${Channel}_enabled`, boolean> &
    Record<NumberName, number | null>;
type Providers = Record<Channel, boolean> & {
    /** The madrasa has an account of its own and does not use that of the server. */
    whatsapp_own: boolean;
    whatsapp_template: string;
    whatsapp_report_template: string;
    whatsapp_notice_template: string;
    whatsapp_language: string;
};
type Delivery = {
    id: number;
    student: string | null;
    type: string;
    date: string;
    session: string;
    occurrences: number;
    status: DeliveryStatus;
    attempts: number;
    reason: string | null;
    channels: { channel: Channel; ok: boolean; detail: string }[];
    /** What WhatsApp said later; null while it has said nothing. */
    whatsapp_status: 'sent' | 'delivered' | 'read' | 'failed' | null;
    whatsapp_at: string | null;
    created_at: string | null;
    can_retry: boolean;
};

/** Which attendance the parents hear about, over which channels, and what became of the messages. */
export default function AttendanceAlertsSettings({
    settings,
    providers,
    deliveries,
    filters,
}: {
    settings: Settings;
    providers: Providers;
    deliveries: Paginated<Delivery>;
    filters: { status: string };
}) {
    const { t } = useI18n();

    return (
        <AttendancePage
            title={t('nav.attendanceAlerts')}
            hint={t('attendanceAlerts.intro')}
            actions={
                <Button asChild variant="outline">
                    <Link href="/admin/settings/whatsapp">
                        <MessageCircle aria-hidden="true" />
                        {t('whatsappSettings.title')}
                    </Link>
                </Button>
            }
        >
            <Head title={t('nav.attendanceAlerts')} />
            <AlertForm settings={settings} providers={providers} />
            <Deliveries deliveries={deliveries} status={filters.status} />
        </AttendancePage>
    );
}

function AlertForm({
    settings,
    providers,
}: {
    settings: Settings;
    providers: Providers;
}) {
    const { t } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState(() => ({
        ...settings,
        ...(Object.fromEntries(
            NUMBERS.map((name) => [name, String(settings[name] ?? '')]),
        ) as Record<NumberName, string>),
    }));
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const number = (name: NumberName) => (
        <Field
            key={name}
            label={t(`attendanceAlerts.${name}`)}
            hint={t(`attendanceAlerts.hint.${name}`)}
            error={errors[name]}
        >
            <input
                type="number"
                inputMode="numeric"
                dir="ltr"
                required={name !== 'low_percent' || form.tell_low}
                min={LIMITS[name][0]}
                max={LIMITS[name][1]}
                className={`${inputClass} text-start`}
                value={form[name]}
                onChange={(event) => set({ [name]: event.target.value })}
            />
        </Field>
    );
    const toggle = (type: Type) => (
        <Check
            key={type}
            label={t(`attendanceAlerts.${type}`)}
            hint={t(`attendanceAlerts.hint.${type}`)}
            checked={form[type]}
            onChange={(on) => set({ [type]: on })}
            error={errors[type]}
        />
    );
    const channelHint = (channel: Channel) => {
        if (!providers[channel])
            return t(`attendanceAlerts.missing.${channel}`);

        return channel === 'whatsapp'
            ? t('attendanceAlerts.configuredTemplate', {
                  template: providers.whatsapp_template,
                  language: providers.whatsapp_language,
              })
            : t(`attendanceAlerts.ready.${channel}`);
    };

    return (
        <form
            className="grid gap-4"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                if (!processing)
                    router.patch(
                        '/admin/settings/attendance-alerts',
                        {
                            ...form,
                            ...Object.fromEntries(
                                NUMBERS.map((name) => [
                                    name,
                                    form[name] === ''
                                        ? null
                                        : Number(form[name]),
                                ]),
                            ),
                        },
                        options(),
                    );
            }}
        >
            <FormSection
                title={t('attendanceAlerts.whatToTell')}
                hint={t('attendanceAlerts.whatToTellHint')}
            >
                <Check
                    label={t('attendanceAlerts.enable')}
                    hint={t('attendanceAlerts.enableHint')}
                    checked={form.enabled}
                    onChange={(enabled) => set({ enabled })}
                    error={errors.enabled}
                />
                {DAILY.map(toggle)}
                <p className="col-span-full text-sm text-muted-foreground">
                    {t('attendanceAlerts.onlyStudents')}
                </p>
            </FormSection>
            <FormSection
                title={t('leave.title')}
                hint={t('attendanceAlerts.leaveHint')}
            >
                {LEAVE.map(toggle)}
            </FormSection>
            <FormSection
                title={t('attendanceAlerts.reports')}
                hint={t('attendanceAlerts.reportsHint')}
            >
                {REPORTS.map(toggle)}
            </FormSection>
            <FormSection
                title={t('attendanceAlerts.parentMessageChannels')}
                hint={t('attendanceAlerts.channelsHint')}
            >
                {CHANNELS.map((channel) => (
                    <Check
                        key={channel}
                        label={t(`attendanceAlerts.channel.${channel}`)}
                        hint={channelHint(channel)}
                        checked={form[`${channel}_enabled`]}
                        disabled={!providers[channel] && !form[`${channel}_enabled`]}
                        onChange={(on) => set({ [`${channel}_enabled`]: on })}
                        error={errors[`${channel}_enabled`]}
                    />
                ))}
                {errors.channels && (
                    <p
                        role="alert"
                        className="col-span-full text-sm text-destructive"
                    >
                        {errors.channels}
                    </p>
                )}
                {form.whatsapp_enabled && (
                    <p className="col-span-full rounded-lg bg-muted p-3 text-xs text-muted-foreground">
                        {t(
                            'attendanceAlerts.whatsappRequiresAnApprovedUtility',
                        )}{' '}
                        {providers.whatsapp_report_template === '' &&
                            t('attendanceAlerts.reportTemplateMissing')}{' '}
                        {providers.whatsapp_notice_template === '' &&
                            t('attendanceAlerts.noticeTemplateMissing')}{' '}
                        <Link
                            href="/admin/settings/whatsapp"
                            className="font-semibold underline underline-offset-4"
                        >
                            {t('whatsappSettings.title')}
                        </Link>
                    </p>
                )}
                <p className="col-span-full rounded-lg border border-warning-border bg-warning-soft p-3 text-sm text-warning-ink">
                    {t('attendanceAlerts.queueNote')}{' '}
                    <code dir="ltr">php artisan queue:work</code>
                    {(form.report_weekly || form.report_monthly) && (
                        <>
                            {' · '}
                            <code dir="ltr">php artisan schedule:work</code>
                        </>
                    )}
                </p>
            </FormSection>
            <MoreFields
                title={t('attendanceAlerts.limits')}
                hint={t('attendanceAlerts.limitsHint')}
                refused={[...RARE, ...NUMBERS].some((name) => errors[name])}
            >
                {RARE.map(toggle)}
                {NUMBERS.map(number)}
            </MoreFields>
            <div className="flex justify-end">
                <Button type="submit" disabled={processing}>
                    {processing
                        ? t('classwork.saving')
                        : t('attendanceAlerts.saveAlertSettings')}
                </Button>
            </div>
        </form>
    );
}

function Deliveries({
    deliveries,
    status,
}: {
    deliveries: Paginated<Delivery>;
    status: string;
}) {
    const { t, n, locale } = useI18n();
    const url = '/admin/settings/attendance-alerts';
    const tones = {
        pending: 'info',
        sent: 'good',
        partial: 'wait',
        failed: 'bad',
        skipped: 'quiet',
    } as const;

    return (
        <section className="grid gap-3" aria-labelledby="alert-log">
            <div className="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 id="alert-log" className="text-lg font-semibold">
                        {t('attendanceAlerts.recentAlertDeliveries')}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {t('attendanceAlerts.sentMeans')}
                    </p>
                </div>
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => router.reload({ only: ['deliveries'] })}
                >
                    {t('attendanceAlerts.refresh')}
                </Button>
            </div>
            <ViewTabs
                label={t('attendance.stateOf')}
                items={(['', ...STATUSES] as const).map((item) => ({
                    key: item || 'all',
                    label:
                        item === ''
                            ? t('leave.status.all')
                            : t(`attendanceAlerts.status.${item}`),
                    href: address(url, { status: item }),
                    active: status === item,
                }))}
            />
            {deliveries.data.length === 0 ? (
                <EmptyCard>{t('attendanceAlerts.none')}</EmptyCard>
            ) : (
                <Table
                    label={t('attendanceAlerts.recentAlertDeliveries')}
                    rows={deliveries.data}
                    columns={[
                        {
                            label: t('attendance.student'),
                            main: true,
                            cell: (row) => (
                                <>
                                    <bdi>{row.student ?? '—'}</bdi>
                                    <span className="block text-xs font-normal text-muted-foreground">
                                        {t(
                                            `attendanceAlerts.type.${row.type}` as TranslationKey,
                                            { count: n(row.occurrences) },
                                        )}
                                    </span>
                                </>
                            ),
                        },
                        {
                            label: t('attendance.date'),
                            cell: (row) => (
                                <>
                                    {formatDate(row.date, locale)}
                                    <bdi className="block text-xs text-muted-foreground">
                                        {row.session}
                                    </bdi>
                                </>
                            ),
                        },
                        {
                            label: t('attendance.stateOf'),
                            cell: (row) => (
                                <>
                                    <Pill tone={tones[row.status] ?? 'quiet'}>
                                        {t(
                                            `attendanceAlerts.status.${row.status}`,
                                        )}
                                    </Pill>
                                    {row.attempts > 1 && (
                                        <span className="block text-xs text-muted-foreground">
                                            {t('attendanceAlerts.attempts', {
                                                count: n(row.attempts),
                                            })}
                                        </span>
                                    )}
                                </>
                            ),
                        },
                        {
                            label: t('attendanceAlerts.channels'),
                            cell: (row) =>
                                row.channels.length === 0 ? (
                                    <bdi className="text-muted-foreground">
                                        {row.reason
                                            ? why(t, row.reason)
                                            : t(
                                                  'attendanceAlerts.noChannelResponse',
                                              )}
                                    </bdi>
                                ) : (
                                    <ul className="grid gap-1">
                                        {row.channels.map((channel) => (
                                            <li
                                                key={channel.channel}
                                                className="text-xs"
                                            >
                                                <span className="font-medium">
                                                    {t(
                                                        `attendanceAlerts.channel.${channel.channel}`,
                                                    )}
                                                    :{' '}
                                                    {t(
                                                        channel.ok
                                                            ? 'attendanceAlerts.accepted'
                                                            : 'attendanceAlerts.notAccepted',
                                                    )}
                                                </span>
                                                {channel.channel ===
                                                    'whatsapp' &&
                                                    channel.ok &&
                                                    row.whatsapp_status && (
                                                        <span className="block text-muted-foreground">
                                                            {t(
                                                                `attendanceAlerts.whatsapp.${row.whatsapp_status}`,
                                                            )}
                                                            {row.whatsapp_at &&
                                                                ` · ${formatDateTime(row.whatsapp_at, locale)}`}
                                                        </span>
                                                    )}
                                                {!channel.ok &&
                                                    channel.detail && (
                                                        <bdi className="block break-words text-muted-foreground">
                                                            {why(
                                                                t,
                                                                channel.detail,
                                                            )}
                                                        </bdi>
                                                    )}
                                            </li>
                                        ))}
                                    </ul>
                                ),
                        },
                        {
                            label: t('attendanceAlerts.createdAt'),
                            cell: (row) =>
                                row.created_at &&
                                formatDateTime(row.created_at, locale),
                        },
                    ]}
                    actions={(row) =>
                        row.can_retry && (
                            <Button asChild size="sm" variant="outline">
                                <Link
                                    href={`${url}/${row.id}/retry`}
                                    method="post"
                                    as="button"
                                    preserveScroll
                                >
                                    {t('attendanceAlerts.tryAgain')}
                                </Link>
                            </Button>
                        )
                    }
                />
            )}
            <Pager links={deliveries.links} />
        </section>
    );
}
