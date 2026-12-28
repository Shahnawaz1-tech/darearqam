import { Head, Link, router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import {
    Check,
    CheckList,
    FormSection,
    MoreFields,
} from '@/components/academics/form';
import { AttendancePage, placeName } from '@/components/attendance/shared';
import type { Choices } from '@/components/attendance/types';
import {
    Field,
    formatClock,
    useSave,
    WEEK,
    weekdayName,
} from '@/components/classwork/shared';
import { inputClass } from '@/components/exams/shared';
import { useErrors } from '@/components/finance/dialogs';
import { Panel, Pill, newKey } from '@/components/finance/shared';
import { Holidays, type Holiday } from '@/components/miqdar/holidays';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';
import { isolate } from '@/lib/utils';

type DaySession = {
    key: string | null;
    name: string;
    starts: string | null;
    ends: string | null;
    is_active: boolean;
    class_ids: number[];
    section_ids: number[];
    remind_at: string | null;
};
const SWITCHES = [
    'block_off_days',
    'lock_after_submit',
    'bulk_absent',
    'teacher_corrections',
    'reason_required',
    'scan_students',
    'scan_staff',
    'scan_after_close',
    'leave_in_percentage',
    'offline_enabled',
    'remind_teachers',
    'tell_missing',
    'tell_submitted',
    'leave_by_teachers',
] as const;
type Switch = (typeof SWITCHES)[number];
const NUMBERS = [
    'open_before',
    'late_after',
    'half_day_after',
    'early_leave',
    'half_day_before',
    'submit_by',
    'teacher_edit_days',
    'office_edit_days',
    'offline_days',
    'offline_device_days',
    'remind_after',
    'remind_every',
    'remind_times',
    'card_months',
] as const;
type NumberName = (typeof NUMBERS)[number];
/** Left empty these rules do not apply. */
const OPTIONAL: NumberName[] = [
    'half_day_after',
    'half_day_before',
    'submit_by',
    'office_edit_days',
    'card_months',
];
const MOST = 8;
/** How many a day are one press away; more come with “Add a session”. */
const USUAL = [1, 2, 3, 4, 5];
/** What madrasas usually call them, in the order of the day. */
const NAMES = [
    'fajr',
    'morning',
    'zuhr',
    'asr',
    'maghrib',
    'isha',
    'evening',
    'night',
] as const;

/** The fields behind each button, so that it opens when one is refused. */
const HOURS = [
    'open_before',
    'late_after',
    'half_day_after',
    'early_leave',
    'half_day_before',
];
const REGISTERS = [
    'submit_by',
    'teacher_edit_days',
    'office_edit_days',
    'unmarked',
    'lock_after_submit',
    'teacher_corrections',
    'reason_required',
    'bulk_absent',
    'leave_in_percentage',
    'leave_by_teachers',
];
const REMINDERS = [
    'remind_teachers',
    'remind_after',
    'remind_every',
    'remind_times',
    'tell_missing',
    'tell_submitted',
];
const DEVICES = [
    'scan_students',
    'scan_staff',
    'scan_after_close',
    'offline_enabled',
    'offline_days',
    'offline_device_days',
    'card_months',
];

type Settings = {
    sessions: DaySession[];
    working_days: number[];
    unmarked: 'keep' | 'block' | 'absent';
} & Record<Switch, boolean> &
    Record<NumberName, number | null>;

/** Sessions, hours, deadlines and permissions of attendance, in one place. */
export default function AttendanceSettings({
    settings,
    names,
    timezone,
    holidays,
    choices,
    canManage,
    canAddHoliday,
}: {
    settings: Settings;
    /** What each session is called, also those without a name of their own. */
    names: Record<string, string>;
    timezone: string;
    holidays: Holiday[];
    choices: Choices;
    canManage: boolean;
    canAddHoliday: boolean;
    base: string;
}) {
    const { t } = useI18n();

    return (
        <AttendancePage
            title={t('attendance.settings')}
            hint={t(
                canManage
                    ? 'attendance.settingsHint'
                    : 'attendance.settingsReadHint',
            )}
        >
            <Head title={t('attendance.settings')} />
            {canManage ? (
                <SettingsForm
                    key={JSON.stringify(settings)}
                    settings={settings}
                    names={names}
                    timezone={timezone}
                    choices={choices}
                />
            ) : (
                <SessionList settings={settings} names={names} />
            )}
            <Holidays
                holidays={holidays}
                canAdd={canAddHoliday}
                branches={canManage ? choices.branches : []}
                base="/admin/miqdar"
            />
        </AttendancePage>
    );
}

function SessionList({
    settings,
    names,
}: {
    settings: Settings;
    names: Record<string, string>;
}) {
    const { t, locale } = useI18n();

    return (
        <Panel title={t('attendance.sessions')}>
            <ul className="divide-y divide-border text-sm">
                {settings.sessions.map((session) => (
                    <li
                        key={session.key}
                        className="flex flex-wrap items-center justify-between gap-2 py-2"
                    >
                        <bdi className="font-medium">
                            {session.name || names[session.key ?? '']}
                        </bdi>
                        <span className="flex items-center gap-2 text-muted-foreground">
                            {session.starts && session.ends
                                ? `${isolate(formatClock(session.starts, locale))} – ${isolate(formatClock(session.ends, locale))}`
                                : t('attendance.anyHour')}
                            <Pill tone={session.is_active ? 'good' : 'quiet'}>
                                {t(
                                    session.is_active
                                        ? 'attendance.inUse'
                                        : 'attendance.notInUse',
                                )}
                            </Pill>
                        </span>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}

function SettingsForm({
    settings,
    names,
    timezone,
    choices,
}: {
    settings: Settings;
    names: Record<string, string>;
    timezone: string;
    choices: Choices;
}) {
    const { t, n, locale } = useI18n();
    const errors = useErrors();
    const { processing, options } = useSave();
    const [form, setForm] = useState(() => ({
        ...settings,
        ...(Object.fromEntries(
            NUMBERS.map((name) => [name, String(settings[name] ?? '')]),
        ) as Record<NumberName, string>),
        // A row needs an identity of its own; new sessions have no key yet.
        sessions: settings.sessions.map((session) => ({
            ...session,
            row: session.key ?? newKey(),
        })),
    }));
    const set = (change: Partial<typeof form>) =>
        setForm((current) => ({ ...current, ...change }));
    const setSession = (row: string, change: Partial<DaySession>) =>
        setForm((current) => ({
            ...current,
            sessions: current.sessions.map((session) =>
                session.row === row ? { ...session, ...change } : session,
            ),
        }));

    const refused = (fields: string[]) => fields.some((name) => errors[name]);
    const inUse = form.sessions.filter((session) => session.is_active).length;
    const suggested = NAMES.map((name) => t(`attendance.sessionNames.${name}`));

    /** So many a day. One that is not needed any more is only turned off if it has records. */
    function setCount(count: number) {
        const next = form.sessions.map((session) => ({ ...session }));
        for (
            let at = next.length - 1;
            at >= 0 && next.filter((one) => one.is_active).length > count;
            at--
        ) {
            if (!next[at].is_active) continue;
            if (next[at].key === null) next.splice(at, 1);
            else next[at].is_active = false;
        }
        for (const session of next) {
            if (next.filter((one) => one.is_active).length < count)
                session.is_active = true;
        }
        while (
            next.filter((one) => one.is_active).length < count &&
            next.length < MOST
        ) {
            const used = next.map(
                (one) => one.name || names[one.key ?? ''] || '',
            );
            next.push({
                row: newKey(),
                key: null,
                name: suggested.find((name) => !used.includes(name)) ?? '',
                starts: null,
                ends: null,
                is_active: true,
                class_ids: [],
                section_ids: [],
                remind_at: null,
            });
        }
        set({ sessions: next });
    }

    const number = (name: NumberName, min: number, max: number) => (
        <Field
            key={name}
            label={t(`attendance.setting.${name}`)}
            hint={t(`attendance.settingHint.${name}`)}
            error={errors[name]}
        >
            <input
                type="number"
                inputMode="numeric"
                dir="ltr"
                required={!OPTIONAL.includes(name)}
                min={min}
                max={max}
                className={`${inputClass} text-start`}
                value={form[name]}
                onChange={(event) => set({ [name]: event.target.value })}
            />
        </Field>
    );
    const toggle = (name: Switch) => (
        <Check
            key={name}
            label={t(`attendance.setting.${name}`)}
            hint={t(`attendance.settingHint.${name}`)}
            checked={form[name]}
            onChange={(on) => set({ [name]: on })}
            error={errors[name]}
        />
    );

    function save(event: FormEvent) {
        event.preventDefault();
        if (processing) return;
        router.put(
            '/admin/attendance/settings',
            {
                ...form,
                ...Object.fromEntries(
                    NUMBERS.map((name) => [
                        name,
                        form[name] === '' ? null : Number(form[name]),
                    ]),
                ),
                sessions: form.sessions.map((session) => ({
                    key: session.key,
                    name: session.name,
                    starts: session.starts || null,
                    ends: session.ends || null,
                    is_active: session.is_active,
                    class_ids: session.class_ids,
                    section_ids: session.section_ids,
                    remind_at: session.remind_at || null,
                })),
            },
            options(),
        );
    }

    return (
        <form className="grid gap-4" onSubmit={save}>
            <FormSection
                title={t('attendance.sessions')}
                hint={t('attendance.sessionsHint', { zone: timezone })}
            >
                <div
                    role="group"
                    aria-labelledby="sessions-a-day"
                    className="col-span-full flex flex-wrap items-center gap-2 rounded-xl bg-subtle p-3"
                >
                    <span id="sessions-a-day" className="text-sm font-medium">
                        {t('attendance.howOften')}
                    </span>
                    {USUAL.map((count) => (
                        <Button
                            key={count}
                            type="button"
                            size="sm"
                            className="size-10"
                            variant={inUse === count ? 'default' : 'outline'}
                            aria-pressed={inUse === count}
                            onClick={() => setCount(count)}
                        >
                            {n(count)}
                        </Button>
                    ))}
                </div>
                <datalist id="session-names">
                    {suggested.map((name) => (
                        <option key={name} value={name} />
                    ))}
                </datalist>
                <ul className="col-span-full grid gap-3">
                    {form.sessions.map((session, index) => {
                        const fallback = names[session.key ?? ''] ?? '';
                        const known = settings.sessions.some(
                            (one) => one.key === session.key,
                        );

                        return (
                            <li
                                key={session.row}
                                className={`grid gap-3 rounded-xl border p-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr] ${session.is_active ? 'border-border' : 'border-dashed border-border-strong bg-muted/40'}`}
                            >
                                <Field
                                    label={t('attendance.sessionName')}
                                    error={
                                        errors[`sessions.${index}.name`] ??
                                        errors[`sessions.${index}.key`]
                                    }
                                    className="lg:col-span-1"
                                >
                                    <input
                                        className={inputClass}
                                        dir="auto"
                                        maxLength={40}
                                        list="session-names"
                                        required={!known}
                                        placeholder={fallback}
                                        value={session.name}
                                        onChange={(event) =>
                                            setSession(session.row, {
                                                name: event.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('attendance.starts')}
                                    error={errors[`sessions.${index}.starts`]}
                                >
                                    <input
                                        type="time"
                                        className={inputClass}
                                        value={session.starts ?? ''}
                                        onChange={(event) =>
                                            setSession(session.row, {
                                                starts:
                                                    event.target.value || null,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('attendance.ends')}
                                    error={errors[`sessions.${index}.ends`]}
                                >
                                    <input
                                        type="time"
                                        className={inputClass}
                                        value={session.ends ?? ''}
                                        onChange={(event) =>
                                            setSession(session.row, {
                                                ends:
                                                    event.target.value || null,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label={t('attendance.remindAt')}
                                    error={
                                        errors[`sessions.${index}.remind_at`]
                                    }
                                >
                                    <input
                                        type="time"
                                        className={inputClass}
                                        value={session.remind_at ?? ''}
                                        onChange={(event) =>
                                            setSession(session.row, {
                                                remind_at:
                                                    event.target.value || null,
                                            })
                                        }
                                    />
                                </Field>
                                {session.is_active &&
                                    form.remind_teachers &&
                                    !session.starts &&
                                    !session.remind_at && (
                                        <p className="col-span-full text-xs text-warning-ink">
                                            {t('attendance.noTimeNoReminder')}
                                        </p>
                                    )}
                                <details className="min-w-0 sm:col-span-2 lg:col-span-3">
                                    <summary className="w-fit cursor-pointer py-1 text-sm font-medium text-brand-ink">
                                        {session.class_ids.length +
                                            session.section_ids.length ===
                                        0
                                            ? t('attendance.allClasses')
                                            : [
                                                  session.class_ids.length >
                                                      0 &&
                                                      t(
                                                          'attendance.someClasses',
                                                          {
                                                              count: n(
                                                                  session
                                                                      .class_ids
                                                                      .length,
                                                              ),
                                                          },
                                                      ),
                                                  session.section_ids.length >
                                                      0 &&
                                                      t(
                                                          'attendance.someSections',
                                                          {
                                                              count: n(
                                                                  session
                                                                      .section_ids
                                                                      .length,
                                                              ),
                                                          },
                                                      ),
                                              ]
                                                  .filter(Boolean)
                                                  .join(' · ')}
                                    </summary>
                                    <CheckList
                                        label={t('attendance.sessionClasses')}
                                        items={choices.classes
                                            .filter(
                                                (item) =>
                                                    item.is_active ||
                                                    session.class_ids.includes(
                                                        item.id,
                                                    ),
                                            )
                                            .map((item) => ({
                                                id: item.id,
                                                name: item.name,
                                            }))}
                                        chosen={session.class_ids}
                                        onChange={(class_ids) =>
                                            setSession(session.row, {
                                                class_ids,
                                            })
                                        }
                                        empty={t('attendance.noClasses')}
                                        error={
                                            errors[
                                                `sessions.${index}.class_ids`
                                            ]
                                        }
                                    />
                                    {choices.classes.some(
                                        (item) =>
                                            item.sections.length > 0 &&
                                            !session.class_ids.includes(
                                                item.id,
                                            ),
                                    ) && (
                                        <CheckList
                                            label={t(
                                                'attendance.sessionSections',
                                            )}
                                            items={choices.classes
                                                .filter(
                                                    (item) =>
                                                        // Those of a chosen class take part anyway.
                                                        !session.class_ids.includes(
                                                            item.id,
                                                        ),
                                                )
                                                .flatMap((item) =>
                                                    item.sections.map(
                                                        (section) => ({
                                                            id: section.id,
                                                            name: placeName({
                                                                class: item.name,
                                                                section:
                                                                    section.name,
                                                            }),
                                                        }),
                                                    ),
                                                )}
                                            chosen={session.section_ids}
                                            onChange={(section_ids) =>
                                                setSession(session.row, {
                                                    section_ids,
                                                })
                                            }
                                            empty=""
                                            error={
                                                errors[
                                                    `sessions.${index}.section_ids`
                                                ]
                                            }
                                        />
                                    )}
                                </details>
                                <div className="flex flex-wrap items-center gap-2 self-start max-lg:sm:col-span-2 lg:justify-end">
                                    <label className="flex min-h-10 cursor-pointer items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            className="size-4"
                                            checked={session.is_active}
                                            onChange={(event) =>
                                                setSession(session.row, {
                                                    is_active:
                                                        event.target.checked,
                                                })
                                            }
                                        />
                                        {t('attendance.inUse')}
                                    </label>
                                    {form.sessions.length > 1 && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                set({
                                                    sessions:
                                                        form.sessions.filter(
                                                            (one) =>
                                                                one.row !==
                                                                session.row,
                                                        ),
                                                })
                                            }
                                        >
                                            <Trash2
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            {t('attendance.removeSession')}
                                        </Button>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
                {errors.sessions && (
                    <p
                        role="alert"
                        className="col-span-full text-sm text-destructive"
                    >
                        {errors.sessions}
                    </p>
                )}
                {form.sessions.length < MOST && (
                    <Button
                        type="button"
                        variant="outline"
                        className="w-fit"
                        onClick={() =>
                            set({
                                sessions: [
                                    ...form.sessions,
                                    {
                                        row: newKey(),
                                        key: null,
                                        name: '',
                                        starts: null,
                                        ends: null,
                                        is_active: true,
                                        class_ids: [],
                                        section_ids: [],
                                        remind_at: null,
                                    },
                                ],
                            })
                        }
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        {t('attendance.addSession')}
                    </Button>
                )}
            </FormSection>

            <FormSection title={t('attendance.days')}>
                <fieldset className="col-span-full">
                    <legend className="mb-1 text-sm font-medium">
                        {t('miqdar.workingDays')}
                    </legend>
                    <p className="mb-2 text-xs text-muted-foreground">
                        {t('attendance.workingDaysHint')}
                    </p>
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
                {toggle('block_off_days')}
            </FormSection>

            <MoreFields
                title={t('attendance.hours')}
                hint={t('attendance.hoursHint')}
                refused={refused(HOURS)}
            >
                {number('open_before', 0, 600)}
                {number('late_after', 0, 240)}
                {number('half_day_after', 1, 600)}
                {number('early_leave', 0, 240)}
                {number('half_day_before', 1, 600)}
            </MoreFields>

            <MoreFields
                title={t('attendance.registers')}
                hint={t('attendance.registersHint')}
                refused={refused(REGISTERS)}
            >
                {number('submit_by', 5, 1440)}
                {number('teacher_edit_days', 0, 365)}
                {number('office_edit_days', 0, 3650)}
                <Field
                    label={t('attendance.setting.unmarked')}
                    hint={t('attendance.settingHint.unmarked')}
                    error={errors.unmarked}
                >
                    <select
                        className={inputClass}
                        value={form.unmarked}
                        onChange={(event) =>
                            set({
                                unmarked: event.target
                                    .value as Settings['unmarked'],
                            })
                        }
                    >
                        {(['keep', 'block', 'absent'] as const).map((rule) => (
                            <option key={rule} value={rule}>
                                {t(`attendance.unmarkedRule.${rule}`)}
                            </option>
                        ))}
                    </select>
                </Field>
                {toggle('lock_after_submit')}
                {toggle('teacher_corrections')}
                {toggle('reason_required')}
                {toggle('bulk_absent')}
                {toggle('leave_in_percentage')}
                {toggle('leave_by_teachers')}
            </MoreFields>

            <MoreFields
                title={t('attendance.reminders')}
                hint={t('attendance.remindersHint')}
                refused={refused(REMINDERS)}
            >
                {toggle('remind_teachers')}
                {number('remind_after', 0, 600)}
                {number('remind_every', 5, 240)}
                {number('remind_times', 1, 10)}
                {toggle('tell_missing')}
                {toggle('tell_submitted')}
                <p className="col-span-full text-sm">
                    <Link
                        href="/admin/teacher-assignments"
                        className="font-medium text-brand-ink underline"
                    >
                        {t('attendance.whoIsAsked')}
                    </Link>
                </p>
            </MoreFields>

            <MoreFields
                title={t('attendance.scanAndOffline')}
                hint={t('attendance.scanAndOfflineHint')}
                refused={refused(DEVICES)}
            >
                {toggle('scan_students')}
                {toggle('scan_staff')}
                {toggle('scan_after_close')}
                {number('card_months', 1, 120)}
                {toggle('offline_enabled')}
                {number('offline_days', 1, 60)}
                {number('offline_device_days', 1, 90)}
            </MoreFields>

            <div className="sticky bottom-20 z-10 flex justify-end rounded-2xl border border-border bg-card p-3 shadow-lg md:bottom-3">
                <Button type="submit" disabled={processing}>
                    {processing
                        ? t('classwork.saving')
                        : t('miqdar.saveSettings')}
                </Button>
            </div>
        </form>
    );
}
