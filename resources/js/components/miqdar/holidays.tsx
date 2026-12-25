import { router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { useQuestion } from '@/components/academics/form';
import { Field, useSave, type Option } from '@/components/classwork/shared';
import { formatDate, inputClass } from '@/components/exams/shared';
import { Panel } from '@/components/finance/shared';
import { Button } from '@/components/ui/button';
import { useI18n } from '@/lib/i18n';

export type Holiday = {
    id: number;
    name: string;
    starts_on: string;
    ends_on: string;
    branch: string | null;
    can_delete: boolean;
};
/** Two forms on one page both have a name, so each keeps its own errors. */
export function useBag(name: string): Record<string, string> {
    const errors = usePage().props.errors as unknown as Record<
        string,
        Record<string, string> | undefined
    >;

    return errors[name] ?? {};
}

/** The days without teaching. Attendance and the syllabus share this one list. */
export function Holidays({
    canAdd = true,
    holidays,
    branches,
    base,
}: {
    canAdd?: boolean;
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
            {canAdd && (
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
                            onChange={(event) =>
                                set({ name: event.target.value })
                            }
                        />
                    </Field>
                    <Field
                        label={t('miqdar.firstDay')}
                        error={errors.starts_on}
                    >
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
                                <option value="">
                                    {t('miqdar.allBranches')}
                                </option>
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
            )}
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
