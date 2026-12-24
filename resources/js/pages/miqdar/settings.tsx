import { Head, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Check, FormSection, useQuestion } from '@/components/academics/form';
import {
    Field,
    WEEK,
    formatClock,
    formatDateTime,
    useSave,
    weekdayName,
    type Option,
} from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { Panel, Pill } from '@/components/finance/shared';
import { MiqdarPage } from '@/components/miqdar/shared';
import { MEASURES, useProgramName } from '@/components/miqdar/syllabus';
import { useWords } from '@/components/miqdar/words';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';

type Settings = {
    working_days: number[];
    tolerance: number;
    backdate_days: number;
    near_days: number;
    send_hour: number;
    channel: string | null;
    operators_view: boolean;
    alerts: Record<string, boolean>;
};
type Holiday = {
    id: number;
    name: string;
    starts_on: string;
    ends_on: string;
    branch: string | null;
    can_delete: boolean;
};
type Program = {
    id: number;
    name: string;
    behaves_like: string;
    measure: string;
    unit_label: string | null;
    is_active: boolean;
};
type Alert = {
    id: number;
    type: string;
    title: string;
    message: string;
    to: string | null;
    at: string | null;
    is_read: boolean;
    channel: string | null;
    delivery_status: string | null;
    delivery_detail: string | null;
};
type Channel = { key: string; ready: boolean };

/** Working days, holidays, the madrasa's own programs, and who is told what. */
export default function MiqdarSettings({
    settings,
    holidays,
    programs,
    builtIn,
    channels,
    alerts,
    branches,
    canManage,
    base,
}: {
    settings: Settings;
    holidays: Holiday[];
    programs: Program[];
    builtIn: string[];
    channels: Channel[];
    alerts: Alert[];
    branches: Option[];
    /** Only the admin of the madrasa; a branch admin keeps the branch's holidays. */
    canManage: boolean;
    base: string;
}) {
    const { t } = useI18n();

    return (
        <MiqdarPage
            base={base}
            title={t('miqdar.settings')}
            hint={t(
                canManage ? 'miqdar.settingsHint' : 'miqdar.settingsBranchHint',
            )}
        >
            <Head title={t('miqdar.settings')} />
            {canManage && (
                <SettingsForm
                    settings={settings}
                    channels={channels}
                    base={base}
                />
            )}
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Holidays
                    holidays={holidays}
                    branches={canManage ? branches : []}
                    base={base}
                />
                {canManage && (
                    <Programs
                        programs={programs}
                        builtIn={builtIn}
                        base={base}
                    />
                )}
            </div>
            {canManage && <AlertLog alerts={alerts} />}
        </MiqdarPage>
    );
}

function SettingsForm({
    settings,
    channels,
    base,
}: {
    settings: Settings;
    channels: Channel[];
    base: string;
}) {
    const { t, locale } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState({
        ...settings,
        tolerance: String(settings.tolerance),
        backdate_days: String(settings.backdate_days),
        near_days: String(settings.near_days),
        channel: settings.channel ?? '',
    });
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const number = (
        name: 'tolerance' | 'backdate_days' | 'near_days',
        min: number,
        max: number,
    ) => (
        <Field
            label={t(`miqdar.setting.${name}`)}
            hint={t(`miqdar.settingHint.${name}`)}
            error={errors[name]}
        >
            <input
                type="number"
                inputMode="numeric"
                dir="ltr"
                required
                min={min}
                max={max}
                className={`${inputClass} text-start`}
                value={form[name]}
                onChange={(event) => set({ [name]: event.target.value })}
            />
        </Field>
    );

    return (
        <form
            className="grid gap-4"
            onSubmit={(event: FormEvent) => {
                event.preventDefault();
                if (!processing)
                    router.patch(`${base}/settings`, form, options());
            }}
        >
            <FormSection
                title={t('miqdar.teachingDays')}
                hint={t('miqdar.teachingDaysHint')}
            >
                <fieldset className="col-span-full">
                    <legend className="mb-1 text-sm font-medium">
                        {t('miqdar.workingDays')}
                    </legend>
                    <div className="flex flex-wrap gap-2">
                        {WEEK.map((day) => (
                            <label
                                key={day}
                                className="flex min-h-10 cursor-pointer items-center gap-2 rounded-lg border border-input px-3 text-sm has-checked:border-brand"
                            >
                                <input
                                    type="checkbox"
                                    className="size-4"
                                    checked={form.working_days.includes(day)}
                                    onChange={(event) =>
                                        set({
                                            working_days: event.target.checked
                                                ? [...form.working_days, day]
                                                : form.working_days.filter(
                                                      (item) => item !== day,
                                                  ),
                                        })
                                    }
                                />
                                {weekdayName(day, locale)}
                            </label>
                        ))}
                    </div>
                    {errors.working_days && (
                        <p
                            role="alert"
                            className="mt-1 text-sm text-destructive"
                        >
                            {errors.working_days}
                        </p>
                    )}
                </fieldset>
                {number('tolerance', 0, 50)}
                {number('backdate_days', 0, 60)}
                <Check
                    label={t('miqdar.setting.operators_view')}
                    hint={t('miqdar.settingHint.operators_view')}
                    checked={form.operators_view}
                    onChange={(operators_view) => set({ operators_view })}
                    error={errors.operators_view}
                />
            </FormSection>
            <FormSection
                title={t('miqdar.alerts')}
                hint={t('miqdar.alertsHint')}
            >
                {Object.keys(settings.alerts).map((type) => (
                    <Check
                        key={type}
                        label={t(`miqdar.alert.${type}` as TranslationKey)}
                        hint={t(`miqdar.alertHint.${type}` as TranslationKey)}
                        checked={form.alerts[type]}
                        onChange={(on) =>
                            set({ alerts: { ...form.alerts, [type]: on } })
                        }
                    />
                ))}
                {number('near_days', 1, 90)}
                <Field
                    label={t('miqdar.setting.send_hour')}
                    hint={t('miqdar.settingHint.send_hour')}
                    error={errors.send_hour}
                >
                    <select
                        className={inputClass}
                        value={form.send_hour}
                        onChange={(event) =>
                            set({ send_hour: Number(event.target.value) })
                        }
                    >
                        {Array.from({ length: 24 }, (_, hour) => (
                            <option key={hour} value={hour}>
                                {formatClock(
                                    `${String(hour).padStart(2, '0')}:00`,
                                    locale,
                                )}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    label={t('miqdar.setting.channel')}
                    hint={t(
                        channels.some((channel) => channel.ready)
                            ? 'miqdar.settingHint.channel'
                            : 'miqdar.noChannel',
                    )}
                    error={errors.channel}
                >
                    <select
                        className={inputClass}
                        value={form.channel}
                        onChange={(event) =>
                            set({ channel: event.target.value })
                        }
                    >
                        <option value="">{t('miqdar.onlyApp')}</option>
                        {channels.map((channel) => (
                            <option
                                key={channel.key}
                                value={channel.key}
                                disabled={
                                    !channel.ready &&
                                    channel.key !== form.channel
                                }
                            >
                                {t(
                                    channel.ready
                                        ? (`miqdar.channel.${channel.key}` as TranslationKey)
                                        : (`miqdar.channelOff.${channel.key}` as TranslationKey),
                                )}
                            </option>
                        ))}
                    </select>
                </Field>
            </FormSection>
            <div className="flex justify-end">
                <Button type="submit" disabled={processing}>
                    {processing
                        ? t('classwork.saving')
                        : t('miqdar.saveSettings')}
                </Button>
            </div>
        </form>
    );
}

/** Two forms on one page both have a name, so each keeps its own errors. */
function useBag(name: string): Record<string, string> {
    const errors = usePage().props.errors as unknown as Record<
        string,
        Record<string, string> | undefined
    >;

    return errors[name] ?? {};
}

function Holidays({
    holidays,
    branches,
    base,
}: {
    holidays: Holiday[];
    branches: Option[];
    base: string;
}) {
    const { t, locale } = useI18n();
    const errors = useBag('holiday');
    const { ask, dialog } = useQuestion();
    const { processing, options } = useSave();
    const empty = { name: '', starts_on: '', ends_on: '', branch_id: '' };
    const [form, setForm] = useState(empty);
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <Panel title={t('miqdar.holidays')} hint={t('miqdar.holidaysHint')}>
            <form
                className="grid gap-3 sm:grid-cols-2"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    if (!processing)
                        router.post(`${base}/holidays`, form, {
                            ...options(() => setForm(empty)),
                            errorBag: 'holiday',
                        });
                }}
            >
                <Field
                    label={t('miqdar.holidayName')}
                    error={errors.name}
                    className="sm:col-span-2"
                >
                    <input
                        className={inputClass}
                        required
                        maxLength={120}
                        dir="auto"
                        value={form.name}
                        onChange={(event) => set({ name: event.target.value })}
                    />
                </Field>
                <Field label={t('miqdar.firstDay')} error={errors.starts_on}>
                    <input
                        type="date"
                        required
                        className={inputClass}
                        value={form.starts_on}
                        onChange={(event) =>
                            set({
                                starts_on: event.target.value,
                                // Most holidays are a single day.
                                ends_on:
                                    form.ends_on === '' ||
                                    form.ends_on < event.target.value
                                        ? event.target.value
                                        : form.ends_on,
                            })
                        }
                    />
                </Field>
                <Field label={t('miqdar.lastDay')} error={errors.ends_on}>
                    <input
                        type="date"
                        required
                        min={form.starts_on || undefined}
                        className={inputClass}
                        value={form.ends_on}
                        onChange={(event) =>
                            set({ ends_on: event.target.value })
                        }
                    />
                </Field>
                {branches.length > 1 && (
                    <Field
                        label={t('academics.branch')}
                        error={errors.branch_id}
                    >
                        <select
                            className={inputClass}
                            value={form.branch_id}
                            onChange={(event) =>
                                set({ branch_id: event.target.value })
                            }
                        >
                            <option value="">{t('miqdar.allBranches')}</option>
                            {branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>
                                    {branch.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
                <div className="flex items-end sm:col-start-2 sm:justify-end">
                    <Button type="submit" disabled={processing}>
                        {t('miqdar.addHoliday')}
                    </Button>
                </div>
            </form>
            {holidays.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('miqdar.noHolidays')}
                </p>
            ) : (
                <ul className="divide-y divide-border text-sm">
                    {holidays.map((holiday) => (
                        <li
                            key={holiday.id}
                            className="flex items-center justify-between gap-2 py-2"
                        >
                            <div className="min-w-0">
                                <p className="font-medium break-words">
                                    <bdi>{holiday.name}</bdi>
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {holiday.starts_on === holiday.ends_on
                                        ? formatDate(holiday.starts_on, locale)
                                        : t('academics.fromUntil', {
                                              from: formatDate(
                                                  holiday.starts_on,
                                                  locale,
                                              ),
                                              until: formatDate(
                                                  holiday.ends_on,
                                                  locale,
                                              ),
                                          })}
                                    {holiday.branch && (
                                        <>
                                            {' · '}
                                            <bdi>{holiday.branch}</bdi>
                                        </>
                                    )}
                                </p>
                            </div>
                            {holiday.can_delete && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        ask({
                                            title: t('miqdar.removeHoliday'),
                                            text: t(
                                                'miqdar.removeHolidayText',
                                                { name: holiday.name },
                                            ),
                                            action: t('miqdar.remove'),
                                            url: `${base}/holidays/${holiday.id}`,
                                            method: 'delete',
                                            destructive: true,
                                        })
                                    }
                                >
                                    {t('miqdar.remove')}
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {dialog}
        </Panel>
    );
}

function Programs({
    programs,
    builtIn,
    base,
}: {
    programs: Program[];
    builtIn: string[];
    base: string;
}) {
    const { t } = useI18n();
    const words = useWords();
    const programName = useProgramName();
    const errors = useBag('program');
    const { processing, options } = useSave();
    const empty = {
        name: '',
        behaves_like: builtIn[0],
        measure: 'lesson',
        unit_label: '',
    };
    const [form, setForm] = useState(empty);
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));

    return (
        <Panel title={t('miqdar.programs')} hint={t('miqdar.programsHint')}>
            <form
                className="grid gap-3 sm:grid-cols-2"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    if (!processing)
                        router.post(`${base}/programs`, form, {
                            ...options(() => setForm(empty)),
                            errorBag: 'program',
                        });
                }}
            >
                <Field label={t('miqdar.programName')} error={errors.name}>
                    <input
                        className={inputClass}
                        required
                        maxLength={80}
                        dir="auto"
                        value={form.name}
                        onChange={(event) => set({ name: event.target.value })}
                    />
                </Field>
                <Field
                    label={t('miqdar.behavesLike')}
                    error={errors.behaves_like}
                >
                    <select
                        className={inputClass}
                        value={form.behaves_like}
                        onChange={(event) =>
                            set({ behaves_like: event.target.value })
                        }
                    >
                        {builtIn.map((program) => (
                            <option key={program} value={program}>
                                {programName(program)}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label={t('miqdar.measuredIn')} error={errors.measure}>
                    <select
                        className={inputClass}
                        value={form.measure}
                        onChange={(event) =>
                            set({ measure: event.target.value })
                        }
                    >
                        {MEASURES.map((measure) => (
                            <option key={measure} value={measure}>
                                {words.unit(measure, null)}
                            </option>
                        ))}
                    </select>
                </Field>
                {form.measure === 'custom' && (
                    <Field
                        label={t('miqdar.ownUnit')}
                        error={errors.unit_label}
                    >
                        <input
                            className={inputClass}
                            required
                            maxLength={40}
                            dir="auto"
                            value={form.unit_label}
                            onChange={(event) =>
                                set({ unit_label: event.target.value })
                            }
                        />
                    </Field>
                )}
                <div className="flex items-end sm:col-start-2 sm:justify-end">
                    <Button type="submit" disabled={processing}>
                        {t('miqdar.addProgram')}
                    </Button>
                </div>
            </form>
            <ul className="divide-y divide-border text-sm empty:hidden">
                {programs.map((program) => (
                    <li
                        key={program.id}
                        className={`flex items-center justify-between gap-2 py-2 ${program.is_active ? '' : 'opacity-60'}`}
                    >
                        <div className="min-w-0">
                            <p className="font-medium break-words">
                                <bdi>{program.name}</bdi>
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {programName(program.behaves_like)}
                                {' · '}
                                <bdi>
                                    {words.unit(
                                        program.measure,
                                        program.unit_label,
                                    )}
                                </bdi>
                            </p>
                        </div>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={processing}
                            onClick={() =>
                                router.post(
                                    `${base}/programs/${program.id}/toggle`,
                                    {},
                                    options(),
                                )
                            }
                        >
                            {t(
                                program.is_active
                                    ? 'miqdar.takeOut'
                                    : 'miqdar.putBack',
                            )}
                        </Button>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}

/** What was sent to whom. "Sent" says that the service took the message, not that it arrived. */
function AlertLog({ alerts }: { alerts: Alert[] }) {
    const { t, locale } = useI18n();
    const tone = {
        queued: 'wait',
        sent: 'info',
        failed: 'bad',
        skipped: 'quiet',
    } as const;

    return (
        <Panel title={t('miqdar.alertLog')} hint={t('miqdar.alertLogHint')}>
            {alerts.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {t('miqdar.noAlerts')}
                </p>
            ) : (
                <ul className="divide-y divide-border text-sm">
                    {alerts.map((alert) => (
                        <li key={alert.id} className="py-2.5">
                            <p className="break-words">
                                <span className="font-medium">
                                    {alert.title}
                                </span>
                                {' — '}
                                <bdi>{alert.message}</bdi>
                            </p>
                            <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                <bdi>{alert.to}</bdi>
                                {alert.at && formatDateTime(alert.at, locale)}
                                <Pill tone={alert.is_read ? 'good' : 'quiet'}>
                                    {t(
                                        alert.is_read
                                            ? 'miqdar.alertRead'
                                            : 'miqdar.alertUnread',
                                    )}
                                </Pill>
                                {alert.channel && alert.delivery_status && (
                                    <Pill
                                        tone={
                                            tone[
                                                alert.delivery_status as keyof typeof tone
                                            ] ?? 'quiet'
                                        }
                                    >
                                        {t(
                                            `miqdar.channel.${alert.channel}` as TranslationKey,
                                        )}
                                        {': '}
                                        {t(
                                            `miqdar.delivery.${alert.delivery_status}` as TranslationKey,
                                        )}
                                    </Pill>
                                )}
                                {alert.delivery_detail && (
                                    <bdi className="break-words">
                                        {alert.delivery_detail}
                                    </bdi>
                                )}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}
