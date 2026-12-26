import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import {
    EmptyCard,
    Field,
    Pager,
    type Paginated,
} from '@/components/classwork/shared';
import { cardClass, inputClass } from '@/components/exams/shared';
import { LogList, type LogEntry } from '@/components/platform/history';
import { PlatformPage } from '@/components/platform/shared';
import { Button } from '@/components/ui/button';
import { useI18n, type TranslationKey } from '@/lib/i18n';
import { activity } from '@/routes/platform';

type Filters = { search: string; group: string; from: string; to: string };

const NONE: Filters = { search: '', group: '', from: '', to: '' };

export default function PlatformActivity({
    rows,
    groups,
    filters,
}: {
    rows: Paginated<LogEntry>;
    groups: string[];
    filters: Filters;
}) {
    const { t, n } = useI18n();
    const [form, setForm] = useState(filters);
    const filtered = Object.values(filters).some((value) => value !== '');

    function apply(next: Filters) {
        setForm(next);
        router.get(
            activity.url(),
            Object.fromEntries(
                Object.entries(next).filter(([, value]) => value !== ''),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <>
            <Head title={t('platform.activity.title')} />
            <PlatformPage
                title={t('platform.activity.title')}
                description={t('platform.activity.description')}
            >
                <form
                    onSubmit={(event: FormEvent) => {
                        event.preventDefault();
                        apply(form);
                    }}
                    className={`${cardClass} grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-[1fr_auto_auto_auto_auto]`}
                >
                    <Field label={t('platform.activity.search')}>
                        <input
                            type="search"
                            maxLength={100}
                            className={inputClass}
                            value={form.search}
                            onChange={(event) =>
                                setForm({ ...form, search: event.target.value })
                            }
                        />
                    </Field>
                    <Field label={t('platform.activity.about')}>
                        <select
                            className={inputClass}
                            value={form.group}
                            onChange={(event) =>
                                apply({ ...form, group: event.target.value })
                            }
                        >
                            <option value="">{t('madrasa.all')}</option>
                            {groups.map((group) => (
                                <option key={group} value={group}>
                                    {t(
                                        `platform.activity.group.${group}` as TranslationKey,
                                    )}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label={t('platform.activity.from')}>
                        <input
                            type="date"
                            min="2000-01-01"
                            max={form.to || undefined}
                            className={inputClass}
                            value={form.from}
                            onChange={(event) =>
                                setForm({ ...form, from: event.target.value })
                            }
                        />
                    </Field>
                    <Field label={t('platform.activity.to')}>
                        <input
                            type="date"
                            min={form.from || '2000-01-01'}
                            className={inputClass}
                            value={form.to}
                            onChange={(event) =>
                                setForm({ ...form, to: event.target.value })
                            }
                        />
                    </Field>
                    <div className="flex gap-2">
                        <Button type="submit" className="h-10">
                            {t('platform.searchButton')}
                        </Button>
                        {filtered && (
                            <Button
                                type="button"
                                variant="outline"
                                className="h-10"
                                onClick={() => apply(NONE)}
                            >
                                {t('platform.activity.clear')}
                            </Button>
                        )}
                    </div>
                </form>

                {rows.data.length === 0 ? (
                    <EmptyCard>
                        {t(
                            filtered
                                ? 'finance.noMatches'
                                : 'platform.noHistory',
                        )}
                    </EmptyCard>
                ) : (
                    <section className={cardClass}>
                        <p className="text-sm text-muted-foreground">
                            {t('platform.activity.count', {
                                count: n(rows.total),
                            })}
                        </p>
                        <LogList entries={rows.data} />
                    </section>
                )}
                <Pager links={rows.links} />
            </PlatformPage>
        </>
    );
}
